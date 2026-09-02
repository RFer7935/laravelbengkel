<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockAdjustTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudangUser;
    protected User $kasirUser;
    protected Entity $gudangA;
    protected Entity $gudangB;
    protected \App\Models\Warehouse $warehouseA;
    protected \App\Models\Warehouse $warehouseB;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $gudangRole = Role::where('name', 'gudang')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);

        // adjustStock() defaults a surplus's entity_id/supplier_id to 1 when none is
        // given (same fallback storeStockOpname/executeStockOpnameSingle already use,
        // assuming a seeded "main" warehouse/supplier at id 1 -- forced here since
        // RefreshDatabase doesn't reset MySQL's auto-increment between tests, so id 1
        // isn't guaranteed otherwise).
        Entity::forceCreate(['id' => 1, 'name' => 'Gudang Default', 'is_active' => true]);
        Supplier::forceCreate(['id' => 1, 'name' => 'Supplier Default']);

        $this->gudangA = Entity::create(['name' => 'Gudang A', 'is_active' => true]);
        $this->gudangB = Entity::create(['name' => 'Gudang B', 'is_active' => true]);

        $this->warehouseA = \App\Models\Warehouse::create([
            'entity_id' => $this->gudangA->id, 'name' => 'Gudang A WH', 'code' => 'A', 'is_active' => true,
        ]);
        $this->warehouseB = \App\Models\Warehouse::create([
            'entity_id' => $this->gudangB->id, 'name' => 'Gudang B WH', 'code' => 'B', 'is_active' => true,
        ]);

        $this->supplier = Supplier::create(['name' => 'Supplier Utama']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $category = Category::create(['name' => 'Kategori Test']);

        $this->product = Product::create([
            'sku'          => 'SKU-ADJ-01',
            'name'         => 'Produk Adjust Test',
            'category_id'  => $category->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
        ]);
    }

    private function batch(\App\Models\Entity $entity, \App\Models\Warehouse $warehouse, float $qty, string $receivedAt): StockBatch
    {
        return StockBatch::create([
            'product_id'         => $this->product->id,
            'entity_id'          => $entity->id,
            'warehouse_id'       => $warehouse->id,
            'supplier_id'        => $this->supplier->id,
            'purchase_price'     => 1000,
            'quantity_received'  => $qty,
            'quantity_remaining' => $qty,
            'unit_id'            => $this->pcs->id,
            'received_at'        => $receivedAt,
        ]);
    }

    public function test_stock_adjust_requires_auth(): void
    {
        $response = $this->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'stock'      => 10,
        ]);
        $response->assertStatus(401);
    }

    public function test_role_outside_warehouse_group_is_forbidden(): void
    {
        $response = $this->actingAs($this->kasirUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'stock'      => 10,
        ]);
        $response->assertStatus(403);
    }

    public function test_increasing_stock_creates_a_surplus_batch_and_audit_log(): void
    {
        $this->batch($this->gudangA, $this->warehouseA, 5, now()->subDays(2));

        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouseA->id,
            'stock'      => 20,
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertEquals(20, $this->product->fresh()->total_stock);

        // Surplus lands in a new batch (default entity 1, same fallback storeStockOpname uses).
        $this->assertDatabaseHas('stock_batches', [
            'product_id'         => $this->product->id,
            'quantity_received'  => 15,
            'quantity_remaining' => 15,
        ]);

        $log = AuditLog::where('action', 'Penyesuaian Stok')->where('subject_id', $this->product->id)->first();
        $this->assertNotNull($log);
        $this->assertEquals($this->gudangUser->id, $log->user_id);
    }

    public function test_decreasing_stock_deducts_fifo_oldest_batch_first(): void
    {
        $older = $this->batch($this->gudangA, $this->warehouseA, 5, now()->subDays(5));
        $newer = $this->batch($this->gudangA, $this->warehouseA, 10, now()->subDays(1));

        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouseA->id,
            'stock'      => 8, // bring warehouse stock from 15 down to 8
        ]);

        $response->assertOk();
        $this->assertEquals(0, $older->fresh()->quantity_remaining);
        $this->assertEquals(8, $newer->fresh()->quantity_remaining);
        $this->assertEquals(8, $this->product->fresh()->total_stock);
    }

    public function test_negative_stock_is_rejected(): void
    {
        $this->batch($this->gudangA, $this->warehouseA, 10, now());

        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouseA->id,
            'stock'      => -5,
        ]);

        $response->assertStatus(422);
        $this->assertEquals(10, $this->product->fresh()->total_stock);
    }

    public function test_reducing_an_warehouse_with_no_stock_below_zero_is_rejected(): void
    {
        // Product has stock in Warehouse A (10), but none in Warehouse B -- adjustStock
        // must not "borrow" from other warehouses when a request is scoped to one, so
        // trying to push Warehouse B's (currently 0) stock negative is rejected exactly
        // like any other negative target, not silently drawn from Warehouse A.
        $this->batch($this->gudangA, $this->warehouseA, 10, now());

        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouseB->id,
            'stock'      => -1,
        ]);

        $response->assertStatus(422);
        $this->assertEquals(10, $this->product->fresh()->total_stock);
    }

    public function test_warehouse_scoped_adjustment_only_touches_that_warehouses_batches(): void
    {
        $batchA = $this->batch($this->gudangA, $this->warehouseA, 10, now()->subDay());
        $batchB = $this->batch($this->gudangB, $this->warehouseB, 5, now()->subDay());

        // Scoped to Warehouse A only: bring it from 10 down to 4 (remove 6).
        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouseA->id,
            'stock'      => 4,
        ]);

        $response->assertOk();
        $this->assertEquals(4, $batchA->fresh()->quantity_remaining);
        $this->assertEquals(5, $batchB->fresh()->quantity_remaining); // untouched
        $this->assertEquals(9, $this->product->fresh()->total_stock);
    }

    public function test_entity_id_backward_compatibility_resolves_to_warehouse(): void
    {
        $batchA = $this->batch($this->gudangA, $this->warehouseA, 10, now()->subDay());
        $batchB = $this->batch($this->gudangB, $this->warehouseB, 5, now()->subDay());

        // Backward-compat: send entity_id (no warehouse_id) -- resolves to the warehouse
        // owning that entity, so only Warehouse A's batches are touched.
        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'entity_id'  => $this->gudangA->id,
            'stock'      => 4,
        ]);

        $response->assertOk();
        $this->assertEquals(4, $batchA->fresh()->quantity_remaining);
        $this->assertEquals(5, $batchB->fresh()->quantity_remaining); // untouched
        $this->assertEquals(9, $this->product->fresh()->total_stock);
    }

    public function test_unchanged_stock_is_a_no_op(): void
    {
        $this->batch($this->gudangA, $this->warehouseA, 10, now());

        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouseA->id,
            'stock'      => 10,
        ]);

        $response->assertOk();
        $this->assertDatabaseMissing('audit_logs', [
            'action'     => 'Penyesuaian Stok',
            'subject_id' => $this->product->id,
        ]);
    }
}
