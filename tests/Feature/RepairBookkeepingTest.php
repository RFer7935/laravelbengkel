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
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\StockOpname;
use App\Models\ChartOfAccount;
use App\Services\LedgerBalanceService;
use App\Services\SaleJournalService;
use App\Services\GoodsReceivingJournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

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

        // K92c: koreksi item bon masuk butuh ubah_bon_masuk
        Role::where('name', 'gudang')->first()->permissions()->syncWithoutDetaching([
            \App\Models\Permission::firstOrCreate(['name' => 'ubah_bon_masuk'], ['label' => 'Ubah bon masuk', 'group' => 'Hak Ubah & Batal'])->id,
        ]);
        $this->gudangUser = User::factory()->create([
            'role_id' => Role::where('name', 'gudang')->first()->id,
        ]);
        $this->superAdminUser = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);

        $this->actingAs($this->gudangUser);

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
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
        // K58: pesan kini meminta hpp satuan pada baris
        $this->assertStringContainsString('hpp', strtolower($response->json('message')),
            'Error message should mention cost (hpp) issue');

        // No journal should be created for this product
        $journal = JournalEntry::where('reference_type', StockOpname::class)->latest()->first();
        $existingCount = JournalEntry::where('reference_type', StockOpname::class)->count();
        $this->assertEquals(0, $existingCount, 'No new journal should be created');
    }

    // === C8 Test: Tax report reads PPN from journal lines (2-4110 for PPN Keluaran, 1-1410 for PPN Masukan) ===
    public function test_tax_report_reads_from_journal(): void
    {
        // Seed a customer for the sale
        $customer = Customer::create([
            'name' => 'Pelanggan C8',
            'phone' => '081234567890',
            'address' => 'Jl. C8',
            'business_type' => 'retail',
            'price_tier' => 1,
        ]);

        // --- 1. Sale with VAT → journal posts Cr 2-4110 (PPN Keluaran) ---
        $product = $this->createProduct(100000, 'product');
        // Stock batch so FIFO deduction works
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 40000,
            'unit_cost' => 40000,
            'quantity_received' => 100,
            'quantity_remaining' => 100,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDays(5),
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-C8-SALE',
            'customer_id' => $customer->id,
            'cashier_id' => $this->superAdminUser->id,
            'entity_id' => $this->entity->id,
            'subtotal' => 100000,
            'tax_mode' => 'exclude',
            'tax_amount' => 11000,
            'tax_rate' => 11,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'change_amount' => 0,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
        ]);
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_id' => $this->unit->id,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'tax_amount' => 11000,
            'tax_rate' => 11,
        ]);
        // Post sale journal → Cr 2-4110 = 11000 (PPN Keluaran)
        app(SaleJournalService::class)->createForCompletedSale($sale);

        // --- 2. Goods receiving with VAT → journal posts Dr 1-1410 (PPN Masukan) ---
        $receiving = GoodsReceiving::create([
            'receipt_number' => 'RCV-C8-TEST',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => null,
            'total_akhir' => 111000,
            'pajak_nominal' => 11000,
            'pot_faktur' => 0,
            'biaya_lain' => 0,
            'received_by' => $this->gudangUser->id,
            'received_date' => now()->format('Y-m-d'),
        ]);
        GoodsReceivingItem::create([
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
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => null,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => 10000,
            'unit_cost' => 10000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now()->format('Y-m-d'),
        ]);
        // Post receiving journal → Dr 1-1410 = 11000 (PPN Masukan)
        app(GoodsReceivingJournalService::class)->createForReceiving($receiving->fresh());

        // --- 3. Call tax report for current year ---
        $this->actingAs($this->superAdminUser);
        $year = now()->year;
        $month = (int) now()->format('n');

