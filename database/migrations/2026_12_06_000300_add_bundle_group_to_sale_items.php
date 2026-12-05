<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * K102b: paket bundling di bon disimpan sebagai baris KOMPONEN biasa (stok, HPP LIFO, retur, jurnal tidak berubah);
 * kolom ini hanya mengelompokkan baris komponen ke satu paket untuk tampilan bon/struk dan Ubah Bon.
 * Bon lama (satu baris produk paket, bundle_group kosong) tetap tampil seperti biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sale_items')) {
            return;
        }
        Schema::table('sale_items', function (Blueprint $table) {
            if (! Schema::hasColumn('sale_items', 'bundle_group')) {
                $table->string('bundle_group', 40)->nullable()->index();
            }
            if (! Schema::hasColumn('sale_items', 'bundle_product_id')) {
                $table->unsignedBigInteger('bundle_product_id')->nullable();
            }
            if (! Schema::hasColumn('sale_items', 'bundle_name')) {
                $table->string('bundle_name', 255)->nullable();
            }
            if (! Schema::hasColumn('sale_items', 'bundle_qty')) {
                $table->decimal('bundle_qty', 15, 4)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            foreach (['bundle_group', 'bundle_product_id', 'bundle_name', 'bundle_qty'] as $c) {
                if (Schema::hasColumn('sale_items', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
