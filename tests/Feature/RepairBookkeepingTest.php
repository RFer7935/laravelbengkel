<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\StockOpname;
use App\Services\LedgerBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tests for A4 bookkeeping fixes (receiving correction journal, opname cost,
 * tax report from journal, account guard, ledger-based cards, stock values).
 * tests dir is in .gitignore; git add -f required.
 */
class RepairBookkeepingTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudangUser;
    protected User $superAdminUser;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed company-level accounts
        $this->seed(\Database\Seeders\ChartOfAccountsPdfSeeder::class);
        $this->seed(\Database\Seeders\RoleSeeder::class);

        $this->gudangUser = User::factory()->create([
            'role_id' => Role::where('name', 'gudang')->first()->id,
        ]);
        $this->superAdminUser = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);

        $this->actingAs($this->gudangUser);

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true]);
        $this->supplier = Supplier::create([
            'name' => 'Supplier Test',
            'contact_person' => 'Budi',
            'phone' => '0800000000',
            'address' => 'Jl. Test',
        ]);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
    }

    protected function createProduct(float $priceTier1 = 100000, string $type = 'product'): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        return Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => $priceTier1,
            'is_tax_exempt' => false,
            'product_type' => $type,
        ]);
    }

    // === C6 Test: Receiving correction posts adjustment journal ===
    public function test_receiving_correction_posts_adjustment_journal_for_value_difference(): void
    {
        // 1. Create product and goods receiving (creates journal: Dr 1-2010, Cr 2-1101)
        $product = $this->createProduct(100000, 'product');

        $receiving = GoodsReceiving::create([
            'receipt_number' => 'RCV-C6-TEST',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => null,
            'total_akhir' => 100000,
            'pajak_nominal' => 0,
            'pot_faktur' => 0,
            'biaya_lain' => 0,
            'received_by' => $this->gudangUser->id,
            'received_date' => now()->subDays(5)->format('Y-m-d'),
        ]);

        $item = GoodsReceivingItem::create([
            'receiving_id' => $receiving->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 10,
            'purchase_price' => 10000,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => 100000,
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => null,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => 10000,
            'unit_cost' => 10000,
            'discount_amount' => 0,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDays(5),
        ]);

        // Post the receiving journal (like storeReceiving does)
        $journalService = app(\App\Services\GoodsReceivingJournalService::class);
        $originalJournal = $journalService->createForReceiving($receiving->fresh());
        $this->assertNotNull($originalJournal, 'Receiving should create a journal');

        // Verify original journal: Dr 1-2010 = 100000, Cr 2-1101 = 100000
        $persediaanLine = $originalJournal->lines()->whereHas('account', fn($q) => $q->where('code', '1-2010'))->first();
        $hutangLine = $originalJournal->lines()->whereHas('account', fn($q) => $q->where('code', '2-1101'))->first();

        $this->assertEquals(100000.00, $persediaanLine->debit, 'Original Dr 1-2010 = 100000');
        $this->assertEquals(100000.00, $hutangLine->credit, 'Original Cr 2-1101 = 100000');

        // Record initial ledger balances for 1-2010 and 2-1101
        $ledgerService = app(LedgerBalanceService::class);
        $initial12010 = $ledgerService->ledger('1-2010', null, null)['balance'];
        $initial21101 = $ledgerService->ledger('2-1101', null, null)['balance'];

        $this->assertEqualsWithDelta(100000, $initial12010, 1, 'Initial 1-2010 balance');
        $this->assertEqualsWithDelta(100000, $initial21101, 1, 'Initial 2-1101 balance');

        // 2. CORRECT: Change purchase_price from 10000 to 11000 (price correction, delta_quantity=0)
        // This should:
        // - Recompute unit_cost = 11000 (total_price 10*11000 / 10)
        // - Value difference = qty_remaining * (new_unit_cost - old_unit_cost) = 10 * (11000 - 10000) = 10000
        // - Post Dr 1-2010 10000, Cr 2-1101 10000
        $response = $this->patchJson("/api/warehouse/receiving-item/{$item->id}", [
            'purchase_price' => 11000,
        ]);

        $response->assertStatus(200)->assertJson(['success' => true]);

        // 3. Verify adjustment journal was created
        $adjustmentJournal = JournalEntry::where('reference_type', GoodsReceivingItem::class)
            ->where('reference_id', $item->id)
            ->first();

        $this->assertNotNull($adjustmentJournal, 'C6: Adjustment journal should be created for receiving correction');

        // 4. Verify 1-2010 Dr 10000, 2-1101 Cr 10000 (balanced, same value difference)
        $adjPersediaan = $adjustmentJournal->lines()->whereHas('account', fn($q) => $q->where('code', '1-2010'))->first();
        $adjHutang = $adjustmentJournal->lines()->whereHas('account', fn($q) => $q->where('code', '2-1101'))->first();

        $this->assertNotNull($adjPersediaan, 'C6: Adjustment journal must have 1-2010 line');
        $this->assertNotNull($adjHutang, 'C6: Adjustment journal must have 2-1101 line');

        // Value difference = 10 * (11000 - 10000) = 10000
        $this->assertEqualsWithDelta(10000.00, $adjPersediaan->debit, 0.01, 'C6: Dr 1-2010 adjustment = 10000');
        $this->assertEqualsWithDelta(10000.00, $adjHutang->credit, 0.01, 'C6: Cr 2-1101 adjustment = 10000');
        $this->assertEqualsWithDelta(
            $adjPersediaan->debit,
            $adjHutang->credit,
            0.01,
            'C6: Journal must be balanced'
        );

        // 5. Verify total_akhir was updated by the same value difference (10000)
        $freshReceiving = $receiving->fresh();
        $this->assertEqualsWithDelta(110000, $freshReceiving->total_akhir, 1, 'C6: total_akhir should increase by 10000');

        // 6. Verify ledger 1-2010 balance = Σ qty_remaining × unit_cost
        // After correction: batch unit_cost = 11000, qty_remaining = 10
        // 1-2010 should be 100000 + 10000 = 110000
        $finalLedger12010 = $ledgerService->ledger('1-2010', null, null)['balance'];
        $expected12010 = (float) $batch->fresh()->quantity_remaining * (float) $batch->fresh()->unit_cost;
        $this->assertEqualsWithDelta($expected12010, $finalLedger12010, 0.01,
            'C6: Σ ledger 1-2010 should equal Σ qty_remaining × unit_cost'
        );

        // 7. Verify 2-1101 per receiving = outstanding (total_akhir, since no payments)
        $finalLedger21101 = $ledgerService->ledger('2-1101', null, null)['balance'];
        $expected21101 = (float) $freshReceiving->total_akhir; // no payments made
        $this->assertEqualsWithDelta($expected21101, $finalLedger21101, 0.01,
            'C6: 2-1101 per receiving should equal outstanding (total_akhir)'
        );

        // 8. Verify batch was updated correctly
        $freshBatch = $batch->fresh();
        $this->assertEqualsWithDelta(11000, $freshBatch->unit_cost, 0.01, 'C6: Batch unit_cost should be updated to 11000');
        $this->assertEqualsWithDelta(11000, $freshBatch->purchase_price, 0.01, 'C6: Batch purchase_price should be updated to 11000');
    }

    // === C6b: Test correction with quantity delta also updates values correctly ===
    public function test_receiving_correction_with_quantity_delta(): void
    {
        $product = $this->createProduct(100000, 'product');

        $receiving = GoodsReceiving::create([
            'receipt_number' => 'RCV-C6B-TEST',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'total_akhir' => 100000,
            'pajak_nominal' => 0,
            'received_by' => $this->gudangUser->id,
            'received_date' => now()->subDays()->format('Y-m-d'),
        ]);

        $item = GoodsReceivingItem::create([
            'receiving_id' => $receiving->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => 10,
            'purchase_price' => 10000,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => 100000,
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => 10000,
            'unit_cost' => 10000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        // Post original journal
        $journalService = app(\App\Services\GoodsReceivingJournalService::class);
        $journalService->createForReceiving($receiving->fresh());

        $ledgerService = app(LedgerBalanceService::class);
        $original12010 = $ledgerService->ledger('1-2010', null, null)['balance'];
        $original21101 = $ledgerService->ledger('2-1101', null, null)['balance'];

        // CORRECT: Add 5 more units at the same price (delta_quantity = +5)
        // Old batch value = 10 * 10000 = 100000
        // New batch: qty_received = 15, unit_cost stays 10000 (price unchanged)
        // New value = 15 * 10000 = 150000
        // value_diff = 15 * 10000 - 10 * 10000 = 50000
        // Both 1-2010 (Dr) and 2-1101 (Cr) move by 50000; total_akhir += 50000 -> 150000.
        $response = $this->patchJson("/api/warehouse/receiving-item/{$item->id}", [
            'delta_quantity' => 5,
        ]);

        $response->assertStatus(200)->assertJson(['success' => true]);

        // Verify adjustment journal
        $adjustmentJournal = JournalEntry::where('reference_type', GoodsReceivingItem::class)
            ->where('reference_id', $item->id)
            ->first();

        $this->assertNotNull($adjustmentJournal, 'C6b: Adjustment journal should exist');

        $adjPersediaan = $adjustmentJournal->lines()->whereHas('account', fn($q) => $q->where('code', '1-2010'))->first();
        $adjHutang = $adjustmentJournal->lines()->whereHas('account', fn($q) => $q->where('code', '2-1101'))->first();

        // Both legs move by the same value difference (50000) to keep the journal balanced.
        $this->assertEqualsWithDelta(50000.00, $adjPersediaan->debit, 0.01, 'C6b: Dr 1-2010 adjustment');
        $this->assertEqualsWithDelta(50000.00, $adjHutang->credit, 0.01, 'C6b: Cr 2-1101 adjustment');

        // Verify ledgers
        $final12010 = $ledgerService->ledger('1-2010', null, null)['balance'];
        $final21101 = $ledgerService->ledger('2-1101', null, null)['balance'];
        $this->assertEqualsWithDelta(150000, $final12010, 0.01, 'C6b: 1-2010 after qty delta');
        $this->assertEqualsWithDelta(150000, $final21101, 0.01, 'C6b: 2-1101 after qty delta');

        $this->assertEqualsWithDelta(150000, (float) $receiving->fresh()->total_akhir, 1, 'C6b: total_akhir updated');
    }

    // === C28 Test: Opname surplus values stock at product's reference cost (hpp) when no batch exists ===
    public function test_opname_surplus_uses_product_hpp_when_no_purchase_history(): void
    {
        // Create a product with NO purchase history (no StockBatches) but WITH a reference cost (hpp).
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $product = Product::create([
            'name' => 'Test Product No History ' . uniqid(),
            'sku' => 'SKU-NO-HIST-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 50000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);
        // Set hpp via model attribute to trigger the encrypted setter
        $product->hpp = 80000;
        $product->save();

        // Verify product has hpp (decrypted from hpp_encrypted)
        $this->assertEquals('80000', $product->hpp, 'Product should have reference cost (hpp)');
        $this->assertEquals(0, $product->stockBatches()->count(), 'Product should have NO stock batches');

        // System stock = 0 (no batches). Physical = 5 → surplus = 5 units.
        $response = $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $product->id,
                    'actual_stock' => 5, // 0 → 5 (surplus)
                    'notes' => 'Surplus for product with no purchase history',
                ],
            ],
        ]);

        $response->assertStatus(200)->assertJson(['success' => true]);

        // Verify new stock batch was created with the reference cost (hpp = 80000)
        $batch = StockBatch::where('product_id', $product->id)->first();
        $this->assertNotNull($batch, 'New StockBatch should be created for surplus');
        $this->assertEquals(5, (float) $batch->quantity_remaining, 'Quantity should be 5');
        $this->assertEqualsWithDelta(80000, (float) $batch->unit_cost, 0.01, 'unit_cost should be product hpp (80000)');

        // Verify journal: Dr 1-2010 400000, Cr 5-2201 400000 (5 * 80000)
        $journal = JournalEntry::where('reference_type', StockOpname::class)->latest('id')->first();
        $this->assertNotNull($journal, 'Journal should be created');

        $line12010 = $journal->lines()->whereHas('account', fn($q) => $q->where('code', '1-2010'))->first();
        $line52201 = $journal->lines()->whereHas('account', fn($q) => $q->where('code', '5-2201'))->first();

        $this->assertNotNull($line12010, 'Dr line 1-2010 should exist');
        $this->assertNotNull($line52201, 'Cr line 5-2201 should exist');
        $this->assertEqualsWithDelta(400000.00, $line12010->debit, 0.01, 'Dr 1-2010 = 5 * 80000 = 400000');
        $this->assertEqualsWithDelta(400000.00, $line52201->credit, 0.01, 'Cr 5-2201 = 400000');
    }

    // === C28b Test: Reject surplus with 422 when product has no cost at all ===
    public function test_opname_surplus_rejected_when_no_cost_exists(): void
    {
        // Create a product with NO purchase history AND NO reference cost (hpp = null).
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $product = Product::create([
            'name' => 'Test Product No Cost ' . uniqid(),
            'sku' => 'SKU-NO-COST-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 50000,
            // hpp is null (unset)
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);

        $this->assertNull($product->hpp, 'Product should have no reference cost');
        $this->assertEquals(0, $product->total_stock, 'Product has no stock batches');

        // Attempt surplus opname for a product with no cost → should be rejected (422).
        $response = $this->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $product->id,
                    'actual_stock' => 5, // Surplus, but no valuation possible
                    'notes' => 'Should be rejected - no cost available',
                ],
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonStructure(['message']);
        $this->assertStringContainsString('biaya', strtolower($response->json('message')),
            'Error message should mention cost/valuation issue');

        // No journal should be created for this product
        $journal = JournalEntry::where('reference_type', StockOpname::class)->latest()->first();
        $existingCount = JournalEntry::where('reference_type', StockOpname::class)->count();
        $this->assertEquals(0, $existingCount, 'No new journal should be created');
    }
}