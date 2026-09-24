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
use App\Models\JournalLine;
use App\Models\Expense;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Services\SaleJournalService;
use App\Services\GoodsReceivingJournalService;
use App\Services\ExpenseJournalService;
use App\Services\LedgerBalanceService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Tests for ledger reports read from journal_entries + journal_lines.
 * tests dir is in .gitignore; git add -f required.
 */
class LedgerReportsFromJournalTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $gudang1;
    protected Entity $gudang2;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed company-level accounts
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->gudang1 = Entity::create(['name' => 'Gudang A', 'is_active' => true]);
        $this->gudang2 = Entity::create(['name' => 'Gudang B', 'is_active' => true]);

        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $this->saleJournalService = app(SaleJournalService::class);
        $this->grJournalService = app(GoodsReceivingJournalService::class);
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

    protected function createServiceProduct(float $price, string $type = 'service'): Product
    {
        return $this->createProduct($price, 0, $type);
    }

    /**
     * Test: After a sale + receiving + expense approval, trial balance
     * totals debit == credit and each account balance equals Σ journal lines.
     */
    public function test_trial_balance_totals_debit_equals_credit_after_journal_entries()
    {
        // 1. Create a product and goods receiving (creates journal: Dr 1-2010, Cr 2-1101)
        $product = $this->createProduct(100000, 5);
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-TEST-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->gudang1->id,
            'warehouse_id' => null,
            'total_akhir' => 500000,
            'pajak_nominal' => 0,
            'received_by' => $this->user->id,
            'received_date' => now()->subDays(5),
        ]);

        $item = GoodsReceivingItem::create([
            'receiving_id' => $gr->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'total_price' => 500000,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 5,
            'purchase_price' => 100000,
        ]);

        $journal = $this->grJournalService->createForReceiving($gr);
        $this->assertNotNull($journal, 'Goods receiving should create a journal');

        // 2. Create a sale (creates journal: Dr 1-1110, Dr 5-1300, Cr 4-1100, Cr 1-2010)
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->gudang1->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 100000,
            'unit_cost' => 100000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDays(5),
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-TEST-001',
            'customer_id' => null,
            'subtotal' => 300000,
            'discount_amount' => 0,
            'tax_rate' => 11,
            'tax_amount' => 33000,
            'grand_total' => 333000,
            'payment_method' => 'cash',
            'cash_received' => 333000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_price' => 100000,
            'subtotal' => 300000,
        ]);

        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $product->stockBatches()->first()->id,
            'quantity_deducted' => 3,
            'hpp_at_sale' => 100000,
        ]);

        $saleJournal = $this->saleJournalService->createForCompletedSale($sale);
        $this->assertNotNull($saleJournal, 'Sale should create a journal');

        // 3. Create an expense approval (creates journal: Dr 6-4002, Cr 1-1110)
        $expense = Expense::create([
            'description' => 'Test expense',
            'category' => 'Kebersihan',
            'amount' => 50000,
            'entity_id' => $this->gudang1->id,
            'expense_date' => now()->subDays(2),
            'status' => 'approved',
            'allocation_type' => 'entity',
            'created_by' => $this->user->id,
        ]);

        $expenseJournal = $this->expenseJournalService->createForApproval($expense);
        $this->assertNotNull($expenseJournal, 'Approved expense should create a journal');

        // Now test the trial balance
        $response = $this->getJson('/api/accounting/trial-balance');
        $response->assertStatus(200);

        $data = $response->json();

        // Verify balanced: total debit == total credit
        $totalDebit = $data['consolidated']['total_debit'];
        $totalCredit = $data['consolidated']['total_credit'];

        $this->assertEqualsWithDelta(0, $totalDebit - $totalCredit, 0.01,
            "Trial balance should be balanced: debit={$totalDebit}, credit={$totalCredit}");

        $this->assertTrue($data['consolidated']['is_balanced'], 'is_balanced should be true');

        // Verify each account equals Σ journal lines (direct DB query)
        $this->verifyAccountBalancesFromJournals();
    }

    /**
     * Helper: Verify each account balance equals sum of journal_lines.
     */
    protected function verifyAccountBalancesFromJournals(): void
    {
        $service = app(LedgerBalanceService::class);
        $accounts = $service->balances(null, null, null)['accounts'];

        foreach ($accounts as $account) {
            $expectedDebitCredit = DB::table('journal_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
                ->where('chart_of_accounts.code', $account['code'])
                ->whereNull('chart_of_accounts.entity_id')
                ->select(
                    DB::raw('COALESCE(SUM(journal_lines.debit), 0) as debit'),
                    DB::raw('COALESCE(SUM(journal_lines.credit), 0) as credit')
                )
                ->first();

            $isDebit = $account['normal_balance'] === 'debit';
            $expectedBalance = $isDebit
                ? ((float) $expectedDebitCredit->debit - (float) $expectedDebitCredit->credit)
                : ((float) $expectedDebitCredit->credit - (float) $expectedDebitCredit->debit);
            $expectedBalance = max(0, $expectedBalance);

            $this->assertEqualsWithDelta(
                $expectedBalance, $account['balance'], 0.01,
                "Account {$account['code']} balance mismatch"
            );
        }
    }

    /**
     * Test: Date range excludes entries outside the period.
     */
    public function test_date_range_excludes_entries_outside()
    {
        // Create journal entries outside the current month
        $product = $this->createProduct(100000, 5);

        // Creating a goods receiving with past date
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-OLD-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->gudang1->id,
            'total_akhir' => 300000,
            'received_by' => $this->user->id,
            'received_date' => '2024-01-15', // OLD date
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $gr->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'total_price' => 300000,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 3,
            'purchase_price' => 100000,
        ]);

        $this->grJournalService->createForReceiving($gr);

        // Create a journal entry in current month (via sale)
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->gudang1->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 100000,
            'unit_cost' => 100000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        $serviceProduct = $this->createServiceProduct(50000);
        $sale = Sale::create([
            'invoice_number' => 'INV-CURRENT',
            'subtotal' => 50000,
            'tax_amount' => 0,
            'grand_total' => 50000,
            'payment_method' => 'cash',
            'cash_received' => 50000,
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

        // Request current month
        $currentMonth = now()->month;
        $currentYear = now()->year;

        $response = $this->getJson("/api/accounting/trial-balance?month={$currentMonth}&year={$currentYear}");
        $response->assertStatus(200);

        $data = $response->json();

        // Verify 1-1110 (Kas) reflects only current month (sale), not old entries
        // Old entries from January 2024 should not appear
        $kasAccounts = collect($data['consolidated']['accounts'])
            ->filter(fn($a) => $a['code'] === '1-1110');

        foreach ($kasAccounts as $kasAccount) {
            // Balance should be from current sale only (≈50000), not including old GR entries
            $this->assertEqualsWithDelta(50000, $kasAccount['balance'], 1,
                "Kas balance should only include current month entries, not historical");
        }
    }

    /**
     * Test: General ledger running balance ends at the trial-balance balance.
     */
    public function test_general_ledger_running_balance_ends_at_trial_balance_balance()
    {
        // Create transaction journals
        $product = $this->createProduct(100000, 5);

        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-GL-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->gudang1->id,
            'total_akhir' => 200000,
            'received_by' => $this->user->id,
            'received_date' => now(),
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $gr->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'total_price' => 200000,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 2,
            'purchase_price' => 100000,
        ]);

        $this->grJournalService->createForReceiving($gr);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->gudang1->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 100000,
            'unit_cost' => 100000,
            'quantity_received' => 2,
            'quantity_remaining' => 2,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        $serviceProduct = $this->createServiceProduct(80000);
        $sale = Sale::create([
            'invoice_number' => 'INV-GL',
            'subtotal' => 80000,
            'tax_amount' => 0,
            'grand_total' => 80000,
            'payment_method' => 'cash',
            'cash_received' => 80000,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $serviceProduct->id,
            'quantity' => 1,
            'unit_price' => 80000,
            'subtotal' => 80000,
        ]);

        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $product->stockBatches()->first()->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 100000,
        ]);

        $this->saleJournalService->createForCompletedSale($sale);

        // Get trial balance for 1-1110 (Kas Kecil)
        $trialBalanceResponse = $this->getJson('/api/accounting/trial-balance');
        $trialBalance = $trialBalanceResponse->json();

        $trialBalanceKas = collect($trialBalance['consolidated']['accounts'])
            ->first(fn($a) => $a['code'] === '1-1110');

        $this->assertNotNull($trialBalanceKas, 'Kas account should exist in trial balance');
        $this->assertArrayHasKey('balance', $trialBalanceKas, 'Trial balance account should have balance key');

        // Get general ledger for 1-1110
        $account = \App\Models\ChartOfAccount::where('code', '1-1110')->first();
        $generalLedgerResponse = $this->getJson('/api/accounting/general-ledger?account_id=' . $account->id);
        $generalLedgerResponse->assertStatus(200);
        $generalLedger = $generalLedgerResponse->json();

        $this->assertArrayHasKey('balance', $generalLedger, 'General ledger should have balance key');

        $this->assertEqualsWithDelta(
            $trialBalanceKas['balance'], $generalLedger['balance'], 0.01,
            "General ledger final balance should equal trial balance balance"
        );

        // Verify running balance ends at the same value
        $lastEntryBalance = null;
        foreach ($generalLedger['entries'] as $entry) {
            $lastEntryBalance = $entry['running_balance'];
        }

        if ($lastEntryBalance !== null) {
            $this->assertEqualsWithDelta(
                $trialBalanceKas['balance'], $lastEntryBalance, 0.01,
                "Last entry running balance should equal trial balance balance"
            );
        }
    }

    /**
     * Test: internal_breakdown for one entity only includes entries with that entity_id.
     */
    public function test_internal_breakdown_only_includes_own_entity_entries()
    {
        // Create journals in multiple entities
        $product = $this->createProduct(100000, 5);

        // Goods receiving in gudang1
        $gr1 = GoodsReceiving::create([
            'receipt_number' => 'GR-GB-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->gudang1->id,
            'total_akhir' => 300000,
            'received_by' => $this->user->id,
            'received_date' => now(),
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $gr1->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'total_price' => 300000,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 3,
            'purchase_price' => 100000,
        ]);

        $this->grJournalService->createForReceiving($gr1);

        // Goods receiving in gudang2
        $gr2 = GoodsReceiving::create([
            'receipt_number' => 'GR-GB-002',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->gudang2->id,
            'total_akhir' => 400000,
            'received_by' => $this->user->id,
            'received_date' => now(),
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $gr2->id,
            'product_id' => $product->id,
            'quantity' => 4,
            'total_price' => 400000,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 4,
            'purchase_price' => 100000,
        ]);

        $this->grJournalService->createForReceiving($gr2);

        // Request trial balance with entity_id = gudang1
        $response = $this->getJson('/api/accounting/trial-balance?entity_id=' . $this->gudang1->id);
        $response->assertStatus(200);

        $data = $response->json();

        // Verify scope is internal
        $this->assertEquals('internal', $data['scope']);

        // Verify internal_breakdown only has 1 entry (gudang1)
        $this->assertCount(1, $data['internal_breakdown']);
        $this->assertEquals($this->gudang1->id, $data['internal_breakdown'][0]['entity_id']);

        // Verify balances only include gudang1's journals
        // 1-2010 Debit should be 300000 (from gr1), not 700000 (from both gr1 and gr2)
        $persediaan1 = collect($data['internal_breakdown'][0]['accounts'])
            ->first(fn($a) => $a['code'] === '1-2010');

        $this->assertNotNull($persediaan1);
        $this->assertEqualsWithDelta(300000, $persediaan1['balance'], 1,
            'Persediaan 1-2010 should only show gudang1 entries');
    }
}