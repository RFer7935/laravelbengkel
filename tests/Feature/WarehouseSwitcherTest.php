<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseSwitcherTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudangUser;
    protected Warehouse $warehouseA;
    protected Warehouse $warehouseB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $gudangRole = Role::where('name', 'gudang')->first();
        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);

        // Create entities (as per brief, entities still named Gudang A/B/C)
        $entityA = Entity::create(['name' => 'Gudang A', 'is_active' => true]);
        $entityB = Entity::create(['name' => 'Gudang B', 'is_active' => true]);

        // Create warehouses linked to entities
        $this->warehouseA = Warehouse::create([
            'entity_id' => $entityA->id,
            'name' => 'Gudang A',
            'code' => 'WH-01',
            'is_active' => true,
        ]);

        $this->warehouseB = Warehouse::create([
            'entity_id' => $entityB->id,
            'name' => 'Gudang B',
            'code' => 'WH-02',
            'is_active' => true,
        ]);
    }

    private function makeProductWithStock(Warehouse $warehouse, float $qty): Product
    {
        static $counter = 0;
        $counter++;

        $category = Category::create(['name' => "Kategori $counter"]);
        $unit = Unit::create(['name' => "Unit $counter", 'abbreviation' => 'pcs']);
        $supplier = Supplier::create(['name' => "Supplier $counter"]);

        $product = Product::create([
            'sku'          => "SKU-$counter",
            'name'         => "Produk $counter",
            'category_id'  => $category->id,
            'base_unit_id' => $unit->id,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id'         => $product->id,
            'entity_id'          => $warehouse->entity_id,
            'warehouse_id'       => $warehouse->id,
            'supplier_id'        => $supplier->id,
            'purchase_price'     => 1000,
            'quantity_received'  => $qty,
            'quantity_remaining' => $qty,
            'unit_id'            => $unit->id,
            'received_at'        => now(),
        ]);

        return $product;
    }

    public function test_rack_location_can_be_created_without_a_warehouse(): void
    {
        $rack = RackLocation::create([
            'code' => 'RAK-UMUM-1',
        ]);

        $this->assertNull($rack->warehouse_id);
        $this->assertDatabaseHas('rack_locations', ['code' => 'RAK-UMUM-1', 'warehouse_id' => null]);
    }

    public function test_active_warehouse_api_requires_auth(): void
    {
        $response = $this->get('/api/warehouse/active-entity');
        $response->assertStatus(401);
    }

    public function test_active_warehouse_defaults_to_null_and_can_be_switched(): void
    {
        $response = $this->actingAs($this->gudangUser)->get('/api/warehouse/active-entity');
        $response->assertOk()->assertJson(['warehouse_id' => null]);

        $response = $this->actingAs($this->gudangUser)
            ->postJson('/api/warehouse/active-entity', ['warehouse_id' => $this->warehouseA->id]);
        $response->assertOk()->assertJson(['warehouse_id' => $this->warehouseA->id]);

        $response = $this->actingAs($this->gudangUser)->get('/api/warehouse/active-entity');
        $response->assertOk()->assertJson(['warehouse_id' => $this->warehouseA->id]);
    }

    public function test_switching_active_warehouse_scopes_product_stock(): void
    {
        $product = $this->makeProductWithStock($this->warehouseA, 10);
        StockBatch::create([
            'product_id'         => $product->id,
            'entity_id'          => $this->warehouseB->entity_id,
            'warehouse_id'       => $this->warehouseB->id,
            'supplier_id'        => Supplier::first()->id,
            'purchase_price'     => 1000,
            'quantity_received'  => 5,
            'quantity_remaining' => 5,
            'unit_id'            => $product->base_unit_id,
            'received_at'        => now(),
        ]);

        // No active warehouse: total stock across both.
        $response = $this->actingAs($this->gudangUser)->getJson('/api/warehouse/products');
        $response->assertOk();
        $row = collect($response->json())->firstWhere('id', $product->id);
        $this->assertEquals(15, $row['stock']);

        // Switch to Warehouse A: stock scoped to that warehouse only.
        $this->actingAs($this->gudangUser)
            ->postJson('/api/warehouse/active-entity', ['warehouse_id' => $this->warehouseA->id]);

        $response = $this->actingAs($this->gudangUser)->getJson('/api/warehouse/products');
        $row = collect($response->json())->firstWhere('id', $product->id);
        $this->assertEquals(10, $row['stock']);
    }

    public function test_switching_active_warehouse_scopes_rack_locations_but_keeps_unassigned_racks(): void
    {
        $rackA = RackLocation::create(['code' => 'RAK-A1', 'warehouse_id' => $this->warehouseA->id]);
        $rackB = RackLocation::create(['code' => 'RAK-B1', 'warehouse_id' => $this->warehouseB->id]);
        $rackUmum = RackLocation::create(['code' => 'RAK-UMUM']);

        $this->actingAs($this->gudangUser)
            ->postJson('/api/warehouse/active-entity', ['warehouse_id' => $this->warehouseA->id]);

        $response = $this->actingAs($this->gudangUser)->getJson('/api/warehouse/rack-locations');
        $codes = collect($response->json())->pluck('code');

        $this->assertTrue($codes->contains('RAK-A1'));
        $this->assertTrue($codes->contains('RAK-UMUM'));
        $this->assertFalse($codes->contains('RAK-B1'));
    }
}