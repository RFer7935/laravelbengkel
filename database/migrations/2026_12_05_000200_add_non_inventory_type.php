<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K98a: tipe barang Non-Inventaris (baut, mur, skrup). products.product_type: enum -> string agar nilai
 * 'non_inventory' muat; products.owner_entity_id = pemilik NPWP barang (hanya dipakai non-inventaris);
 * akun 5-1310 PEMBELIAN BARANG NON-INVENTARIS (idempotent, dilewati bila bagan akun belum terpasang).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('product_type', 20)->default('product')->change();
            });
            if (! Schema::hasColumn('products', 'owner_entity_id')) {
                Schema::table('products', function (Blueprint $table) {
                    $table->foreignId('owner_entity_id')->nullable()->constrained('entities')->nullOnDelete();
                });
            }
        }

        // Retur ke supplier barang Non-Inventaris tidak punya batch stok.
        if (Schema::hasTable('goods_return_items')) {
            Schema::table('goods_return_items', function (Blueprint $table) {
                $table->unsignedBigInteger('stock_batch_id')->nullable()->change();
            });
        }

        if (Schema::hasTable('chart_of_accounts')) {
            $parentId = DB::table('chart_of_accounts')->where('code', '5-1000')->whereNull('entity_id')->value('id');
            // Bagan akun belum terpasang (DB baru): ChartOfAccountsPdfSeeder yang menyiapkan akun ini.
            if ($parentId && ! DB::table('chart_of_accounts')->where('code', '5-1310')->whereNull('entity_id')->exists()) {
                DB::table('chart_of_accounts')->insert([
                    'code'           => '5-1310',
                    'name'           => 'PEMBELIAN BARANG NON-INVENTARIS',
                    'type'           => 'expense',
                    'node_type'      => 'detail',
                    'currency'       => 'IDR',
                    'is_cash_bank'   => false,
                    'group_code'     => 5,
                    'normal_balance' => 'debit',
                    'parent_id'      => $parentId,
                    'description'    => 'Pembelian baut/mur/skrup: langsung jadi HPP tanpa menambah stok (K98a)',
                    'is_active'      => true,
                    'entity_id'      => null,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // tidak dibalik: produk bertipe 'non_inventory' tidak muat di enum lama
    }
};
