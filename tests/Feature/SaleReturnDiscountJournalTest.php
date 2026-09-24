<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesReturn;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Category;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Tests for sale with %-discount item and return journal correctness.
 * tests dir .gitignored; git add -f required.
 */
class SaleReturnDiscountJournalTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create(['role_id' => Role::where('name', 'kasir')->value('id')]);
        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama', 'type' => 'warehouse']);

        $this->product = $this->createProduct(155000); // price_tier_1 = 155000
    }

    protected function createProduct(float $price): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs', 'abbreviation' => 'P']);

        $product = Product::create([
            'name' => 'Product Discount Test ' . uniqid(),
            'sku' => 'SKU-DISC-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'price_tier_1' => $price,
            'price_tier_2' => $price,
            'price_tier_3' => $price,
            'price_tier_4' => $price,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => null,
            'purchase_price' => round($price / 1.1, 2),
            'unit_cost' => round($price / 1.1, 2),
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    /**
     * Test (a): Sale with 5% item discount, then return 1 unit.
     * Journal should have Dr 4-1600 = 147,250 (net value), Dr 2-4110, Cr cash, balanced.
     */
    public function test_return_journal_after_item_discount_has_revenue_and_tax_lines(): void
    {
        $this->actingAs($this->user);

        // POST /api/sales with 5% item discount
        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                    'discount_amount' => 5,       // 5%
                    'discount_type' => 'percentage',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 163448,
            'bon_status' => 'lunas',
        ]);

        $response->assertCreated();
        $sale = Sale::find($response->json('data.id'));
        $saleItem = SaleItem::where('sale_id', $sale->id)->first();

        // Assert discount_type stored as 'fixed' (item 6b)
        $this->assertEquals('fixed', $saleItem->discount_type, 'discount_type must be stored as fixed');
        $this->assertEquals(7750, $saleItem->discount_amount, 'discount_amount must be rupiah (155000 * 5% = 7750)');

        // Verify sale has journal
        $saleJournal = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->first();
        $this->assertNotNull($saleJournal, 'Sale must have a journal entry');

        // Clear the sale's HPP values to simplify; test return independently
        // Actually we need to test return, let's just check the return.

        // POST /api/returns 1 unit
        $returnResponse = $this->postJson('/api/returns', [
            'sale_id' => $sale->id,
            'returns' => [
                ['sale_item_id' => $saleItem->id, 'quantity' => 1],
            ],
            'reason' => 'Test return with discount',
        ]);

        $returnResponse->assertCreated();
        $returnId = $returnResponse->json('data.return.id');
        $journalId = $returnResponse->json('data.journal_entry_id');

        // Assert return journal exists
        $returnJournal = JournalEntry::find($journalId);
        $this->assertNotNull($returnJournal);

        // Check journal lines
        $lines = $returnJournal->lines()->with('account')->get();

        $line41600 = $lines->firstWhere('account.code', '4-1600');
        $line24110 = $lines->firstWhere('account.code', '2-4110');
        $line1110 = $lines->firstWhere('account.code', '1-1110');

        // Dr 4-1600 = 147,250 (net value after 5% discount)
        $this->assertNotNull($line41600, 'Journal must have 4-1600 line');
        $this->assertEqualsWithDelta(147250.00, (float) $line41600->debit, 0.01,
            "4-1600 debit should be 147,250 (net value after discount)");

        // Dr 2-4110 = 16,197.50 (11% of 147,250)
        $this->assertNotNull($line24110, 'Journal must have 2-4110 line');
        $this->assertEqualsWithDelta(16197.50, (float) $line24110->debit, 0.01,
            "2-4110 debit should be 16,197.50 (11% tax)");

        // Cr 1-1110 = 163,447.50 (sum of sales + tax)
        $this->assertNotNull($line1110, 'Journal must have cash credit line');
        $this->assertEqualsWithDelta(163447.50, (float) $line1110->credit, 0.01,
            "Cash credit should be 163,447.50");

        // Assert balanced
        $totalDebit = $lines->sum('debit');
        $totalCredit = $lines->sum('credit');
        $this->assertEqualsWithDelta(0, $totalDebit - $totalCredit, 0.01,
            "Journal must be balanced");
    }

    /**
     * Test (c): Repair command on a return whose journal lacks 4-1600.
     * Posts exactly one correction entry and is idempotent on second run.
     */
    public function test_repair_command_posts_correction_for_missing_revenue_line(): void
    {
        $this->actingAs($this->user);

        // Create sale and return via API (which now creates correct journal)
        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                    'discount_amount' => 5,
                    'discount_type' => 'percentage',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 163448,
            'bon_status' => 'lunas',
        ]);
        $response->assertCreated();

        $sale = Sale::find($response->json('data.id'));
        $saleItem = SaleItem::where('sale_id', $sale->id)->first();

        // Create return
        $returnResponse = $this->postJson('/api/returns', [
            'sale_id' => $sale->id,
            'returns' => [['sale_item_id' => $saleItem->id, 'quantity' => 1]],
            'reason' => 'Test return',
        ]);
        $returnResponse->assertCreated();

        $returnJournal = JournalEntry::where('reference_type', SalesReturn::class)
            ->where('reference_id', $returnResponse->json('data.return.id'))
            ->first();

        $this->assertNotNull($returnJournal, 'Return must have a journal entry');

        // Simulate the bug: DELETE the 4-1600 line from the journal
        $returAccount = ChartOfAccount::where('code', '4-1600')->first();
        JournalLine::where('journal_entry_id', $returnJournal->id)
            ->where('account_id', $returAccount->id)
            ->delete();

        // Verify 4-1600 line is gone
        $has41600 = JournalLine::where('journal_entry_id', $returnJournal->id)
            ->where('account_id', $returAccount->id)
            ->exists();
        $this->assertFalse($has41600, '4-1600 line should be deleted to simulate bug');

        // Count correction entries before
        $correctionCountBefore = JournalEntry::where('reference_type', JournalEntry::class)
            ->where('reference_id', $returnJournal->id)
            ->count();
        $this->assertEquals(0, $correctionCountBefore, 'No correction exists yet');

        // Run repair command (non-dry-run)
        $this->artisan('returns:repair-journal')
            ->assertSuccessful();

        // Verify correction was created
        $correctionCountAfter = JournalEntry::where('reference_type', JournalEntry::class)
            ->where('reference_id', $returnJournal->id)
            ->count();
        $this->assertEquals(1, $correctionCountAfter, 'Exactly one correction should be created');

        // Verify correction journal lines
        $correctionJournal = JournalEntry::where('reference_type', JournalEntry::class)
            ->where('reference_id', $returnJournal->id)
            ->first();

        $correctionLines = $correctionJournal->lines()->with('account')->get();
        $correction41600 = $correctionLines->firstWhere('account.code', '4-1600');

        $this->assertNotNull($correction41600, 'Correction must have 4-1600 line');
        $this->assertEqualsWithDelta(147250.00, (float) $correction41600->debit, 0.01);

        // Idempotent: run again, should not add another correction
        $this->artisan('returns:repair-journal')
            ->assertSuccessful();

        $finalCount = JournalEntry::where('reference_type', JournalEntry::class)
            ->where('reference_id', $returnJournal->id)
            ->count();
        $this->assertEquals(1, $finalCount, 'Correction should still be exactly one after second run');
    }

    /**
     * Test (d): --dry-run writes nothing (no new journal entries).
     */
    public function test_repair_command_dry_run_writes_nothing(): void
    {
        $this->actingAs($this->user);

        // Create a separate sale and return
        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                    'discount_amount' => 5,
                    'discount_type' => 'percentage',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 163448,
            'bon_status' => 'lunas',
        ]);
        $response->assertCreated();

        $sale = Sale::find($response->json('data.id'));
        $saleItem = SaleItem::where('sale_id', $sale->id)->first();

        $returnResponse = $this->postJson('/api/returns', [
            'sale_id' => $sale->id,
            'returns' => [['sale_item_id' => $saleItem->id, 'quantity' => 1]],
            'reason' => 'Test return for dry-run',
        ]);
        $returnResponse->assertCreated();

        $returnJournal = JournalEntry::where('reference_type', SalesReturn::class)
            ->where('reference_id', $returnResponse->json('data.return.id'))
            ->first();

        // Simulate bug: delete 4-1600 line
        $returAccount = ChartOfAccount::where('code', '4-1600')->first();
        JournalLine::where('journal_entry_id', $returnJournal->id)
            ->where('account_id', $returAccount->id)
            ->delete();

        // Count journal entries before dry-run
        $journalCountBefore = JournalEntry::count();
        $correctionCountBefore = JournalEntry::where('reference_type', JournalEntry::class)->count();

        // Run with --dry-run
        $this->artisan('returns:repair-journal --dry-run')
            ->assertSuccessful();

        // Count after dry-run (no changes expected)
        $journalCountAfter = JournalEntry::count();
        $correctionCountAfter = JournalEntry::where('reference_type', JournalEntry::class)->count();

        $this->assertEquals($journalCountBefore, $journalCountAfter,
            'dry-run should not create new journal entries');
        $this->assertEquals($correctionCountBefore, $correctionCountAfter,
            'dry-run should not create correction journal entries');
    }
}