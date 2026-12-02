<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\Supplier;
use App\Models\StockBatch;
use App\Models\Entity;
use App\Models\SaleItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\SaleJournalService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Tests for SaleJournalService.
 * tests dir .gitignored; git add -f required.
 */
class SaleJournalServiceTest extends TestCase
{
    use RefreshDatabase;

    protected SaleJournalService $journalService;
    protected User $user;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Auth::login($this->user);

        // Seed company-level accounts from PDF (entity_id = NULL)
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        \App\Models\Setting::set('service_revenue_split', 'abc'); // K95h: tes ini memeriksa jurnal satu buku ABC

        $this->entity   = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse']);
        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->unit     = Unit::create(['name' => 'Pcs', 'abbreviation' => 'P']);

        $this->journalService = app(SaleJournalService::class);
    }

    protected function createProduct(float $price, float $stock = 10, string $type = 'product'): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $this->unit->id,
            'price_tier_1'  => $price,
            'is_tax_exempt' => false,
            'product_type'  => $type,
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

    protected function makeSale(Product $product, array $overrides = []): Sale
    {
        $qty  = $overrides['quantity'] ?? 1;
        $price = $product->price_tier_1;

        $taxMode = $overrides['tax_mode'] ?? 'exclude';
        if ($taxMode === 'include') {
            $subtotal      = $price * $qty;
            $tax           = round($subtotal * 11 / 111, 2);
            $grandTotal    = $subtotal;   // include: tax already in subtotal
        } else {
            $subtotal      = $price * $qty;
            $tax           = round($subtotal * 0.11, 2);
            $grandTotal    = $subtotal + $tax;
        }

        $grandTotal += $overrides['service_fee'] ?? 0;
        $grandTotal -= $overrides['discount_amount'] ?? 0;

        $defaults = [
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => $subtotal,
            'discount_amount' => $overrides['discount_amount'] ?? 0,
            'discount_type' => 'fixed',
            'tax_rate' => 11,
            'tax_amount' => $tax,
            'grand_total' => round($grandTotal, 2),
            'payment_method' => $overrides['payment_method'] ?? 'cash',
            'cash_received' => $overrides['cash_received'] ?? 0,
            'change_amount' => $overrides['change_amount'] ?? 0,
            'mode' => $overrides['mode'] ?? 'purchase',
            'service_fee' => $overrides['service_fee'] ?? 0,
            'service_name' => $overrides['service_name'] ?? null,
            'tax_mode' => $taxMode,
            'status' => $overrides['status'] ?? Sale::STATUS_COMPLETED,
            'bon_status' => $overrides['bon_status'] ?? 'lunas',
            'down_payment' => $overrides['down_payment'] ?? 0,
            'cashier_id' => $this->user->id,
        ];
        // cash_received default: full dibayar tunai
        if (!isset($overrides['cash_received'])) {
            $defaults['cash_received'] = round($grandTotal, 2);
            $defaults['change_amount'] = 0;
        }

        $sale = Sale::create($defaults);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => $price,
            'subtotal' => $subtotal,
        ]);

        $batch = $product->stockBatches()->first();
        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => $qty,
            'hpp_at_sale' => $batch->purchase_price,
        ]);

        return $sale;
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = $journal->lines->sum('debit');
        $cr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01,
            "Jurnal tidak seimbang: debit={$dr}, credit={$cr}");
    }

    /**
     * Cari satu baris jurnal berdasarkan KODE akun lewat relasi chart_of_accounts.
     * Tabel journal_lines tidak punya kolom account_code, hanya account_id.
     * Relasi akun di-eager-load sekali agar tidak memicu lazy-load per baris.
     */
    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');

        return $journal->lines->first(fn (JournalLine $line) => $line->account?->code === $code);
    }

    // === Test 1: Tunai lunas seimbang ===
    public function test_cash_lunas_seimbang(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $this->assertNotNull($this->lineFor($journal, '1-1110'), 'Akun Kas 1-1110 tidak ditemukan');
        $this->assertNotNull($this->lineFor($journal, '4-1100'), 'Akun Pendapatan Jual 4-1100 tidak ditemukan');
    }

    // === Test 1b: Tunai lunas DENGAN KEMBALIAN ===
    public function test_cash_lunas_with_change(): void
    {
        $product = $this->createProduct(100000, 10);
        // subtotal=100k, tax=11k, grand=111k; customer bayar 200k, change=89k
        $sale = $this->makeSale($product, [
            'cash_received' => 200000,
            'change_amount' => 89000,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        // Kas yang masuk = 200000 - 89000 = 111000 = grand_total
        $kasLine = $this->lineFor($journal, '1-1110');
        $this->assertEquals(111000, $kasLine->debit, 'Kas bersih = cash_received - change_amount');
    }

    // === Test 2: HPP × quantity ===
    public function test_hpp_multiplied_by_quantity(): void
    {
        $product = $this->createProduct(50000, 10);
        $sale = $this->makeSale($product, ['quantity' => 3]);

        $journal = $this->journalService->createForCompletedSale($sale);

        $hppLine = $this->lineFor($journal, '5-1300');
        $invLine = $this->lineFor($journal, '1-2010');
        $this->assertEquals(75000, $hppLine->debit, 'HPP = 25000 × 3');
        $this->assertEquals(75000, $invLine->credit, 'Persediaan kredit = HPP');
    }

    // === Test 3: Idempotensi ===
    public function test_same_sale_cannot_create_duplicate_journal(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product);

        $journal1 = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal1);
        $this->assertEquals(1, JournalEntry::count());

        $this->expectException(InvalidArgumentException::class);
        $this->journalService->createForCompletedSale($sale);
    }

    // === Test 4: Void → jurnal pembalik ===
    public function test_void_creates_reverse_journal_with_opposite_values(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product, ['discount_amount' => 5000, 'cash_received' => 0]);

        $normalJournal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($normalJournal);
        $this->assertJournalBalanced($normalJournal);

        $sale->update([
            'status' => Sale::STATUS_VOIDED,
            'void_reason' => 'Test void',
            'voided_by' => $this->user->id,
            'voided_at' => now(),
        ]);

        $reverseJournal = $this->journalService->createReverseForVoidedSale($sale);
        $this->assertNotNull($reverseJournal);
        $this->assertJournalBalanced($reverseJournal);

        $this->assertEquals($normalJournal->id, $reverseJournal->reference_id);
        $this->assertEquals(JournalEntry::class, $reverseJournal->reference_type);

        foreach ($normalJournal->lines as $idx => $orig) {
            $rev = $reverseJournal->lines[$idx];
            $this->assertEquals($orig->credit, $rev->debit, "Baris {$idx} debit");
            $this->assertEquals($orig->debit, $rev->credit, "Baris {$idx} credit");
        }

        $this->assertEquals(2, JournalEntry::count(), 'Jurnal asal tidak dihapus');
    }

    // === Test 5: in_progress tidak jurnal ===
    public function test_in_progress_sale_no_journal(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = Sale::create([
            'invoice_number' => 'INV-INPROG-' . uniqid(),
            'subtotal' => 100000,
            'tax_amount' => 11000,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'tax_mode' => 'exclude',
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);

        $this->assertNull($this->journalService->createForCompletedSale($sale));
        $this->assertEquals(0, JournalEntry::count());
    }

    // === Test 6: tax_mode = include seimbang ===
    public function test_include_tax_mode_jurnal_seimbang(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product, ['tax_mode' => 'include']);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        // Pendapatan Jual = subtotal - tax
        $revJual = $this->lineFor($journal, '4-1100');
        $expected = 100000 - round(100000 * 11 / 111, 2);
        $this->assertEqualsWithDelta($expected, $revJual->credit, 0.01,
            'Pendapatan Jual (include) = subtotal - tax');
    }

    // === Test 7: service_fee → Pendapatan Jasa ===
    public function test_service_fee_becomes_service_revenue(): void
    {
        $product = $this->createProduct(50000, 10);
        $sale = $this->makeSale($product, [
            'service_fee' => 500,
            'service_name' => 'Pasang Busi',
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertJournalBalanced($journal);

        // Pendapatan Jual = subtotal (tak dikurangi service_fee)
        $revJual = $this->lineFor($journal, '4-1100');
        $this->assertEquals(50000, $revJual->credit, 'Pendapatan Jual = subtotal');

        // Pendapatan Jasa = service_fee
        $revJasa = $this->lineFor($journal, '4-2000');
        $this->assertNotNull($revJasa);
        $this->assertEquals(500, $revJasa->credit, 'Pendapatan Jasa = service_fee');

        // Kas = grand_total (termasuk service_fee)
        $kasLine = $this->lineFor($journal, '1-1110');
        $this->assertEquals($sale->grand_total, $kasLine->debit);
    }

    // === Test 8: QRIS lunas -> masuk Bank BCA (EDC), bukan Kas ===
    public function test_qris_payment_booked_to_bank(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product, [
            'payment_method' => 'qris',
            'cash_received' => 111000,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $codes = $journal->lines->map(fn ($l) => $l->account->code)->all();
        $this->assertContains('1-1120', $codes);
        $this->assertNotContains('1-1110', $codes);
    }

    // === Test 9: Metode tidak dikenal → ditolak dengan pesan jelas ===
    public function test_unknown_payment_method_throws_exception(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product, [
            'payment_method' => 'e_wallet',
            'cash_received' => 111000,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('e_wallet');

        $this->journalService->createForCompletedSale($sale);
    }

    // === Test 10: Debit lunas seimbang ===
    public function test_debit_lunas_seimbang(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product, [
            'payment_method' => 'debit',
            'cash_received' => 111000, // transfer penuh via ATM
            'change_amount' => 0,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $bankLine = $this->lineFor($journal, '1-1120');
        $this->assertEquals(111000, $bankLine->debit, 'Bank = grand_total');
    }

    // === Test 11: Kartu kredit lunas → 1-1220 ===
    public function test_kredit_lunas_seimbang(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product, [
            'payment_method' => 'kredit',
            'cash_received' => 0,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $kreditLine = $this->lineFor($journal, '1-1220');
        $this->assertNotNull($kreditLine);
        $this->assertEquals(111000, $kreditLine->debit, 'Piutang KPK = grand_total');
    }

    // === Test 12: bon_status dp (DP/kurang bayar) → piutang usaha ===
    public function test_dp_bon_status_creates_accounts_receivable(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product, [
            'bon_status' => 'dp',
            'cash_received' => 50000,
            'down_payment' => 25000,
            'change_amount' => 0,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        // D15: cash = down_payment, tidak cash_received
        $kasLine = $this->lineFor($journal, '1-1110');
        $this->assertEquals(25000, $kasLine->debit, 'Kas = down_payment (25.000)');

        // Piutang = grand_total - down_payment = 111000 - 25000 = 86000
        $arLine = $this->lineFor($journal, '1-1210');
        $this->assertNotNull($arLine);
        $this->assertEquals(86000, $arLine->debit, 'Piutang = grand_total - down_payment = 86.000');
    }

    // === Test 13: bon_status hutang (belum bayar) → semua piutang ===
    public function test_hutang_bon_status_all_accounts_receivable(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product, [
            'bon_status' => 'hutang',
            'cash_received' => 0,
            'down_payment' => 0,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        // Kas = 0, Piutang = grand_total
        $arLine = $this->lineFor($journal, '1-1210');
        $this->assertNotNull($arLine);
        $this->assertEquals(111000, $arLine->debit, 'Piutang = grand_total');

        // Tidak ada kas line
        $kasLine = $this->lineFor($journal, '1-1110');
        $this->assertNull($kasLine, 'Tidak boleh ada kas line (hutang)');
    }

    // === Test 14: Diskon header → Potongan Jual ===
    public function test_discount_creates_potongan_jual(): void
    {
        $product = $this->createProduct(100000, 10);
        $sale = $this->makeSale($product, [
            'discount_amount' => 10000,
            'cash_received' => 101000,
        ]);

        $journal = $this->journalService->createForCompletedSale($sale);
        $this->assertJournalBalanced($journal);

        $potLine = $this->lineFor($journal, '4-1500');
        $this->assertNotNull($potLine);
        $this->assertEquals(10000, $potLine->debit, 'Potongan jual = discount_amount');
    }
}
