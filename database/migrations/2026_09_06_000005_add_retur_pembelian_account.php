<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambahkan akun Retur Pembelian (kontra-HPP) ke bagan akun.
 *
 * Akun ini belum ada di bagan berstrip — hanya ada Potongan Pembelian (5-199X01).
 * Retur Pembelian adalah kontra-HPP (credit balance).
 *
 * Kode: 5-1600
 * Parent: 5-1000 HPP (dikarenakan resolveParentCode menemukan header 5-1000)
 */
return new class extends Migration
{
    protected const CODE = '5-1600';
    protected const NAME = 'RETUR PEMBELIAN';
    protected const TYPE = 'expense';
    protected const NORMAL_BALANCE = 'credit';

    public function up(): void
    {
        // Idempotent: hanya tambah jika belum ada
        if (Schema::hasTable('chart_of_accounts') &&
            ! Schema::hasColumn('chart_of_accounts', 'is_active')) {
            // Table structure may not have is_active yet
        }

        // Check if account already exists (SQLite doesn't support IF NOT EXISTS)
        $exists = \DB::table('chart_of_accounts')
            ->where('code', self::CODE)
            ->where('entity_id', null)
            ->exists();

        // Find parent: 5-1000 HPP (company-level, entity_id = NULL)
        $parent = \DB::table('chart_of_accounts')
            ->where('code', '5-1000')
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
                'group_code'     => 5,
                'normal_balance' => self::NORMAL_BALANCE,
                'parent_id'      => $parent->id,
                'description'    => 'Kontra-akun HPP: pengurangan biaya pembelian akibah retur',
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