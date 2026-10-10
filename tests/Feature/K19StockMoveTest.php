<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Role;
use App\Models\Product;
use App\Models\Unit;
use App\Models\Supplier;
use App\Models\StockBatch;
use App\Models\Warehouse;
use App\Models\Entity;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class K19StockMoveTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudang;
    protected Product $product;
    protected Warehouse $sourceWarehouse;
    protected Warehouse $destWarehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $supplier = Supplier::firstOrCreate(['name' => 'Supplier Test']);
        $category = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $this->sourceWarehouse = Warehouse::firstOrCreate(['name' => 'Gudang Utama', 'code' => 'GUD-UTM', 'entity_id' => Entity::firstOrCreate(['name' => 'Gudang Utama'])->id]);
        $this->destWarehouse = Warehouse::firstOrCreate(['name' => 'Gudang Tujuan', 'code' => 'GUD-TJS', 'entity_id' => $this->sourceWarehouse->entity_id]);

        $this->product = Product::create([
            'name' => 'Test Product Stock', 'sku' => 'SKU-K19-SM-TEST',
            'category_id' => $category->id, 'base_unit_id' => $unit->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $this->product->id, 'warehouse_id' => $this->sourceWarehouse->id,
            'entity_id' => $this->sourceWarehouse->entity_id,
            'supplier_id' => $supplier->id, 'purchase_price' => 50000, 'unit_cost' => 50000,
            'quantity_received' => 5, 'quantity_remaining' => 5, 'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        $role = Role::where('name', 'gudang')->first();
        $this->gudang = User::create([
            'name' => 'Gudang K19', 'username' => 'gudang_k19', 'email' => 'gudang_k19@test.local',
            'password' => bcrypt('password'), 'role_id' => $role->id, 'is_active' => true,
        ]);
    }

    public function test_moving_more_than_available_returns_422(): void
    {
        $this->actingAs($this->gudang);
        $resp = $this->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer',
            'product_id' => $this->product->id,
            'quantity' => 10,
            'from_warehouse_id' => $this->sourceWarehouse->id,
            'to_warehouse_id' => $this->destWarehouse->id,
        ]);
        $resp->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJson(['message' => true]); // message exists and truthy

        $this->assertStringContainsString('tidak mencukupi', $resp->json('message'));
    }

    public function test_same_warehouse_as_source_and_dest_returns_422(): void
    {
        $this->actingAs($this->gudang);
        $resp = $this->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer',
            'product_id' => $this->product->id,
            'quantity' => 1,
            'from_warehouse_id' => $this->sourceWarehouse->id,
            'to_warehouse_id' => $this->sourceWarehouse->id,
        ]);
        $resp->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJson(['message' => true]);

        $this->assertStringContainsString('tidak boleh sama', $resp->json('message'));
    }
}