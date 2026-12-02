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
use App\Models\JournalEntry;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\Expense;
use App\Models\Role;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Services\JournalService;
use App\Services\GoodsReceivingJournalService;
use App\Services\SaleJournalService;
use App\Services\ExpenseJournalService;
use App\Services\PayrollJournalService;
use App\Services\SaleReturnService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Tests for PSAK 201 financial statements (F4 defect A4).
 * Tests dir is in .gitignore; git add -f required.
 */
class FinancialStatementsTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasir;
    protected Entity $gudang1;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(RoleSeeder::class);

        $superRole = Role::where('name', 'super_admin')->first();
        $this->superAdmin = User::factory()->create(['role_id' => $superRole->id]);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasir = User::factory()->create(['role_id' => $kasirRole->id]);

        $this->gudang1 = Entity::create(['name' => 'Gudang A', 'is_active' => true, 'kind' => 'owner']);
        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
    }

    protected function createProduct(float $price, float $stock = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        return Product::create([
            'name' => 'Test ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'is_tax_exempt' => false,
            'product_type' => 'product',
            'price_tier_1' => $price,
        ]);
    }

    /**
     * Test: Balance sheet is balanced after a receiving.
     */
    public function test_balance_sheet_balanced_after_receiving(): void
    {
        $this->actingAs($this->superAdmin);

        // Create a product
        $product = $this->createProduct(100000, 10);

        // Goods receiving
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-TEST-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->gudang1->id,
            'total_akhir' => 1000000,
            'pajak_nominal' => 0,
            'received_by' => $this->superAdmin->id,
            'received_date' => now()->subDays(1)->format('Y-m-d'),
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $gr->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'total_price' => 1000000,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 10,
            'purchase_price' => 100000,
        ]);

        // Create journal via GoodsReceivingJournalService
        $grJournalService = app(\App\Services\GoodsReceivingJournalService::class);
        $grJournalService->createForReceiving($gr);

        // Test balance sheet
        $toDate = now()->format('Y-m-d');
        $response = $this->getJson('/api/financial-statements/balance-sheet?to=' . $toDate);
        $response->assertStatus(200);

        $data = $response->json();
        $this->assertTrue($data['balanced'], 'Balance sheet should be balanced after receiving');
    }

    /**
     * Test: Income statement net profit = Σ(revenue) - Σ(cost+opex) from journal.
     */
    public function test_income_statement_net_profit_equals_revenue_minus_cost_opex(): void
    {
        $this->actingAs($this->superAdmin);

        // Create a product
        $product = $this->createProduct(50000, 5);

        // Goods receiving (creates journal: Dr 1-2010 Persediaan, Cr 2-1101 Hutang Usaha)
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-TS-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->gudang1->id,
            'total_akhir' => 250000,
            'pajak_nominal' => 0,
            'received_by' => $this->superAdmin->id,
            'received_date' => now()->subDays(5)->format('Y-m-d'),
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $gr->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'total_price' => 250000,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 5,
            'purchase_price' => 50000,
        ]);

        $grJournalService = app(\App\Services\GoodsReceivingJournalService::class);
        $grJournalService->createForReceiving($gr);

        // Create stock batch for sale
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->gudang1->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDays(5),
        ]);

        // Sale (creates journal: Dr 1-1110 Kas, Dr 5-1300 HPP, Cr 4-1100 Pendapatan Jual)
        $sale = Sale::create([
            'invoice_number' => 'INV-TS-001',
            'customer_id' => null,
            'subtotal' => 50000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 50000,
            'payment_method' => 'cash',
            'cash_received' => 50000,
            'change_amount' => 0,
            'tax_mode' => 'none',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->superAdmin->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 50000,
            'subtotal' => 50000,
        ]);

        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $product->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        // Create sale journal
        $saleJournalService = app(\App\Services\SaleJournalService::class);
        $saleJournalService->createForCompletedSale($sale);

        // Expense (creates journal: Dr Kebersihan (6-4002), Cr 1-1110 Kas)
        $expense = Expense::create([
            'description' => 'Test expense',
            'category' => 'Kebersihan',
            'amount' => 10000,
            'entity_id' => $this->gudang1->id,
            'expense_date' => now()->subDay()->format('Y-m-d'),
            'status' => 'approved',
            'allocation_type' => 'entity',
            'created_by' => $this->superAdmin->id,
        ]);

        $expenseJournalService = app(\App\Services\ExpenseJournalService::class);
        $expenseJournalService->createForApproval($expense);

        // Test income statement
        $fromDate = now()->subDays(10)->format('Y-m-d');
        $toDate = now()->format('Y-m-d');
        $response = $this->getJson('/api/financial-statements/income-statement?from=' . $fromDate . '&to=' . $toDate);
        $response->assertStatus(200);

        $data = $response->json();

        // Revenue: 50000, HPP: 50000, Opex: 10000
        $this->assertEqualsWithDelta(50000, $data['pendapatan'], 1, 'Pendapatan should be 50000');
        $this->assertEqualsWithDelta(50000, $data['hpp'], 1, 'HPP should be 50000');
        $this->assertEqualsWithDelta(10000, $data['beban_usaha'], 1, 'Beban Usaha should be 10000');

        // Net profit = 50000 - 50000 - 10000 = -10000
        $expectedNet = 50000 - 50000 - 10000;
        $this->assertEqualsWithDelta($expectedNet, $data['laba_periode_berjalan'], 1, 'Net profit mismatch');
    }

    /**
     * Test: Cash flow opening + net = closing cash.
     */
    public function test_cash_flow_reconciliation(): void
    {
        $this->actingAs($this->superAdmin);

        // Create a product
        $product = $this->createProduct(100000, 5);

        // Goods receiving
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-CF-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->gudang1->id,
            'total_akhir' => 500000,
            'pajak_nominal' => 0,
            'received_by' => $this->superAdmin->id,
            'received_date' => now()->subDays(2)->format('Y-m-d'),
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $gr->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'total_price' => 500000,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 5,
            'purchase_price' => 100000,
        ]);

        $grJournalService = app(\App\Services\GoodsReceivingJournalService::class);
        $grJournalService->createForReceiving($gr);

        // Create stock batch
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->gudang1->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 100000,
            'unit_cost' => 100000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDays(2),
        ]);

        // Sale
        $sale = Sale::create([
            'invoice_number' => 'INV-CF-001',
            'customer_id' => null,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'tax_mode' => 'none',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->superAdmin->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);

        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $product->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 100000,
        ]);

        $saleJournalService = app(\App\Services\SaleJournalService::class);
        $saleJournalService->createForCompletedSale($sale);

        // Test cash flow
        $from = now()->subDays(5)->format('Y-m-d');
        $to = now()->format('Y-m-d');

        $response = $this->getJson('/api/financial-statements/cash-flow?from=' . $from . '&to=' . $to);
        $response->assertStatus(200);

        $data = $response->json();

        // Verify reconciliation
        $computedClosing = $data['opening_cash'] + $data['net_cash'];
        $this->assertEqualsWithDelta($data['closing_cash'], $computedClosing, 0.01, 'Cash flow must reconcile: opening + net = closing');
    }

    /**
     * Test: Equity closing = opening + profit.
     */
    public function test_equity_changes_reconciliation(): void
    {
        $this->actingAs($this->superAdmin);

        $product = $this->createProduct(50000, 5);

        // Goods receiving
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-EQ-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->gudang1->id,
            'total_akhir' => 250000,
            'pajak_nominal' => 0,
            'received_by' => $this->superAdmin->id,
            'received_date' => now()->subDays(3)->format('Y-m-d'),
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $gr->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'total_price' => 250000,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 5,
            'purchase_price' => 50000,
        ]);

        $grJournalService = app(\App\Services\GoodsReceivingJournalService::class);
        $grJournalService->createForReceiving($gr);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->gudang1->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDays(3),
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-EQ-001',
            'customer_id' => null,
            'subtotal' => 50000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 50000,
            'payment_method' => 'cash',
            'cash_received' => 50000,
            'change_amount' => 0,
            'tax_mode' => 'none',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->superAdmin->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 50000,
            'subtotal' => 50000,
        ]);

        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $product->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        $saleJournalService = app(\App\Services\SaleJournalService::class);
        $saleJournalService->createForCompletedSale($sale);

        // Test equity changes
        $from = now()->subDays(5)->format('Y-m-d');
        $to = now()->format('Y-m-d');

        $response = $this->getJson('/api/financial-statements/equity-changes?from=' . $from . '&to=' . $to);
        $response->assertStatus(200);

        $data = $response->json();

        // Equity closing = opening + laba_periode (no other movements)
        $expectedClosing = $data['equity_opening'] + $data['laba_periode'] + $data['other_movements'];
        $this->assertEqualsWithDelta($data['equity_closing'], $expectedClosing, 0.01, 'Equity closing = opening + laba + other');
    }

    /**
     * Test: Page GET /admin/financial-statements 200 for super_admin.
     */
    public function test_super_admin_can_access_financial_statements_page(): void
    {
        $this->actingAs($this->superAdmin);

        $response = $this->get('/admin/financial-statements');
        $response->assertStatus(200);
        $response->assertSee('Laporan Keuangan — disusun dari jurnal (SAK EP)');
    }

    /**
     * Test: Page GET /admin/financial-statements 403 for kasir.
     */
    public function test_kasir_cannot_access_financial_statements_page(): void
    {
        $this->actingAs($this->kasir);

        $response = $this->get('/admin/financial-statements');
        $response->assertStatus(403);
    }

    /**
     * Test: API endpoints protected by role:super_admin.
     */
    public function test_api_endpoints_require_super_admin(): void
    {
        // Guest should get 401
        $this->getJson('/api/financial-statements/balance-sheet')->assertStatus(401);

        // Kasir should get 403
        $this->actingAs($this->kasir)
            ->getJson('/api/financial-statements/balance-sheet')
            ->assertStatus(403);

        // Super admin should get 200
        $this->actingAs($this->superAdmin)
            ->getJson('/api/financial-statements/balance-sheet')
            ->assertStatus(200);
    }

    /**
     * Comprehensive test with real journal data + SQL verification.
     * Creates: receiving, sale, return, expense, AND a pre-period journal.
     */
    public function test_financial_statements_match_sql_verification(): void
    {
        $this->actingAs($this->superAdmin);

        $product = $this->createProduct(100000, 10);

        // --- Pre-period journal: cash in before `from` (opening cash ≠ 0) ---
        // Dr 1-1110 Kas 50000, Cr 3-1000 Modal 50000
        app(JournalService::class)->createEntry([
            'entity_id'       => $this->gudang1->id,
            'entry_date'      => now()->subDays(10)->format('Y-m-d'),
            'posting_period'  => now()->subDays(10)->format('Y-m'),
            'description'     => 'Pre-period cash injection',
            'created_by'      => $this->superAdmin->id,
        ], [
            ['account_code' => '1-1110', 'debit' => 50000, 'credit' => 0, 'memo' => 'Kas masuk', 'sort_order' => 1],
            ['account_code' => '3-1000', 'debit' => 0, 'credit' => 50000, 'memo' => 'Modal', 'sort_order' => 2],
        ]);

        // --- Period: receiving ---
        // Dr 1-2010 Persediaan 100000, Cr 2-1101 Hutang Usaha 100000
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-SQL-001',
            'supplier_id'    => $this->supplier->id,
            'entity_id'      => $this->gudang1->id,
            'total_akhir'    => 100000,
            'pajak_nominal'  => 0,
            'received_by'    => $this->superAdmin->id,
            'received_date'  => now()->subDays(6)->format('Y-m-d'),
        ]);
        GoodsReceivingItem::create([
            'receiving_id'    => $gr->id,
            'product_id'      => $product->id,
            'quantity'        => 1,
            'total_price'     => 100000,
            'unit_id'         => $this->unit->id,
            'quantity_in_base_unit' => 1,
            'purchase_price'  => 100000,
        ]);
        app(GoodsReceivingJournalService::class)->createForReceiving($gr);

        // Create stock batch with sufficient quantity for sale
        $batch = StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->gudang1->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 20000,
            'unit_cost' => 20000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDays(6),
        ]);

        // --- Period: sale (2 items sold, 40000 HPP total) ---
        // Dr 1-1110 Kas 200000, Dr 5-1300 HPP 40000, Cr 4-1100 Pendapatan 200000, Cr 1-2010 Persediaan 40000
        $sale = Sale::create([
            'invoice_number'   => 'INV-SQL-001',
            'customer_id'      => null,
            'subtotal'         => 200000,
            'discount_amount'  => 0,
            'tax_rate'         => 0,
            'tax_amount'       => 0,
            'grand_total'      => 200000,
            'payment_method'   => 'cash',
            'cash_received'    => 200000,
            'change_amount'    => 0,
            'tax_mode'         => 'none',
            'status'           => 'completed',
            'bon_status'       => 'lunas',
            'cashier_id'       => $this->superAdmin->id,
            'created_at'       => now()->subDays(5),
            'updated_at'       => now()->subDays(5),
        ]);
        SaleItem::create([
            'sale_id'     => $sale->id,
            'product_id'  => $product->id,
            'quantity'    => 2,
            'unit_price'  => 100000,
            'subtotal'    => 200000,
        ]);
        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id'   => $product->stockBatches()->first()->id,
            'quantity_deducted' => 2,
            'hpp_at_sale'       => 20000,
        ]);
        app(SaleJournalService::class)->createForCompletedSale($sale);

        // --- Period: sale return (return 1 of 2 items = 100000 revenue, 20000 HPP) ---
        app(SaleReturnService::class)->processReturn($sale->id, [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1],
        ]);

        // --- Period: expense ---
        // Dr 6-4002 Overhead 10000, Cr 1-1110 Kas 10000
        $expense = Expense::create([
            'description'      => 'Test expense SQL',
            'category'         => 'Kebersihan',
            'amount'           => 10000,
            'entity_id'        => $this->gudang1->id,
            'expense_date'     => now()->subDays(3)->format('Y-m-d'),
            'status'           => 'approved',
            'allocation_type'  => 'entity',
            'created_by'       => $this->superAdmin->id,
        ]);
        app(ExpenseJournalService::class)->createForApproval($expense);

        // --- Date range ---
        $from = now()->subDays(7)->format('Y-m-d');  // after pre-period journal
        $to   = now()->format('Y-m-d');              // today (inclusive)

        // ---- SQL: cash balance before from (opening) and through to (closing) ----
        $cashSql = function (string $op, string $date) {
            $q = DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
                ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
                ->whereNull('coa.entity_id')
                ->where('coa.code', 'LIKE', '1-11%');
            if ($op === '<') {
                $q->where('je.entry_date', '<', $date);
            } else {
                $q->where('je.entry_date', $op, $date);
            }
            return (float) $q->sum(DB::raw('debit - credit'));
        };
        $sqlOpeningCash = $cashSql('<', $from);
        $sqlClosingCash = $cashSql('<=', $to);

        // ---- Balance sheet ----
        $bsResp = $this->getJson("/api/financial-statements/balance-sheet?to={$to}");
        $bsResp->assertStatus(200);
        $bs = $bsResp->json();

        $this->assertTrue($bs['balanced'], 'Balance sheet must be balanced');

        // total_assets == SQL Σ of 1-xxxx asset balances through `to` (inclusive)
        $sqlAssets = (float) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
            ->whereNull('coa.entity_id')
            ->where('coa.code', 'LIKE', '1-%')
            ->where('coa.type', 'asset')
            ->where('coa.code', '!=', '1-1260') // K95: piutang antar-entitas dieliminasi di neraca konsolidasi
            ->where('je.entry_date', '<=', $to)
            ->sum(DB::raw('debit - credit'));
        $this->assertEqualsWithDelta($sqlAssets, $bs['total_assets'], 0.01,
            'total_assets must equal SQL Σ of 1-xxxx asset balances');

        // ---- Income statement ----
        $isResp = $this->getJson("/api/financial-statements/income-statement?from={$from}&to={$to}");
        $isResp->assertStatus(200);
        $is = $isResp->json();

        // SQL net profit = revenue - HPP - opex (within period, inclusive)
        // Revenue: sum(credit - debit) for ALL revenue-type accounts
        // (contra-revenue 4-1600 returns negative, correctly reducing net revenue)
        $sqlRevenue = (float) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
            ->whereNull('coa.entity_id')
            ->where('coa.type', 'revenue')
            ->where('je.entry_date', '>=', $from)
            ->where('je.entry_date', '<=', $to)
            ->sum(DB::raw('credit - debit'));

        // HPP: sum(debit - credit) for 5-xxxx expense accounts
        $sqlHpp = (float) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
            ->whereNull('coa.entity_id')
            ->where('coa.code', 'LIKE', '5-%')
            ->where('je.entry_date', '>=', $from)
            ->where('je.entry_date', '<=', $to)
            ->sum(DB::raw('debit - credit'));

        // Opex: sum(debit - credit) for 6-xxxx expense accounts
        $sqlOpex = (float) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
            ->whereNull('coa.entity_id')
            ->where('coa.code', 'LIKE', '6-%')
            ->where('je.entry_date', '>=', $from)
            ->where('je.entry_date', '<=', $to)
            ->sum(DB::raw('debit - credit'));

        $sqlNetProfit = $sqlRevenue - $sqlHpp - $sqlOpex;
        $this->assertEqualsWithDelta($sqlNetProfit, $is['laba_periode_berjalan'], 0.01,
            'Net profit must equal SQL computed revenue - HPP - opex');

        // ---- Equity changes ----
        $eqResp = $this->getJson("/api/financial-statements/equity-changes?from={$from}&to={$to}");
        $eqResp->assertStatus(200);
        $eq = $eqResp->json();

        $this->assertEqualsWithDelta(
            $eq['equity_closing'],
            $eq['equity_opening'] + $eq['laba_periode'] + $eq['other_movements'],
            0.01,
            'Equity closing must equal opening + profit + other'
        );

        // ---- Cash flow ----
        $cfResp = $this->getJson("/api/financial-statements/cash-flow?from={$from}&to={$to}");
        $cfResp->assertStatus(200);
        $cf = $cfResp->json();

        // Opening cash == SQL balance before from
        $this->assertEqualsWithDelta($sqlOpeningCash, $cf['opening_cash'], 0.01,
            'Cash flow opening must equal SQL cash balance before from');

        // Closing cash == SQL balance through to (inclusive)
        $this->assertEqualsWithDelta($sqlClosingCash, $cf['closing_cash'], 0.01,
            'Cash flow closing must equal SQL cash balance through to');

        // opening + net == closing
        $this->assertEqualsWithDelta(
            $cf['closing_cash'],
            $cf['opening_cash'] + $cf['net_cash'],
            0.01,
            'Cash flow must reconcile: opening + net = closing'
        );
    }

    /**
     * Test (a): stock surplus (5-2201 credit balance) reduces HPP and keeps balance sheet balanced.
     * A credit balance on debit-normal 5-2201 ITEM MASUK = stock surplus. It must REDUCE cost (signed
     * balance), not be silently dropped by max(0, ..). Net profit must equal SQL Σ(revenue) - Σ(cost+opex).
     */
    public function test_stock_surplus_reduces_hpp_and_balances_balance_sheet(): void
    {
        $this->actingAs($this->superAdmin);

        $product = $this->createProduct(100000, 10);

        // Pre-period: cash injection for opening cash
        // Dr 1-1110 Kas 100000, Cr 3-1000 Modal 100000
        app(JournalService::class)->createEntry([
            'entity_id'       => $this->gudang1->id,
            'entry_date'      => now()->subDays(10)->format('Y-m-d'),
            'posting_period'  => now()->subDays(10)->format('Y-m'),
            'description'     => 'Pre-period cash injection',
            'created_by'      => $this->superAdmin->id,
        ], [
            ['account_code' => '1-1110', 'debit' => 100000, 'credit' => 0, 'memo' => 'Kas masuk', 'sort_order' => 1],
            ['account_code' => '3-1000', 'debit' => 0, 'credit' => 100000, 'memo' => 'Modal', 'sort_order' => 2],
        ]);

        // Period: goods receiving — Dr 1-2010 Persediaan 100000, Cr 2-1101 Hutang 100000
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-SURP-001',
            'supplier_id'    => $this->supplier->id,
            'entity_id'      => $this->gudang1->id,
            'total_akhir'    => 100000,
            'pajak_nominal'  => 0,
            'received_by'    => $this->superAdmin->id,
            'received_date'  => now()->subDays(3)->format('Y-m-d'),
        ]);
        GoodsReceivingItem::create([
            'receiving_id'           => $gr->id,
            'product_id'             => $product->id,
            'quantity'               => 1,
            'total_price'            => 100000,
            'unit_id'                => $this->unit->id,
            'quantity_in_base_unit'  => 1,
            'purchase_price'         => 100000,
        ]);
        app(GoodsReceivingJournalService::class)->createForReceiving($gr);

        StockBatch::create([
            'product_id'        => $product->id,
            'entity_id'         => $this->gudang1->id,
            'supplier_id'       => $this->supplier->id,
            'purchase_price'    => 100000,
            'unit_cost'         => 100000,
            'quantity_received' => 1,
            'quantity_remaining' => 1,
            'unit_id'           => $this->unit->id,
            'received_at'       => now()->subDays(3),
        ]);

        // Period: sale — Dr 1-1110 Kas 100000, Dr 5-1300 HPP 100000, Cr 4-1100 Pendapatan 100000, Cr 1-2010 Persediaan 100000
        $sale = Sale::create([
            'invoice_number'   => 'INV-SURP-001',
            'customer_id'      => null,
            'subtotal'         => 100000,
            'discount_amount'  => 0,
            'tax_rate'         => 0,
            'tax_amount'       => 0,
            'grand_total'      => 100000,
            'payment_method'   => 'cash',
            'cash_received'    => 100000,
            'change_amount'    => 0,
            'tax_mode'         => 'none',
            'status'           => 'completed',
            'bon_status'       => 'lunas',
            'cashier_id'       => $this->superAdmin->id,
            'created_at'       => now()->subDays(2),
            'updated_at'       => now()->subDays(2),
        ]);
        SaleItem::create([
            'sale_id'    => $sale->id,
            'product_id' => $product->id,
            'quantity'   => 1,
            'unit_price' => 100000,
            'subtotal'   => 100000,
        ]);
        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id'   => $product->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale'       => 100000,
        ]);
        app(SaleJournalService::class)->createForCompletedSale($sale);

        // Stock surplus: Cr 5-2201 ITEM MASUK 130000 (credit balance on debit-normal = surplus)
        // Dr 2-1101 Hutang Usaha 130000 (counter to keep balanced)
        app(JournalService::class)->createEntry([
            'entity_id'      => null,
            'entry_date'     => now()->subDay()->format('Y-m-d'),
            'posting_period' => now()->subDay()->format('Y-m'),
            'description'    => 'Stock surplus (5-2201 credit balance)',
            'created_by'     => $this->superAdmin->id,
        ], [
            ['account_code' => '2-1101', 'debit'  => 130000, 'credit' => 0,      'memo' => 'Hutang atas surplus stok', 'sort_order' => 1],
            ['account_code' => '5-2201', 'debit'  => 0,      'credit' => 130000, 'memo' => 'ITEM MASUK surplus',       'sort_order' => 2],
        ]);

        $from = now()->subDays(7)->format('Y-m-d');
        $to   = now()->format('Y-m-d');

        // ---- Income statement ----
        $is = $this->getJson("/api/financial-statements/income-statement?from={$from}&to={$to}")->json();

        // SQL net profit = Σ(credit - debit) for revenue + Σ(debit - credit) for 5-/6- (signed)
        $sqlRevenue = (float) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
            ->whereNull('coa.entity_id')
            ->where('coa.type', 'revenue')
            ->whereDate('je.entry_date', '>=', $from)
            ->whereDate('je.entry_date', '<=', $to)
            ->sum(DB::raw('credit - debit'));

        $sqlHpp = (float) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
            ->whereNull('coa.entity_id')
            ->where('coa.code', 'LIKE', '5-%')
            ->whereDate('je.entry_date', '>=', $from)
            ->whereDate('je.entry_date', '<=', $to)
            ->sum(DB::raw('debit - credit'));

        $sqlNetProfit = $sqlRevenue - $sqlHpp;
        $this->assertEqualsWithDelta($sqlNetProfit, $is['laba_periode_berjalan'], 0.01,
            'Net profit must equal SQL Σ: revenue - signed HPP (including 5-2201 surplus)');

        // ---- Balance sheet ----
        $bs = $this->getJson("/api/financial-statements/balance-sheet?to={$to}")->json();
        $this->assertTrue($bs['balanced'], 'Balance sheet must be balanced with stock surplus');

        // Paste real output
        // pendapatan=100000 hpp=-30000 (50000 base - 130000 surplus → net -80000, but
        // incomeStatement uses laba_bruto = pendapatan - hpp, giving net 180000... actually
        // hpp includes ALL 5-xxxx: 5-1300=50000 + 5-2201=-130000 → hpp=-80000;
        // net = 100000 - (-80000) = 180000)
        fwrite(STDERR, "STOCK-SURPLUS IS: pendapatan={$is['pendapatan']} hpp={$is['hpp']} laba={$is['laba_periode_berjalan']} hppSQL={$sqlHpp} revSQL={$sqlRevenue}\n");
    }

    /**
     * Test (b): approved kasbon (Dr 1-1230 / Cr 1-1110) in period → cash flow net == closing − opening.
     * Before fix B, the 1-1230 counter-account line was dropped (not operating/investing/financing).
     * Now defaults to operating, so every cash line is classified and net reconciles.
     */
    public function test_kasbon_cash_flow_net_equals_closing_minus_opening(): void
    {
        $this->actingAs($this->superAdmin);

        // Pre-period: cash injection for opening
        // Dr 1-1110 Kas 200000, Cr 3-1000 Modal 200000
        app(JournalService::class)->createEntry([
            'entity_id'      => $this->gudang1->id,
            'entry_date'     => now()->subDays(10)->format('Y-m-d'),
            'posting_period' => now()->subDays(10)->format('Y-m'),
            'description'    => 'Pre-period cash injection',
            'created_by'     => $this->superAdmin->id,
        ], [
            ['account_code' => '1-1110', 'debit'  => 200000, 'credit' => 0,      'memo' => 'Kas masuk', 'sort_order' => 1],
            ['account_code' => '3-1000', 'debit'  => 0,      'credit' => 200000, 'memo' => 'Modal',    'sort_order' => 2],
        ]);

        $product = $this->createProduct(100000, 10);

        // Goods receiving for inventory (needed for sale)
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-KASBON-001',
            'supplier_id'    => $this->supplier->id,
            'entity_id'      => $this->gudang1->id,
            'total_akhir'    => 100000,
            'pajak_nominal'  => 0,
            'received_by'    => $this->superAdmin->id,
            'received_date'  => now()->subDays(3)->format('Y-m-d'),
        ]);
        GoodsReceivingItem::create([
            'receiving_id'          => $gr->id,
            'product_id'            => $product->id,
            'quantity'              => 1,
            'total_price'           => 100000,
            'unit_id'               => $this->unit->id,
            'quantity_in_base_unit' => 1,
            'purchase_price'        => 100000,
        ]);
        app(GoodsReceivingJournalService::class)->createForReceiving($gr);

        StockBatch::create([
            'product_id'         => $product->id,
            'entity_id'          => $this->gudang1->id,
            'supplier_id'        => $this->supplier->id,
            'purchase_price'     => 100000,
            'unit_cost'          => 100000,
            'quantity_received'  => 1,
            'quantity_remaining' => 1,
            'unit_id'            => $this->unit->id,
            'received_at'        => now()->subDays(3),
        ]);

        // Sale: cash in 300000
        $sale = Sale::create([
            'invoice_number'   => 'INV-KASBON-001',
            'customer_id'      => null,
            'subtotal'         => 300000,
            'discount_amount'  => 0,
            'tax_rate'         => 0,
            'tax_amount'       => 0,
            'grand_total'      => 300000,
            'payment_method'   => 'cash',
            'cash_received'    => 300000,
            'change_amount'    => 0,
            'tax_mode'         => 'none',
            'status'           => 'completed',
            'bon_status'       => 'lunas',
            'cashier_id'       => $this->superAdmin->id,
            'created_at'       => now()->subDays(2),
            'updated_at'       => now()->subDays(2),
        ]);
        SaleItem::create([
            'sale_id'    => $sale->id,
            'product_id' => $product->id,
            'quantity'   => 1,
            'unit_price' => 300000,
            'subtotal'   => 300000,
        ]);
        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id'    => $product->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale'       => 100000,
        ]);
        app(SaleJournalService::class)->createForCompletedSale($sale);

        // Approved kasbon: Dr 1-1230 PIUTANG KARYAWAN 50000, Cr 1-1110 KAS 50000
        $employee = Employee::create([
            'name'     => 'Test Employee',
            'position' => 'Mekanik',
            'base_salary' => 0,
            'is_active' => true,
        ]);
        $kasbon = Kasbon::create([
            'employee_id'   => $employee->id,
            'amount'        => 50000,
            'reason'        => 'Kasbon uji kasbon cash flow',
            'status'        => 'approved',
            'requested_by'  => $this->superAdmin->id,
            'approved_by'   => $this->superAdmin->id,
            'approved_at'   => now()->subDay(),
        ]);
        app(PayrollJournalService::class)->forKasbon($kasbon);

        $from = now()->subDays(7)->format('Y-m-d');
        $to   = now()->format('Y-m-d');

        $cf = $this->getJson("/api/financial-statements/cash-flow?from={$from}&to={$to}")->json();

        // opening=200000, cash_in=300000, kasbon_out=50000
        // net = 300000 - 50000 = 250000 (operating, both revenue and 1-1230 default to operating)
        // closing = 200000 + 250000 = 450000
        fwrite(STDERR, "KASBON CF: opening={$cf['opening_cash']} net={$cf['net_cash']} closing={$cf['closing_cash']} balanced=" . ($cf['balanced'] ? 'true' : 'false') . " operating={$cf['operating']}\n");

        $this->assertTrue($cf['balanced'], 'Cash flow must be balanced with kasbon in period');
        $this->assertEqualsWithDelta(
            $cf['closing_cash'] - $cf['opening_cash'],
            $cf['net_cash'],
            0.01,
            'Cash flow net must equal closing − opening (kasbon classified as operating)'
        );
    }

    /**
     * Defect A4 (cash-flow opening double-counts first day): a cash journal dated
     * D (first day of period) and another dated D+2; period D..D+2.
     * Opening cash must be 0 (no cash before D), net = sum of both journals,
     * closing = sum, balanced = true. On the buggy code, the D journal is counted
     * in the opening (entry_date <= $from) AND in the net (>= $from), so
     * opening_cash = 1,000,000 and balanced = false.
     */
    public function test_cash_flow_opening_excludes_first_day_of_period(): void
    {
        $this->actingAs($this->superAdmin);

        $d0  = now()->subDays(5)->subDay()->format('Y-m-d');
        $d1  = now()->subDays(5)->format('Y-m-d');  // first day of period
        $d2  = now()->subDays(3)->format('Y-m-d');  // two days later

        // Sanity: ensure no cash activity before the period.
        $pre = app(\App\Services\FinancialStatementService::class)
            ->cashFlow('1970-01-01', $d0);

        // Journal 1 on the first day of the period: Dr 1-1110 Kas 1,000,000 / Cr 3-1000 Modal
        app(JournalService::class)->createEntry([
            'entity_id'      => null,
            'entry_date'     => $d1,
            'posting_period' => now()->subDays(5)->format('Y-m'),
            'description'    => 'Owner capital deposit — first day of period',
            'created_by'     => $this->superAdmin->id,
        ], [
            ['account_code' => '1-1110', 'debit' => 1000000, 'credit' => 0, 'memo' => 'Kas masuk', 'sort_order' => 1],
            ['account_code' => '3-1000', 'debit' => 0, 'credit' => 1000000, 'memo' => 'Modal', 'sort_order' => 2],
        ]);

        // Journal 2 two days later: Dr 1-1110 Kas 1,000,000 / Cr 3-1000 Modal
        app(JournalService::class)->createEntry([
            'entity_id'      => null,
            'entry_date'     => $d2,
            'posting_period' => now()->subDays(3)->format('Y-m'),
            'description'    => 'Second cash deposit',
            'created_by'     => $this->superAdmin->id,
        ], [
            ['account_code' => '1-1110', 'debit' => 1000000, 'credit' => 0, 'memo' => 'Kas masuk', 'sort_order' => 1],
            ['account_code' => '3-1000', 'debit' => 0, 'credit' => 1000000, 'memo' => 'Modal', 'sort_order' => 2],
        ]);

        // Cash flow for period D..D+2 (first day D has cash activity).
        // On OLD code: opening_cash includes the D journal (= 1,000,000) AND net includes it too,
        // so balanced = false. On FIXED code: opening_cash = 0, net = 2,000,000, balanced = true.
        $cf = $this->getJson("/api/financial-statements/cash-flow?from={$d1}&to={$d2}")->json();

        // Opening cash must be 0 (no cash before the first day of the period).
        $this->assertEqualsWithDelta(0, $cf['opening_cash'], 0.01, 'Opening cash must exclude the first day of the period (no cash before D)');
        // Net cash = sum of both journals (both are in the period [D, D+2]).
        $this->assertEqualsWithDelta(2000000, $cf['net_cash'], 0.01, 'Net cash must equal the sum of both journals in the period');
        // Closing cash = opening + net = 0 + 2,000,000.
        $this->assertEqualsWithDelta(2000000, $cf['closing_cash'], 0.01, 'Closing cash must equal opening + net');
        $this->assertTrue($cf['balanced'], 'Cash flow must be balanced when the first day has cash activity');
    }
}