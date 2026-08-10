<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receiving_items', function (Blueprint $table) {
            if (!Schema::hasColumn('goods_receiving_items', 'second_discount_percent')) {
                $table->decimal('second_discount_percent', 5, 2)->default(0)->after('discount_percent');
            }
            if (!Schema::hasColumn('goods_receiving_items', 'discount_amount')) {
                $table->decimal('discount_amount', 15, 2)->default(0)->after('discount_percent');
            }
            if (!Schema::hasColumn('goods_receiving_items', 'total_price')) {
                $table->decimal('total_price', 15, 2)->default(0)->after('discount_amount');
            }
            if (!Schema::hasColumn('goods_receiving_items', 'description')) {
                $table->string('description')->nullable()->after('total_price');
            }
            if (!Schema::hasColumn('goods_receiving_items', 'order_qty')) {
                $table->decimal('order_qty', 15, 4)->nullable()->after('description');
            }
            if (!Schema::hasColumn('goods_receiving_items', 'type')) {
                $table->string('type', 20)->default('produk')->after('order_qty');
            }
        });

        Schema::table('stock_batches', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_batches', 'discount_amount')) {
                $table->decimal('discount_amount', 15, 2)->default(0)->after('purchase_price');
            }
        });
    }

    public function down(): void
    {
        Schema::table('goods_receiving_items', function (Blueprint $table) {
            $table->dropColumn(['discount_percent', 'second_discount_percent', 'discount_amount', 'total_price', 'description', 'order_qty', 'type']);
        });

        Schema::table('stock_batches', function (Blueprint $table) {
            $table->dropColumn('discount_amount');
        });
    }
};
