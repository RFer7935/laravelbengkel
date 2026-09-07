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
use App\Models\StockBatch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Models\SalesReturn;
use App\Models\GoodsReturn;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\PhysicalStockLog;
use App\Services\StockCardService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Carbon\Carbon;

/**
 * Tests for stock card reconciliation variance/marker feature.
 * Verifies that actual_stock, variance, and reconcilable are computed
 * correctly in the StockCardService.
 *
 * tests dir .gitignored; git add -f required.
 */
class StockCardReconciliationTest extends TestCase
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

    protected function createFreshProductWithStock(float $qty = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => $qty,
            'quantity_remaining' => $qty,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    protected function createCompletedSale(Product $product, int $qty = 1): Sale
    {
        $unitPrice = $product->price_tier_1;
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

    /**
     * Case 5: Dengan date_from saja (tanpa date_to) -> reconcilable == true dan variance == 0
     */
    /** @test */
    public function test_healthy_stock_variance_zero_reconcilable(): void
    {
        $this->actingAs($this->user);

        // Create product with complete stock movements
        $product = $this->createFreshProductWithStock(10);

        $service = new StockCardService();
        $stockCard = $service->getStockCard($product->id);

        $this->assertTrue($stockCard['reconcilable'], 'reconcilable should be true for healthy stock');
        $this->assertEquals(0, $stockCard['variance'], 'variance should be 0 for matching stock');
        $this->assertEquals(10, $stockCard['actual_stock'], 'actual_stock should match quantity_remaining');
        $this->assertEquals(10, $stockCard['ending_stock'], 'ending_stock should match actual_stock');
    }

    /**
     * Case 5: Dengan date_from saja (tanpa date_to) -> reconcilable == true dan variance == 0
     * untuk produk sehat (saldo awal sudah memperhitungkan date_from).
     */
    /** @test */
    public function test_date_from_only_still_reconciles(): void
    {
        $this->actingAs($this->user);

        $product = $this->createFreshProductWithStock(10);

        // date_from in the past, NO date_to — ending_stock must still equal current stock
        $pastDateFrom = Carbon::now()->subDays(3)->format('Y-m-d');

        $service = new StockCardService();
        $stockCard = $service->getStockCard(
            $product->id,
            null,
            $pastDateFrom
        );

        $this->assertTrue($stockCard['reconcilable'], 'reconcilable should be true when only date_from is set');
        $this->assertEquals(0, $stockCard['variance'], 'variance should be 0 for healthy stock with date_from only');
    }

    /**
     * Case 2: Sisipkan physical_stock_logs bertipe opname_shortage TANPA mengubah stock_batches
     * -> variance persis sebesar log itu dan bertanda benar
     */
    /** @test */
    public function test_opname_shortage_creates_variance(): void
    {
        $this->actingAs($this->user);

        // Create product with 10 units
        $product = $this->createFreshProductWithStock(10);
        $initialBatchQty = (float) $product->stockBatches()->first()->quantity_remaining;

        // Create opname_shortage log WITHOUT reducing stock_batches
        // This simulates a discrepancy that wasn't captured in the batches
        PhysicalStockLog::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'rack_id' => $product->rack_location_id,
            'event_type' => 'opname_shortage',
            'qty_change' => -3,
            'qty_before' => 10,
            'qty_after' => 7,
            'notes' => 'Stok tidak cocok - tidak update batch',
            'user_id' => $this->user->id,
            'reference_type' => 'manual',
            'reference_id' => null,
        ]);

        $service = new StockCardService();
        $stockCard = $service->getStockCard($product->id);

        // ending_stock (kartu) = 10 + (-3) = 7 (includes the log)
        $this->assertEquals(7, $stockCard['ending_stock'], 'ending_stock should include the opname_shortage adjustment');

        // actual_stock = Σ quantity_remaining from stock_batches = 10 (unchanged)
        $this->assertEquals(10, $stockCard['actual_stock'], 'actual_stock should be unchanged (batch not updated)');

        // variance = 7 - 10 = -3
        $this->assertEquals(-3, $stockCard['variance'], 'variance should equal ending_stock - actual_stock');

        $this->assertTrue($stockCard['reconcilable'], 'reconcilable should be true (no past date_to)');
    }

    /**
     * Case 3 & 4: With warehouse_id filter:
     * - actual_stock only counts batches from that warehouse
     * - date_to in past -> reconcilable == false
     */
    /** @test */
    public function test_warehouse_filter_actual_stock_isolation(): void
    {
        $this->actingAs($this->user);

        // Create second warehouse
        $warehouse2 = Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Kedua',
            'code' => 'GK',
            'is_active' => true,
        ]);

        // Create supplier for warehouse 2
        $supplier2 = Supplier::create(['name' => 'Supplier B']);

        // Create product in warehouse 1 with 10 units
        $product = $this->createFreshProductWithStock(10);

        // Create a DIFFERENT product in warehouse 2 with 5 units
        $product2 = Product::create([
            'name' => 'Product W2 ' . uniqid(),
            'sku' => 'SKU-W2-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product2->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $warehouse2->id,
            'supplier_id' => $supplier2->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        // Get stock card for product filtered by warehouse 1
        $service = new StockCardService();
        $stockCardW1 = $service->getStockCard($product->id, $this->warehouse->id);

        $this->assertEquals(10, $stockCardW1['actual_stock'], 'actual_stock should only count warehouse 1 batches');
        $this->assertEquals(10, $stockCardW1['ending_stock'], 'ending_stock should match warehouse 1');
        $this->assertEquals(0, $stockCardW1['variance'], 'variance should be 0 for warehouse 1');

        // Get stock card for product2 filtered by warehouse 2
        $stockCardW2 = $service->getStockCard($product2->id, $warehouse2->id);

        $this->assertEquals(5, $stockCardW2['actual_stock'], 'actual_stock for product2 should be 5 (warehouse 2)');
        $this->assertEquals(5, $stockCardW2['ending_stock'], 'ending_stock for product2 should be 5 (warehouse 2)');
    }

    /**
     * Case 4: Dengan date_to di masa lalu -> reconcilable == false (tidak ada peringatan)
     */
    /** @test */
    public function test_past_date_to_makes_reconcilable_false(): void
    {
        $this->actingAs($this->user);

        $product = $this->createFreshProductWithStock(10);

        // Add an opname_shortage for today
        PhysicalStockLog::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'rack_id' => $product->rack_location_id,
            'event_type' => 'opname_shortage',
            'qty_change' => -2,
            'qty_before' => 10,
            'qty_after' => 8,
            'notes' => 'Opname hari ini',
            'user_id' => $this->user->id,
        ]);

        // Get stock card with date_to in the past
        $pastDate = Carbon::now()->subDays(5)->format('Y-m-d');

        $service = new StockCardService();
        $stockCard = $service->getStockCard(
            $product->id,
            $this->warehouse->id,
            null,
            $pastDate
        );

        $this->assertFalse($stockCard['reconcilable'], 'reconcilable should be false when date_to is in the past');
    }

    /**
     * Case 1: Produk yang mutasinya utuh -> variance == 0, reconcilable == true
     * Case 6: Setelah retur konsumen dan retur supplier -> tetap variance == 0
     */
    /** @test */
    public function test_sale_and_return_cycles_keep_variance_zero(): void
    {
        $this->actingAs($this->user);

        // --- Sale return cycle ---
        $product = $this->createFreshProductWithStock(10);
        $sale = $this->createCompletedSale($product, 3);

        $service = new StockCardService();
        $stockCard = $service->getStockCard($product->id, $this->warehouse->id);

        $this->assertEquals(0, $stockCard['variance'], 'variance should be 0 after sale (ledger matches batches)');

        // Process customer return of 3 units (stock comes back)
        app(\App\Services\SaleReturnService::class)->processReturn(
            $sale->id,
            [['sale_item_id' => $sale->items->first()->id, 'quantity' => 3]],
            'Return test'
        );

        $stockCard2 = $service->getStockCard($product->id, $this->warehouse->id);
        $this->assertEquals(0, $stockCard2['variance'], 'variance should be 0 after sale return');
        $this->assertTrue($stockCard2['reconcilable']);

        // --- Purchase return cycle ---
        $receiving = GoodsReceiving::create([
            'receipt_number' => 'REC-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
            'notes' => 'Test receiving',
        ]);

        $batch2 = StockBatch::create([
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

        // Process purchase return of 2 units
        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'items' => [['stock_batch_id' => $batch2->id, 'quantity' => 2, 'reason' => 'Rusak']],
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $stockCard3 = $service->getStockCard($product->id, $this->warehouse->id);
        $this->assertEquals(0, $stockCard3['variance'], 'variance should be 0 after purchase return');
        $this->assertTrue($stockCard3['reconcilable']);
    }
}