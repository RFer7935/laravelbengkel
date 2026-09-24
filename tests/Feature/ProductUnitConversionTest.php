<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductUnitConversionTest extends TestCase
{
    use RefreshDatabase;

    protected Unit $pcs;
    protected Unit $dus;
    protected Product $productA;
    protected Product $productB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $superAdminRole->id]);

        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $this->dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);

        $category = Category::create(['name' => 'Sparepart']);
        $brand = Brand::create(['name' => 'Generic']);

        $this->productA = Product::create([
            'sku' => 'PROD-A',
            'name' => 'Produk A',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 10000,
            'price_tier_3' => 10000,
            'price_tier_4' => 10000,
        ]);

        $this->productB = Product::create([
            'sku' => 'PROD-B',
            'name' => 'Produk B',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 10000,
            'price_tier_3' => 10000,
            'price_tier_4' => 10000,
        ]);
    }

    public function test_same_unit_pair_can_have_different_factor_per_product(): void
    {
        $this->productA->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);

        $this->productB->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 24,
        ]);

        $this->assertEquals(24.0, $this->dus->convertToForProduct($this->pcs, 2, $this->productA));
        $this->assertEquals(48.0, $this->dus->convertToForProduct($this->pcs, 2, $this->productB));
    }

    public function test_reverse_pair_is_derived_for_product_specific_rule(): void
    {
        $this->productA->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);

        // pcs -> dus should divide, using the reverse of the stored dus->pcs rule
        $this->assertEquals(1.0, $this->pcs->convertToForProduct($this->dus, 12, $this->productA));
    }

    public function test_falls_back_to_global_unit_conversion_when_product_has_no_rule(): void
    {
        UnitConversion::create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 100,
        ]);

        // Neither product has a product-specific rule -> fallback to global.
        $this->assertEquals(200.0, $this->dus->convertToForProduct($this->pcs, 2, $this->productA));
    }

    public function test_product_specific_rule_wins_over_global_fallback(): void
    {
        UnitConversion::create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 100,
        ]);

        $this->productA->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);

        $this->assertEquals(12.0, $this->dus->convertToForProduct($this->pcs, 1, $this->productA));
    }

    public function test_returns_null_when_no_rule_exists_anywhere(): void
    {
        $liter = Unit::create(['name' => 'Liter', 'abbreviation' => 'L']);

        $this->assertNull($liter->convertToForProduct($this->dus, 1, $this->productA));
    }

    public function test_legacy_convert_to_is_unaffected_and_still_uses_only_global_table(): void
    {
        UnitConversion::create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 100,
        ]);

        $this->productA->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);

        // Legacy convertTo() must ignore product-specific rules entirely.
        $this->assertEquals(200.0, $this->dus->convertTo($this->pcs, 2));
    }

    public function test_store_product_with_nested_unit_conversions(): void
    {
        $user = User::first();
        $category = Category::first();
        $brand = Brand::first();

        $response = $this->actingAs($user)->postJson('/api/products', [
            'name' => 'Produk Konversi Baru',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 1000,
            'price_tier_2' => 1000,
            'price_tier_3' => 1000,
            'price_tier_4' => 1000,
            'hpp' => 500,
            'unit_conversions' => [
                ['from_unit_id' => $this->dus->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 12],
            ],
        ]);

        $response->assertStatus(201);
        $product = Product::where('name', 'Produk Konversi Baru')->first();
        $this->assertNotNull($product);
        $this->assertCount(1, $product->unitConversions);
        $this->assertEquals(12, (float) $product->unitConversions->first()->conversion_factor);
    }

    public function test_rejects_duplicate_unit_conversion_pair_on_store(): void
    {
        $user = User::first();
        $category = Category::first();
        $brand = Brand::first();

        $response = $this->actingAs($user)->postJson('/api/products', [
            'name' => 'Produk Duplikat',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 1000,
            'price_tier_2' => 1000,
            'price_tier_3' => 1000,
            'price_tier_4' => 1000,
            'hpp' => 500,
            'unit_conversions' => [
                ['from_unit_id' => $this->dus->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 12],
                ['from_unit_id' => $this->dus->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 24],
            ],
        ]);

        $response->assertStatus(422);
    }

    public function test_rejects_conversion_to_same_unit_on_store(): void
    {
        $user = User::first();
        $category = Category::first();
        $brand = Brand::first();

        $response = $this->actingAs($user)->postJson('/api/products', [
            'name' => 'Produk Sama',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 1000,
            'price_tier_2' => 1000,
            'price_tier_3' => 1000,
            'price_tier_4' => 1000,
            'hpp' => 500,
            'unit_conversions' => [
                ['from_unit_id' => $this->pcs->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 1],
            ],
        ]);

        $response->assertStatus(422);
    }

    public function test_update_replaces_unit_conversions(): void
    {
        $this->productA->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);

        $user = User::first();

        $response = $this->actingAs($user)->putJson("/api/products/{$this->productA->id}", [
            'unit_conversions' => [
                ['from_unit_id' => $this->dus->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 6],
            ],
        ]);

        $response->assertStatus(200);
        $this->productA->refresh();
        $this->assertCount(1, $this->productA->unitConversions);
        $this->assertEquals(6, (float) $this->productA->unitConversions->first()->conversion_factor);
    }

    public function test_deleting_product_cascades_its_unit_conversions(): void
    {
        $this->productA->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);

        $conversionId = $this->productA->unitConversions->first()->id;

        $this->productA->forceDelete();

        $this->assertDatabaseMissing('product_unit_conversions', ['id' => $conversionId]);
    }
}
