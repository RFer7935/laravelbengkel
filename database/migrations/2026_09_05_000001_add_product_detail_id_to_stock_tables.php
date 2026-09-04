<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kenali varian (product_detail) pada item penerimaan dan batch stok.
     *
     * - product_detail_id nullable, FK -> product_details.id nullOnDelete, indexed.
     * - Idempotent: Schema::hasColumn.
     * - Backfill: tiap baris yang product_detail_id-nya NULL diisi dengan id
     *   varian is_default dari product_id-nya. Produk tanpa varian sama sekali
     *   dibiarkan NULL — tidak membuat varian baru di sini.
     */
    public function up(): void
    {
        foreach (['goods_receiving_items', 'stock_batches'] as $tbl) {
            if (!Schema::hasColumn($tbl, 'product_detail_id')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->unsignedBigInteger('product_detail_id')->nullable()->after('product_id');
                    $table->foreign('product_detail_id')->references('id')->on('product_details')->nullOnDelete();
                    $table->index('product_detail_id');
                });
            }
        }

        // pluck: key = product_id, value = id detail is_default.
        // Pakai query builder (bukan Eloquent) agar tak kena global scope SoftDeletes
        // dan sintaks sama jalan di MySQL maupun sqlite.
        $defaultDetails = DB::table('product_details')
            ->where('is_default', true)
            ->pluck('id', 'product_id');

        foreach (['goods_receiving_items', 'stock_batches'] as $tbl) {
            foreach ($defaultDetails as $productId => $detailId) {
                DB::table($tbl)
                    ->where('product_id', $productId)
                    ->whereNull('product_detail_id')
                    ->update(['product_detail_id' => $detailId]);
            }
        }
    }

    public function down(): void
    {
        foreach (['goods_receiving_items', 'stock_batches'] as $tbl) {
            if (Schema::hasColumn($tbl, 'product_detail_id')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->dropForeign(['product_detail_id']);
                    $table->dropIndex(['product_detail_id']);
                    $table->dropColumn('product_detail_id');
                });
            }
        }
    }
};
