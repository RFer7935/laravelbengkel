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
}