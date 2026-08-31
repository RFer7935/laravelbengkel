<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menyiapkan FK product_barcodes -> product_details untuk fase berikutnya.
     * product_id TIDAK dihapus/diganti di tahap ini: kode yang sudah ada
     * (Product::barcodes(), ProductController, ProductSeeder) masih memakai
     * product_id dan harus tetap jalan tanpa perubahan.
     */
    public function up(): void
    {
        Schema::table('product_barcodes', function (Blueprint $table) {
            $table->foreignId('product_detail_id')
                ->nullable()
                ->after('product_id')
                ->constrained('product_details')
                ->cascadeOnDelete();
        });

        // Backfill: setiap barcode existing diarahkan ke detail default produknya.
        // Pakai query builder (bukan `UPDATE ... INNER JOIN`) agar sintaks sama
        // jalan di MySQL maupun sqlite. Jumlah produk kecil, jadi satu iterasi
        // per produk — sederhana dan jelas, tidak perlu optimasi.
        DB::table('product_details')
            ->where('is_default', true)
            ->pluck('id', 'product_id')
            ->each(function ($detailId, $productId) {
                DB::table('product_barcodes')
                    ->where('product_id', $productId)
                    ->update(['product_detail_id' => $detailId]);
            });
    }

    public function down(): void
    {
        Schema::table('product_barcodes', function (Blueprint $table) {
            $table->dropForeign(['product_detail_id']);
            $table->dropColumn('product_detail_id');
        });
    }
};
