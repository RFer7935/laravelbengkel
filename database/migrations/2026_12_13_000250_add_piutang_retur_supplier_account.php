<?php

use Illuminate\Database\Migrations\Migration;

/** K132 rev 1: akun 1-1240 PIUTANG RETUR SUPPLIER (klaim ke supplier atas barang rusak tanpa bon utang). Idempoten. */
return new class extends Migration
{
    public function up(): void
    {
        $parent = \DB::table('chart_of_accounts')->where('code', '1-1200')->whereNull('entity_id')->first();
        if (! $parent) {
            return; // bagan akun belum terpasang: seeder yang menyiapkan akun ini
        }
        if (\DB::table('chart_of_accounts')->where('code', '1-1240')->whereNull('entity_id')->exists()) {
            return;
        }
        \DB::table('chart_of_accounts')->insert([
            'code' => '1-1240', 'name' => 'PIUTANG RETUR SUPPLIER', 'type' => 'asset', 'node_type' => 'detail',
            'currency' => 'IDR', 'is_cash_bank' => false, 'group_code' => 1, 'normal_balance' => 'debit',
            'parent_id' => $parent->id, 'description' => 'Klaim retur barang rusak ke supplier yang tidak punya bon utang',
            'is_active' => true, 'entity_id' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        \DB::table('chart_of_accounts')->where('code', '1-1240')->whereNull('entity_id')->delete();
    }
};
