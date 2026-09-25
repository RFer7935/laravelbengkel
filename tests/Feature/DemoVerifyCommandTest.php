<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use App\Services\JournalService;
use Carbon\Carbon;
use Database\Seeders\BrandSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\EntitySeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\RackLocationSeeder;
use Database\Seeders\SupplierSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Tests for demo:verify command.
 * Tests dir .gitignored; git add -f required.
 */
class DemoVerifyCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(EntitySeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(CategorySeeder::class);
        $this->seed(BrandSeeder::class);
        $this->seed(UnitSeeder::class);
        $this->seed(RackLocationSeeder::class);
        $this->seed(SupplierSeeder::class);
    }

    protected function kasir(): User
    {
        $role = Role::where('name', 'kasir')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    protected function superAdmin(): User
    {
        $role = Role::where('name', 'super_admin')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    // (a) Empty DB → exit 0
    public function test_empty_db_returns_zero(): void
    {
        $this->artisan('demo:verify')
            ->assertExitCode(0);
    }

    // (b) Balanced capital journal → exit 0
    public function test_balanced_capital_journal_returns_zero(): void
    {
        $this->actingAs($this->kasir());

        $journalService = app(JournalService::class);
        $entityId = Entity::first()->id;

        // Create balanced capital journal on a single day
        Carbon::setTestNow('2026-07-01 10:00:00');

        $journalService->createEntry(
            [
                'entry_date' => Carbon::today(),
                'posting_period' => '2026-07',
                'entity_id' => $entityId,
                'description' => 'Owner capital deposit',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 1000000],
                ['account_code' => '3-1000', 'credit' => 1000000],
            ]
        );

        $this->artisan('demo:verify')
            ->assertExitCode(0);
    }

    // (c) Unbalanced journal line (inserted directly) → exit 1 with "FAIL" for check 1
    public function test_unbalanced_journal_returns_one(): void
    {
        $this->actingAs($this->kasir());

        $journalService = app(JournalService::class);
        $entityId = Entity::first()->id;

        // First create a balanced journal via JournalService
        Carbon::setTestNow('2026-07-01 10:00:00');
        $journal = $journalService->createEntry(
            [
                'entry_date' => Carbon::today(),
                'posting_period' => '2026-07',
                'entity_id' => $entityId,
                'description' => 'Balanced test journal',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 500000],
                ['account_code' => '3-1000', 'credit' => 500000],
            ]
        );

        // Insert ONE extra journal_line directly to unbalance the entry
        $coa3100 = ChartOfAccount::where('code', '3-1000')->first();
        DB::table('journal_lines')->insert([
            'journal_entry_id' => $journal->id,
            'account_id' => $coa3100->id,
            'debit' => 0,
            'credit' => 300000, // Extra credit unbalances
            'memo' => 'Extra line to unbalance',
            'sort_order' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('demo:verify')
            ->assertExitCode(1)
            ->expectsOutputToContain('FAIL check1-balance');
    }

    // (d) Journal line on 3-9000 → exit 1 (check 5)
    public function test_journal_line_on_39000_returns_one(): void
    {
        $this->actingAs($this->superAdmin());

        $journalService = app(JournalService::class);
        $entityId = Entity::first()->id;

        Carbon::setTestNow('2026-07-01 10:00:00');

        // Create balanced journal with a line on 3-9000
        $journalService->createEntry(
            [
                'entry_date' => Carbon::today(),
                'posting_period' => '2026-07',
                'entity_id' => $entityId,
                'description' => 'Test with 3-9000 line',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 10000],
                ['account_code' => '3-9000', 'credit' => 10000],
            ]
        );

        $this->artisan('demo:verify')
            ->assertExitCode(1)
            ->expectsOutputToContain('FAIL check5-no-39000');
    }

    // (e) Stock batch with quantity × cost but no inventory journal → exit 1 (check 2)
    public function test_stock_value_mismatch_returns_one(): void
    {
        $this->actingAs($this->kasir());

        $entityId = Entity::first()->id;
        $category = \App\Models\Category::first();
        $brand = \App\Models\Brand::first();
        $unit = \App\Models\Unit::first();
        $rack = \App\Models\RackLocation::first();
        $supplier = \App\Models\Supplier::first();

        $product = \App\Models\Product::create([
            'sku' => 'TEST-E5-' . uniqid(),
            'name' => 'Test Product E5',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $unit->id,
            'rack_location_id' => $rack->id,
            'price_tier_1' => 10000,
            'price_tier_2' => 10000,
            'price_tier_3' => 10000,
            'price_tier_4' => 10000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);

        // Insert stock batch directly (no inventory journal created)
        DB::table('stock_batches')->insert([
            'product_id' => $product->id,
            'entity_id' => $entityId,
            'supplier_id' => $supplier->id,
            'purchase_price' => 1000,
            'quantity_remaining' => 2,
            'quantity_received' => 2,
            'unit_cost' => 1000,
            'unit_id' => $product->base_unit_id,
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Stock value = 2 * 1000 = 2000, but no inventory journal (1-2010 ledger balance = 0)
        // This violates check 2

        $this->artisan('demo:verify')
            ->assertExitCode(1)
            ->expectsOutputToContain('FAIL check2-inventory-value');
    }

    // (f) Credit to 1-1110 larger than debits on one day → exit 1 (check 3)
    public function test_negative_cash_balance_returns_one(): void
    {
        $this->actingAs($this->superAdmin());

        $journalService = app(JournalService::class);
        $entityId = Entity::first()->id;

        // First, create a capital journal giving 100000 to cash
        Carbon::setTestNow('2026-07-01 09:00:00');
        $journalService->createEntry(
            [
                'entry_date' => Carbon::today(),
                'posting_period' => '2026-07',
                'entity_id' => $entityId,
                'description' => 'Capital deposit',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 100000],
                ['account_code' => '3-1000', 'credit' => 100000],
            ]
        );

        // Now create a journal on the same day that over-credits 1-1110
        // This makes the running balance negative
        Carbon::setTestNow('2026-07-01 14:00:00');

        // Create entry directly to bypass JournalService for the negative cash case
        $entryId = DB::table('journal_entries')->insertGetId([
            'entry_number' => 'JRN-TEST-NEGL',
            'entry_date' => '2026-07-01',
            'entity_id' => $entityId,
            'posting_period' => '2026-07',
            'description' => 'Over-credit cash test',
            'created_by' => User::first()->id,
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashCoaId = ChartOfAccount::where('code', '1-1110')->value('id');
        $expenseCoaId = ChartOfAccount::where('code', '6-1100')->value('id');

        // Debit: expense (balanced)
        DB::table('journal_lines')->insert([
            'journal_entry_id' => $entryId,
            'account_id' => $expenseCoaId,
            'debit' => 200000,
            'credit' => 0,
            'memo' => 'Test expense',
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // Credit: cash (over-credits 1-1110: total credit 200000 > previous debit 100000)
        DB::table('journal_lines')->insert([
            'journal_entry_id' => $entryId,
            'account_id' => $cashCoaId,
            'debit' => 0,
            'credit' => 200000,
            'memo' => 'Over-credit to cash',
            'sort_order' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('demo:verify')
            ->assertExitCode(1)
            ->expectsOutputToContain('FAIL check3b-negative-cash');
    }

    // (g) goods_receiving WITH matching journal → check4-goods_receivings PASS
    public function test_goods_receiving_with_journal_passes_check4(): void
    {
        $this->actingAs($this->kasir());

        $entityId = Entity::first()->id;
        $supplier = \App\Models\Supplier::first();

        // Create goods_receiving row
        $receivingId = DB::table('goods_receivings')->insertGetId([
            'receipt_number' => 'RCV-TEST-01',
            'entity_id' => $entityId,
            'supplier_id' => $supplier->id,
            'received_by' => User::first()->id,
            'received_date' => '2026-07-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Create a balanced journal linked to it via reference_type/reference_id
        $journalService = app(JournalService::class);
        $journalService->createEntry(
            [
                'entry_date' => '2026-07-01',
                'posting_period' => '2026-07',
                'entity_id' => $entityId,
                'reference_type' => 'App\Models\GoodsReceiving',
                'reference_id' => $receivingId,
                'description' => 'Test receiving journal',
            ],
            [
                ['account_code' => '1-2010', 'debit' => 50000],
                ['account_code' => '2-1101', 'credit' => 50000],
            ]
        );

        // check4-goods_receivings should show PASS (1 doc has matching journal)
        $this->artisan('demo:verify')
            ->expectsOutputToContain('PASS check4-goods_receivings: missing=0 of 1');
    }

    // (h) goods_receiving WITHOUT journal → exit 1, "FAIL check4-goods_receivings: missing=1"
    public function test_goods_receiving_without_journal_fails_check4(): void
    {
        $this->actingAs($this->superAdmin());

        $entityId = Entity::first()->id;
        $supplier = \App\Models\Supplier::first();

        // Create goods_receiving WITHOUT any journal
        DB::table('goods_receivings')->insertGetId([
            'receipt_number' => 'RCV-TEST-NO-JRN',
            'entity_id' => $entityId,
            'supplier_id' => $supplier->id,
            'received_by' => User::first()->id,
            'received_date' => '2026-07-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('demo:verify')
            ->assertExitCode(1)
            ->expectsOutputToContain('FAIL check4-goods_receivings: missing=1 of 1');
    }

    // (i) approved expense without journal → FAIL check4-approved_expenses;
    //     pending expense without journal → not counted
    public function test_approved_expense_without_journal_fails_check4(): void
    {
        $this->actingAs($this->superAdmin());

        $entityId = Entity::first()->id;
        $userId = User::first()->id;

        // Approved expense without journal → should be counted as missing
        DB::table('expenses')->insert([
            'entity_id' => $entityId,
            'description' => 'Approved expense no journal',
            'category' => 'ATK',
            'amount' => 50000,
            'allocation_type' => 'Andi',
            'status' => 'approved',
            'expense_date' => '2026-07-01',
            'created_by' => $userId,
            'approved_by' => $userId,
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Pending expense without journal → should NOT be counted (status != approved)
        DB::table('expenses')->insert([
            'entity_id' => $entityId,
            'description' => 'Pending expense no journal',
            'category' => 'ATK',
            'amount' => 30000,
            'allocation_type' => 'Andi',
            'status' => 'pending',
            'expense_date' => '2026-07-01',
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

         $this->artisan('demo:verify')
            ->assertExitCode(1)
            ->expectsOutputToContain('FAIL check4-approved_expenses: missing=1 of 1');
    }

    // (j) Voided sale with BOTH original JE (ref=Sale) AND reversal JE (ref=JournalEntry, ref_id=original JE id)
    //     → PASS check4-voided_sales_reverse: missing=0 of 1
    public function test_voided_sale_with_reversal_journal_passes_check4(): void
    {
        $this->actingAs($this->superAdmin());

        $entityId = Entity::first()->id;
        $journalService = app(JournalService::class);
        Carbon::setTestNow('2026-07-01 10:00:00');

        // Create a customer first (FK constraint)
        $customerId = DB::table('customers')->insertGetId([
            'name' => 'Pelanggan Void Test',
            'phone' => '08123456789',
            'address' => 'Test',
            'business_type' => 'retail',
            'price_tier' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cashierId = User::first()->id;

        // Create a sale, mark voided
        $saleId = DB::table('sales')->insertGetId([
            'invoice_number' => 'INV-TEST-VOID',
            'customer_id' => $customerId,
            'cashier_id' => $cashierId,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_mode' => 'none',
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'status' => 'voided',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Original sale journal: reference_type = App\Models\Sale, reference_id = $saleId
        $origJournal = $journalService->createEntry(
            [
                'entry_date' => '2026-07-01',
                'posting_period' => '2026-07',
                'entity_id' => $entityId,
                'reference_type' => 'App\Models\Sale',
                'reference_id' => $saleId,
                'description' => 'Sale journal',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 100000],
                ['account_code' => '4-1000', 'credit' => 100000],
            ]
        );

        // Reversal journal: reference_type = App\Models\JournalEntry, reference_id = $origJournal->id
        $journalService->createEntry(
            [
                'entry_date' => '2026-07-01',
                'posting_period' => '2026-07',
                'entity_id' => $entityId,
                'reference_type' => 'App\Models\JournalEntry',
                'reference_id' => $origJournal->id,
                'description' => 'Void (reverse) ...',
            ],
            [
                ['account_code' => '4-1000', 'debit' => 100000],
                ['account_code' => '1-1110', 'credit' => 100000],
            ]
        );

        $this->artisan('demo:verify')
            ->expectsOutputToContain('PASS check4-voided_sales_reverse: missing=0 of 1');
    }

    // (k) Voided sale with ONLY the original journal (no reversal) → exit 1 + "FAIL check4-voided_sales_reverse: missing=1 of 1"
    public function test_voided_sale_without_reversal_journal_fails_check4(): void
    {
        $this->actingAs($this->superAdmin());

        $entityId = Entity::first()->id;
        $journalService = app(JournalService::class);
        Carbon::setTestNow('2026-07-01 10:00:00');

        // Create a customer first (FK constraint)
        $customerId = DB::table('customers')->insertGetId([
            'name' => 'Pelanggan Void Test 2',
            'phone' => '08123456790',
            'address' => 'Test',
            'business_type' => 'retail',
            'price_tier' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cashierId = User::first()->id;

        // Create a sale marked voided, with only the original journal (no reversal)
        $saleId = DB::table('sales')->insertGetId([
            'invoice_number' => 'INV-TEST-VOID2',
            'customer_id' => $customerId,
            'cashier_id' => $cashierId,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_mode' => 'none',
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'status' => 'voided',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Original sale journal only — no reversal journal
        $journalService->createEntry(
            [
                'entry_date' => '2026-07-01',
                'posting_period' => '2026-07',
                'entity_id' => $entityId,
                'reference_type' => 'App\Models\Sale',
                'reference_id' => $saleId,
                'description' => 'Sale journal (voided, no reversal)',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 100000],
                ['account_code' => '4-1000', 'credit' => 100000],
            ]
        );

        $this->artisan('demo:verify')
            ->assertExitCode(1)
            ->expectsOutputToContain('FAIL check4-voided_sales_reverse: missing=1 of 1');
    }
}