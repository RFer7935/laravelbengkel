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
        DB::statement(
            'UPDATE product_barcodes pb '
            . 'INNER JOIN product_details pd ON pd.product_id = pb.product_id AND pd.is_default = 1 '
            . 'SET pb.product_detail_id = pd.id'
        );
    }

    public function down(): void
    {
        Schema::table('product_barcodes', function (Blueprint $table) {
            $table->dropForeign(['product_detail_id']);
            $table->dropColumn('product_detail_id');
        });
    }
};
