<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductStockBreakdownDusTest extends TestCase
{
    use RefreshDatabase;

    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Category $category;
    protected Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entity = Entity::create(['name' => 'Andi', 'is_active' => true]);
        $this->supplier = Supplier::create([
            'name' => 'Supplier Utama',
            'contact_person' => 'Joko',
            'phone' => '08123456789',
            'address' => 'Jl. Merdeka 10',
        ]);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $this->category = Category::create(['name' => 'Sparepart']);
        $this->brand = Brand::create(['name' => 'Generic']);
    }

    protected function makeProduct(string $sku): Product
    {
        return Product::create([
            'sku' => $sku,
            'name' => 'Produk ' . $sku,
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 1000,
            'price_tier_2' => 1000,
            'price_tier_3' => 1000,
            'price_tier_4' => 1000,
        ]);
    }

    protected function stockIn(Product $product, float $qty): void
    {
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'unit_id' => $this->pcs->id,
            'quantity_received' => $qty,
            'quantity_remaining' => $qty,
            'purchase_price' => 1000,
            'received_at' => now(),
        ]);
    }

    public function test_uses_product_specific_dus_conversion_when_present(): void
    {
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $product = $this->makeProduct('SKU-RULE');
        $product->unitConversions()->create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);
        $this->stockIn($product, 36);

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertEquals(3, $breakdown[0]['dus']);
    }

    public function test_falls_back_to_legacy_divide_by_five_when_product_has_no_rule(): void
    {
        Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $product = $this->makeProduct('SKU-NORULE');
        $this->stockIn($product, 36);

        $breakdown = $product->fresh()->stock_breakdown;

        // Legacy behaviour: floor(36 / 5) = 7, unchanged from before this fix.
        $this->assertEquals(7, $breakdown[0]['dus']);
    }

    public function test_falls_back_to_legacy_divide_by_five_when_no_dus_unit_exists_at_all(): void
    {
        // No "Dus" unit seeded in the system at all.
        $product = $this->makeProduct('SKU-NOUNIT');
        $this->stockIn($product, 36);

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertEquals(7, $breakdown[0]['dus']);
    }
}
