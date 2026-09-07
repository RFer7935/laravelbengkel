<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sale_items') && !Schema::hasColumn('sale_items', 'sort_order')) {
            Schema::table('sale_items', function (Blueprint $table) {
                $table->integer('sort_order')->default(0)->after('price_tier_used');
            });
        }

        if (Schema::hasTable('goods_receiving_items') && !Schema::hasColumn('goods_receiving_items', 'sort_order')) {
            Schema::table('goods_receiving_items', function (Blueprint $table) {
                $table->integer('sort_order')->default(0)->after('type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sale_items', 'sort_order')) {
            Schema::table('sale_items', function (Blueprint $table) {
                $table->dropColumn('sort_order');
            });
        }

        if (Schema::hasColumn('goods_receiving_items', 'sort_order')) {
            Schema::table('goods_receiving_items', function (Blueprint $table) {
                $table->dropColumn('sort_order');
            });
        }
    }
};
