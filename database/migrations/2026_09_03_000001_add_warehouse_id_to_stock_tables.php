<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // stock_batches
        if (!Schema::hasColumn('stock_batches', 'warehouse_id')) {
            Schema::table('stock_batches', function (Blueprint $table) {
                $table->foreignId('warehouse_id')->nullable()->after('entity_id')->constrained('warehouses')->nullOnDelete();
                $table->index('warehouse_id');
            });
        }

        // goods_receivings
        if (!Schema::hasColumn('goods_receivings', 'warehouse_id')) {
            Schema::table('goods_receivings', function (Blueprint $table) {
                $table->foreignId('warehouse_id')->nullable()->after('entity_id')->constrained('warehouses')->nullOnDelete();
                $table->index('warehouse_id');
            });
        }

        // stock_opnames
        if (!Schema::hasColumn('stock_opnames', 'warehouse_id')) {
            Schema::table('stock_opnames', function (Blueprint $table) {
                $table->foreignId('warehouse_id')->nullable()->after('entity_id')->constrained('warehouses')->nullOnDelete();
                $table->index('warehouse_id');
            });
        }

        // physical_stock_logs
        if (!Schema::hasColumn('physical_stock_logs', 'warehouse_id')) {
            Schema::table('physical_stock_logs', function (Blueprint $table) {
                $table->foreignId('warehouse_id')->nullable()->after('entity_id')->constrained('warehouses')->nullOnDelete();
                $table->index('warehouse_id');
            });
        }
    }

    public function down(): void
    {
        // physical_stock_logs
        if (Schema::hasColumn('physical_stock_logs', 'warehouse_id')) {
            Schema::table('physical_stock_logs', function (Blueprint $table) {
                $table->dropForeign(['warehouse_id']);
                $table->dropIndex(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            });
        }

        // stock_opnames
        if (Schema::hasColumn('stock_opnames', 'warehouse_id')) {
            Schema::table('stock_opnames', function (Blueprint $table) {
                $table->dropForeign(['warehouse_id']);
                $table->dropIndex(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            });
        }

        // goods_receivings
        if (Schema::hasColumn('goods_receivings', 'warehouse_id')) {
            Schema::table('goods_receivings', function (Blueprint $table) {
                $table->dropForeign(['warehouse_id']);
                $table->dropIndex(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            });
        }

        // stock_batches
        if (Schema::hasColumn('stock_batches', 'warehouse_id')) {
            Schema::table('stock_batches', function (Blueprint $table) {
                $table->dropForeign(['warehouse_id']);
                $table->dropIndex(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            });
        }
    }
};