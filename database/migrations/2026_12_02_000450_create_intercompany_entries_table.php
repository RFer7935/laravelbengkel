<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K95d: akun antar entitas (1-1260 Piutang, 2-1400 Utang), buku bantu intercompany_entries,
 * dan kolom "dibayar dari entitas" pada pembayaran supplier.
 * Akun disisipkan di sini (idempotent per kode) karena seeder tidak jalan di DB live.
 */
return new class extends Migration
{
    private array $accounts = [
        ['code' => '1-1260', 'name' => 'PIUTANG ANTAR ENTITAS', 'type' => 'asset',     'normal_balance' => 'debit',  'parent' => '1-1200'],
        ['code' => '2-1400', 'name' => 'UTANG ANTAR ENTITAS',   'type' => 'liability', 'normal_balance' => 'credit', 'parent' => '2-1100'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('chart_of_accounts')) {
            foreach ($this->accounts as $a) {
                $parentId = DB::table('chart_of_accounts')->where('code', $a['parent'])->whereNull('entity_id')->value('id');
                // Bagan akun belum terpasang (DB baru): biarkan ChartOfAccountsPdfSeeder yang menyiapkan akun ini.
                if (! $parentId || DB::table('chart_of_accounts')->where('code', $a['code'])->whereNull('entity_id')->exists()) {
                    continue;
                }
                DB::table('chart_of_accounts')->insert([
                    'code'           => $a['code'],
                    'name'           => $a['name'],
                    'type'           => $a['type'],
                    'node_type'      => 'detail',
                    'currency'       => 'IDR',
                    'is_cash_bank'   => false,
                    'group_code'     => (int) substr($a['code'], 0, 1),
                    'normal_balance' => $a['normal_balance'],
                    'parent_id'      => $parentId,
                    'description'    => 'Tagihan antar entitas pembukuan (K95d)',
                    'is_active'      => true,
                    'entity_id'      => null,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            }
        }

        if (! Schema::hasTable('intercompany_entries')) {
            Schema::create('intercompany_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('debtor_entity_id')->constrained('entities');
                $table->foreignId('creditor_entity_id')->constrained('entities');
                $table->decimal('amount', 15, 2); // bertanda: negatif = pembalikan
                $table->string('basis', 12);
                $table->string('source_type');
                $table->unsignedBigInteger('source_id');
                $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                $table->date('entry_date')->index();
                $table->string('memo')->nullable();
                $table->timestamps();

                $table->index(['debtor_entity_id', 'creditor_entity_id', 'entry_date'], 'ic_entries_pair_date_idx');
                $table->index(['source_type', 'source_id'], 'ic_entries_source_idx');
            });
        }

        if (Schema::hasTable('supplier_payments') && ! Schema::hasColumn('supplier_payments', 'payer_entity_id')) {
            Schema::table('supplier_payments', function (Blueprint $table) {
                $table->foreignId('payer_entity_id')->nullable()->after('account_code')->constrained('entities')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('supplier_payments', 'payer_entity_id')) {
            Schema::table('supplier_payments', function (Blueprint $table) {
                $table->dropConstrainedForeignId('payer_entity_id');
            });
        }
        Schema::dropIfExists('intercompany_entries');
        DB::table('chart_of_accounts')->whereIn('code', ['1-1260', '2-1400'])->whereNull('entity_id')->delete();
    }
};
