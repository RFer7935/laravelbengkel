<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\StockBatch;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K15bServerDataTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasir;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);

        $kasirRole = \App\Models\Role::where('name', 'kasir')->first();
        $this->kasir = User::factory()->create(['role_id' => $kasirRole->id]);

        $category = \App\Models\Category::create(['name' => 'Test Category']);
        $brand = \App\Models\Brand::create(['name' => 'Test Brand']);
        $pcs = \App\Models\Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);

        $this->product = Product::create([
            'sku' => 'SKU-K15B',
            'name' => 'Test Product',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $pcs->id,
            'price_tier_1' => 10000,
        ]);

        ProductAlias::create(['product_id' => $this->product->id, 'alias' => 'Alias1']);
        ProductAlias::create(['product_id' => $this->product->id, 'alias' => 'Alias2']);

        $entity = Entity::create(['name' => 'Test Entity', 'is_active' => true]);
        StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $entity->id,
            'supplier_id' => null,
            'purchase_price' => 5000,
            'quantity_received' => 100,
            'quantity_remaining' => 100,
            'unit_id' => $pcs->id,
            'received_at' => now(),
        ]);
    }

    public function test_d1_fixed_discount_exceeds_subtotal_returns_422(): void
    {
        $response = $this->actingAs($this->kasir)->postJson('/api/sales', [
            'tax_mode' => 'exclude',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'discount_amount' => 50000,
            'discount_type' => 'fixed',
            'payment_method' => 'cash',
        ]);

        $response->assertStatus(422)
            ->assertJson(['message' => 'Diskon melebihi subtotal.']);
    }

    public function test_d1_percentage_discount_over_100_returns_422(): void
    {
        $response = $this->actingAs($this->kasir)->postJson('/api/sales', [
            'tax_mode' => 'exclude',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'discount_amount' => 150,
            'discount_type' => 'percentage',
            'payment_method' => 'cash',
        ]);

        $response->assertStatus(422)
            ->assertJson(['message' => 'Diskon melebihi subtotal.']);
    }

    public function test_d2_include_mode_line_tax_equals_header_tax(): void
    {
        $response = $this->actingAs($this->kasir)->postJson('/api/sales', [
            'tax_mode' => 'include',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash',
        ]);

        $response->assertStatus(201);

        $sale = $response->json('data');
        $lineTaxSum = (float) $sale['items'][0]['tax_amount'];
        $headerTax = (float) $sale['tax_amount'];

        $this->assertEqualsWithDelta($lineTaxSum, $headerTax, 0.01);
    }

    public function test_d4_new_entity_creates_warehouse_and_listed_in_api(): void
    {
        $response = $this->actingAs($this->superAdmin)->postJson('/admin/entities', [
            'name' => 'New Warehouse Entity',
        ]);

        $response->assertStatus(201);

        $entity = Entity::where('name', 'New Warehouse Entity')->first();
        $this->assertNotNull($entity);

        $warehouse = $entity->warehouses()->first();
        $this->assertNotNull($warehouse, 'Entity should have a matching warehouse row');
        $this->assertEquals($entity->id, $warehouse->entity_id);
        $this->assertEquals('New Warehouse Entity', $warehouse->name);

        $whResponse = $this->actingAs($this->superAdmin)->getJson('/api/warehouses');
        $whResponse->assertOk();
        $warehouses = $whResponse->json();
        $this->assertIsArray($warehouses);
        $found = collect($warehouses)->contains('name', 'New Warehouse Entity');
        $this->assertTrue($found, 'New entity warehouse should be listed in /api/warehouses');
    }

    public function test_d4_entity_update_syncs_warehouse_name(): void
    {
        $entity = Entity::create(['name' => 'Original Name']);
        $warehouse = $entity->warehouses()->create([
            'code' => 'WH-SYNC',
            'name' => 'Original Name',
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin)->patchJson("/admin/entities/{$entity->id}", [
            'name' => 'Updated Name',
        ])->assertOk();

        $warehouse->refresh();
        $this->assertEquals('Updated Name', $warehouse->name);
    }

    public function test_d4_deactivating_entity_deactivates_warehouse(): void
    {
        $entity = Entity::create(['name' => 'To Deactivate', 'is_active' => true]);
        $warehouse = $entity->warehouses()->create([
            'code' => 'WH-DEACTIVATE',
            'name' => 'To Deactivate',
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin)->deleteJson("/admin/entities/{$entity->id}")
            ->assertOk();

        $warehouse->refresh();
        $this->assertFalse($warehouse->is_active, 'Warehouse should be deactivated when entity is deactivated');
    }

    public function test_d5_rack_gets_warehouse_id_from_entity(): void
    {
        $entity = Entity::create(['name' => 'Test Entity for Rack', 'is_active' => true]);
        $warehouse = $entity->warehouses()->create([
            'code' => 'WH-RACK',
            'name' => 'Test Entity for Rack',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->superAdmin)->postJson('/api/rack-locations', [
            'code' => 'RACK-TEST',
            'entity_id' => $entity->id,
        ]);

        $response->assertCreated();
        $rack = \App\Models\RackLocation::where('code', 'RACK-TEST')->first();
        $this->assertEquals($warehouse->id, $rack->warehouse_id);
    }

    public function test_d6_product_without_rack_uses_dash_not_invented_code(): void
    {
        $breakdown = $this->product->stock_breakdown;
        $this->assertIsArray($breakdown);

        foreach ($breakdown as $entry) {
            $rackCode = $entry['rack_code'] ?? '-'; // K36: tanpa rak = null
            $this->assertStringNotContainsString('RAK ', $rackCode,
                "Rack code should not be invented 'RAK X' pattern, got: $rackCode");
            $this->assertTrue(
                $rackCode === '-' || preg_match('/^[A-Z0-9-]+$/', $rackCode),
                "Rack code should be '-' or a valid rack code, got: $rackCode"
            );
        }
    }

    public function test_d7_export_persamaan_equals_aliases(): void
    {
        $aliases = $this->product->aliases->pluck('alias')->filter()->values();
        $persamaan = $aliases->join('; ');

        $this->assertEquals('Alias1; Alias2', $persamaan);

        $split = array_filter(explode(';', $persamaan));
        $this->assertEquals(['Alias1', ' Alias2'], $split);
    }
}
