<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambahkan akun Piutang Karyawan (1-1230) ke bagan akun.
 *
 * Akun ini diperlukan untuk jurnal kasbon dan hutang pegawai.
 * Piutang Karyawan: saldo normal DEBIT, mewakili kewajiban kas untuk pegawai.
 *
 * Kode: 1-1230
 * Parent: 1-1200 PIUTANG
 * Normal balance: debit
 * Entity_id: NULL (company-level, shared across warehouses)
 */
return new class extends Migration
{
    protected const CODE = '1-1230';
    protected const NAME = 'PIUTANG KARYAWAN';
    protected const TYPE = 'asset';
    protected const NORMAL_BALANCE = 'debit';

    public function up(): void
    {
        // Idempotent: hanya tambah jika belum ada
        $exists = \DB::table('chart_of_accounts')
            ->where('code', self::CODE)
            ->where('entity_id', null)
            ->exists();

        // Find parent: 1-1200 PIUTANG (company-level, entity_id = NULL)
        $parent = \DB::table('chart_of_accounts')
            ->where('code', '1-1200')
            ->where('entity_id', null)
            ->first();

        if (! $parent) {
            // Bagan akun belum terpasang → database baru. Biarkan ChartOfAccountsPdfSeeder
            // yang menyiapkan akun ini lengkap dengan induk yang benar. Jangan menyisipkan
            // akun yatim tanpa parent.
            return;
        }

        if (! $exists) {
            \DB::table('chart_of_accounts')->insert([
                'code'           => self::CODE,
                'name'           => self::NAME,
                'type'           => self::TYPE,
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 1,
                'normal_balance' => self::NORMAL_BALANCE,
                'parent_id'      => $parent->id,
                'description'    => 'Piutang untuk kasbon dan hutang pegawai',
                'is_active'      => true,
                'entity_id'      => null,
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Hapus hanya baris yang ditambahkan
        \DB::table('chart_of_accounts')
            ->where('code', self::CODE)
            ->where('entity_id', null)
            ->delete();
    }
};