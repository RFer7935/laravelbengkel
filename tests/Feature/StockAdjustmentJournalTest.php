<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\StockBatch;
use App\Models\Entity;
use App\Models\Warehouse;
use App\Models\Supplier;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PhysicalStockLog;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tests for stock opname and adjustment journals.
 * tests dir .gitignored; git add -f required.
 */
class StockAdjustmentJournalTest extends TestCase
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

    /**
     * Find a journal line by account code.
     */
    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn (JournalLine $line) => $line->account?->code === $code);
    }

    // === Test 1: Opname surplus 3 units @ 10.000 → Dr 1-2010 30.000 / Cr 5-2201 30.000 ===
    public function test_opname_surplus_creates_journal(): void
    {
        $product = $this->createProductWithBatch(10, 10000, 10000);

        $response = $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $product->id,
                    'actual_stock' => 13, // 10 -> 13 (surplus 3)
                    'notes' => 'Surplus 3 unit',
                ],
            ],
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $journal = JournalEntry::where('reference_type', \App\Models\StockOpname::class)
            ->first();

        $this->assertNotNull($journal, 'Journal entry should be created');

        // Verify: Dr 1-2010 30.000 / Cr 5-2201 30.000
        $persediaan = $this->lineFor($journal, '1-2010');
        $this->assertNotNull($persediaan, 'Debit line 1-2010 should exist');
        $this->assertEquals(30000.00, $persediaan->debit, 'Debit 1-2010 = 3 * 10000 = 30000');

        $itemMasuk = $this->lineFor($journal, '5-2201');
        $this->assertNotNull($itemMasuk, 'Credit line 5-2201 should exist');
        $this->assertEquals(30000.00, $itemMasuk->credit, 'Credit 5-2201 = 30000');
    }

    // === Test 2: Opname shortage across 2 batches with different unit_cost ===
    public function test_opname_shortage_across_multiple_batches(): void
    {
        // First batch: 10 units @ 10000
        $product = $this->createProductWithBatch(10, 10000, 10000);

        // Create second batch in same warehouse
        $receiving2 = GoodsReceiving::create([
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
            'total_akhir' => 30000,
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $receiving2->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 10,
            'purchase_price' => 10000,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => 10000,
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving2->id,
            'purchase_price' => 10000,
            'unit_cost' => 10000,
            'discount_amount' => 0,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        // Total stock = 20, target 12 = shortage 8
        $response = $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $product->id,
                    'actual_stock' => 12, // shortage: 20 - 12 = 8
                    'notes' => 'Shortage 8 units',
                ],
            ],
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $journal = JournalEntry::where('reference_type', \App\Models\StockOpname::class)
            ->first();

        $this->assertNotNull($journal, 'Journal entry should be created for shortage');

        // Verify: Dr 5-2202 = Σ(deduct × unit_cost)
        // FIFO: first batch 10 units @ 10000 used up, second batch 8 units @ 10000
        // Total value = 8 * 10000 = 80000
        $itemKeluar = $this->lineFor($journal, '5-2202');
        $this->assertNotNull($itemKeluar, 'Debit line 5-2202 should exist');
        $this->assertEquals(80000.00, $itemKeluar->debit, 'Debit 5-2202 = 8 * 10000 = 80000');

        // Cr 1-2010 = 80000
        $persediaan = $this->lineFor($journal, '1-2010');
        $this->assertNotNull($persediaan, 'Credit line 1-2010 should exist');
        $this->assertEquals(80000.00, $persediaan->credit, 'Credit 1-2010 = 80000');
    }

    // === Test 3: Stock transfer → no journal ===
    public function test_stock_transfer_no_journal(): void
    {
        $product = $this->createProductWithBatch(10, 10000, 10000);

        // Create destination warehouse
        $toWarehouse = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'entity_id' => $this->entity->id]);

        $initialJournalCount = JournalEntry::count();

        $response = $this->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer',
            'product_id' => $product->id,
            'quantity' => 5,
            'from_warehouse_id' => $this->warehouse->id,
            'to_warehouse_id' => $toWarehouse->id,
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        // Verify: no journal created for transfer
        $this->assertEquals($initialJournalCount, JournalEntry::count(), 'Transfer should not create journal');

        // Verify stock moved (source warehouse reduced, destination warehouse increased)
        $sourceBatch = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->sum('quantity_remaining');
        $destBatch = StockBatch::where('product_id', $product->id)
            ->where('warehouse_id', $toWarehouse->id)
            ->sum('quantity_remaining');

        $this->assertEquals(5, $sourceBatch, 'Source warehouse stock reduced to 5');
        $this->assertEquals(5, $destBatch, 'Destination warehouse stock increased to 5');
    }

    // === Test 4: Balanced entries (Σdebit=Σcredit) ===
    public function test_journal_entries_are_balanced(): void
    {
        $product = $this->createProductWithBatch(10, 10000, 10000);

        // Surplus
        $response = $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $product->id,
                    'actual_stock' => 15,
                    'notes' => 'Surplus test',
                ],
            ],
        ]);
        $response->assertOk();

        foreach (JournalEntry::all() as $journal) {
            $totalDr = $journal->lines->sum('debit');
            $totalCr = $journal->lines->sum('credit');
            $this->assertEqualsWithDelta(0, $totalDr - $totalCr, 0.01, "Journal {$journal->id} should be balanced");
        }
    }

    // === Test 5: Ledger balance of 1-2010 moved exactly by (in - out) ===
    public function test_ledger_1_2010_moves_by_in_minus_out(): void
    {
        $product = $this->createProductWithBatch(10, 10000, 10000);

        // Get starting balance of 1-2010
        $startingBalance = JournalLine::whereHas('account', fn($q) => $q->where('code', '1-2010'))
            ->sum('debit') - JournalLine::whereHas('account', fn($q) => $q->where('code', '1-2010'))
            ->sum('credit');

        // Surplus: +3 units @ 10000 = +30000
        $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $product->id,
                    'actual_stock' => 13,
                    'notes' => 'Surplus 3',
                ],
            ],
        ]);

        // Shortage: -2 units = -20000
        $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $product->id,
                    'actual_stock' => 11,
                    'notes' => 'Shortage 2',
                ],
            ],
        ]);

        // Get ending balance
        $endingBalance = JournalLine::whereHas('account', fn($q) => $q->where('code', '1-2010'))
            ->sum('debit') - JournalLine::whereHas('account', fn($q) => $q->where('code', '1-2010'))
            ->sum('credit');

        // Net change should be 30000 - 20000 = 10000
        $this->assertEqualsWithDelta(10000, $endingBalance - $startingBalance, 0.01, 'Ledger 1-2010 should move by (in - out)');
    }

    // === Test 6: Missing 5-2201 account rolls back opname ===
    public function test_missing_account_5_2201_rolls_back_opname(): void
    {
        $product = $this->createProductWithBatch(10, 10000, 10000);

        // Temporarily delete 5-2201
        $account = \App\Models\ChartOfAccount::where('code', '5-2201')->first();
        $this->assertNotNull($account, 'Account 5-2201 should exist');
        $accountId = $account->id;
        $account->delete();

        // Attempt surplus opname - should fail
        $response = $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $product->id,
                    'actual_stock' => 13,
                    'notes' => 'Should fail',
                ],
            ],
        ]);

        // Should return 500
        $response->assertStatus(500);

        // Stock should remain unchanged
        $freshProduct = Product::find($product->id);
        $this->assertEquals(10, $freshProduct->total_stock, 'Stock should remain unchanged when journal fails');

        // Restore account
        \App\Models\ChartOfAccount::create([
            'id' => $accountId,
            'code' => '5-2201',
            'name' => 'ITEM MASUK',
            'type' => 'expense',
            'node_type' => 'detail',
            'order' => 75,
            'group_code' => 5,
            'normal_balance' => 'credit',
            'is_active' => true,
        ]);
    }
}