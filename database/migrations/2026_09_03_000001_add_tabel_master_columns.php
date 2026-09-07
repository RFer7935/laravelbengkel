<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom untuk Tabel Master Produk 16 kolom (Fase 1):
     * - product_details.title: judul item (string nullable)
     * - products.hpp_method: sistem HPP (fifo/average), string(20) default 'fifo'
     * - products.is_sellable: status jual, boolean default true
     *
     * Idempotent: gunakan Schema::hasColumn untuk mencegah duplikasi.
     */
    public function up(): void
    {
        // 1. product_details.title - setelah is_default
        if (!Schema::hasColumn('product_details', 'title')) {
            Schema::table('product_details', function (Blueprint $table) {
                $table->string('title')->nullable()->after('is_default');
            });
        }

        // 2. products.hpp_method - string(20) default 'fifo'
        if (!Schema::hasColumn('products', 'hpp_method')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('hpp_method', 20)->default('fifo')->after('hpp_encrypted');
            });
        }

        // 3. products.is_sellable - boolean default true
        if (!Schema::hasColumn('products', 'is_sellable')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('is_sellable')->default(true)->after('is_flagged_for_alert');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_details', 'title')) {
            Schema::table('product_details', function (Blueprint $table) {
                $table->dropColumn('title');
            });
        }

        if (Schema::hasColumn('products', 'hpp_method')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('hpp_method');
            });
        }

        if (Schema::hasColumn('products', 'is_sellable')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('is_sellable');
            });
        }
    }
};