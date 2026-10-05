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
use App\Models\JournalLine;
use App\Services\SaleJournalService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Tests for DP sale receivable handling.
 * tests dir .gitignored; git add -f required.
 */
class DpSaleReceivableTest extends TestCase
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

        $adminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->admin = User::factory()->create([
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);
        $this->kasir = User::factory()->create([
            'role_id' => \App\Models\Role::where('name', 'kasir')->first()->id,
            'is_active' => true,
        ]);

        $this->journalService = app(SaleJournalService::class);
    }

    protected function createProduct(float $price, float $stock = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test Produk ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $this->unit->id,
            'price_tier_1'  => $price,
            'is_tax_exempt' => false,
            'product_type'  => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => round($price / 2, 2),
            'unit_cost' => round($price / 2, 2),
            'quantity_received' => $stock,
            'quantity_remaining' => $stock,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = (float) $journal->lines->sum('debit');
        $cr = (float) $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01,
            "Jurnal tidak seimbang: debit={$dr}, credit={$cr}");
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn ($l) => $l->account?->code === $code);
    }

    // === Test (a): Purchase DP sale → cash = down_payment, AR = grand_total - down_payment ===
    public function test_purchase_dp_sale_creates_correct_receivable(): void
    {
        Auth::login($this->admin);

        // Set up product: Rp 245.000, 11% tax → subtotal=245k, tax=26,950, grand_total=271,950
        $product = $this->createProduct(245000, 10);

        // Create DP sale: grand_total 271,950, down_payment 100,000
        $sale = Sale::create([
            'invoice_number' => 'INV-DP-' . uniqid(),
            'subtotal' => 245000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_rate' => 11,
            'tax_amount' => 26950,
            'grand_total' => 271950,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'mode' => 'purchase',
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'dp',
            'down_payment' => 100000,
            'cashier_id' => $this->admin->id,
        ]);

        // Create sale item
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 245000,
            'subtotal' => 245000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_amount' => 26950,
        ]);

        // Create item batch relationship
        $batch = $product->stockBatches()->first();
        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => $batch->purchase_price,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);

        $this->assertNotNull($journal, 'Journal should be created');
        $this->assertJournalBalanced($journal);

        // 1-1110 Kas debit = down_payment (100,000)
        $kasLine = $this->lineFor($journal, '1-1110');
        $this->assertNotNull($kasLine, 'Akun Kas 1-1110 harus ada');
        $this->assertEqualsWithDelta(100000, $kasLine->debit, 1,
            'Kas = down_payment = 100.000');

        // 1-1210 PIUTANG USAHA debit = grand_total - down_payment = 171,950
        $arLine = $this->lineFor($journal, '1-1210');
        $this->assertNotNull($arLine, 'Akun PIUTANG USAHA 1-1210 harus ada');
        $this->assertEqualsWithDelta(171950, $arLine->debit, 1,
            'Piutang = grand_total - down_payment = 171.950');

        // Revenue line should exist
        $revLine = $this->lineFor($journal, '4-1100');
        $this->assertNotNull($revLine, 'Akun Pendapatan Jual 4-1100 harus ada');
        $this->assertEqualsWithDelta(245000, $revLine->credit, 1,
            'Pendapatan Jual = subtotal = 245.000');

        // Tax line should exist
        $taxLine = $this->lineFor($journal, '2-4110');
        $this->assertNotNull($taxLine, 'Akun PPN Keluaran 2-4110 harus ada');
        $this->assertEqualsWithDelta(26950, $taxLine->credit, 1,
            'PPN Keluaran = 26.950');

        // Total debits == total credits verified by assertJournalBalanced
    }

    // === Test (b): Install DP sale (in_progress) → 1-1110 debit, 2-3100 credit, no revenue ===
    public function test_install_dp_sale_in_progress_creates_dp_journal(): void
    {
        Auth::login($this->admin);

        $product = $this->createProduct(100000, 10);

        // Create install mode DP sale that is in_progress
        $sale = Sale::create([
            'invoice_number' => 'INV-INSTALL-DP-' . uniqid(),
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_rate' => 11,
            'tax_amount' => 11000,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'cash_received' => 50000,
            'change_amount' => 0,
            'mode' => 'install',
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'dp',
            'down_payment' => 50000,
            'mechanic_id' => null,
            'plate_number' => null,
            'motorcycle_type' => 'Honda MX',
            'cashier_id' => $this->admin->id,
        ]);

        // Create sale item
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);

        // Create item batch
        $batch = $product->stockBatches()->first();
        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => $batch->purchase_price,
        ]);

        // Call createForInProgressSale - this should create WIP + DP journal
        $journal = $this->journalService->createForInProgressSale($sale->fresh());

        $this->assertNotNull($journal, 'Journal should be created for in_progress install sale');

        // Load account codes
        $journal->load('lines.account');

        // 1-1110 Kas debit = down_payment
        $kasLine = $journal->lines->first(fn ($l) => $l->account?->code === '1-1110' && $l->debit > 0);
        $this->assertNotNull($kasLine, 'Akun Kas 1-1110 debit harus ada');
        $this->assertEqualsWithDelta(50000, $kasLine->debit, 1,
            'Kas = down_payment = 50.000');

        // 2-3100 UANG MUKA PESANAN PENJUALAN credit exists
        $dpLine = $journal->lines->first(fn ($l) => $l->account?->code === '2-3100' && $l->credit > 0);
        $this->assertNotNull($dpLine, 'Akun 2-3100 UANG MUKA PESANAN PENJUALAN harus ada');
        $this->assertGreaterThan(0, $dpLine->credit, '2-3100 harus memiliki credit');

        // No 4-1100 revenue line
        $revLine = $journal->lines->first(fn ($l) => $l->account?->code === '4-1100');
        $this->assertNull($revLine, ' tidak boleh ada line Pendapatan Jual 4-1100');

        $this->assertJournalBalanced($journal);
    }

    // === Test (c): DP sale with down_payment = 0 → 422 with Indonesian message ===
    public function test_dp_sale_with_zero_down_payment_rejected(): void
    {
        Auth::login($this->admin);

        $product = $this->createProduct(245000, 10);

        Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 245000,
            'discount_amount' => 0,
            'tax_amount' => 26950,
            'grand_total' => 271950,
            'payment_method' => 'cash',
            'cash_received' => 0,
            'change_amount' => 0,
            'mode' => 'purchase',
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'dp',
            'down_payment' => 0, // Invalid: DP cannot be 0
            'cashier_id' => $this->admin->id,
        ]);

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash',
            'bon_status' => 'dp',
            'down_payment' => 0,
        ]);

        $response->assertStatus(422);
        $this->assertNotEmpty($response->json('errors.down_payment'),
            'Harus ada error di field down_payment');
    }

    // === Test (d): DP sale with down_payment >= grand_total → 422 ===
    public function test_dp_sale_with_down_payment_above_total_rejected(): void
    {
        Auth::login($this->admin);

        $product = $this->createProduct(100000, 10);

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash',
            'bon_status' => 'dp',
            'down_payment' => 200000, // grand_total will be 111,000, so this is invalid
        ]);

        $response->assertStatus(422);
        $this->assertNotEmpty($response->json('errors.down_payment'),
            'Harus ada error di field down_payment');
    }
}