<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dokumen retur pembelian.
     * Merujuk bon penerimaan (goods_receivings) dan baris item retur.
     */
    public function up(): void
    {
        Schema::create('goods_returns', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->unique(); // nomor bon retur
            $table->foreignId('receiving_id')->constrained('goods_receivings'); // referensi bon penerimaan
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('entity_id')->constrained('entities');
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses');
            $table->foreignId('created_by')->constrained('users'); // pembuat retur
            $table->date('return_date');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('goods_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_return_id')->constrained('goods_returns')->cascadeOnDelete();
            $table->foreignId('receiving_item_id')->nullable()->constrained('goods_receiving_items'); // item bon penerimaan yang diretur (jika dapat dipetakan 1:1)
            $table->foreignId('stock_batch_id')->constrained('stock_batches'); // batch asal untuk pergeseran stok
            $table->foreignId('product_id')->constrained('products');
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_cost', 15, 2); // dari batch asal
            $table->string('reason')->nullable(); // alasan retur
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_return_items');
        Schema::dropIfExists('goods_returns');
    }
};