<?php

use Illuminate\Database\Migrations\Migration;

/** K130: akun 6-4003 BEBAN BARANG RUSAK (HPP barang void yang ditandai Rusak). Idempoten. */
return new class extends Migration
{
    public function up(): void
    {
        $parent = \DB::table('chart_of_accounts')->where('code', '6-4000')->whereNull('entity_id')->first();
        if (! $parent) {
            return; // bagan akun belum terpasang: seeder yang menyiapkan akun ini
        }
        if (\DB::table('chart_of_accounts')->where('code', '6-4003')->whereNull('entity_id')->exists()) {
            return;
        }
        \DB::table('chart_of_accounts')->insert([
            'code' => '6-4003', 'name' => 'BEBAN BARANG RUSAK', 'type' => 'expense', 'node_type' => 'detail',
            'currency' => 'IDR', 'is_cash_bank' => false, 'group_code' => 6, 'normal_balance' => 'debit',
            'parent_id' => $parent->id, 'description' => 'HPP barang rusak dari void transaksi',
            'is_active' => true, 'entity_id' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        \DB::table('chart_of_accounts')->where('code', '6-4003')->whereNull('entity_id')->delete();
    }
};
