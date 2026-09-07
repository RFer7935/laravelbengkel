<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\Entity;
use App\Models\Supplier;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\GoodsReturn;
use App\Models\GoodsReturnItem;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\PhysicalStockLog;
use App\Models\SalesReturn;
use App\Services\StockCardService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Tests for stock card reconciliation with returns.
 * Verifies that sale returns and purchase returns are properly recorded in
 * physical_stock_logs and reflected in Kartu Stok (Stock Card) reports.
 *
 * tests dir .gitignored; git add -f required.
 */
class StockCardReturnReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();
        $adminRole = \App\Models\Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);
        $this->user->role_id = $adminRole->id;
        $this->user->save();

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true]);
        $this->warehouse = Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Utama WH',
            'code' => 'GU',
            'is_active' => true,
        ]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    protected function createProductForSale(float $stock = 10, float $price = 100000, float $hpp = 80000): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => $price,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => $hpp,
            'unit_cost' => $hpp,
            'quantity_received' => $stock,
            'quantity_remaining' => $stock,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    protected function createCompletedSale(Product $product, int $qty = 1, float $unitPrice = null): Sale
    {
        $unitPrice = $unitPrice ?? $product->price_tier_1;
        $taxRate = 11;
        $subtotal = $unitPrice * $qty;
        $tax = round($subtotal * $taxRate / 100, 2);
        $grandTotal = $subtotal + $tax;

        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => $subtotal,
            'tax_amount' => $tax,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash',
            'cash_received' => $grandTotal,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_rate' => $taxRate,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        $item = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'tax_amount' => $tax,
            'tax_rate' => $taxRate,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);

        $batch = $product->stockBatches()->first();
        $batch->decrement('quantity_remaining', $qty);
        $item->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => $qty,
            'hpp_at_sale' => $batch->purchase_price,
        ]);

        // Create sale journal
        app(\App\Services\SaleJournalService::class)->createForCompletedSale($sale);

        return $sale;
    }

    /** @test */
    public function test_sale_return_inventory_reconciliation(): void
    {
        $this->actingAs($this->user);

        // 1. Create product with 5 units stock
        $product = $this->createProductForSale(5);
        $initialStock = (float) $product->total_stock;

        // 2. Make sale of 2 units
        $sale = $this->createCompletedSale($product, 2);
        $saleItem = $sale->items->first();

        // Verify stock after sale
        $product->refresh();
        $this->assertEquals(3, $product->total_stock, 'Stock should be 3 after selling 2 units');

        // 3. Process return of 2 units
        $result = app(\App\Services\SaleReturnService::class)->processReturn(
            $sale->id,
            [['sale_item_id' => $saleItem->id, 'quantity' => 2]],
            'Test return'
        );

        // 4. Verify: ending_stock kartu stok == Σ quantity_remaining produk
        $product->refresh();
        $endingStockFromProduct = (float) $product->total_stock;

        $service = new StockCardService();
        $stockCard = $service->getStockCard($product->id, $this->warehouse->id);

        $this->assertEquals(
            $endingStockFromProduct,
            $stockCard['ending_stock'],
            'Stock card ending stock must match product total_stock after sale return'
        );

        // 5. Verify: physical_stock_log ada untuk sale_return
        $log = PhysicalStockLog::where('product_id', $product->id)
            ->where('event_type', 'sale_return')
            ->where('reference_type', SalesReturn::class)
            ->where('reference_id', $result['return']->id)
            ->first();

        $this->assertNotNull($log, 'PhysicalStockLog for sale_return must exist');
        $this->assertEquals(2, (float) $log->qty_change, 'return quantity must be positive (stock returning)');
    }

    /** @test */
    public function test_purchase_return_inventory_reconciliation(): void
    {
        $this->actingAs($this->user);

        // 1. Create product first
        $product = Product::create([
            'name' => 'Test Product PR ' . uniqid(),
            'sku' => 'SKU-PR-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'product_type' => 'product',
        ]);

        // Create receiving with 10 units
        $receiving = GoodsReceiving::create([
            'receipt_number' => 'REC-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
            'notes' => 'Test receiving',
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
            'receiving_id' => $receiving->id,
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $receiving->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 10,
            'purchase_price' => 50000,
            'total_price' => 500000,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
        ]);

        // 2. Return 3 units to supplier
        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'items' => [
                ['stock_batch_id' => $batch->id, 'quantity' => 3, 'reason' => 'Rusak'],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $return = GoodsReturn::where('receipt_number', $response->json('data.receipt_number'))->first();
        $this->assertNotNull($return);

        // 3. Verify: ending_stock kartu stok == Σ quantity_remaining produk
        $product->refresh();
        $endingStockFromProduct = (float) $product->total_stock;

        $service = new StockCardService();
        $stockCard = $service->getStockCard($product->id, $this->warehouse->id);

        $this->assertEquals(
            $endingStockFromProduct,
            $stockCard['ending_stock'],
            'Stock card ending stock must match product total_stock after purchase return'
        );

        // 4. Verify: physical_stock_log ada untuk purchase_return
        $log = PhysicalStockLog::where('product_id', $product->id)
            ->where('event_type', 'purchase_return')
            ->where('reference_type', GoodsReturn::class)
            ->where('reference_id', $return->id)
            ->first();

        $this->assertNotNull($log, 'PhysicalStockLog for purchase_return must exist');
        $this->assertEquals(-3, (float) $log->qty_change, 'return quantity must be negative (stock out)');
    }

    /** @test */
    public function test_stock_card_ledger_includes_correct_qty_direction_for_returns(): void
    {
        $this->actingAs($this->user);

        // Sale return test
        $product = $this->createProductForSale(5);
        $sale = $this->createCompletedSale($product, 2);
        $saleItem = $sale->items->first();

        $result = app(\App\Services\SaleReturnService::class)->processReturn(
            $sale->id,
            [['sale_item_id' => $saleItem->id, 'quantity' => 2]],
            'Test'
        );

        $service = new StockCardService();
        $stockCard = $service->getStockCard($product->id, $this->warehouse->id);

        // Find the sale_return log entry in the ledger
        $returnEntry = collect($stockCard['ledger'])->firstWhere('type', 'Retur Konsumen (Stok Kembali)');

        $this->assertNotNull($returnEntry, 'Ledger must contain sale_return entry');
        $this->assertEquals(2, (float) $returnEntry['qty_in'], 'Sale return must show qty_in (positive change)');
        $this->assertEquals(0, (float) $returnEntry['qty_out'], 'Sale return must not show qty_out');

        // Purchase return test
        $product2 = Product::create([
            'name' => 'Test Product PR2',
            'sku' => 'SKU-PR2-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'product_type' => 'product',
        ]);

        // Create receiving first, then batch with receiving_id
        $receiving2 = GoodsReceiving::create([
            'receipt_number' => 'REC2-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
            'notes' => 'Test',
        ]);

        $batch2 = StockBatch::create([
            'product_id' => $product2->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
            'receiving_id' => $receiving2->id,
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $receiving2->id,
            'product_id' => $product2->id,
            'quantity' => 10,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 10,
            'purchase_price' => 50000,
            'total_price' => 500000,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
        ]);

        $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving2->id,
            'items' => [['stock_batch_id' => $batch2->id, 'quantity' => 3, 'reason' => 'Rusak']],
        ]);

        $stockCard2 = $service->getStockCard($product2->id, $this->warehouse->id);
        $prEntry = collect($stockCard2['ledger'])->firstWhere('type', 'Retur ke Supplier');

        $this->assertNotNull($prEntry, 'Ledger must contain purchase_return entry');
        $this->assertEquals(3, (float) $prEntry['qty_out'], 'Purchase return must show qty_out (negative change)');
        $this->assertEquals(0, (float) $prEntry['qty_in'], 'Purchase return must not show qty_in');
    }

    /** @test */
    public function test_stock_card_beginning_balance_includes_returns_before_date_from(): void
    {
        $this->actingAs($this->user);

        // Create product and receive stock
        $product = $this->createProductForSale(10);
        $batch = $product->stockBatches()->first();

        // Make sale
        $sale = $this->createCompletedSale($product, 2);
        $sale->refresh();

        // Process return AFTER sale but BEFORE the date_from filter date
        $returnDate = now()->addHour();
        \DB::table('sales')->where('id', $sale->id)->update(['created_at' => $returnDate->copy()->subDay()]);

        // Process the return
        app(\App\Services\SaleReturnService::class)->processReturn(
            $sale->id,
            [['sale_item_id' => $sale->items->first()->id, 'quantity' => 2]],
            'Test'
        );

        // Get stock card with date_from AFTER the return date
        $service = new StockCardService();
        $dateAfterReturn = $returnDate->copy()->addDay()->format('Y-m-d');

        $stockCard = $service->getStockCard(
            $product->id,
            $this->warehouse->id,
            $dateAfterReturn
        );

        // The beginning stock should already include the return (stock back to 10)
        // Initial: 10, sold: 2 -> 8, returned: +2 -> 10
        $product->refresh();
        $actualCurrentStock = (float) $product->total_stock;

        // Beginning balance after return date should include the return adjustment
        $this->assertEquals(
            $actualCurrentStock,
            $stockCard['ending_stock'],
            'Beginning balance after return date should include the returned stock'
        );

        // Ledger should be empty (no movements between return date and now)
        // but the balance should still be correct
        $this->assertEquals($product->total_stock, $stockCard['ending_stock']);
    }

    /** @test */
    public function test_stock_card_filters_return_logs_by_warehouse_id(): void
    {
        $this->actingAs($this->user);

        // Create two warehouses
        $warehouse2 = Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Kedua',
            'code' => 'GK',
            'is_active' => true,
        ]);

        // Create product in warehouse 1
        $product = Product::create([
            'name' => 'Test Product W1',
            'sku' => 'SKU-W1-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'product_type' => 'product',
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        // Make sale and return (should be warehouse 1)
        $sale = $this->createCompletedSale($product, 2);
        app(\App\Services\SaleReturnService::class)->processReturn(
            $sale->id,
            [['sale_item_id' => $sale->items->first()->id, 'quantity' => 2]],
            'Test warehouse filter'
        );

        // Get stock card for warehouse 1 - should have the return log
        $service = new StockCardService();
        $stockCardW1 = $service->getStockCard($product->id, $this->warehouse->id);

        $returnEntryW1 = collect($stockCardW1['ledger'])->firstWhere('type', 'Retur Konsumen (Stok Kembali)');
        $this->assertNotNull($returnEntryW1, 'Return log must appear when filtered by warehouse 1');

        // Get stock card for warehouse 2 - should NOT have the return log
        $stockCardW2 = $service->getStockCard($product->id, $warehouse2->id);

        $returnEntryW2 = collect($stockCardW2['ledger'])->firstWhere('type', 'Retur Konsumen (Stok Kembali)');
        $this->assertNull($returnEntryW2, 'Return log must NOT appear when filtered by different warehouse 2');
    }

    /** @test */
    public function test_failed_return_does_not_create_physical_stock_log(): void
    {
        $this->actingAs($this->user);

        // Create product and stock
        $product = $this->createProductForSale(5);
        $initialBatchStock = (float) $product->stockBatches()->first()->quantity_remaining;

        // Create sale
        $sale = $this->createCompletedSale($product, 1);
        $saleItem = $sale->items->first();

        // Check no logs before
        $logsBefore = PhysicalStockLog::count();

        // Mock journal service to fail
        $mockJournal = $this->createMock(\App\Services\JournalService::class);
        $mockJournal->method('createEntry')
            ->willThrowException(new \App\Exceptions\JournalException('Test failure'));

        // Swap the journal service instance after setting up mock
        app()->instance(\App\Services\JournalService::class, $mockJournal);

        $returnService = app(\App\Services\SaleReturnService::class);
        $exceptionThrown = false;

        try {
            $returnService->processReturn($sale->id, [
                ['sale_item_id' => $saleItem->id, 'quantity' => 1]
            ], 'Test rollback');
        } catch (\App\Exceptions\JournalException $e) {
            $exceptionThrown = true;
        }

        $this->assertTrue($exceptionThrown, 'Journal exception should be thrown');

        // Verify rollback: no new PhysicalStockLog created
        $this->assertEquals($logsBefore, PhysicalStockLog::count(),
            'No PhysicalStockLog should be created after rollback');

        // Verify rollback: stock is still reduced (sale not reversed, only return failed)
        $product->refresh();
        $this->assertEquals($initialBatchStock - 1, (float) $product->total_stock,
            'Stock should still be reduced by the sale (return failed, sale remains)');
    }

    /** @test */
    public function test_failed_purchase_return_does_not_create_physical_stock_log(): void
    {
        $this->actingAs($this->user);

        // Create receiving with stock
        $receiving = GoodsReceiving::create([
            'receipt_number' => 'REC-PR-FAIL-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
            'notes' => 'Test',
        ]);

        $product = Product::create([
            'name' => 'Test Product PRF',
            'sku' => 'SKU-PRF-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'product_type' => 'product',
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
            'receiving_id' => $receiving->id,
        ]);

        // Check no logs before
        $logsBefore = PhysicalStockLog::where('product_id', $product->id)->count();

        // Mock the return journal service to fail
        app()->instance(\App\Services\GoodsReturnJournalService::class, new class extends \App\Services\GoodsReturnJournalService {
            public function __construct() { /* skip parent */ }
            public function createForReturn(\App\Models\GoodsReturn $return): ?\App\Models\JournalEntry
            {
                throw new \App\Exceptions\JournalException('Simulated failure');
            }
        });

        $exceptionThrown = false;
        try {
            $response = $this->postJson('/api/warehouse/retur', [
                'receipt_number' => 'RET-FAIL-' . uniqid(),
                'receiving_id' => $receiving->id,
                'items' => [['stock_batch_id' => $batch->id, 'quantity' => 3, 'reason' => 'Test rollback']],
            ]);
        } catch (\Exception $e) {
            $exceptionThrown = true;
        }

        // Verify: batch quantity is restored (rollback)
        $batch->refresh();
        $this->assertEquals(10, (float) $batch->quantity_remaining,
            'Batch quantity should be restored to 10 after rollback');

        // Verify: no PhysicalStockLog created
        $this->assertEquals($logsBefore, PhysicalStockLog::where('product_id', $product->id)->count(),
            'No PhysicalStockLog should be created after purchase return rollback');

        // Verify: no GoodsReturn created
        $this->assertEquals(0, GoodsReturn::where('receiving_id', $receiving->id)->count(),
            'No GoodsReturn should be created after rollback');
    }
}