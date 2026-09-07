<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replace the Phase 1 stub products table with the full M2-B schema.
     */
    public function up(): void
    {
        Schema::dropIfExists('products');

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');

            // Foreign keys to lookup tables
            $table->foreignId('category_id')->constrained('categories');
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->foreignId('base_unit_id')->constrained('units');
            $table->foreignId('rack_location_id')->nullable()->constrained('rack_locations')->nullOnDelete();

            // Product type: physical part or service
            $table->enum('product_type', ['product', 'service'])->default('product');

            // 4-tier price matrix (M3: Price Engine)
            $table->decimal('price_tier_1', 15, 2)->default(0);
            $table->decimal('price_tier_2', 15, 2)->default(0);
            $table->decimal('price_tier_3', 15, 2)->default(0);
            $table->decimal('price_tier_4', 15, 2)->default(0);

            // Stock alerts
            $table->integer('min_stock_threshold')->default(0);
            $table->boolean('is_flagged_for_alert')->default(false);

            // HPP (encrypted for role-based visibility)
            $table->text('hpp_encrypted')->nullable();

            // Notes & full-text search
            $table->text('notes')->nullable();
            $table->text('search_text')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });

        // Add FULLTEXT index for product search (M5-1). MySQL-only feature;
        // other drivers (e.g. sqlite in tests) fall back to LIKE search.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE products ADD FULLTEXT idx_products_search (search_text)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('products');

        // Restore Phase 1 stub
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');
            $table->decimal('selling_price', 15, 2)->default(0);
            $table->text('hpp_encrypted')->nullable();
            $table->integer('stock')->default(0);
            $table->integer('min_stock')->default(0);
            $table->boolean('low_stock_alert_enabled')->default(true);
            $table->timestamps();
        });
    }
};
