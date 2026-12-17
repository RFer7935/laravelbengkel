<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\StockBatch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Expense;
use App\Services\SaleJournalService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

/**
 * Tests for P6 Reports: period filter, completed-only revenue,
 * mechanic leaderboard, sales recap, purchase recap.
 *
 * Tests dir is .gitignored; git add -f required.
 */
class ReportPeriodLeaderboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $gudang1;
    protected Entity $gudang2;
    protected Supplier $supplier;
    protected Unit $unit;
    protected SaleJournalService $saleJournalService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create([
            'role_id' => $superAdminRole->id,
        ]);
        Auth::login($this->user);

        $this->gudang1 = Entity::create(['name' => 'Gudang A', 'is_active' => true, 'kind' => 'owner']);
        $this->gudang2 = Entity::create(['name' => 'Gudang B', 'is_active' => true, 'kind' => 'owner']);

        $this->supplier = Supplier::create([
            'name' => 'Supplier Test',
            'phone' => '08123456789',
            'address' => 'Jl. Test 1',
        ]);

        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $this->saleJournalService = app(SaleJournalService::class);
    }

    protected function createProduct(float $price, string $type = 'product'): Product
    {
        $category = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);

        return Product::create([
            'name' => 'Test Produk ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'is_tax_exempt' => false,
            'product_type' => $type,
            'price_tier_1' => $price,
            'price_tier_2' => $price,
            'price_tier_3' => $price,
            'price_tier_4' => $price,
        ]);
    }

    protected function createStockBatch(Product $product, Entity $entity, float $price, float $qty = 10): StockBatch
    {
        return StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => $price,
            'unit_cost' => $price,
            'quantity_received' => $qty,
            'quantity_remaining' => $qty,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);
    }

    protected function createSale(float $grandTotal, string $status = 'completed', string $invoiceSuffix = ''): Sale
    {
        return Sale::create([
            'invoice_number' => 'INV-' . uniqid() . $invoiceSuffix,
            'customer_id' => null,
            'subtotal' => $grandTotal,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash',
            'cash_received' => $grandTotal,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'status' => $status,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);
    }

    // ========== TEST 1: Profit-loss with from/to excludes sales outside range ==========

    public function test_profit_loss_with_from_to_excludes_sales_outside_range(): void
    {
        $product = $this->createProduct(100000);
        $this->createStockBatch($product, $this->gudang1, 50000, 10);

        // Create sale outside range (previous month)
        $saleOutside = $this->createSale(100000, 'completed', '-OUT');
        $saleOutside->created_at = now()->subMonth()->startOfMonth();
        $saleOutside->save();

        SaleItem::create([
            'sale_id' => $saleOutside->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);
        $saleOutside->items()->first()->itemBatches()->create([
            'stock_batch_id' => $this->gudang1->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        // Create journal for outside sale (entry_date in previous month → excluded)
        $this->saleJournalService->createForCompletedSale($saleOutside);

        // Create sale inside range (current month)
        $saleInside = $this->createSale(150000, 'completed', '-IN');
        SaleItem::create([
            'sale_id' => $saleInside->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 150000,
            'subtotal' => 150000,
        ]);
        $saleInside->items()->first()->itemBatches()->create([
            'stock_batch_id' => $this->gudang1->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        // Create journal for inside sale (entry_date current month → included)
        $this->saleJournalService->createForCompletedSale($saleInside);

        // Call with current month range
        $from = now()->startOfMonth()->format('Y-m-d');
        $to = now()->endOfMonth()->format('Y-m-d');

        $response = $this->getJson("/api/reports/profit-loss?from={$from}&to={$to}");
        $response->assertStatus(200);

        $data = $response->json();

        // Revenue should only include the inside sale (150000), not the outside sale (100000)
        $this->assertEquals(150000, $data['consolidated']['revenue'], 'Revenue should only include sales within date range');
        $this->assertEquals($from, $data['period']['from'], 'Response should include period from');
        $this->assertEquals($to, $data['period']['to'], 'Response should include period to');
    }

    // ========== TEST 2: Draft/in_progress/cancelled sales are not revenue ==========

    public function test_draft_in_progress_cancelled_sales_are_not_revenue(): void
    {
        $product = $this->createProduct(100000);
        $this->createStockBatch($product, $this->gudang1, 50000, 10);

        $batch = $this->gudang1->stockBatches()->first();

        // Draft sale - should NOT count as revenue
        $saleDraft = $this->createSale(100000, 'draft', '-DRAFT');
        SaleItem::create([
            'sale_id' => $saleDraft->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);

        // In-progress sale - should NOT count as revenue
        $saleInProg = $this->createSale(200000, 'in_progress', '-INPROG');
        SaleItem::create([
            'sale_id' => $saleInProg->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
        ]);

        // Cancelled sale - should NOT count as revenue
        $saleCancelled = $this->createSale(300000, 'cancelled', '-CANC');
        SaleItem::create([
            'sale_id' => $saleCancelled->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 300000,
            'subtotal' => 300000,
        ]);

        // Completed sale - SHOULD count as revenue
        $saleCompleted = $this->createSale(400000, 'completed', '-COMP');
        $itemCompleted = SaleItem::create([
            'sale_id' => $saleCompleted->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 400000,
            'subtotal' => 400000,
        ]);
        $itemCompleted->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        // Create journal only for completed sale (draft/in-progress/cancelled don't get journals)
        $this->saleJournalService->createForCompletedSale($saleCompleted);

        $response = $this->getJson('/api/reports/profit-loss');
        $response->assertStatus(200);

        $data = $response->json();

        // Revenue should only include completed sale (400000)
        $this->assertEquals(400000, $data['consolidated']['revenue'], 'Revenue should only count completed sales');
    }

    // ========== TEST 3: Mechanic leaderboard counts only completed sales ==========

    public function test_leaderboard_counts_only_completed_sales_of_each_mechanic(): void
    {
        $product = $this->createProduct(50000);
        $this->createStockBatch($product, $this->gudang1, 30000, 10);

        $mechanic1 = Employee::create([
            'name' => 'Mechanic A',
            'position' => 'Mechanic',
            'commission_percent' => 10,
        ]);

        $mechanic2 = Employee::create([
            'name' => 'Mechanic B',
            'position' => 'Mechanic',
            'commission_percent' => 10,
        ]);

        // Create completed sale for mechanic1 with service_fee
        $sale1 = $this->createSale(100000, 'completed', '-M1');
        $sale1->mechanic_id = $mechanic1->id;
        $sale1->service_fee = 5000;
        $sale1->save();

        SaleItem::create([
            'sale_id' => $sale1->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);

        // Create draft sale for mechanic1 - should NOT count
        $saleDraft = $this->createSale(50000, 'draft', '-M1-DRAFT');
        $saleDraft->mechanic_id = $mechanic1->id;
        $saleDraft->service_fee = 1000;
        $saleDraft->save();

        // Create completed sale for mechanic2
        $sale2 = $this->createSale(150000, 'completed', '-M2');
        $sale2->mechanic_id = $mechanic2->id;
        $sale2->service_fee = 7000;
        $sale2->save();

        SaleItem::create([
            'sale_id' => $sale2->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 150000,
            'subtotal' => 150000,
        ]);

        $response = $this->getJson('/api/reports/mechanic-leaderboard');
        $response->assertStatus(200);

        $data = $response->json();

        $this->assertArrayHasKey('leaderboard', $data);
        $this->assertCount(2, $data['leaderboard']);

        // Find each mechanic in leaderboard
        $lb1 = collect($data['leaderboard'])->firstWhere('employee_id', $mechanic1->id);
        $lb2 = collect($data['leaderboard'])->firstWhere('employee_id', $mechanic2->id);

        $this->assertNotNull($lb1, 'Mechanic A should be in leaderboard');
        $this->assertNotNull($lb2, 'Mechanic B should be in leaderboard');

        // Mechanic A: 1 completed sale with vehicle count 1, service_revenue 5000, total_revenue 100000
        $this->assertEquals(1, $lb1['vehicles'], 'Mechanic A should have 1 vehicle (completed sale)');
        $this->assertEquals(5000, $lb1['service_revenue'], 'Mechanic A service revenue should be 5000');
        $this->assertEquals(100000, $lb1['total_revenue'], 'Mechanic A total revenue should be 100000');

        // Mechanic B: 1 completed sale
        $this->assertEquals(1, $lb2['vehicles'], 'Mechanic B should have 1 vehicle');
        $this->assertEquals(7000, $lb2['service_revenue'], 'Mechanic B service revenue should be 7000');
        $this->assertEquals(150000, $lb2['total_revenue'], 'Mechanic B total revenue should be 150000');

        // Inverted dates normalize cleanly
        $swapped = $this->getJson('/api/reports/mechanic-leaderboard?from=2026-12-25&to=2026-12-01')->assertStatus(200)->json('period');
        $this->assertSame('2026-12-01', $swapped['from']);
        $this->assertSame('2026-12-25', $swapped['to']);

        // Invalid date string returns 422 instead of 500
        $this->getJson('/api/reports/mechanic-leaderboard?from=not-a-date')->assertStatus(422);
    }

    // ========== TEST 4: Sales recap group=day returns one row per day ==========

    public function test_sales_recap_group_day_returns_one_row_per_day(): void
    {
        $product = $this->createProduct(100000);
        $this->createStockBatch($product, $this->gudang1, 50000, 10);

        // Create 3 sales on different days (consecutive)
        $sale1 = $this->createSale(100000, 'completed', '-DAY1');
        $sale1->created_at = now()->startOfDay();
        $sale1->save();

        SaleItem::create([
            'sale_id' => $sale1->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);
        $sale1->items()->first()->itemBatches()->create([
            'stock_batch_id' => $this->gudang1->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        $sale2 = $this->createSale(200000, 'completed', '-DAY2');
        $sale2->created_at = now()->addDay()->startOfDay();
        $sale2->save();

        SaleItem::create([
            'sale_id' => $sale2->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
        ]);
        $sale2->items()->first()->itemBatches()->create([
            'stock_batch_id' => $this->gudang1->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        $sale3 = $this->createSale(300000, 'completed', '-DAY3');
        $sale3->created_at = now()->addDay(2)->startOfDay();
        $sale3->save();

        SaleItem::create([
            'sale_id' => $sale3->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 300000,
            'subtotal' => 300000,
        ]);
        $sale3->items()->first()->itemBatches()->create([
            'stock_batch_id' => $this->gudang1->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        // Calculate date range covering all 3 days
        $from = $sale1->created_at->format('Y-m-d');
        $to = $sale3->created_at->format('Y-m-d');

        $response = $this->getJson("/api/reports/sales-recap?group=day&from={$from}&to={$to}");
        $response->assertStatus(200);

        $data = $response->json();

        $this->assertArrayHasKey('recap', $data);
        $this->assertCount(3, $data['recap'], 'Should have 3 rows (one per day)');

        // Each row should have correct structure
        foreach ($data['recap'] as $row) {
            $this->assertArrayHasKey('period', $row);
            $this->assertArrayHasKey('transactions', $row);
            $this->assertArrayHasKey('gross', $row);
            $this->assertArrayHasKey('discount', $row);
            $this->assertArrayHasKey('tax', $row);
            $this->assertArrayHasKey('net', $row);
        }
    }

    // ========== TEST 5: Purchase recap returns supplier data ==========

    public function test_purchase_summary_returns_supplier_data(): void
    {
        // Need role for warehouse API access
        $adminRole = \App\Models\Role::firstOrCreate(
            ['name' => 'super_admin'],
            ['label' => 'Super Admin']
        );
        $this->user->role_id = $adminRole->id;
        $this->user->save();
        $this->actingAs($this->user);

        $product = $this->createProduct(100000);

        $warehouse = \App\Models\Warehouse::create([
            'entity_id' => $this->gudang1->id,
            'name' => 'Gudang A',
            'code' => 'GA',
            'is_active' => true,
        ]);

        // Create a goods receiving with purchase items
        $receiving = \App\Models\GoodsReceiving::create([
            'receipt_number' => 'GR-TEST-001',
            'entity_id' => $this->gudang1->id,
            'warehouse_id' => $warehouse->id,
            'supplier_id' => $this->supplier->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
            'notes' => 'Test receiving',
        ]);

        \App\Models\GoodsReceivingItem::create([
            'receiving_id' => $receiving->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 5,
            'purchase_price' => 80000,
            'total_price' => 400000,
        ]);

        $response = $this->getJson('/api/warehouse/purchase-summary');
        $response->assertStatus(200);

        $data = $response->json();

        $this->assertIsArray($data);
        $this->assertGreaterThanOrEqual(1, count($data), 'Should return at least 1 supplier');

        $supplierRow = collect($data)->firstWhere('name', $this->supplier->name);
        $this->assertNotNull($supplierRow, 'Supplier should be in results');
        $this->assertEquals(400000, $supplierRow['total_value'], 'Total value should match purchase');
    }

    // ========== TEST 6: Period is returned in profit-loss response ==========

    public function test_profit_loss_returns_period_in_response(): void
    {
        $product = $this->createProduct(100000);
        $this->createStockBatch($product, $this->gudang1, 50000, 10);

        Sale::create([
            'invoice_number' => 'INV-TEST-001',
            'customer_id' => null,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        $response = $this->getJson('/api/reports/profit-loss');
        $response->assertStatus(200);

        $data = $response->json();

        $this->assertArrayHasKey('period', $data);
        $this->assertArrayHasKey('from', $data['period']);
        $this->assertArrayHasKey('to', $data['period']);
    }
}