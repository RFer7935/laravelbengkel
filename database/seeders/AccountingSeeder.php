<?php

namespace Database\Seeders;

use App\Models\Entity;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DEPRECATED (revisi #12 - standarisasi COA): 21 akun 4-digit datar di sini
 * digantikan oleh COA standar dari PDF resmi (lihat ChartOfAccountsPdfSeeder).
 * Akun-akun ini SENGAJA dinonaktifkan (is_active=false), BUKAN dihapus, demi
 * histori/audit trail — jangan hapus baris di bawah ini.
 */
class AccountingSeeder extends Seeder
{
    public function run(): void
    {
        $entities = Entity::all();

        $coas = [
            // === ASSET (1xxx) ===
            ['code' => '1101', 'name' => 'Kas Tunai',                       'type' => 'asset',    'normal_balance' => 'debit'],
            ['code' => '1102', 'name' => 'Bank BCA',                       'type' => 'asset',    'normal_balance' => 'debit'],
            ['code' => '1201', 'name' => 'Piutang Dagang',                 'type' => 'asset',    'normal_balance' => 'debit'],
            ['code' => '1301', 'name' => 'Persediaan Suku Cadang',         'type' => 'asset',    'normal_balance' => 'debit'],
            ['code' => '1401', 'name' => 'Peralatan Bengkel',              'type' => 'asset',    'normal_balance' => 'debit'],

            // === LIABILITY (2xxx) ===
            ['code' => '2101', 'name' => 'Utang Usaha',                    'type' => 'liability', 'normal_balance' => 'credit'],
            ['code' => '2201', 'name' => 'Utang Gaji',                     'type' => 'liability', 'normal_balance' => 'credit'],
            ['code' => '2301', 'name' => 'Utang Pajak',                    'type' => 'liability', 'normal_balance' => 'credit'],

            // === EQUITY (3xxx) ===
            ['code' => '3101', 'name' => 'Modal Awal',                     'type' => 'equity',   'normal_balance' => 'credit'],
            ['code' => '3201', 'name' => 'Prive / Draw',                   'type' => 'equity',   'normal_balance' => 'debit'],
            ['code' => '3301', 'name' => 'Laba Ditahan',                   'type' => 'equity',   'normal_balance' => 'credit'],

            // === REVENUE (4xxx) ===
            ['code' => '4101', 'name' => 'Pendapatan Jasa Servis',         'type' => 'revenue',  'normal_balance' => 'credit'],
            ['code' => '4102', 'name' => 'Pendapatan Penjualan Produk',    'type' => 'revenue',  'normal_balance' => 'credit'],

            // === EXPENSE (5xxx) ===
            ['code' => '5101', 'name' => 'Harga Pokok Penjualan (HPP)',    'type' => 'expense',  'normal_balance' => 'debit'],
            ['code' => '5201', 'name' => 'Beban Gaji',                     'type' => 'expense',  'normal_balance' => 'debit'],
            ['code' => '5202', 'name' => 'Beban Sewa',                     'type' => 'expense',  'normal_balance' => 'debit'],
            ['code' => '5203', 'name' => 'Beban Listrik & Air',            'type' => 'expense',  'normal_balance' => 'debit'],
            ['code' => '5204', 'name' => 'Beban ATK & Operasional',        'type' => 'expense',  'normal_balance' => 'debit'],
            ['code' => '5205', 'name' => 'Beban Pemasaran',                'type' => 'expense',  'normal_balance' => 'debit'],
            ['code' => '5206', 'name' => 'Penyusutan Peralatan',           'type' => 'expense',  'normal_balance' => 'debit'],
        ];

        foreach ($entities as $entity) {
            foreach ($coas as $coa) {
                DB::table('chart_of_accounts')->updateOrInsert(
                    [
                        'code'      => $coa['code'],
                        'entity_id' => $entity->id,
                    ],
                    [
                        'name'           => $coa['name'],
                        'type'           => $coa['type'],
                        'node_type'      => 'detail',
                        'currency'       => 'IDR',
                        'is_cash_bank'   => false,
                        'group_code'     => (int) substr($coa['code'], 0, 1),
                        'normal_balance' => $coa['normal_balance'],
                        'description'    => null,
                        'is_active'      => false, // dinonaktifkan, digantikan ChartOfAccountsPdfSeeder
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ]
                );
            }
        }

        $this->command->info('Legacy Chart of Accounts (21 akun) diseed & dinonaktifkan untuk ' . $entities->count() . ' entities — digantikan COA standar PDF.');
    }
}
