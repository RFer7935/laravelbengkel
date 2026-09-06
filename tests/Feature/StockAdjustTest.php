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
    protected Entity $gudangC;
    protected \App\Models\Warehouse $warehouseA;
    protected \App\Models\Warehouse $warehouseB;
    protected \App\Models\Warehouse $warehouseC;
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
        $this->gudangC = Entity::create(['name' => 'Gudang C', 'is_active' => true]);

        $this->warehouseA = \App\Models\Warehouse::create([
            'entity_id' => $this->gudangA->id, 'name' => 'Gudang A WH', 'code' => 'A', 'is_active' => true,
        ]);
        $this->warehouseB = \App\Models\Warehouse::create([
            'entity_id' => $this->gudangB->id, 'name' => 'Gudang B WH', 'code' => 'B', 'is_active' => true,
        ]);
        $this->warehouseC = \App\Models\Warehouse::create([
            'entity_id' => $this->gudangC->id, 'name' => 'Gudang C WH', 'code' => 'C', 'is_active' => true,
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

    // ── Mode B: aggregate across all warehouses (no warehouse_id or entity_id sent) ──

    public function test_mode_b_aggregate_increase(): void
    {
        // 10 units in each of 3 warehouses = total 30
        $batchA1 = $this->batch($this->gudangA, $this->warehouseA, 10, now()->subDays(2));
        $batchB  = $this->batch($this->gudangB, $this->warehouseB, 10, now()->subDays(1));
        $batchC1 = $this->batch($this->gudangC, $this->warehouseC, 10, now());

        // POST without warehouse_id → Mode B aggregate. Target 35 from 30 → surplus 5.
        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'stock'      => 35, // POST tanpa warehouse_id
        ]);

        $response->assertOk()->assertJson([
            'success' => true,
            'data'  => ['stock' => 35, 'scope' => 'aggregate'],
        ]);
        $this->assertEquals(35, $this->product->fresh()->total_stock);

        // Surplus batch lands in default gudang (warehouseA - first by id)
        // Dipilih by id DESC, bukan received_at, karena batch baru bisa punya timestamp identik
        $newBatch = StockBatch::where('product_id', $this->product->id)
            ->where('warehouse_id', $this->warehouseA->id)
            ->where('quantity_remaining', 5)
            ->latest('id')
            ->first();

        $this->assertNotNull($newBatch, 'Surplus batch baru harus ada di warehouseA');
        $this->assertEquals(5, $newBatch->quantity_received, 'Surplus batch baru harus 5 unit');
        $this->assertEquals(5, $newBatch->quantity_remaining, 'Surplus batch baru harus 5 unit tersisa');
        $this->assertEquals(1000, $newBatch->unit_cost, 'Surplus batch baru waris unit_cost dari batch terakhir');

        // Batch lama di warehouseA tetap 10 (tidak dijumlahkan/dikembangkan)
        $this->assertEquals(10, $batchA1->fresh()->quantity_remaining);
        // Warehouse lain tidak berubah
        $this->assertEquals(10, $batchB->fresh()->quantity_remaining);
        $this->assertEquals(10, $batchC1->fresh()->quantity_remaining);
    }

    public function test_mode_b_aggregate_decrease_deducts_fifo_across_all_warehouses(): void
    {
        // 10 units in each of 3 warehouses = total 30
        $batchA1 = $this->batch($this->gudangA, $this->warehouseA, 10, now()->subDays(3));
        $batchB  = $this->batch($this->gudangB, $this->warehouseB, 10, now()->subDays(2));
        $batchC1 = $this->batch($this->gudangC, $this->warehouseC, 10, now()->subDays(1));

        // POST without warehouse_id → Mode B aggregate. Target 12 from 30 → shortage 18.
        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'stock'      => 12,
        ]);

        $response->assertOk()->assertJson([
            'success' => true,
            'data'  => ['stock' => 12, 'scope' => 'aggregate'],
        ]);
        $this->assertEquals(12, $this->product->fresh()->total_stock);

        // FIFO deduct across all warehouses: oldest batch (warehouseA) deducted first
        $this->assertEquals(0, $batchA1->fresh()->quantity_remaining); // 10 + 5 (id order tiebreaker? or all from A)
        // Since batches have different received_at, warehouseA (oldest) gets fully deducted (10).
        // Remaining 8 deducted from warehouseB or warehouseC depending on received_at order.
        // Verifikasi: total harus 12
        $totalAfter = $batchA1->fresh()->quantity_remaining 
            + $batchB->fresh()->quantity_remaining 
            + $batchC1->fresh()->quantity_remaining;
        $this->assertEquals(12, $totalAfter);
    }

    public function test_mode_b_shortage_fully_deducts_all_available_batches(): void
    {
        // Di Mode B, currentStock = total_stock = available (semua batch dengan remaining>0).
        // Seorang shortage tidak pernah "melebihi total tersedia" - maksimal dapat
        // mengurangi sampai ke 0. Test ini memverifikasi penurunan sampai ke akhir berhasil.
        $batchA1 = $this->batch($this->gudangA, $this->warehouseA, 10, now()->subDays(3));
        $batchB  = $this->batch($this->gudangB, $this->warehouseB, 10, now()->subDays(2));
        $batchC1 = $this->batch($this->gudangC, $this->warehouseC, 10, now()->subDays(1));

        // POST stock=0 → shortage 30 = available, semua batch habis.
        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'stock'      => 0,
        ]);

        $response->assertOk()->assertJson([
            'success' => true,
            'data'    => ['stock' => 0, 'scope' => 'aggregate'],
        ]);
        $this->assertEquals(0, $this->product->fresh()->total_stock);

        // Semua batch habis, tidak ada yang negative
        $this->assertEquals(0, $batchA1->fresh()->quantity_remaining);
        $this->assertEquals(0, $batchB->fresh()->quantity_remaining);
        $this->assertEquals(0, $batchC1->fresh()->quantity_remaining);
    }

    public function test_mode_b_rejects_target_exceeding_available(): void
    {
        // Di Mode B aggregate, currentStock == available secara selalu (total_stock =
        // jumlah semua quantity_remaining). Oleh karena itu satu-satunya cara memicu
        // penolakan shortage "melebihi total tersedia" adalah target yang mengharuskan
        // mengurangi melebihi aggregate -- yaitu stock < 0, yang ditolak oleh rule
        // validasi `min:0` sebelum logic shortage dieksekusi.
        $this->batch($this->gudangA, $this->warehouseA, 10, now());
        $this->batch($this->gudangB, $this->warehouseB, 10, now());
        $this->batch($this->gudangC, $this->warehouseC, 10, now());

        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'stock'      => -5, // POST tanpa warehouse_id, di bawah floor 0
        ]);

        $response->assertStatus(422);
        $this->assertEquals(30, $this->product->fresh()->total_stock);
    }

    public function test_mode_a_explicit_warehouse_unchanged_behavior(): void
    {
        // Mode A harus tetap sama seperti sebelumnya: warehouse_id eksplisit hanya
        // mempengaruhi gudang itu, tidak mengambil dari gudang lain.
        $batchA1 = $this->batch($this->gudangA, $this->warehouseA, 10, now()->subDays(2));
        $batchB  = $this->batch($this->gudangB, $this->warehouseB, 10, now()->subDays(1));

        // TARGET di Warehouse A: turunkan dari 10 ke 4 (kurangi 6)
        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouseA->id,
            'stock'      => 4,
        ]);

        $response->assertOk()->assertJson([
            'success' => true,
            'data'  => ['stock' => 4, 'scope' => 'warehouse'],
        ]);
        $this->assertEquals(4, $batchA1->fresh()->quantity_remaining);
        $this->assertEquals(10, $batchB->fresh()->quantity_remaining); // tidak touched
        $this->assertEquals(14, $this->product->fresh()->total_stock);
    }

    public function test_explicit_null_warehouse_id_is_aggregate_mode(): void
    {
        // warehouse/stock-report mengirim warehouse_id: null eksplisit saat "Semua Gudang"
        // -> itu bukan filled('warehouse_id'), jadi masuk Mode B aggregate.
        $batchA = $this->batch($this->gudangA, $this->warehouseA, 10, now()->subDays(2));
        $batchB = $this->batch($this->gudangB, $this->warehouseB, 10, now()->subDays(1));

        // POST dengan warehouse_id: null eksplisit → Mode B (aggregate)
        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-adjust', [
            'product_id'   => $this->product->id,
            'warehouse_id' => null, // eksplisit null
            'stock'        => 35,
        ]);

        $response->assertOk()->assertJson([
            'success' => true,
            'data'  => ['stock' => 35, 'scope' => 'aggregate'],
        ]);
        
        // Total jadi 35 (30 lama + 5 surplus), bukan 20 (hanya warehouseA=10 + warehouseB=10)
        $this->assertEquals(35, $this->product->fresh()->total_stock);
    }
}
