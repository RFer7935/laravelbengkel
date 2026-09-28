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
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tests for stock opname surplus that preserves cost.
 * tests dir .gitignored; git add -f required.
 */
class StockOpnameTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudangUser;
    protected Entity $entity;
    protected Warehouse $warehouse;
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

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse']);
        $this->warehouse = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $this->entity->id]);
        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
    }

    protected function createProductWithBatch(float $quantity, float $purchasePrice, float $unitCost): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test ' . uniqid(),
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
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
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
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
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

    // Test: Surplus opname via storeStockOpname memakai unit_cost batch terakhir
    public function test_opname_surplus_uses_last_batch_unit_cost(): void
    {
        $product = $this->createProductWithBatch(100, 50000, 50000);

        // Store opname langsung (surplus +10)
        $response = $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $product->id,
                    'actual_stock' => 110,
                    'notes' => 'Surplus fisik',
                ],
            ],
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $surplusBatch = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->orderBy('id', 'desc')
            ->first();

        // New surplus batch should inherit unit_cost from last known batch
        $this->assertEquals(50000, $surplusBatch->unit_cost, 'Surplus batch pakai unit_cost batch terakhir');
        $this->assertEquals(50000, $surplusBatch->purchase_price, 'Surplus batch pakai purchase_price batch terakhir');
        $this->assertEquals(10, $surplusBatch->quantity_remaining, 'Surplus batch quantity = 10');
        $this->assertNull($surplusBatch->supplier_id, 'Surplus batch punya supplier_id = NULL (sumber tidak diketahui)');
    }

    // C28: Product belum pernah diterima — surplus fall back ke harga referensi (hpp);
    //      bila tak ada biaya sama sekali (tidak ada batch, hpp null) → 422.
    public function test_opname_surplus_no_batches_uses_zero_cost(): void
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        // --- Part 1: hpp fallback — surplus valued at product reference cost ---
        $productWithHpp = Product::create([
            'name' => 'Baru Dengan HPP ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);
        $productWithHpp->hpp = 100000;
        $productWithHpp->save();

        $response = $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $productWithHpp->id,
                    'actual_stock' => 50,
                    'notes' => 'Barang ditemukan belum tercatat',
                ],
            ],
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $batch = StockBatch::where('product_id', $productWithHpp->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->first();

        $this->assertEquals(100000, $batch->unit_cost, 'C28: unit_cost = hpp fallback');
        $this->assertEquals(100000, $batch->purchase_price, 'C28: purchase_price = hpp fallback');

        // --- Part 2: no cost at all → 422 ---
        $productNoCost = Product::create([
            'name' => 'Tanpa Biaya ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 50000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);

        $response2 = $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $productNoCost->id,
                    'actual_stock' => 5,
                    'notes' => 'Tanpa hpp dan tanpa batch',
                ],
            ],
        ]);

        $response2->assertStatus(422);
        $response2->assertJsonStructure(['message']);
        $this->assertStringContainsString('biaya', strtolower($response2->json('message')),
            'C28: 422 when no cost at all');
    }

    // Test: Surplus via adjustStock (penyesuaian stok inline)
    public function test_adjust_stock_surplus_uses_last_batch_unit_cost(): void
    {
        $product = $this->createProductWithBatch(100, 50000, 50000);

        // Adjust stock +10 (surplus)
        $response = $this->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $product->id,
            'stock' => 110,
            'warehouse_id' => $this->warehouse->id,
            'reason' => 'Stok fisik lebih',
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $surplusBatch = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->orderBy('id', 'desc')
            ->first();

        // New surplus batch should inherit cost from last known batch
        $this->assertEquals(50000, $surplusBatch->unit_cost, 'Adjust stock surplus pakai unit_cost batch terakhir');
        $this->assertEquals(50000, $surplusBatch->purchase_price, 'Adjust stock surplus pakai purchase_price batch terakhir');
    }

    // Test: Surplus via single opname (storeStockMove type=opname)
    public function test_single_opname_surplus_uses_last_batch_unit_cost(): void
    {
        $product = $this->createProductWithBatch(100, 50000, 50000);

        // Single opname via storeStockMove
        $response = $this->postJson('/api/warehouse/stock-move', [
            'type' => 'opname',
            'product_id' => $product->id,
            'quantity' => 110,
            'warehouse_id' => $this->warehouse->id,
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $surplusBatch = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->orderBy('id', 'desc')
            ->first();

        $this->assertEquals(50000, $surplusBatch->unit_cost, 'Single opname surplus pakai unit_cost batch terakhir');
        $this->assertEquals(50000, $surplusBatch->purchase_price, 'Single opname surplus pakai purchase_price batch terakhir');
    }

    // Test: Cost preserved when stock transferred then sold
    public function test_transfer_then_sale_preserves_hpp(): void
    {
        $product = $this->createProductWithBatch(100, 100000, 90000); // Diskon 10%

        // Transfer ke gudang lain
        $toWarehouse = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'entity_id' => $this->entity->id]);

        $response = $this->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer',
            'product_id' => $product->id,
            'quantity' => 30,
            'from_warehouse_id' => $this->warehouse->id,
            'to_warehouse_id' => $toWarehouse->id,
        ]);
        $response->assertOk()->assertJson(['success' => true]);

        // Verifikasi transfer preserve cost
        $transferredBatch = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $toWarehouse->id)
            ->first();

        $this->assertEquals(90000, $transferredBatch->unit_cost, 'Transfer preserve unit_cost');

        // Sekarang jual 20 unit dari gudang tujuan
        $sale = \App\Models\Sale::create([
            'invoice_number' => 'INV-TEST-' . uniqid(),
            'subtotal' => 1800000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => 1800000,
            'payment_method' => 'cash',
            'tax_mode' => 'exclude',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->gudangUser->id,
            'mode' => 'purchase',
            'cash_received' => 1800000,
            'change_amount' => 0,
        ]);

        $saleItem = \App\Models\SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 20,
            'unit_price' => 100000,
            'subtotal' => 2000000,
        ]);

        // Deduct stock via FIFO (simulate what happens in sale)
        $fifo = app(\App\Services\FifoStockService::class);
        $fifo->deductStock($product, 20, $saleItem);

        // Verifikasi HPP
        $saleBatch = \App\Models\SaleItemBatch::where('sale_item_id', $saleItem->id)->first();
        $this->assertNotNull($saleBatch, 'SaleItemBatch harus dibuat');
        $this->assertEquals(90000, $saleBatch->hpp_at_sale, 'HPP pakai unit_cost = 90000, bukan 0');
    }

    // Test: Batch habis (qty_remaining = 0) lalu ditemukan surplus — harus pakai biaya terakhir
    public function test_opname_surplus_all_batches_exhausted_uses_last_cost(): void
    {
        $product = $this->createProductWithBatch(50, 100000, 90000);

        // Jual 50 unit sampai batch habis (quantity_remaining = 0)
        $sale = \App\Models\Sale::create([
            'invoice_number' => 'INV-TEST-' . uniqid(),
            'subtotal' => 4500000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => 4500000,
            'payment_method' => 'cash',
            'tax_mode' => 'exclude',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->gudangUser->id,
            'mode' => 'purchase',
            'cash_received' => 4500000,
            'change_amount' => 0,
        ]);

        $saleItem = \App\Models\SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 50,
            'unit_price' => 100000,
            'subtotal' => 5000000,
        ]);

        $fifo = app(\App\Services\FifoStockService::class);
        $fifo->deductStock($product, 50, $saleItem);

        // Verifikasi batch habis
        $this->assertEquals(0, (float) $product->total_stock, 'Stok batch harus habis');
        $this->assertEquals(0, (float) StockBatch::where('product_id', $product->id)->sum('quantity_remaining'), 'Semua batch quantity_remaining = 0');

        // Sekarang lakukan opname — fisiknya 30 lebih (surplus)
        $response = $this->postJson('/api/warehouse/stock-move', [
            'type' => 'opname',
            'product_id' => $product->id,
            'quantity' => 30,
            'warehouse_id' => $this->warehouse->id,
        ]);
        $response->assertOk()->assertJson(['success' => true]);

        // Cari surplus batch
        $surplusBatch = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->orderBy('id', 'desc')
            ->first();

        // Surplus batch harus pakai unit_cost dari batch terakhir yang pernah ada
        $this->assertEquals(90000, $surplusBatch->unit_cost, 'Batch habis + surplus harus pakai unit_cost batch terakhir');
        $this->assertEquals(100000, $surplusBatch->purchase_price, 'Batch habis + surplus harus pakai purchase_price batch terakhir');
        $this->assertEquals(30, $surplusBatch->quantity_remaining, 'Surplus batch quantity = 30');
    }
}