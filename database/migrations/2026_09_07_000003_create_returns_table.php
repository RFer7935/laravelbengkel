<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Buat tabel dokumen retur dari penjualan (Sale Returns).
 *
 * Struktur tiga lapis, paralel dengan sales/sale_items/sale_item_batches:
 * - returns (header): merujuk ke sales
 * - return_items (per baris): merujuk ke sale_items
 * - return_item_batches (per batch sumber): merujuk ke stock_batches via sale_item_batches
 *
 * Retur tidak boleh melebihi kuantitas yang terjual dikurangi yang sudah pernah diretur.
 * Stok dikembalikan ke BATCH ASAL via sale_item_batches (stock_batch_id, hpp_at_sale).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at')->nullable();
            $table->text('reason')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();

            $table->index(['sale_id', 'status']);
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained('sale_items')->cascadeOnDelete();
            $table->decimal('quantity_returned', 10, 4);
            $table->timestamps();

            $table->index('return_id');
        });

        Schema::create('return_item_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_batch_id')->constrained('sale_item_batches')->cascadeOnDelete();
            $table->foreignId('stock_batch_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity_returned', 10, 4);
            $table->decimal('hpp_at_return', 10, 2);
            $table->timestamps();

            $table->index('return_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_item_batches');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('returns');
    }
};