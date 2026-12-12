<?php

use Illuminate\Database\Migrations\Migration;

/** K132: akun 1-2050 PERSEDIAAN BARANG RUSAK (MENUNGGU RETUR), aset di bawah 1-2000. Idempoten. */
return new class extends Migration
{
    public function up(): void
    {
        $parent = \DB::table('chart_of_accounts')->where('code', '1-2000')->whereNull('entity_id')->first();
        if (! $parent) {
            return; // bagan akun belum terpasang: seeder yang menyiapkan akun ini
        }
        if (\DB::table('chart_of_accounts')->where('code', '1-2050')->whereNull('entity_id')->exists()) {
            return;
        }
        \DB::table('chart_of_accounts')->insert([
            'code' => '1-2050', 'name' => 'PERSEDIAAN BARANG RUSAK (MENUNGGU RETUR)', 'type' => 'asset', 'node_type' => 'detail',
            'currency' => 'IDR', 'is_cash_bank' => false, 'group_code' => 1, 'normal_balance' => 'debit',
            'parent_id' => $parent->id, 'description' => 'Barang rusak dari void yang belum diretur ke supplier atau dibuang',
            'is_active' => true, 'entity_id' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        \DB::table('chart_of_accounts')->where('code', '1-2050')->whereNull('entity_id')->delete();
    }
};
