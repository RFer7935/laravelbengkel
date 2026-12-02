<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Entity;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Services\SaleJournalService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Tests for POS journal repairs (C1, C5, C4/D7, C10, C19, C23, C25, C11).
 * tests dir .gitignored; git add -f required.
 */
class RepairPosJournalTest extends TestCase
{
    use RefreshDatabase;

    protected SaleJournalService $journalService;
    protected User $admin;
    protected User $kasir;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $this->entity   = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'Supplier Test']);
        $this->unit     = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);

        $adminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $pegawaiRole = Role::where('name', 'pegawai')->first();

        $this->admin = User::factory()->create([
            'role_id' => $adminRole->id,
            'password' => 'password123',
            'is_active' => true,
        ]);
        $this->kasir = User::factory()->create([
            'role_id' => $kasirRole->id,
            'password' => 'password123',
            'is_active' => true,
        ]);
        $this->pegawai = User::factory()->create([
            'role_id' => $pegawaiRole->id,
            'password' => 'password123',
            'is_active' => true,
        ]);

        $this->journalService = app(SaleJournalService::class);
    }

    protected function createProduct(float $priceT1, float $stock = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $this->unit->id,
            'price_tier_1'  => $priceT1,
            'is_tax_exempt' => false,
            'product_type'  => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => round($priceT1 / 2, 2),
            'unit_cost' => round($priceT1 / 2, 2),
            'quantity_received' => $stock,
            'quantity_remaining' => $stock,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = $journal->lines->sum('debit');
        $cr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01,
            "Jurnal tidak seimbang: debit={$dr}, credit={$cr}");
    }

    protected function createSaleWithItem(Product $product, array $saleData = [], float $qty = 1): Sale
    {
        $sale = Sale::create($saleData);

        $batch = $product->stockBatches()->first();
        $item = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => $product->price_tier_1,
            'subtotal' => $qty * $product->price_tier_1,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);
        $item->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => $qty,
            'hpp_at_sale' => $batch->purchase_price,
        ]);

        return $sale;
    }

    // =================================================================
    // C1: Global discount (fixed and percentage) journal must be balanced
    // =================================================================

    public function test_c1_global_fixed_discount_journal_balanced(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 10);

        // subtotal=100000, discount=5000, tax=10450, grand_total=105450
        $sale = $this->createSaleWithItem($product, [
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 100000,
            'discount_amount' => 5000,
            'discount_type' => 'fixed',
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'tax_amount' => 10450, // (100000 - 5000) * 0.11 = 10450
            'grand_total' => 105450, // 100000 - 5000 + 10450
            'payment_method' => 'cash',
            'cash_received' => 105450,
            'change_amount' => 0,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->admin->id,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal,
            'Fixed discount: Dr=CR must match');
    }

    public function test_c1_global_percentage_discount_journal_balanced(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 10);

        // subtotal=100000, 10% discount=10000, taxable=90000, tax=9900, grand_total=99900
        $sale = $this->createSaleWithItem($product, [
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 100000,
            'discount_amount' => 10, // raw percentage stored
            'discount_type' => 'percentage',
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'tax_amount' => 9900,
            'grand_total' => 99900,
            'payment_method' => 'cash',
            'cash_received' => 99900,
            'change_amount' => 0,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->admin->id,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal,
            'Percentage discount: journal must balance with calculated discount');
    }

    public function test_c1_global_discount_via_api_seimbang(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 10);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'discount_amount' => 5000,
            'discount_type' => 'fixed',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 105450,
            'bon_status' => 'lunas',
        ]);

        $res->assertCreated();

        $journal = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', Sale::first()->id)
            ->first();
        $this->assertNotNull($journal, 'Journal should be created');
        $this->assertJournalBalanced($journal);

        $sale = Sale::first();
        $this->assertEquals(105450, $sale->grand_total, 'grand_total = subtotal - discount + tax');
    }

    // =================================================================
    // C5: DP counted once (not twice)
    // =================================================================

    public function test_c5_dp_cash_is_down_payment_not_double(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 20);

        // grand_total=165000, cash_received=5000, down_payment=5000
        // Expected: cash=5000, AR=160000 (NOT cash=10000)
        $sale = $this->createSaleWithItem($product, [
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 165000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'tax_amount' => 0,
            'grand_total' => 165000,
            'payment_method' => 'cash',
            'cash_received' => 5000,
            'change_amount' => 0,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'dp',
            'down_payment' => 5000,
            'cashier_id' => $this->admin->id,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $journal->load('lines.account');

        $kasLine = $journal->lines->first(fn($l) => $l->account?->code === '1-1110');
        $this->assertNotNull($kasLine, 'Cash line exists');
        $this->assertEquals(5000, $kasLine->debit,
            'Cash = down_payment only (5000), not doubled (10000)');

        $arLine = $journal->lines->first(fn($l) => $l->account?->code === '1-1210');
        $this->assertNotNull($arLine, 'AR line exists');
        $this->assertEquals(160000, $arLine->debit,
            'AR = grand_total - cash = 165000 - 5000 = 160000');
    }

    // =================================================================
    // C4/D7: Install WIP journal at start, HPP from 1-3010, void reverses
    // =================================================================

    public function test_c4d7_install_in_progress_creates_wip_journal(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 20);

        // Install mode → in_progress, stock already deducted, WIP journal should be created
        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'tax_amount' => 11000,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'cash_received' => 0,
            'change_amount' => 0,
            'mode' => 'install',
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'dp',
            'cashier_id' => $this->admin->id,
        ]);

        $batch = $product->stockBatches()->first();
        $hpp = (float) $batch->unit_cost; // 50000
        $item = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);
        $item->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => $hpp,
        ]);

        $sale->load('items.itemBatches');

        // D7: WIP journal: Dr 1-3010 / Cr 1-2010 at FIFO cost
        $wipJournal = $this->journalService->createForInProgressSale($sale);
        $this->assertNotNull($wipJournal, 'WIP journal should be created');
        $this->assertJournalBalanced($wipJournal);

        $wipJournal->load('lines.account');
        $dr3010 = $wipJournal->lines->first(fn($l) => $l->account?->code === '1-3010' && $l->debit > 0);
        $this->assertNotNull($dr3010, 'Dr 1-3010 (WIP) line exists');
        $this->assertEquals(50000, $dr3010->debit, 'WIP debit = HPP at FIFO cost');

        $cr2010 = $wipJournal->lines->first(fn($l) => $l->account?->code === '1-2010' && $l->credit > 0);
        $this->assertNotNull($cr2010, 'Cr 1-2010 (Persediaan) line exists');
        $this->assertEquals(50000, $cr2010->credit, 'WIP credit = HPP at FIFO cost');

        $this->assertEquals(1, JournalEntry::count(), 'Only WIP journal created');
    }

    public function test_c4d7_install_complete_uses_13010_for_hpp(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 20);

        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'tax_amount' => 11000,
            'grand_total' => 111000 + 500, // + service_fee
            'payment_method' => 'cash',
            'cash_received' => 111500,
            'change_amount' => 0,
            'mode' => 'install',
            'service_fee' => 500,
            'service_name' => 'Pasang',
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'lunas',
            'cashier_id' => $this->admin->id,
        ]);

        $batch = $product->stockBatches()->first();
        $hpp = (float) $batch->unit_cost;
        $item = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);
        $item->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => $hpp,
        ]);
        $sale->load('items.itemBatches');

        // Create WIP journal
        $this->journalService->createForInProgressSale($sale);

        // Complete the sale
        $sale->update(['status' => Sale::STATUS_COMPLETED]);
        $this->journalService->createForCompletedSale($sale);

        // K95: penjualan kini multi-entitas (jurnal ABC + jurnal tiap pemilik/jasa), jadi hitung jurnal tingkat penjualan saja
        $this->assertEquals(1, JournalEntry::where('reference_type', SaleJournalService::WIP_REF_TYPE)->where('reference_id', $sale->id)->count(), 'WIP journal');
        $this->assertEquals(1, JournalEntry::where('reference_type', Sale::class)->where('reference_id', $sale->id)->count(), 'Completion (ABC) journal');

        // Completion journal should credit 1-3010 (not 1-2010)
        $completionJournal = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->first();
        $this->assertNotNull($completionJournal);
        $completionJournal->load('lines.account');

        $hppCredit = $completionJournal->lines->first(fn($l) => $l->account?->code === '1-3010' && $l->credit > 0);
        $this->assertNotNull($hppCredit, 'Completion journal should credit 1-3010 for HPP');
        $this->assertEquals(50000, $hppCredit->credit, 'HPP credit in 1-3010');

        // No 1-2010 on completion
        $invCredit = $completionJournal->lines->first(fn($l) => $l->account?->code === '1-2010' && $l->credit > 0);
        $this->assertNull($invCredit, 'No 1-2010 on completion journal for install mode');
    }

    public function test_c4d7_void_in_progress_reverses_wip_and_returns_stock(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 20);

        // Track stock before
        $stockBefore = $product->stockBatches()->first()->quantity_remaining;

        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'tax_amount' => 11000,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'change_amount' => 0,
            'mode' => 'install',
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'lunas',
            'cashier_id' => $this->admin->id,
        ]);

        $batch = $product->stockBatches()->first();
        $hpp = (float) $batch->unit_cost;
        $item = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);
        $item->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => $hpp,
        ]);
        $sale->load('items.itemBatches');

        // Create WIP journal
        $this->journalService->createForInProgressSale($sale);
        $this->assertEquals(1, JournalEntry::count());

        // Void the in_progress sale
        $sale->update([
            'status' => 'voided',
            'void_reason' => 'Test',
            'voided_by' => $this->admin->id,
            'voided_at' => now(),
        ]);

        $this->journalService->createReverseForVoidedInProgressSale($sale);

        $this->assertEquals(2, JournalEntry::count(), 'WIP + WIP reverse journals');

        // WIP reverse should balance
        $wipReverse = JournalEntry::where('reference_type', JournalEntry::class)
            ->where('reference_id', JournalEntry::where('reference_type', 'sale_wip')
                ->where('reference_id', $sale->id)->first()->id)
            ->first();
        $this->assertNotNull($wipReverse);
        $this->assertJournalBalanced($wipReverse, 'WIP reverse journal balanced');

        $wipReverse->load('lines.account');
        $cr3010 = $wipReverse->lines->first(fn($l) => $l->account?->code === '1-3010' && $l->credit > 0);
        $this->assertNotNull($cr3010, 'WIP reverse credits 1-3010');
        $this->assertEquals(50000, $cr3010->credit);

        $dr2010 = $wipReverse->lines->first(fn($l) => $l->account?->code === '1-2010' && $l->debit > 0);
        $this->assertNotNull($dr2010, 'WIP reverse debits 1-2010');
        $this->assertEquals(50000, $dr2010->debit);
    }

    // =================================================================
    // C10: Void PIN validation
    // =================================================================

    public function test_c10_no_pin_set_returns_422(): void
    {
        Auth::login($this->admin);
        // Admin has no void_pin set
        $this->assertNull($this->admin->void_pin);

        $product = $this->createProduct(100000, 10);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);
        $res->assertCreated();

        $sale = Sale::first();

        $res = $this->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'No PIN set',
            'pin' => '1234',
        ]);
        $res->assertStatus(422);
        $res->assertJson(['message' => 'Tidak ada PIN otorisasi yang diatur.', 'error_code' => 'no_void_pin']);
    }

    public function test_c10_void_with_wrong_pin_returns_422(): void
    {
        Auth::login($this->admin);
        $this->admin->void_pin = Hash::make('1234');
        $this->admin->save();

        $product = $this->createProduct(100000, 10);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);
        $res->assertCreated();

        $sale = Sale::first();

        $res = $this->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'Wrong PIN',
            'pin' => '9999',
        ]);
        $res->assertStatus(422);
        $res->assertJson(['message' => 'PIN otorisasi salah.']);
    }

    public function test_c10_two_admins_different_pins_both_work(): void
    {
        // Create second admin
        $adminRole = Role::where('name', 'super_admin')->first();
        $admin2 = User::factory()->create([
            'role_id' => $adminRole->id,
            'password' => 'password123',
            'is_active' => true,
            'void_pin' => Hash::make('5678'),
        ]);

        // Main admin has PIN '1234'
        $this->admin->void_pin = Hash::make('1234');
        $this->admin->save();

        $product = $this->createProduct(100000, 20);

        // --- Admin1 voids a sale with PIN 1234 ---
        Auth::login($this->admin);
        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);
        $res->assertCreated();
        $sale1 = Sale::first();

        Auth::login($this->admin);
        $res = $this->postJson("/api/sales/{$sale1->id}/void", [
            'reason' => 'Void by admin1',
            'pin' => '1234',
        ]);
        $res->assertOk();
        $this->assertEquals('voided', $sale1->fresh()->status, 'Admin1 PIN works');

        // --- Admin2 voids a sale with PIN 5678 ---
        Auth::login($this->admin);
        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);
        $res->assertCreated();
        $sale2 = Sale::find($res->json('data.id'));

        Auth::login($admin2);
        $res = $this->postJson("/api/sales/{$sale2->id}/void", [
            'reason' => 'Void by admin2',
            'pin' => '5678',
        ]);
        $res->assertOk();
        $this->assertEquals('voided', $sale2->fresh()->status, 'Admin2 PIN works');
    }

    public function test_c10_void_with_correct_pin_voids(): void
    {
        Auth::login($this->admin);
        $this->admin->void_pin = Hash::make('1234');
        $this->admin->save();

        $product = $this->createProduct(100000, 10);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);
        $res->assertCreated();

        $sale = Sale::first();

        $res = $this->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'Test void with PIN',
            'pin' => '1234',
        ]);
        $res->assertOk();
        $this->assertEquals('voided', $sale->fresh()->status);
    }

    public function test_c10_void_pin_controller_sets_pin(): void
    {
        Auth::login($this->admin);

        $res = $this->putJson('/api/me/void-pin', [
            'pin' => '5678',
        ]);
        $res->assertOk();

        $this->admin->refresh();
        $this->assertNotNull($this->admin->void_pin, 'void_pin should be set');
        $this->assertTrue(Hash::check('5678', $this->admin->void_pin), 'PIN should be hashed');
    }

    // D10: Kasir can void with admin's PIN (route allows kasir, PIN authorizes via any super_admin)
    public function test_c10_kasir_voids_with_correct_admin_pin(): void
    {
        // Set admin PIN
        $this->admin->void_pin = Hash::make('1234');
        $this->admin->save();

        // Kasir logs in
        Auth::login($this->kasir);

        $product = $this->createProduct(100000, 10);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);
        $res->assertCreated();

        $sale = Sale::first();

        // Kasir attempts void with correct admin PIN → 200
        $res = $this->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'Test void by kasir with admin PIN',
            'pin' => '1234',
        ]);
        $res->assertOk();
        $this->assertEquals('voided', $sale->fresh()->status);
    }

    public function test_c10_kasir_voids_with_wrong_admin_pin(): void
    {
        // Set admin PIN
        $this->admin->void_pin = Hash::make('1234');
        $this->admin->save();

        Auth::login($this->kasir);

        $product = $this->createProduct(100000, 10);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);
        $res->assertCreated();

        $sale = Sale::first();

        // Kasir attempts void with wrong PIN → 422
        $res = $this->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'Test void by kasir with wrong PIN',
            'pin' => '9999',
        ]);
        $res->assertStatus(422);
        $res->assertJson(['message' => 'PIN otorisasi salah.']);
    }

    // =================================================================
    // C19: QRIS payment rejected with 422
    // =================================================================

    public function test_c19_qris_payment_is_accepted_and_journaled_to_bank(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 10);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'qris',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);

        // K56: QRIS aktif, dicatat seperti Debit ke Bank (1-1120)
        $res->assertCreated();
        $this->assertEquals(1, Sale::count());
        $journal = JournalEntry::where('reference_type', Sale::class)->latest()->first();
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);
        $bank = $journal->lines->first(fn ($l) => $l->account?->code === '1-1120');
        $this->assertNotNull($bank, 'QRIS dijurnal ke bank 1-1120');
        $this->assertEqualsWithDelta(111000, $bank->debit, 0.01);
    }

    // =================================================================
    // C23: Overselling returns 422, not 500
    // =================================================================

    public function test_c23_overselling_returns_422_not_500(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 1); // Only 1 in stock

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 5, // Request 5, only 1 available
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 555000,
            'bon_status' => 'lunas',
        ]);

        $res->assertStatus(422);
        $this->assertStringContainsString('tidak mencukupi', $res->json('message'));
        $this->assertEquals(0, Sale::count(), 'No sale saved on oversell');
    }

    // =================================================================
    // C25: PUT /api/sales/{id} with status:pending on completed sale → 422
    // =================================================================

    public function test_c25_completed_sale_status_change_rejected(): void
    {
        Auth::login($this->admin);
        $product = $this->createProduct(100000, 10);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);
        $res->assertCreated();

        $sale = Sale::first();

        // Try to change status to pending via update endpoint
        $res = $this->putJson("/api/sales/{$sale->id}", [
            'status' => 'pending',
        ]);

        $res->assertStatus(422);
        $res->assertJson(['message' => 'Status transaksi ini tidak dapat diubah.']);
    }

    // =================================================================
    // C11: Pegawai can only see sales where mechanic_id = own employee id
    // =================================================================

    public function test_c11_pegawai_sees_only_own_sales(): void
    {
        Auth::login($this->pegawai);
        $product = $this->createProduct(100000, 20);

        // Create employee linked to this pegawai user
        $employee = Employee::create([
            'name' => 'Pegawai Test',
            'position' => 'Mechanic',
            'is_active' => true,
            'user_id' => $this->pegawai->id,
        ]);

        // Create two sales with different mechanics
        $saleOwn = Sale::create([
            'invoice_number' => 'INV-OWN-' . uniqid(),
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'tax_amount' => 11000,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'change_amount' => 0,
            'mode' => 'install',
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'dp',
            'mechanic_id' => $employee->id,
            'cashier_id' => $this->admin->id,
        ]);

        $otherEmployee = Employee::create([
            'name' => 'Other Mechanic',
            'position' => 'Mechanic',
            'is_active' => true,
        ]);

        Sale::create([
            'invoice_number' => 'INV-OTHER-' . uniqid(),
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'tax_amount' => 11000,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'change_amount' => 0,
            'mode' => 'install',
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'dp',
            'mechanic_id' => $otherEmployee->id,
            'cashier_id' => $this->admin->id,
        ]);

        $res = $this->getJson('/api/sales');
        $res->assertOk();

        $sales = $res->json();
        $this->assertCount(1, $sales, 'Pegawai only sees own sales');
        $this->assertEquals($saleOwn->id, $sales[0]['id']);
    }
}