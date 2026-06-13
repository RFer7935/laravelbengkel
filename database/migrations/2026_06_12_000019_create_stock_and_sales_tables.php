<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receivings', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->unique();
            $table->foreignId('entity_id')->constrained('entities');
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('received_by')->constrained('users');
            $table->date('received_date');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('goods_receiving_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receiving_id')->constrained('goods_receivings')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->decimal('quantity', 15, 4);
            $table->foreignId('unit_id')->constrained('units');
            $table->decimal('quantity_in_base_unit', 15, 4);
            $table->decimal('purchase_price', 15, 2);
            $table->timestamps();
        });

        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('entity_id')->constrained('entities');
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('receiving_id')->nullable()->constrained('goods_receivings')->nullOnDelete();
            $table->decimal('purchase_price', 15, 2);
            $table->decimal('quantity_received', 15, 4);
            $table->decimal('quantity_remaining', 15, 4);
            $table->foreignId('unit_id')->constrained('units');
            $table->timestamp('received_at');
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number')->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('cashier_id')->constrained('users');
            $table->unsignedBigInteger('mechanic_id')->nullable();
            $table->string('plate_number')->nullable();
            $table->string('motorcycle_type')->nullable();
            $table->decimal('subtotal', 15, 2);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('discount_type')->nullable();
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2);
            $table->string('payment_method');
            $table->decimal('cash_received', 15, 2)->default(0);
            $table->decimal('change_amount', 15, 2)->default(0);
            $table->string('status')->default('completed');
            $table->text('void_reason')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->string('custom_print_name')->nullable();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('discount_type')->nullable();
            $table->decimal('subtotal', 15, 2);
            $table->unsignedTinyInteger('price_tier_used')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_item_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_item_id')->constrained('sale_items')->cascadeOnDelete();
            $table->foreignId('stock_batch_id')->constrained('stock_batches');
            $table->decimal('quantity_deducted', 15, 4);
            $table->decimal('hpp_at_sale', 15, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_item_batches');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('stock_batches');
        Schema::dropIfExists('goods_receiving_items');
        Schema::dropIfExists('goods_receivings');
    }
};
