<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K95c: alokasi OPEX per entitas (100% satu entitas atau bagi persen).
 * Baris lama diisi di sini (idempotent): entity_id terisi -> 100%; kosong / "Dibagi Rata" -> dibagi rata 3 pemilik.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('expenses')) {
            return;
        }

        if (!Schema::hasTable('expense_allocations')) {
            Schema::create('expense_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('expense_id')->constrained('expenses')->cascadeOnDelete();
                $table->foreignId('entity_id')->constrained('entities');
                $table->decimal('percent', 7, 4);
                $table->decimal('amount', 15, 2);
                $table->timestamps();
                $table->unique(['expense_id', 'entity_id']);
            });
        }

        $ownerIds = Schema::hasColumn('entities', 'code')
            ? DB::table('entities')->whereIn('code', ['MSY', 'BLM', 'DNL'])->orderByRaw("CASE code WHEN 'MSY' THEN 0 WHEN 'BLM' THEN 1 ELSE 2 END")->pluck('id')->all()
            : [];

        DB::table('expenses')->orderBy('id')->each(function ($e) use ($ownerIds) {
            if (DB::table('expense_allocations')->where('expense_id', $e->id)->exists()) {
                return;
            }

            $amount = round((float) $e->amount, 2);
            if ($e->entity_id) {
                $rows = [[$e->entity_id, 100.0, $amount]];
            } elseif ($ownerIds) {
                $n = count($ownerIds);
                $rows = [];
                $paidPct = 0.0;
                $paidAmt = 0.0;
                foreach ($ownerIds as $i => $id) {
                    $last = $i === $n - 1;
                    $pct = $last ? round(100 - $paidPct, 4) : round(100 / $n, 4);
                    $amt = $last ? round($amount - $paidAmt, 2) : round($amount * $pct / 100, 2);
                    $paidPct += $pct;
                    $paidAmt += $amt;
                    $rows[] = [$id, $pct, $amt];
                }
            } else {
                return; // prasyarat (entitas pemilik) belum ada; jangan gagal
            }

            foreach ($rows as [$entityId, $pct, $amt]) {
                DB::table('expense_allocations')->insert([
                    'expense_id' => $e->id,
                    'entity_id'  => $entityId,
                    'percent'    => $pct,
                    'amount'     => $amt,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_allocations');
    }
};
