<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * K103b: dokumen Item Masuk / Item Keluar / Pindah Gudang (banyak barang sekaligus).
 * Batch dan log stok yang dibuat dokumen ditandai stock_document_id supaya dokumen bisa dibalik persis saat diubah.
 * Idempotent: tiap tabel/kolom dilewati bila sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stock_documents')) {
            Schema::create('stock_documents', function (Blueprint $t) {
                $t->id();
                $t->string('type', 10);                       // in | out | transfer
                $t->string('number', 40)->unique();            // MSK-/KLR-/TRF-YYYYMMDD-NNN
                $t->date('doc_date');
                $t->unsignedBigInteger('warehouse_id');         // gudang masuk (in) / asal (out, transfer)
                $t->unsignedBigInteger('to_warehouse_id')->nullable(); // gudang tujuan (transfer)
                $t->unsignedBigInteger('entity_id')->nullable();       // pemilik stok (in)
                $t->string('status', 12)->default('posted');   // posted | cancelled
                $t->string('note', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->unsignedBigInteger('cancelled_by')->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->timestamps();
                $t->index(['type', 'doc_date']);
                $t->index('warehouse_id');
            });
        }

        if (! Schema::hasTable('stock_document_items')) {
            Schema::create('stock_document_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('stock_document_id')->index();
                $t->unsignedBigInteger('product_id')->index();
                $t->decimal('qty', 15, 4);
                $t->decimal('unit_price', 15, 2)->nullable();   // harga beli (in); null = pakai modal terakhir
                $t->string('opening_mode', 16)->nullable();     // out/transfer: opening_first | skip_opening
                $t->string('note', 300)->nullable();
                $t->unsignedInteger('sort_order')->default(0);
                $t->timestamps();
            });
        }

        foreach (['stock_batches', 'physical_stock_logs'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'stock_document_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedBigInteger('stock_document_id')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['stock_batches', 'physical_stock_logs'] as $table) {
            if (Schema::hasColumn($table, 'stock_document_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('stock_document_id'));
            }
        }
        Schema::dropIfExists('stock_document_items');
        Schema::dropIfExists('stock_documents');
    }
};
