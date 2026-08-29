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
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseSwitcherTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudangUser;
    protected Entity $gudangA;
    protected Entity $gudangB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $gudangRole = Role::where('name', 'gudang')->first();
        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);

        $this->gudangA = Entity::create(['name' => 'Gudang A', 'is_active' => true]);
        $this->gudangB = Entity::create(['name' => 'Gudang B', 'is_active' => true]);
    }

    private function makeProductWithStock(Entity $entity, float $qty): Product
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
            'entity_id'          => $entity->id,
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

        $this->assertNull($rack->entity_id);
        $this->assertDatabaseHas('rack_locations', ['code' => 'RAK-UMUM-1', 'entity_id' => null]);
    }

    public function test_active_entity_api_requires_auth(): void
    {
        $response = $this->get('/api/warehouse/active-entity');
        $response->assertStatus(401);
    }

    public function test_active_entity_defaults_to_null_and_can_be_switched(): void
    {
        $response = $this->actingAs($this->gudangUser)->get('/api/warehouse/active-entity');
        $response->assertOk()->assertJson(['entity_id' => null]);

        $response = $this->actingAs($this->gudangUser)
            ->postJson('/api/warehouse/active-entity', ['entity_id' => $this->gudangA->id]);
        $response->assertOk()->assertJson(['entity_id' => $this->gudangA->id]);

        $response = $this->actingAs($this->gudangUser)->get('/api/warehouse/active-entity');
        $response->assertOk()->assertJson(['entity_id' => $this->gudangA->id]);
    }

    public function test_switching_active_entity_scopes_product_stock(): void
    {
        $product = $this->makeProductWithStock($this->gudangA, 10);
        StockBatch::create([
            'product_id'         => $product->id,
            'entity_id'          => $this->gudangB->id,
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

        // Switch to Gudang A: stock scoped to that warehouse only.
        $this->actingAs($this->gudangUser)
            ->postJson('/api/warehouse/active-entity', ['entity_id' => $this->gudangA->id]);

        $response = $this->actingAs($this->gudangUser)->getJson('/api/warehouse/products');
        $row = collect($response->json())->firstWhere('id', $product->id);
        $this->assertEquals(10, $row['stock']);
    }

    public function test_switching_active_entity_scopes_rack_locations_but_keeps_unassigned_racks(): void
    {
        $rackA = RackLocation::create(['code' => 'RAK-A1', 'entity_id' => $this->gudangA->id]);
        $rackB = RackLocation::create(['code' => 'RAK-B1', 'entity_id' => $this->gudangB->id]);
        $rackUmum = RackLocation::create(['code' => 'RAK-UMUM']);

        $this->actingAs($this->gudangUser)
            ->postJson('/api/warehouse/active-entity', ['entity_id' => $this->gudangA->id]);

        $response = $this->actingAs($this->gudangUser)->getJson('/api/warehouse/rack-locations');
        $codes = collect($response->json())->pluck('code');

        $this->assertTrue($codes->contains('RAK-A1'));
        $this->assertTrue($codes->contains('RAK-UMUM'));
        $this->assertFalse($codes->contains('RAK-B1'));
    }
}
