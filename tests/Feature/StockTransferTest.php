<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Supplier;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Entity;
use App\Models\Warehouse;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;

/**
 * Tests for warehouse transfer that preserves unit_cost.
 * tests dir .gitignored; git add -f required.
 */
class StockTransferTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudangUser;
    protected Entity $entity1;
    protected Entity $entity2;
    protected Warehouse $warehouseA;
    protected Warehouse $warehouseB;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);

        $gudangRole = Role::where('name', 'gudang')->first();
        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);

        $this->actingAs($this->gudangUser);

        $this->entity1 = Entity::create(['name' => 'Entity 1', 'type' => 'company']);
        $this->entity2 = Entity::create(['name' => 'Entity 2', 'type' => 'company']);

        $this->warehouseA = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $this->entity1->id]);
        $this->warehouseB = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'entity_id' => $this->entity2->id]);

        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
    }

    protected function createProductWithBatch(int $warehouseId, float $quantity, float $purchasePrice, float $unitCost): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);

        $receiving = GoodsReceiving::create([
            'receipt_number' => 'REC-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity1->id,
            'warehouse_id' => $warehouseId,
            'received_by' => $this->gudangUser->id,
            'received_date' => now()->toDateString(),
            'notes' => '',
            'pot_faktur' => 0,
            'pajak_nominal' => 0,
            'biaya_lain' => 0,
            'total_akhir' => $quantity * $purchasePrice,
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $receiving->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => $quantity,
            'purchase_price' => $purchasePrice,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => $quantity * $purchasePrice,
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $warehouseId === $this->warehouseA->id ? $this->entity1->id : $this->entity2->id,
            'warehouse_id' => $warehouseId,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => $purchasePrice,
            'unit_cost' => $unitCost,
            'discount_amount' => 0,
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    // Test: Transfer antar gudang mempertahankan unit_cost
    public function test_stock_transfer_preserves_unit_cost(): void
    {
        $product = $this->createProductWithBatch($this->warehouseA->id, 100, 50000, 50000);

        // Audit sebelum transfer
        $beforeStockA = (float) $product->stockBatches()->where('warehouse_id', $this->warehouseA->id)->sum('quantity_remaining');
        $beforeUnitCostA = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $this->warehouseA->id)
            ->first()?->unit_cost;

        // Post transfer request
        $response = $this->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer',
            'product_id' => $product->id,
            'quantity' => 30,
            'from_warehouse_id' => $this->warehouseA->id,
            'to_warehouse_id' => $this->warehouseB->id,
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        // Verifikasi
        $this->assertEquals(70, (float) $product->stockBatches()->where('warehouse_id', $this->warehouseA->id)->sum('quantity_remaining'), 'Stok gudang asal berkurang');
        $this->assertEquals(30, (float) $product->stockBatches()->where('warehouse_id', $this->warehouseB->id)->sum('quantity_remaining'), 'Stok gudang tujuan bertambah');

        $destBatch = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $this->warehouseB->id)
            ->orderBy('id', 'desc')
            ->first();

        $this->assertEquals(50000, $destBatch->unit_cost, 'unit_cost dipertahankan di gudang tujuan');
        $this->assertEquals(50000, $destBatch->purchase_price, 'purchase_price dipertahankan di gudang tujuan');
        $this->assertEquals($this->supplier->id, $destBatch->supplier_id, 'supplier_id diwarisi dari batch sumber');
    }

    // Test: Transfer dari banyak batch berbiaya beda — buat batch tujuan per batch asal
    public function test_stock_transfer_multiple_batches_preserves_costs(): void
    {
        // Buat produk dengan 2 batch berbiaya beda
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $product = Product::create([
            'name' => 'Produk Batch Campuran ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);

        // Batch 1: unit_cost = 10000
        $receiving1 = GoodsReceiving::create([
            'receipt_number' => 'REC-1-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity1->id,
            'warehouse_id' => $this->warehouseA->id,
            'received_by' => $this->gudangUser->id,
            'received_date' => now()->toDateString(),
            'notes' => '',
        ]);
        GoodsReceivingItem::create([
            'receiving_id' => $receiving1->id,
            'product_id' => $product->id,
            'quantity' => 50,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 50,
            'purchase_price' => 11000,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => 550000,
        ]);
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity1->id,
            'warehouse_id' => $this->warehouseA->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving1->id,
            'purchase_price' => 11000,
            'unit_cost' => 10000,
            'discount_amount' => 0,
            'quantity_received' => 50,
            'quantity_remaining' => 50,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDay(2),
        ]);

        // Batch 2: unit_cost = 20000
        $receiving2 = GoodsReceiving::create([
            'receipt_number' => 'REC-2-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity1->id,
            'warehouse_id' => $this->warehouseA->id,
            'received_by' => $this->gudangUser->id,
            'received_date' => now()->toDateString(),
            'notes' => '',
        ]);
        GoodsReceivingItem::create([
            'receiving_id' => $receiving2->id,
            'product_id' => $product->id,
            'quantity' => 50,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 50,
            'purchase_price' => 22000,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => 1100000,
        ]);
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity1->id,
            'warehouse_id' => $this->warehouseA->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving2->id,
            'purchase_price' => 22000,
            'unit_cost' => 20000,
            'discount_amount' => 0,
            'quantity_received' => 50,
            'quantity_remaining' => 50,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        // Transfer 30 unit — LIFO (K95b): ambil dari batch 2 (yang lebih baru)
        $response = $this->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer',
            'product_id' => $product->id,
            'quantity' => 30,
            'from_warehouse_id' => $this->warehouseA->id,
            'to_warehouse_id' => $this->warehouseB->id,
        ]);
        $response->assertOk()->assertJson(['success' => true]);

        // Batch tujuan buat baru dengan biaya yang diturunkan
        // Karena LIFO, batch 2 yang ditarik, jadi batch tujuan pakai unit_cost=20000
        $toBatches = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $this->warehouseB->id)
            ->get();

        // Harus ada 1 batch baru di gudang tujuan dengan unit_cost = 10000 (dari batch yang ditarik)
        $this->assertEquals(1, $toBatches->count(), 'Harus ada 1 batch baru di gudang tujuan');
        $this->assertEquals(20000, $toBatches->first()->unit_cost, 'unit_cost batch tujuan = unit_cost batch sumber yang ditarik (LIFO)');
        $this->assertEquals(22000, $toBatches->first()->purchase_price, 'purchase_price dipertahankan');
        $this->assertEquals($this->supplier->id, $toBatches->first()->supplier_id, 'supplier_id diwarisi dari batch sumber');
    }
}