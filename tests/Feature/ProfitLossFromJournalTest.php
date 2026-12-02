<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Category;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\StockBatch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Expense;
use App\Models\Role;
use App\Services\SaleJournalService;
use App\Services\SaleReturnService;
use App\Services\StockAdjustmentJournalService;
use App\Services\ExpenseJournalService;
use App\Services\JournalService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Tests for defect A3 (F3): profit & loss must be read from journal_lines.
 * Consolidated numbers must equal Σ journal lines; sale returns (4-1600),
 * HPP reversal, stock adjustments (5-2201/5-2202) and OPEX (incl. payroll 6-3001)
 * must all be captured. internal_breakdown stays on the old derived calculation.
 * tests dir is .gitignore'd; git add -f required.
 */
class ProfitLossFromJournalTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $gudang1;
    protected Supplier $supplier;
    protected Unit $unit;
    protected SaleJournalService $saleJournalService;
    protected SaleReturnService $returnService;
    protected StockAdjustmentJournalService $stockAdjService;
    protected ExpenseJournalService $expenseJournalService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->user = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);
        $this->actingAs($this->user);

        $this->gudang1 = Entity::create(['name' => 'Gudang A', 'is_active' => true, 'kind' => 'owner']);

        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $this->saleJournalService = app(SaleJournalService::class);
        $this->returnService = app(SaleReturnService::class);
        $this->stockAdjService = app(StockAdjustmentJournalService::class);
        $this->expenseJournalService = app(ExpenseJournalService::class);
    }

    protected function createProduct(float $price, float $stock = 10, string $type = 'product'): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        return Product::create([
            'name' => 'Test ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'is_tax_exempt' => false,
            'product_type' => $type,
            'price_tier_1' => $price,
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

    /**
     * (a) Sale + partial return + stock shortage + expense within the period →
     * consolidated numbers equal Σ journal lines computed in the test by direct query.
     */
    public function test_consolidated_pnl_equals_sum_of_journal_lines(): void
    {
        $product = $this->createProduct(100000, 5);
        $this->createStockBatch($product, $this->gudang1, 50000, 5);

        // Sale: 100000, no tax, cash
        $sale = Sale::create([
            'invoice_number' => 'INV-A',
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
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);
        $saleItem->itemBatches()->create([
            'stock_batch_id' => $product->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);
        $this->saleJournalService->createForCompletedSale($sale);

        // Partial return of the sold item (return value 100000, HPP 50000)
        $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $saleItem->id, 'quantity' => 1],
        ], 'retur uji coba');

        // Stock adjustment: shortage (item keluar) of 20000
        $this->stockAdjService->post(
            \App\Models\StockOpname::class,
            1,
            0.0,
            20000.0,
            now()->format('Y-m-d'),
            $this->gudang1->id,
            $this->user->id,
            'Opname shortage test'
        );

        // Expense within period: 30000
        $expense = Expense::create([
            'entity_id' => $this->gudang1->id,
            'category' => 'Kebersihan',
            'description' => 'Expense uji coba',
            'amount' => 30000,
            'status' => 'approved',
            'allocation_type' => 'entity',
            'expense_date' => now(),
            'created_by' => $this->user->id,
        ]);
        $this->expenseJournalService->createForApproval($expense);

        $response = $this->getJson('/api/reports/profit-loss');
        $response->assertStatus(200);

        $data = $response->json();
        $consolidated = $data['consolidated'];

        // ── Expected values computed by DIRECT journal_lines query in the test ──
        $sum = function (string $prefix, string $type) {
            $row = DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
                ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
                ->where('coa.entity_id', null)
                ->where('coa.code', 'like', $prefix)
                ->selectRaw('COALESCE(SUM(jl.debit),0) as d, COALESCE(SUM(jl.credit),0) as c')
                ->first();

            $d = (float) $row->d;
            $c = (float) $row->c;

            return $type === 'revenue' ? ($c - $d) : ($d - $c);
        };

        $expectedNetSales  = $sum('4-1%', 'revenue');   // 4-1100 - 4-1600 (retur) - 4-1500
        $expectedService   = $sum('4-2%', 'revenue');
        $expectedHpp51     = $sum('5-1%', 'expense');
        $expectedStockAdj  = $sum('5-2%', 'expense');
        $expectedOpex      = $sum('6-%', 'expense');
        $expectedOtherInc  = $sum('7-%', 'revenue');
        $expectedOtherExp  = $sum('8-%', 'expense');
        $expectedReturns   = $sum('4-16%', 'expense');   // 4-1600 magnitude (debit-credit)
        $expectedNetProfit = $sum('4-%', 'revenue')
            + $sum('5-%', 'expense') * -1   // expenses negative in profit direction
            + $sum('6-%', 'expense') * -1
            + $sum('7-%', 'revenue')
            + $sum('8-%', 'expense') * -1;

        // Recompute net profit as sum of (credit - debit) over ALL P&L groups (unified sign).
        $expectedNetProfit = (float) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
            ->where('coa.entity_id', null)
            ->whereIn('coa.group_code', [4, 5, 6, 7, 8])
            ->selectRaw('COALESCE(SUM(jl.credit),0) - COALESCE(SUM(jl.debit),0) as net')
            ->first()->net;

        $expectedRevenue = $expectedNetSales + $expectedService;
        $expectedHpp     = $expectedHpp51 + $expectedStockAdj;

        // Consolidated numbers match Σ journal lines.
        $this->assertEqualsWithDelta($expectedRevenue, $consolidated['revenue'], 0.01, 'revenue');
        $this->assertEqualsWithDelta($expectedHpp, $consolidated['hpp'], 0.01, 'hpp');
        $this->assertEqualsWithDelta($expectedRevenue - $expectedHpp, $consolidated['gross_profit'], 0.01, 'gross_profit');
        $this->assertEqualsWithDelta($expectedOpex, $consolidated['opex'], 0.01, 'opex');
        $this->assertEqualsWithDelta($expectedNetProfit, $consolidated['net_profit'], 0.01, 'net_profit');

        // New keys present and correct.
        $this->assertEqualsWithDelta($expectedReturns, $data['sales_returns'], 0.01, 'sales_returns (4-1600)');
        $this->assertEqualsWithDelta($expectedStockAdj, $data['stock_adjustments'], 0.01, 'stock_adjustments (5-2xxx)');
        $this->assertEqualsWithDelta($expectedService, $data['service_revenue'], 0.01, 'service_revenue (4-2xxx)');

        // Lines per-account: sum of line nets equals net_profit (unified credit-debit sign).
        $linesSum = array_sum(array_column($data['lines'], 'net'));
        $this->assertEqualsWithDelta($expectedNetProfit, $linesSum, 0.01, 'Σ lines.net == net_profit');

        // Returns (4-1600 = 100000) and shortage (5-2202 = 20000) are both captured.
        $this->assertEqualsWithDelta(100000, $data['sales_returns'], 0.01);
        $this->assertEqualsWithDelta(20000, $data['stock_adjustments'], 0.01);
    }

    /**
     * (b) Entries outside from/to are excluded.
     */
    public function test_journal_entries_outside_period_excluded(): void
    {
        $product = $this->createProduct(100000, 5);
        $this->createStockBatch($product, $this->gudang1, 50000, 5);

        // Old-month sale
        $saleOld = Sale::create([
            'invoice_number' => 'INV-OLD',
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
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);
        $saleOld->created_at = now()->subMonth()->startOfMonth();
        $saleOld->save();

        $saleOld->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);
        $saleOld->items->first()->itemBatches()->create([
            'stock_batch_id' => $product->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);
        $this->saleJournalService->createForCompletedSale($saleOld);

        // Current-month sale
        $saleNow = Sale::create([
            'invoice_number' => 'INV-NOW',
            'customer_id' => null,
            'subtotal' => 200000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 200000,
            'payment_method' => 'cash',
            'cash_received' => 200000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);
        $saleNow->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
        ]);
        $saleNow->items->first()->itemBatches()->create([
            'stock_batch_id' => $product->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);
        $this->saleJournalService->createForCompletedSale($saleNow);

        $from = now()->startOfMonth()->format('Y-m-d');
        $to = now()->endOfMonth()->format('Y-m-d');

        $data = $this->getJson("/api/reports/profit-loss?from={$from}&to={$to}")->json();

        // Only the current-month sale (net sales 200000) counted; old excluded.
        $this->assertEqualsWithDelta(200000, $data['consolidated']['revenue'], 0.01);
    }

    /**
     * (c) internal_breakdown is still present (derived) with disclaimer.
     */
    public function test_internal_breakdown_still_present_with_disclaimer(): void
    {
        $serviceProduct = $this->createProduct(50000, 0, 'service');
        $sale = Sale::create([
            'invoice_number' => 'INV-SERV',
            'customer_id' => null,
            'subtotal' => 50000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 50000,
            'payment_method' => 'cash',
            'cash_received' => 50000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $serviceProduct->id,
            'quantity' => 1,
            'unit_price' => 50000,
            'subtotal' => 50000,
        ]);
        $this->saleJournalService->createForCompletedSale($sale);

        $data = $this->getJson('/api/reports/profit-loss')->json();

        $this->assertArrayHasKey('internal_breakdown', $data);
        // K95c: rincian per entitas pembukuan (5 entitas bawaan migrasi + gudang1 uji).
        $this->assertCount(\App\Models\Entity::bookable()->count(), $data['internal_breakdown']);
        $block = collect($data['internal_breakdown'])->firstWhere('entity_id', $this->gudang1->id);
        $this->assertNotNull($block);
        $this->assertEquals(
            'Analisis internal per gudang — bukan laporan keuangan.',
            $block['disclaimer']
        );
    }
}
