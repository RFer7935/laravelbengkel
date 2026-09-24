<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for unit_conversions payload in GET /api/warehouse/products (S3).
 * tests dir .gitignored; git add -f required.
 */
class ReceivingConversionPayloadTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();
        $adminRole = Role::firstOrCreate(
            ['name' => 'super_admin'],
            ['label' => 'Super Admin']
        );
        $this->user->role_id = $adminRole->id;
        $this->user->save();
    }

    /**
     * GET /api/warehouse/products as gudang returns unit_conversions with correct factor.
     */
    public function test_get_products_includes_unit_conversions_with_factor(): void
    {
        $this->actingAs($this->user);

        $category = \App\Models\Category::create(['name' => 'Sparepart']);
        $brand = \App\Models\Brand::create(['name' => 'Honda']);

        $pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'Dus']);

        $product = Product::create([
            'sku' => 'SKU-CONV-001',
            'name' => 'Oli Mesin',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 50000,
        ]);

        // Create unit conversion: 1 Dus = 12 Pcs
        $product->unitConversions()->create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $pcs->id,
            'conversion_factor' => 12,
        ]);

        $response = $this->getJson('/api/warehouse/products');

        $response->assertStatus(200);
        $products = $response->json();
        $this->assertIsArray($products);

        // Find our product
        $productData = collect($products)->firstWhere('id', $product->id);
        $this->assertNotNull($productData, 'Product should be in response');

        // Check unit_conversions is present
        $this->assertArrayHasKey('unit_conversions', $productData, 'unit_conversions key should be present');

        // Check the conversion rule
        $conversions = $productData['unit_conversions'];
        $this->assertCount(1, $conversions, 'Should have 1 conversion rule');

        $conversion = $conversions[0];
        $this->assertEquals($dus->id, $conversion['from_unit_id'], 'from_unit_id should be Dus (12)');
        $this->assertEquals($pcs->id, $conversion['to_unit_id'], 'to_unit_id should be Pcs');
        $this->assertEquals(12.0, $conversion['factor'], 'factor should be 12 for Dus→Pcs');
    }

    /**
     * GET /api/warehouse/products includes all existing keys.
     */
    public function test_get_products_preserves_existing_keys(): void
    {
        $this->actingAs($this->user);

        $category = \App\Models\Category::create(['name' => 'Sparepart']);
        $brand = \App\Models\Brand::create(['name' => 'Honda']);

        $pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $rack = \App\Models\RackLocation::create(['code' => 'RAK-A', 'entity_id' => null]);

        $product = Product::create([
            'sku' => 'SKU-KEYS TEST',
            'name' => 'Ban Depan',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $pcs->id,
            'rack_location_id' => $rack->id,
            'product_type' => 'product',
            'price_tier_1' => 150000,
        ]);

        $response = $this->actingAs($this->user)->getJson('/api/warehouse/products');
        $products = $response->json();

        $productData = collect($products)->firstWhere('id', $product->id);

        // Verify all existing keys are present
        $this->assertArrayHasKey('id', $productData);
        $this->assertArrayHasKey('name', $productData);
        $this->assertArrayHasKey('sku', $productData);
        $this->assertArrayHasKey('base_unit', $productData);
        $this->assertArrayHasKey('base_unit_id', $productData);
        $this->assertArrayHasKey('rack_location', $productData);
        $this->assertArrayHasKey('rack_location_id', $productData);
        $this->assertArrayHasKey('stock', $productData);
        $this->assertArrayHasKey('price', $productData);
        $this->assertArrayHasKey('unit_conversions', $productData);

        // Verify values
        $this->assertEquals($product->name, $productData['name']);
        $this->assertEquals('Pcs', $productData['base_unit']);
        $this->assertEquals(150000.0, $productData['price']);
    }

    /**
     * Product without unit conversions returns empty array.
     */
    public function test_product_without_conversion_returns_empty_unit_conversions(): void
    {
        $this->actingAs($this->user);

        $category = \App\Models\Category::create(['name' => 'Sparepart']);
        $brand = \App\Models\Brand::create(['name' => 'Honda']);

        $pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);

        $product = Product::create([
            'sku' => 'SKU-NO-CONV',
            'name' => 'Kampas Rem',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 35000,
        ]);

        $response = $this->actingAs($this->user)->getJson('/api/warehouse/products');
        $products = $response->json();

        $productData = collect($products)->firstWhere('id', $product->id);
        $this->assertArrayHasKey('unit_conversions', $productData);
        $this->assertIsArray($productData['unit_conversions']);
        $this->assertCount(0, $productData['unit_conversions']);
    }
}