$response = $this->getJson("/api/accounting/tax-report?year={$year}");

        $response->assertStatus(200);

        $data = $response->json();
        $entityData = $data['entities'][0] ?? null;
        $this->assertNotNull($entityData, 'Tax report should return entity data');

        // Monthly data for this month must match journal figures
        $monthlyEntry = collect($entityData['monthly'])->firstWhere('month', $month);
        $this->assertNotNull($monthlyEntry, 'Should have data for current month');

        // C8: PPN Keluaran must come from journal Cr 2-4110 (credit − debit), summed for the month.
        // VAT is company-level: read from CONSOLIDATED journal (no entity_id filter),
        // because sales/receiving journals are written to the consolidated book (entity_id = NULL).
        $ppnKeluoranJournal = (float) DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
            ->where('chart_of_accounts.code', '2-4110')
            ->whereMonth('journal_entries.entry_date', $month)
            ->whereYear('journal_entries.entry_date', $year)
            ->sum(DB::raw('journal_lines.credit - journal_lines.debit'));
        // Verify the seeded value (sale had tax_amount = 11000 → Cr 2-4110 = 11000)
        $this->assertEqualsWithDelta(11000, $ppnKeluoranJournal, 0.01,
            'C8: consolidated 2-4110 credit−debit should be 11000 (seeded tax_amount)');
        $this->assertEqualsWithDelta($ppnKeluoranJournal, $monthlyEntry['ppn_omzet'], 0.01,
            'C8: ppn_omzet must equal journal 2-4110 credit−debit for the month');

        // C8: PPN Masukan must come from journal Dr 1-1410 (debit − credit), summed for the month.
        $ppnMasukanJournal = (float) DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
            ->where('chart_of_accounts.code', '1-1410')
            ->whereMonth('journal_entries.entry_date', $month)
            ->whereYear('journal_entries.entry_date', $year)
            ->sum(DB::raw('journal_lines.debit - journal_lines.credit'));
        // Verify the seeded value (receiving had pajak_nominal = 11000 → Dr 1-1410 = 11000)
        $this->assertEqualsWithDelta(11000, $ppnMasukanJournal, 0.01,
            'C8: consolidated 1-1410 debit−credit should be 11000 (seeded pajak_nominal)');
        $this->assertEqualsWithDelta($ppnMasukanJournal, $monthlyEntry['ppn_pembelian'], 0.01,
            'C8: ppn_masukan must equal journal 1-1410 debit−credit for the month');

        // Year totals are now company-level (top-level response fields), not per-entity
        $this->assertEqualsWithDelta($ppnKeluoranJournal, $data['ppn_terutang'], 0.01,
            'C8: year_total ppn_terutang must equal journal 2-4110');
        $this->assertEqualsWithDelta($ppnMasukanJournal, $data['ppn_masukan'], 0.01,
            'C8: year_total ppn_masukan must equal journal 1-1410');
        // Per-entity VAT must be zero (VAT is company-level, not per warehouse)
        $this->assertEqualsWithDelta(0, $entityData['ppn_terutang'], 0.01,
            'C8: per-entity ppn_terutang must be 0 (VAT is company-level)');
    }

    // === C17 Test: Guard against deactivating an account with journal lines ===
    public function test_destroy_account_rejects_with_journal_lines(): void
    {
        // Create a product + receiving → posts journal lines for 1-2010 and 2-1101
        $product = $this->createProduct(100000, 'product');
        $receiving = GoodsReceiving::create([
            'receipt_number' => 'RCV-C17',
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
        GoodsReceivingItem::create([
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
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => null,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => 10000,
            'unit_cost' => 10000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDays(5),
        ]);

        // Post the receiving journal → creates journal lines for 1-2010 and 2-1101
        $service = app(\App\Services\GoodsReceivingJournalService::class);
        $service->createForReceiving($receiving->fresh());

        $this->actingAs($this->superAdminUser);

        // 1-2010 now has journal lines and balance → should be rejected
        $account = ChartOfAccount::where('code', '1-2010')->first();
        $this->assertNotNull($account, '1-2010 should exist');

        $response = $this->deleteJson('/api/accounting/accounts/' . $account->id);
        $response->assertStatus(422);
        $response->assertJsonStructure(['message']);
        // C17: either 'saldo' (non-zero) or 'jurnal' (has lines) is acceptable
        $msg = strtolower($response->json('message'));
        $this->assertTrue(str_contains($msg, 'saldo') || str_contains($msg, 'jurnal'),
            'C17: rejection message should mention balance or journal lines');

        // Account must still be active
        $this->assertTrue($account->fresh()->is_active,
            'C17: account must remain active');
    }

    // === C17b Test: Guard against deactivating an account with non-zero balance ===
    public function test_destroy_account_rejects_with_nonzero_balance(): void
    {
        $this->actingAs($this->superAdminUser);

        // Find an account with non-zero balance (should exist after chart seed + journal entries)
        // If 1-1220 (Piutang Usaha) doesn't exist, create one with journal entry
        $account = ChartOfAccount::where('code', '1-2010')->first();
        $this->assertNotNull($account, '1-2010 should exist');

        // Create a minimal journal to give 1-2010 a non-zero balance
        $product = $this->createProduct(100000, 'product');
        $receiving = GoodsReceiving::create([
            'receipt_number' => 'RCV-C17B',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => null,
            'total_akhir' => 100000,
            'pajak_nominal' => 0,
            'pot_faktur' => 0,
            'biaya_lain' => 0,
            'received_by' => $this->gudangUser->id,
            'received_date' => now()->format('Y-m-d'),
        ]);
        GoodsReceivingItem::create([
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
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => null,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => 10000,
            'unit_cost' => 10000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now()->format('Y-m-d'),
        ]);
        app(\App\Services\GoodsReceivingJournalService::class)->createForReceiving($receiving->fresh());

        // 1-2010 now has a balance → should be rejected
        $response = $this->deleteJson('/api/accounting/accounts/' . $account->id);
        $response->assertStatus(422);
        $this->assertStringContainsString('saldo', strtolower($response->json('message')),
            'C17: rejection message should mention balance');

        $this->assertTrue($account->fresh()->is_active,
            'C17: account must remain active');
    }

    // === C30 Test: initialBalance uses ledger figures (cash/bank, modal, inventory) ===
    public function test_initial_balance_uses_ledger_figures(): void
    {
        $this->actingAs($this->superAdminUser);

        // Consolidated scope (no entity_id)
        $response = $this->getJson('/api/accounting/initial-balance');
        $response->assertStatus(200);

        $data = $response->json();
        $this->assertEquals('consolidated', $data['scope']);
        // C30: fields renamed from cash_from_sales/estimated_net_worth to cash_bank_balance/modal_balance
        $this->assertArrayHasKey('cash_bank_balance', $data, 'C30: should use cash_bank_balance');
        $this->assertArrayHasKey('modal_balance', $data, 'C30: should use modal_balance');
        $this->assertArrayHasKey('estimated_net_worth', $data);

        // C30: estimated_net_worth = inventory + cash/bank + modal
        $expectedNetWorth = $data['inventory_value'] + $data['cash_bank_balance'] + $data['modal_balance'];
        $this->assertEqualsWithDelta($expectedNetWorth, $data['estimated_net_worth'], 0.01,
            'C30: net worth = inventory + cash/bank + modal');

        // Internal scope (with entity_id) — should also use ledger figures
        $response2 = $this->getJson('/api/accounting/initial-balance?entity_id=' . $this->entity->id);
        $response2->assertStatus(200);

        $internal = $response2->json();
        $this->assertEquals('internal', $internal['scope']);
        $this->assertEquals($this->entity->id, $internal['entity_id']);
        $this->assertArrayHasKey('cash_bank_balance', $internal, 'C30: internal should use cash_bank_balance');
        $this->assertArrayHasKey('modal_balance', $internal, 'C30: internal should use modal_balance');

        // Internal net worth = inventory + cash/bank + modal
        $expectedInternalNetWorth = $internal['inventory_value'] + $internal['cash_bank_balance'] + $internal['modal_balance'];
        $this->assertEqualsWithDelta($expectedInternalNetWorth, $internal['estimated_net_worth'], 0.01,
            'C30: internal net worth = inventory + cash/bank + modal');
    }

    // === C31/D8 Test: Stock report shows both cost and selling value ===
    public function test_stock_report_returns_both_cost_and_sell_values(): void
    {
        $product = $this->createProduct(50000, 'product');
        // Create a stock batch with unit_cost = 30000
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 30000,
            'unit_cost' => 30000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subDays(5),
        ]);

        $response = $this->actingAs($this->superAdminUser)->getJson('/api/warehouse/stock-report');
        $response->assertStatus(200);

        $summary = $response->json('summary');
        $this->assertArrayHasKey('total_value_cost', $summary, 'C31: summary should have total_value_cost');
        $this->assertArrayHasKey('total_value_sell', $summary, 'C31: summary should have total_value_sell');

        // Cost value = 10 × 30000 = 300000; Sell value = 10 × 50000 = 500000
        $this->assertEqualsWithDelta(300000, $summary['total_value_cost'], 0.01,
            'C31: total_value_cost = Σ stock × unit_cost');
        $this->assertEqualsWithDelta(500000, $summary['total_value_sell'], 0.01,
            'C31/D8: total_value_sell = Σ stock × price_tier_1');

        // Per-product: cost_value and sell_value should both be present
        $productData = collect($response->json('products'))->firstWhere('sku', $product->sku);
        $this->assertNotNull($productData, 'Product should be in report');
        $this->assertEqualsWithDelta(300000, $productData['cost_value'], 0.01,
            'C31: per-product cost_value = stock × unit_cost');
        $this->assertEqualsWithDelta(500000, $productData['sell_value'], 0.01,
            'C31/D8: per-product sell_value = stock × price_tier_1');
    }

    // === C32 Test: Financial statements default from/to when not provided ===
    public function test_financial_statements_default_period(): void
    {
        $this->actingAs($this->superAdminUser);

        // No from/to → should not 500, should use defaults
        $year = now()->year;
        $defaultFrom = now()->startOfYear()->format('Y-m-d');

        foreach (['income-statement', 'equity-changes', 'cash-flow'] as $endpoint) {
            $response = $this->getJson("/api/financial-statements/{$endpoint}");
            $response->assertStatus(200, "C32: {$endpoint} should not 500 without from/to");
        }
    }

    // === C13 Test: Only super_admin can approve expenses ===
    public function test_expense_approve_requires_super_admin(): void
    {
        // Create a valid expense first (super_admin creates and approves)
        $this->actingAs($this->superAdminUser);
        $expense = \App\Models\Expense::create([
            'description' => 'Test expense',
            'category' => 'Alat Tulis',
            'amount' => 10000,
            'allocation_type' => 'Dibagi Rata',
            'expense_date' => now()->format('Y-m-d'),
            'entity_id' => $this->entity->id,
            'status' => 'pending',
            'created_by' => $this->superAdminUser->id,
        ]);

        // Kasir tries to approve (should be 403)
        $this->actingAs($this->gudangUser);
        $response = $this->postJson("/api/expenses/{$expense->id}/approve");
        $response->assertStatus(403, 'C13: kasir cannot approve expense');
    }

    // === C24 Test: Expense category validation at create/update ===
    public function test_expense_category_validation_on_create(): void
    {
        $this->actingAs($this->superAdminUser);

        // Invalid category 'Sewa' (not in CATEGORY_ACCOUNT)
        $response = $this->postJson('/api/expenses', [
            'description' => 'Sewa gudang',
            'category' => 'Sewa', // Invalid!
            'amount' => 5000000,
            'allocation_type' => 'Dibagi Rata',
            'expense_date' => now()->format('Y-m-d'),
            'entity_id' => $this->entity->id,
        ]);

        $response->assertStatus(422, 'C24: invalid category should 422');
        $response->assertJsonStructure(['message']);
        $this->assertStringContainsString('tidak valid', strtolower($response->json('message')),
            'C24: error should mention invalid category');
    }

    public function test_expense_category_validation_on_update(): void
    {
        $this->actingAs($this->superAdminUser);

        // First create a valid expense
        $expense = \App\Models\Expense::create([
            'description' => 'Test expense',
            'category' => 'Alat Tulis',
            'amount' => 10000,
            'allocation_type' => 'Dibagi Rata',
            'expense_date' => now()->format('Y-m-d'),
            'entity_id' => $this->entity->id,
            'status' => 'pending',
            'created_by' => $this->superAdminUser->id,
        ]);

        // Update with invalid category
        $response = $this->putJson("/api/expenses/{$expense->id}", [
            'category' => 'Sewa', // Invalid!
        ]);

        $response->assertStatus(422, 'C24: invalid category update should 422');
        $response->assertJsonStructure(['message']);
        $this->assertStringContainsString('tidak valid', strtolower($response->json('message')),
            'C24: update error should mention invalid category');
    }
}