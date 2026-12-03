<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K97a: Tutup Buku akhir tahun. closed_periods = kunci periode (satu baris per penutupan; aktif bila reopened_at NULL),
 * entities.vintage_year = tahun kantong Modal Awal (SALDO-AWAL = 2026), kolom payer_auto_pool = "Dibayar dari
 * MODAL AWAL otomatis (terlama dulu)". Idempotent, tidak melempar bila prasyarat belum ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('closed_periods')) {
            Schema::create('closed_periods', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year')->index();
                $table->timestamp('closed_at')->nullable();
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reopened_at')->nullable();
                $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
                $table->json('details')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('entities') && ! Schema::hasColumn('entities', 'vintage_year')) {
            Schema::table('entities', fn (Blueprint $t) => $t->unsignedSmallInteger('vintage_year')->nullable()->after('kind'));
        }
        if (Schema::hasTable('entities') && Schema::hasColumn('entities', 'vintage_year')) {
            DB::table('entities')->where('code', 'SALDO-AWAL')->whereNull('vintage_year')->update(['vintage_year' => 2026]);
        }

        // 3-2000 LABA DITAHAN dipakai penutupan buku; sudah ada di bagan akun resmi, ini hanya pengaman. Dilewati bila bagan belum terpasang.
        if (Schema::hasTable('chart_of_accounts')) {
            $parentId = DB::table('chart_of_accounts')->where('code', '3-0000')->whereNull('entity_id')->value('id');
            if ($parentId && ! DB::table('chart_of_accounts')->where('code', '3-2000')->whereNull('entity_id')->exists()) {
                DB::table('chart_of_accounts')->insert([
                    'code' => '3-2000', 'name' => 'LABA DITAHAN', 'type' => 'equity', 'node_type' => 'detail', 'currency' => 'IDR',
                    'is_cash_bank' => false, 'group_code' => 3, 'normal_balance' => 'credit', 'parent_id' => $parentId,
                    'description' => 'Tutup buku akhir tahun (K97a)', 'is_active' => true, 'entity_id' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        foreach (['expenses', 'payrolls', 'supplier_payments'] as $t) {
            if (Schema::hasTable($t) && ! Schema::hasColumn($t, 'payer_auto_pool')) {
                Schema::table($t, fn (Blueprint $table) => $table->boolean('payer_auto_pool')->default(false));
            }
        }
    }

    public function down(): void
    {
        foreach (['expenses', 'payrolls', 'supplier_payments'] as $t) {
            if (Schema::hasColumn($t, 'payer_auto_pool')) {
                Schema::table($t, fn (Blueprint $table) => $table->dropColumn('payer_auto_pool'));
            }
        }
        if (Schema::hasColumn('entities', 'vintage_year')) {
            Schema::table('entities', fn (Blueprint $t) => $t->dropColumn('vintage_year'));
        }
        Schema::dropIfExists('closed_periods');
    }
};
