<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** K132: daftar Barang Rusak (Retur) dari void bon; tidak kembali ke stok, menunggu diretur ke supplier atau dibuang. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('damaged_items')) {
            return;
        }
        Schema::create('damaged_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();   // entitas batch asal
            $table->unsignedBigInteger('owner_id')->nullable();    // pemilik buku jurnal (aturan K130); null = buku ABC
            $table->unsignedBigInteger('supplier_id')->nullable(); // dari batch asal bila diketahui
            $table->foreignId('sale_id')->constrained('sales');
            $table->unsignedBigInteger('sale_item_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('total_cost', 15, 2);
            $table->string('status', 20)->default('menunggu_retur')->index(); // menunggu_retur | diretur | dibuang
            $table->date('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->unsignedBigInteger('resolved_supplier_id')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['sale_id', 'sale_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('damaged_items');
    }
};
