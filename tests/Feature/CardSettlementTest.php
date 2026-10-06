<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\Category;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\Entity;
use App\Models\Supplier;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\User;
use App\Models\CustomerPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Tests for Card Settlement (F-33/F-34).
 * tests dir .gitignored; git add -f required.
 */
class CardSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected User $superAdmin;
    protected User $pegawai;
    protected Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsPdfSeeder::class);
        $this->seed(\Database\Seeders\AccountingSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasir = User::factory()->create([
            'password' => 'password123',
            'role_id' => $kasirRole->id,
        ]);

        $adminRole = Role::where('name', 'super_admin')->first();
        $this->superAdmin = User::factory()->create([
            'password' => 'password123',
            'role_id' => $adminRole->id,
            'void_pin' => Hash::make('1234'),
        ]);

        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $this->pegawai = User::factory()->create([
            'password' => 'password123',
            'role_id' => $pegawaiRole->id,
        ]);

        $this->entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
    }

    protected function createKreditSale(float $grandTotal = 250000): Sale
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);

        $product = Product::create([
            'name' => 'Ban ' . uniqid(),
            'sku'  => 'SKU-BAN-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'price_tier_1' => $grandTotal,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => null,
            'purchase_price' => $grandTotal / 2,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        return Sale::create([
            'invoice_number' => 'INV-KREDIT-' . uniqid(),
            'subtotal' => $grandTotal,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => $grandTotal,
            'payment_method' => 'kredit',
            'cash_received' => 0,
            'change_amount' => 0,
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->kasir->id,
        ]);
    }

    protected function createSplitSaleWithKredit(float $grandTotal = 300000, float $kreditAmount = 100000): Sale
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);

        $product = Product::create([
            'name' => 'Oli ' . uniqid(),
            'sku'  => 'SKU-OIL-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'price_tier_1' => $grandTotal,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => null,
            'purchase_price' => $grandTotal / 2,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-SPLIT-' . uniqid(),
            'subtotal' => $grandTotal,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash', // primary method
            'cash_received' => $grandTotal,
            'change_amount' => 0,
            'status' => 'completed',
            'bon_status' => 'lunas',
            'split_payments' => [
                ['method' => 'cash', 'amount' => $grandTotal - $kreditAmount],
                ['method' => 'kredit', 'amount' => $kreditAmount],
            ],
            'cashier_id' => $this->kasir->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => $grandTotal,
            'subtotal' => $grandTotal,
        ]);

        return $sale;
    }

    /**
     * Create a split DP sale: down payment paid via split (cash+debit), bon_status=dp.
     * AR receivable = grand_total - down_payment.
     */
    protected function createSplitDpSale(float $grandTotal = 316350, float $downPayment = 100000): Sale
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);

        $product = Product::create([
            'name' => 'Busi ' . uniqid(),
            'sku'  => 'SKU-BUSI-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'price_tier_1' => $grandTotal,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => null,
            'purchase_price' => $grandTotal / 2,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-DPS-' . uniqid(),
            'subtotal' => $grandTotal,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash',
            'cash_received' => $downPayment,
            'change_amount' => 0,
            'status' => 'completed',
            'bon_status' => 'dp',
            'down_payment' => $downPayment,
            'split_payments' => [
                ['method' => 'cash', 'amount' => $downPayment * 0.6],
                ['method' => 'debit', 'amount' => $downPayment * 0.4],
            ],
            'cashier_id' => $this->kasir->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => $grandTotal,
            'subtotal' => $grandTotal,
        ]);

        return $sale;
    }

    /**
     * Create a split sale with kredit part AND AR remainder:
     * grand_total = 500000, down_payment = 100000 (60000 cash + 40000 kredit), bon_status = dp.
     * Card receivable = 40000 (kredit part), AR receivable = 400000 (grand - down).
     */
    protected function createSplitDpWithKreditAndRemainder(
        float $grandTotal = 500000, float $downPayment = 100000,
        float $cashDown = 60000, float $kreditDown = 40000
    ): Sale {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);

        $product = Product::create([
            'name' => 'Filter ' . uniqid(),
            'sku'  => 'SKU-FILT-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'price_tier_1' => $grandTotal,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'purchase_price' => $grandTotal / 2,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-MIX-' . uniqid(),
            'subtotal' => $grandTotal,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash',
            'cash_received' => $downPayment,
            'change_amount' => 0,
            'status' => 'completed',
            'bon_status' => 'dp',
            'down_payment' => $downPayment,
            'split_payments' => [
                ['method' => 'cash', 'amount' => $cashDown],
                ['method' => 'kredit', 'amount' => $kreditDown],
            ],
            'cashier_id' => $this->kasir->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => $grandTotal,
            'subtotal' => $grandTotal,
        ]);

        return $sale;
    }

    /**
     * Test: (a) A single kredit sale appears in open receivables with outstanding = grand_total.
     */
    public function test_kredit_sale_appears_in_open_receivables(): void
    {
        Auth::login($this->kasir);

        $sale = $this->createKreditSale(250000);

        // The sale should appear in the receivables list
        $response = $this->getJson('/api/customer-payments?method=kredit');
        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertNotEmpty($data, 'Kredit sales should be listed in receivables');

        // Find our sale in the list
        $found = collect($data)->firstWhere('sale_id', $sale->id);
        $this->assertNotNull($found, 'Kredit sale should appear in receivables list');
        $this->assertEquals(250000, $found['outstanding'], 'Outstanding should equal grand_total');
    }

    /**
     * Test: (b) Settle part of a kredit sale -> journal Dr 1-1120 / Cr 1-1220, outstanding reduced.
     */
    public function test_partial_settlement_reduces_outstanding_and_creates_journal(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createKreditSale(250000);

        // Settle 100000 (partial)
        $response = $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 100000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);

        $response->assertStatus(201);

        // Outstanding should be reduced to 150000
        $outstandingResponse = $this->getJson("/api/sales/{$sale->id}/outstanding");
        $this->assertEqualsWithDelta(150000, $outstandingResponse->json('data.outstanding'), 0.01);

        // Verify journal: Dr 1-1120 / Cr 1-1220
        $payment = CustomerPayment::where('sale_id', $sale->id)->first();
        $this->assertNotNull($payment);

        $journal = JournalEntry::where('reference_type', CustomerPayment::class)
            ->where('reference_id', $payment->id)
            ->first();

        $this->assertNotNull($journal, 'Journal entry created');

        $bankLine = $journal->lines->first(fn ($l) => $l->account?->code === '1-1120');
        $this->assertNotNull($bankLine, 'Bank line exists');
        $this->assertEquals(100000, (float) $bankLine->debit);

        $kpkLine = $journal->lines->first(fn ($l) => $l->account?->code === '1-1220');
        $this->assertNotNull($kpkLine, 'KPK line exists');
        $this->assertEquals(100000, (float) $kpkLine->credit);
    }

    /**
     * Test: (c) Settle the rest -> outstanding 0, sale leaves the list.
     */
    public function test_full_settlement_clears_outstanding(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createKreditSale(250000);

        // First settlement: 100000
        $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 100000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);

        // Second settlement: 150000 (remaining)
        $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 150000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);

        // Outstanding should be 0
        $outstandingResponse = $this->getJson("/api/sales/{$sale->id}/outstanding");
        $this->assertEqualsWithDelta(0, $outstandingResponse->json('data.outstanding'), 0.01);

        // Sale should NOT appear in the receivables list (outstanding = 0)
        $listResponse = $this->getJson('/api/customer-payments');
        $data = $listResponse->json('data');
        $found = collect($data)->firstWhere('sale_id', $sale->id);
        $this->assertNull($found, 'Fully settled sale should not appear in receivables list');
    }

    /**
     * Test: (d) Over-settlement should be rejected with 422.
     */
    public function test_over_settlement_rejected(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createKreditSale(250000);

        // Try to settle 300000 (50000 over)
        $response = $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 300000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);

        $response->assertStatus(422);
    }

    /**
     * Test: (e) A split sale's kredit part is listed with only the kredit amount.
     */
    public function test_split_sale_kredit_part_shows_only_kredit_amount(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createSplitSaleWithKredit(300000, 100000); // 200000 cash + 100000 kredit

        // Get receivables list with kredit filter
        $response = $this->getJson('/api/customer-payments?method=kredit');
        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertIsArray($data, 'Response data should be an array');
        
        $found = collect($data)->firstWhere('sale_id', $sale->id);

        $this->assertNotNull($found, 'Split sale with kredit part should appear in kredit list');
        // Outstanding should be only the kredit amount (100000), not grand_total
        $this->assertEqualsWithDelta(100000, $found['outstanding'], 0.01,
            'Outstanding should be only the kredit portion');
    }

    /**
     * Test: (f) Settlement by a role without permission -> 403.
     */
    public function test_settlement_by_unauthorized_role_returns_403(): void
    {
        // Gudang attempt
        $gudangRole = Role::where('name', 'gudang')->first();
        $gudang = User::factory()->create(['role_id' => $gudangRole->id]);
        $this->actingAs($gudang);

        $sale = $this->createKreditSale(250000);

        $response = $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 100000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);

        $response->assertStatus(403);

        // Pegawai attempt
        $this->actingAs($this->pegawai);
        $response = $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 100000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);

        $response->assertStatus(403);

        // Kasir should succeed
        $this->actingAs($this->kasir);
        $response = $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 100000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);

        $response->assertStatus(201);
    }

    /**
     * Test: (g) The method filter returns only credit-card rows when selected.
     */
    public function test_method_filter_returns_only_kredit_sales(): void
    {
        $this->actingAs($this->kasir);

        // Create a regular (cash) receivable sale
        $cashSale = Sale::create([
            'invoice_number' => 'INV-CASH-' . uniqid(),
            'subtotal' => 100000,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'bon_status' => 'hutang',
            'down_payment' => 50000,
            'status' => 'completed',
            'cashier_id' => $this->kasir->id,
        ]);

        // Create a kredit sale
        $kreditSale = $this->createKreditSale(250000);

        // Get all receivables (no filter)
        $allResponse = $this->getJson('/api/customer-payments');
        $allData = $allResponse->json('data');
        $allIds = collect($allData)->pluck('sale_id')->toArray();

        $this->assertContains($cashSale->id, $allIds, 'Cash sale should appear in all list');
        $this->assertContains($kreditSale->id, $allIds, 'Kredit sale should appear in all list');

        // Get kredit-only filter
        $kreditResponse = $this->getJson('/api/customer-payments?method=kredit');
        $kreditData = $kreditResponse->json('data');
        $kreditIds = collect($kreditData)->pluck('sale_id')->toArray();

        $this->assertNotContains($cashSale->id, $kreditIds, 'Cash sale should NOT appear in kredit-only list');
        $this->assertContains($kreditSale->id, $kreditIds, 'Kredit sale should appear in kredit-only list');
    }

    /**
     * Test: Status filter filters correctly.
     */
    public function test_status_filter_hutang_filter(): void
    {
        $this->actingAs($this->kasir);

        $hutangSale = Sale::create([
            'invoice_number' => 'INV-HUTANG-' . uniqid(),
            'subtotal' => 100000,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'bon_status' => 'hutang',
            'down_payment' => 0,
            'status' => 'completed',
            'cashier_id' => $this->kasir->id,
        ]);

        $response = $this->getJson('/api/customer-payments?bon_status=hutang');
        $data = $response->json('data');
        $ids = collect($data)->pluck('sale_id')->toArray();

        $this->assertContains($hutangSale->id, $ids, 'Hutang sale should appear in hutang filter');
    }

    /**
     * Test: DP filter works.
     */
    public function test_status_filter_dp(): void
    {
        $this->actingAs($this->kasir);

        $dpSale = Sale::create([
            'invoice_number' => 'INV-DP-' . uniqid(),
            'subtotal' => 200000,
            'grand_total' => 222000,
            'payment_method' => 'cash',
            'bon_status' => 'dp',
            'down_payment' => 50000,
            'status' => 'completed',
            'cashier_id' => $this->kasir->id,
        ]);

        $response = $this->getJson('/api/customer-payments?bon_status=dp');
        $data = $response->json('data');
        $ids = collect($data)->pluck('sale_id')->toArray();

        $this->assertContains($dpSale->id, $ids, 'DP sale should appear in dp filter');
    }

    /**
     * R1(a): Split DP sale (cash+debit down payment) — AR receivable = grand_total - down_payment.
     * Ordinary payment reduces AR, journal Dr bank / Cr 1-1210.
     */
    public function test_split_dp_sale_ar_receivable_and_ordinary_payment(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createSplitDpSale(316350, 100000); // 60000 cash + 40000 debit DP

        // ar_outstanding = 316350 - 100000 = 216350
        $osResponse = $this->getJson("/api/sales/{$sale->id}/outstanding");
        $os = $osResponse->json('data');
        $this->assertEqualsWithDelta(216350, $os['ar_outstanding'], 0.01, 'AR outstanding = grand_total - down_payment');
        $this->assertEqualsWithDelta(0, $os['card_outstanding'], 0.01, 'No card receivable for cash+debit DP');
        $this->assertEqualsWithDelta(216350, $os['outstanding'], 0.01, 'Total outstanding = AR outstanding');

        // Ordinary payment of 100000 → Dr 1-1120 / Cr 1-1210, reduces AR
        $response = $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 100000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1120',
        ]);
        $response->assertStatus(201);

        // AR outstanding now = 216350 - 100000 = 116350
        $osResponse = $this->getJson("/api/sales/{$sale->id}/outstanding");
        $os = $osResponse->json('data');
        $this->assertEqualsWithDelta(116350, $os['ar_outstanding'], 0.01, 'AR outstanding reduced by payment');
        $this->assertEqualsWithDelta(0, $os['card_outstanding'], 0.01, 'Card unchanged');

        // Verify ordinary payment journal: Dr 1-1120 / Cr 1-1210
        $payment = CustomerPayment::where('sale_id', $sale->id)->first();
        $this->assertNotNull($payment);
        $this->assertFalse($payment->is_card_settlement, 'Payment is ordinary AR, not card settlement');

        $journal = JournalEntry::where('reference_type', CustomerPayment::class)
            ->where('reference_id', $payment->id)
            ->first();
        $this->assertNotNull($journal, 'Journal entry created');

        $bankLine = $journal->lines->first(fn ($l) => $l->account?->code === '1-1120');
        $this->assertNotNull($bankLine);
        $this->assertEquals(100000, (float) $bankLine->debit);

        $arLine = $journal->lines->first(fn ($l) => $l->account?->code === '1-1210');
        $this->assertNotNull($arLine);
        $this->assertEquals(100000, (float) $arLine->credit, 'Should credit 1-1210 PIUTANG USAHA');
    }

    /**
     * R1(b): Split sale cash+kredit lunas — only the kredit amount is open as card receivable.
     * Settlement Dr 1-1120 / Cr 1-1220.
     */
    public function test_split_sale_lunas_kredit_only_open_for_settlement(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createSplitSaleWithKredit(300000, 100000); // 200000 cash + 100000 kredit, lunas

        // Card receivable = 100000 (kredit part only)
        $osResponse = $this->getJson("/api/sales/{$sale->id}/outstanding");
        $os = $osResponse->json('data');
        $this->assertEqualsWithDelta(0, $os['ar_outstanding'], 0.01, 'No AR receivable for lunas split sale');
        $this->assertEqualsWithDelta(100000, $os['card_outstanding'], 0.01, 'Card receivable = kredit part');

        // Ordinary payment should be rejected (no AR to pay)
        $response = $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 10000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);
        $response->assertStatus(422);

        // Card settlement should work
        $response = $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 100000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);
        $response->assertStatus(201);

        // Card outstanding should be 0
        $osResponse = $this->getJson("/api/sales/{$sale->id}/outstanding");
        $os = $osResponse->json('data');
        $this->assertEqualsWithDelta(0, $os['card_outstanding'], 0.01, 'Card fully settled');
        $this->assertEqualsWithDelta(0, $os['outstanding'], 0.01);
    }

    /**
     * R1(c): Split DP with kredit part AND remainder — both pools open, each payable via its own endpoint,
     * over-payment of either → 422.
     */
    public function test_split_dp_with_kredit_and_remainder_both_pools(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createSplitDpWithKreditAndRemainder(500000, 100000, 60000, 40000);

        // AR receivable = 500000 - 100000 = 400000
        // Card receivable = 40000 (kredit part)
        $osResponse = $this->getJson("/api/sales/{$sale->id}/outstanding");
        $os = $osResponse->json('data');
        $this->assertEqualsWithDelta(400000, $os['ar_outstanding'], 0.01, 'AR = grand_total - down_payment');
        $this->assertEqualsWithDelta(40000, $os['card_outstanding'], 0.01, 'Card = kredit DP part');
        $this->assertEqualsWithDelta(440000, $os['outstanding'], 0.01, 'Total = AR + card');

        // Ordinary payment of 400000 (full AR) — should succeed
        $response = $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 400000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1120',
        ]);
        $response->assertStatus(201);

        // AR outstanding = 0, card outstanding = 40000 (unchanged)
        $osResponse = $this->getJson("/api/sales/{$sale->id}/outstanding");
        $os = $osResponse->json('data');
        $this->assertEqualsWithDelta(0, $os['ar_outstanding'], 0.01, 'AR fully paid');
        $this->assertEqualsWithDelta(40000, $os['card_outstanding'], 0.01, 'Card unchanged after AR payment');

        // Ordinary payment of 1 more → 422 (AR already 0)
        $response = $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 1,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1120',
        ]);
        $response->assertStatus(422);

        // Over-settlement of card (try 50000) → 422
        $response = $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 50000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);
        $response->assertStatus(422);

        // Correct card settlement of 40000 → 201
        $response = $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 40000,
            'bank_account_code' => '1-1120',
            'fee_amount' => 0,
            'settled_at' => now()->toDateString(),
        ]);
        $response->assertStatus(201);

        // Everything should be settled
        $osResponse = $this->getJson("/api/sales/{$sale->id}/outstanding");
        $os = $osResponse->json('data');
        $this->assertEqualsWithDelta(0, $os['outstanding'], 0.01, 'Fully settled');
    }

    /**
     * R2: Split sale with only cash + debit parts must NOT appear under card filter.
     */
    public function test_split_cash_debit_sale_not_in_kredit_filter(): void
    {
        $this->actingAs($this->kasir);

        // Split sale: 200000 cash + 100000 debit, lunas (no kredit part)
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $product = Product::create([
            'name' => 'Busi ' . uniqid(),
            'sku'  => 'SKU-BUSI2-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'price_tier_1' => 300000,
            'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'purchase_price' => 150000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        $cashDebitSale = Sale::create([
            'invoice_number' => 'INV-CASHDEB-' . uniqid(),
            'subtotal' => 300000,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 300000,
            'payment_method' => 'cash',
            'cash_received' => 300000,
            'change_amount' => 0,
            'status' => 'completed',
            'bon_status' => 'lunas',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 200000],
                ['method' => 'debit', 'amount' => 100000],
            ],
            'cashier_id' => $this->kasir->id,
        ]);
        SaleItem::create([
            'sale_id' => $cashDebitSale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 300000,
            'subtotal' => 300000,
        ]);

        // method=kredit filter
        $response = $this->getJson('/api/customer-payments?method=kredit');
        $data = $response->json('data');
        $kreditIds = collect($data)->pluck('sale_id')->toArray();
        $this->assertNotContains($cashDebitSale->id, $kreditIds, 'Cash+debit split sale must NOT appear under kredit filter');

        // bon_status=kredit filter (same semantics: has open card amount)
        $response = $this->getJson('/api/customer-payments?bon_status=kredit');
        $data = $response->json('data');
        $kreditStatusIds = collect($data)->pluck('sale_id')->toArray();
        $this->assertNotContains($cashDebitSale->id, $kreditStatusIds, 'Cash+debit split sale must NOT appear under kredit status filter');
    }
}