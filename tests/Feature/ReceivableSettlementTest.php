<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Customer;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Entity;
use App\Models\Role;
use App\Models\User;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\SaleJournalService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for B4 customer receivable settlement.
 * tests dir .gitignored; git add -f required.
 */
class ReceivableSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected User $superAdmin;
    protected User $pegawai;
    protected Entity $entity;
    protected Product $product;
    protected Sale $sale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);

        $adminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $pegawaiRole = Role::where('name', 'pegawai')->first();

        $this->superAdmin = User::factory()->create([
            'role_id' => $adminRole->id,
            'password' => 'password123',
        ]);
        $this->kasir = User::factory()->create([
            'role_id' => $kasirRole->id,
            'password' => 'password123',
        ]);
        $this->pegawai = User::factory()->create([
            'role_id' => $pegawaiRole->id,
            'password' => 'password123',
        ]);

        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
    }

    protected function createHutangSale(float $grandTotal = 165000, float $downPayment = 0): Sale
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);

        $product = Product::create([
            'name' => 'Lemari ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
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

        $customer = Customer::create([
            'name' => 'Customer Hutang',
            'phone' => '08123456789',
            'price_tier' => 1,
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'cashier_id' => $this->kasir->id,
            'subtotal' => $grandTotal,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash',
            'cash_received' => $downPayment,
            'change_amount' => 0,
            'status' => 'completed',
            'bon_status' => 'hutang',
            'down_payment' => $downPayment,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => $grandTotal,
            'discount_amount' => 0,
            'subtotal' => $grandTotal,
            'price_tier_used' => 1,
        ]);

        return $sale;
    }

    protected function createKreditSale(float $grandTotal = 250000): Sale
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);

        $product = Product::create([
            'name' => 'Ban ' . uniqid(),
            'sku' => 'SKU-BAN-' . uniqid(),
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

        $customer = Customer::create([
            'name' => 'Dealer Customer',
            'phone' => '08987654321',
            'price_tier' => 4,
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-KREDIT-' . uniqid(),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'cashier_id' => $this->kasir->id,
            'subtotal' => $grandTotal,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => $grandTotal,
            'payment_method' => 'kredit',
            'cash_received' => 0,
            'change_amount' => 0,
            'status' => 'completed',
            'bon_status' => 'hutang',
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => $grandTotal,
            'discount_amount' => 0,
            'subtotal' => $grandTotal,
            'price_tier_used' => 4,
        ]);

        return $sale;
    }

    protected function getOutstanding($sale)
    {
        // Outstanding via the journal service (receivable part - Σ payments)
        $service = app(\App\Services\CustomerPaymentJournalService::class);
        $os = $service->outstandingFor($sale);
        return (float) $os['outstanding'];
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = (float) $journal->lines->sum('debit');
        $cr = (float) $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01, "Jurnal tidak seimbang: debit={$dr}, credit={$cr}");
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn ($l) => $l->account?->code === $code);
    }

    /**
     * Test: hutang sale 165000 → pay 100000 (journal Dr 1-1110 / Cr 1-1210, outstanding 65000)
     */
    public function test_partial_payment_decreases_outstanding_creates_journal(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createHutangSale(165000);

        // Verify initial state: bon_status hutang, outstanding = grand_total
        $this->assertEquals('hutang', $sale->bon_status);
        $this->assertEqualsWithDelta(165000, $this->getOutstanding($sale), 0.01);

        // Pay 100000
        $response = $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 100000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
            'notes' => 'Pembayaran sebagian',
        ]);

        // EXPECT: 201 created with journal
        $response->assertStatus(201);

        // Verify outstanding = 65000
        $sale->refresh();
        $this->assertEqualsWithDelta(65000, $this->getOutstanding($sale), 0.01);

        // Verify journal created: Dr 1-1110 / Cr 1-1210
        $journal = JournalEntry::where('reference_type', \App\Models\CustomerPayment::class)
            ->where('reference_id', $response->json('data.payment_id'))
            ->first();
        $this->assertNotNull($journal, 'Journal entry should be created');
        $this->assertJournalBalanced($journal);

        $this->assertEquals(100000, (float) $this->lineFor($journal, '1-1110')->debit);
        $this->assertEquals(100000, (float) $this->lineFor($journal, '1-1210')->credit);
    }

    /**
     * Test: pay remaining 65000 → bon_status lunas
     */
    public function test_full_payment_sets_bon_status_lunas(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createHutangSale(165000);

        // Pay 100000
        $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 100000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);

        // Pay 65000 (remaining)
        $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 65000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);

        $sale->refresh();
        $this->assertEquals('lunas', $sale->bon_status);
        $this->assertEquals(0, $this->getOutstanding($sale));
    }

    /**
     * Test: pay 1 more after full payment → 422 overpay rejected
     */
    public function test_overpayment_returns_422(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createHutangSale(165000);

        // Pay full 165000
        $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 165000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);

        $sale->refresh();
        $this->assertEquals('lunas', $sale->bon_status);

        // Try to pay 1 more
        $response = $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 1,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);

        $response->assertStatus(422);
    }

    /**
     * Test: DP sale → outstanding = total - DP
     */
    public function test_dp_sale_outstanding_calculation(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createHutangSale(165000, 33000); // 33000 DP

        $this->assertEquals('hutang', $sale->bon_status);
        $this->assertEqualsWithDelta(132000, $this->getOutstanding($sale), 0.01);

        // Pay DP amount should reduce outstanding by DP
        // Note: DP was already received, so outstanding should be 165000 - 33000 = 132000
    }

    /**
     * Test: card settlement of kredit sale → Dr bank / Cr 1-1220
     */
    public function test_card_settlement_creates_journal(): void
    {
        $this->actingAs($this->kasir);

        $sale = $this->createKreditSale(250000);

        // Verify it's a kredit sale (full receivable)
        $this->assertEquals('kredit', $sale->payment_method);
        $this->assertEqualsWithDelta(250000, $this->getOutstanding($sale), 0.01);

        // Settle the card receivable
        $response = $this->postJson('/api/customer-payments/settle-card', [
            'sale_id' => $sale->id,
            'amount_received' => 250000,
            'bank_account_code' => '1-1120', // Bank BCA
            'fee_amount' => 2500,
            'settled_at' => now()->toDateString(),
        ]);

        // EXPECT: 201 with journal Dr 1-1120 + Dr 6-xxxx / Cr 1-1220
        $response->assertStatus(201);

        // Verify journal
        $journal = JournalEntry::where('reference_type', \App\Models\CustomerPayment::class)
            ->where('reference_id', $response->json('data.settlement_id'))
            ->first();
        $this->assertNotNull($journal);

        $this->assertJournalBalanced($journal);

        // Bank (1-1120) Dr = amount_received - fee
        $bankLine = $this->lineFor($journal, '1-1120');
        $this->assertEquals(247500, (float) $bankLine->debit);

        // Fee account Dr = 2500 (8-1000 BIAYA LAIN)
        $feeLine = $this->lineFor($journal, '8-1000');
        $this->assertEquals(2500, (float) $feeLine->debit);

        // 1-1220 Cr = 250000 (full amount)
        $kpkLine = $this->lineFor($journal, '1-1220');
        $this->assertEquals(250000, (float) $kpkLine->credit);
    }

    /**
     * Test: kasir can pay, gudang/pegawai get 403
     */
    public function test_role_gate_allows_kasir_denies_gudang_pegawai(): void
    {
        // Gudang attempt
        $this->actingAs($this->gudang ??= User::factory()->create([
            'role_id' => Role::where('name', 'gudang')->first()->id,
            'password' => 'password123',
        ]));

        $sale = $this->createHutangSale(165000);

        $response = $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 100000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);
        $response->assertStatus(403);

        // Pegawai attempt
        $this->actingAs($this->pegawai);
        $response = $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 100000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);
        $response->assertStatus(403);

        // Kasir should succeed
        $this->actingAs($this->kasir);
        $response = $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id,
            'amount' => 100000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);
        $response->assertStatus(201);
    }
}