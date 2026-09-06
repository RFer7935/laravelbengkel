<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tambah kolom unit_cost pada stock_batches.
 *
 * unit_cost = harga pokok per unit SETELAH diskon penerimaan.
 * Dibandingkan purchase_price (harga faktur/kotor), ini nilai yang
 * benar-benar masuk ke persediaan untuk perhitungan HPP penjualan.
 *
 * Backfill: unit_cost = purchase_price (semua batch ada saat ini tidak berdiskon).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_batches', function (Blueprint $table) {
            $table->decimal('unit_cost', 15, 2)->default(0)->after('purchase_price')
                ->comment('Harga pokok per unit SETELAH diskon penerimaan');
        });

        // Backfill: unit_cost = purchase_price (data saat ini tidak ada diskon)
        // This is safe because all existing batches are non-discounted.
        DB::statement('UPDATE stock_batches SET unit_cost = purchase_price WHERE unit_cost = 0 OR unit_cost IS NULL');
    }

    public function down(): void
    {
        Schema::table('stock_batches', function (Blueprint $table) {
            $table->dropColumn('unit_cost');
        });
    }
};