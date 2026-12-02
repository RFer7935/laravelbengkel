<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\IntercompanyEntry;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Setting;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Unit;
use App\Models\User;
use App\Services\SaleJournalService;
use App\Services\SaleReturnService;
use App\Services\SupplierPaymentJournalService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * K95d: jurnal penjualan multi-entitas + tagihan antar entitas (ABC <-> pemilik batch).
 * tests/ di-gitignore: git add -f.
 *
 * Contoh Ko: 6 Kampas @60.000 tunai tanpa PPN; slice BLM 4 @42.000 + SALDO-AWAL 2 @40.000.
 */
class K95dIntercompanyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Entity $abc;
    private Entity $blm;
    private Entity $saldo;
    private Unit $unit;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Auth::login($this->user);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $this->abc = Entity::abc();
        $this->blm = Entity::where('code', 'BLM')->firstOrFail();
        $this->saldo = Entity::opening();
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'P']);
        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
    }

    private function batch(Product $p, Entity $owner, float $cost): StockBatch
    {
        return StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $owner->id, 'supplier_id' => $this->supplier->id,
            'purchase_price' => $cost, 'unit_cost' => $cost, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $this->unit->id, 'received_at' => now(),
        ]);
    }

    /** Kampas 6 pcs @60.000: 4 dari BLM (modal 42.000), 2 dari SALDO-AWAL (modal 40.000). */
    private function kampasSale(float $taxRate = 0): Sale
    {
        $p = Product::create([
            'name' => 'Kampas ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 60000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        $b1 = $this->batch($p, $this->blm, 42000);
        $b2 = $this->batch($p, $this->saldo, 40000);

        $tax = round(360000 * $taxRate / 100, 2);
        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(), 'subtotal' => 360000, 'discount_amount' => 0, 'discount_type' => 'fixed',
            'tax_mode' => $taxRate > 0 ? 'exclude' : 'none', 'tax_rate' => $taxRate, 'tax_amount' => $tax,
            'grand_total' => 360000 + $tax, 'payment_method' => 'cash', 'cash_received' => 360000 + $tax, 'change_amount' => 0,
            'mode' => 'purchase', 'service_fee' => 0, 'status' => Sale::STATUS_COMPLETED, 'bon_status' => 'lunas',
            'down_payment' => 0, 'cashier_id' => $this->user->id,
        ]);
        $item = SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $p->id, 'quantity' => 6, 'unit_price' => 60000,
            'subtotal' => 360000, 'tax_amount' => $tax, 'tax_rate' => $taxRate,
        ]);
        $item->itemBatches()->create(['stock_batch_id' => $b1->id, 'quantity_deducted' => 4, 'hpp_at_sale' => 42000]);
        $item->itemBatches()->create(['stock_batch_id' => $b2->id, 'quantity_deducted' => 2, 'hpp_at_sale' => 40000]);

        return $sale;
    }

    /** Debit - kredit satu akun (kode) pada seluruh jurnal, opsional per entitas. */
    private function net(string $code, ?Entity $entity = null): float
    {
        $q = JournalLine::join('chart_of_accounts as c', 'c.id', '=', 'journal_lines.account_id')
            ->join('journal_entries as j', 'j.id', '=', 'journal_lines.journal_entry_id')
            ->where('c.code', $code);
        if ($entity) {
            $q->where('j.entity_id', $entity->id);
        }

        return round((float) (clone $q)->sum('journal_lines.debit') - (float) (clone $q)->sum('journal_lines.credit'), 2);
    }

    private function debit(string $code, Entity $entity): float
    {
        return round((float) JournalLine::join('chart_of_accounts as c', 'c.id', '=', 'journal_lines.account_id')
            ->join('journal_entries as j', 'j.id', '=', 'journal_lines.journal_entry_id')
            ->where('c.code', $code)->where('j.entity_id', $entity->id)->sum('journal_lines.debit'), 2);
    }

    private function credit(string $code, Entity $entity): float
    {
        return round((float) JournalLine::join('chart_of_accounts as c', 'c.id', '=', 'journal_lines.account_id')
            ->join('journal_entries as j', 'j.id', '=', 'journal_lines.journal_entry_id')
            ->where('c.code', $code)->where('j.entity_id', $entity->id)->sum('journal_lines.credit'), 2);
    }

    private function assertAllBalanced(): void
    {
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta($e->lines->sum('debit'), $e->lines->sum('credit'), 0.01, "Jurnal {$e->id} tidak seimbang");
        }
    }

    public function test_basis_sale_price_is_default_and_splits_by_owner(): void
    {
        $this->assertSame('sale_price', \App\Services\IntercompanyService::basis());
        $sale = $this->kampasSale();

        $abcEntry = app(SaleJournalService::class)->createForCompletedSale($sale->fresh());

        $this->assertSame($this->abc->id, $abcEntry->entity_id);
        // ABC: Dr Kas 360.000 / Cr 2-1400 240.000 + 120.000, tanpa pendapatan & HPP.
        $this->assertSame(360000.0, $this->debit('1-1110', $this->abc));
        $this->assertSame(360000.0, $this->credit('2-1400', $this->abc));
        $this->assertSame(0.0, $this->credit('4-1100', $this->abc));
        $this->assertSame(0.0, $this->debit('5-1300', $this->abc));
        $this->assertSame(240000.0, $this->debit('1-1260', $this->blm));
        $this->assertSame(240000.0, $this->credit('4-1100', $this->blm));
        $this->assertSame(168000.0, $this->debit('5-1300', $this->blm));
        $this->assertSame(168000.0, $this->credit('1-2010', $this->blm));
        $this->assertSame(120000.0, $this->debit('1-1260', $this->saldo));
        $this->assertSame(120000.0, $this->credit('4-1100', $this->saldo));
        $this->assertSame(80000.0, $this->debit('5-1300', $this->saldo));
        $this->assertSame(80000.0, $this->credit('1-2010', $this->saldo));

        $this->assertEquals(240000, IntercompanyEntry::where('creditor_entity_id', $this->blm->id)->sum('amount'));
        $this->assertEquals(120000, IntercompanyEntry::where('creditor_entity_id', $this->saldo->id)->sum('amount'));
        $this->assertSame($this->net('1-1260'), -$this->net('2-1400'));
        $this->assertAllBalanced();
    }

    public function test_basis_sale_price_with_ppn_moves_goods_vat_to_owner(): void
    {
        $sale = $this->kampasSale(11); // PPN 39.600: BLM 26.400, SALDO-AWAL 13.200

        app(SaleJournalService::class)->createForCompletedSale($sale->fresh());

        $this->assertSame(399600.0, $this->debit('1-1110', $this->abc));
        $this->assertSame(399600.0, $this->credit('2-1400', $this->abc));
        $this->assertSame(0.0, $this->credit('2-4110', $this->abc));
        $this->assertSame(266400.0, $this->debit('1-1260', $this->blm));
        $this->assertSame(26400.0, $this->credit('2-4110', $this->blm));
        $this->assertSame(133200.0, $this->debit('1-1260', $this->saldo));
        $this->assertSame(13200.0, $this->credit('2-4110', $this->saldo));
        $this->assertAllBalanced();
    }

    public function test_basis_hpp_books_revenue_in_abc_and_bills_owners_at_cost(): void
    {
        Setting::set('intercompany_basis', 'hpp');
        $sale = $this->kampasSale();

        app(SaleJournalService::class)->createForCompletedSale($sale->fresh());

        $this->assertSame(360000.0, $this->debit('1-1110', $this->abc));
        $this->assertSame(360000.0, $this->credit('4-1100', $this->abc));
        $this->assertSame(248000.0, $this->debit('5-1300', $this->abc));
        $this->assertSame(248000.0, $this->credit('2-1400', $this->abc));
        $this->assertSame(0.0, $this->credit('1-2010', $this->abc));
        $this->assertSame(168000.0, $this->debit('1-1260', $this->blm));
        $this->assertSame(168000.0, $this->credit('1-2010', $this->blm));
        $this->assertSame(80000.0, $this->debit('1-1260', $this->saldo));
        $this->assertSame(80000.0, $this->credit('1-2010', $this->saldo));
        $this->assertSame(0.0, $this->credit('4-1100', $this->blm));
        $this->assertSame($this->net('1-1260'), -$this->net('2-1400'));
        $this->assertEquals('hpp', IntercompanyEntry::first()->basis);
        $this->assertAllBalanced();
    }

    public function test_void_reverses_everything_to_zero(): void
    {
        foreach (['sale_price', 'hpp'] as $basis) {
            Setting::set('intercompany_basis', $basis);
            $sale = $this->kampasSale(11);
            $svc = app(SaleJournalService::class);
            $svc->createForCompletedSale($sale->fresh());

            $sale->update(['status' => Sale::STATUS_VOIDED, 'voided_at' => now(), 'voided_by' => $this->user->id]);
            $svc->createReverseForVoidedSale($sale->fresh());
        }

        foreach (['1-1110', '1-1260', '2-1400', '4-1100', '2-4110', '5-1300', '1-2010'] as $code) {
            foreach ([$this->abc, $this->blm, $this->saldo] as $entity) {
                $this->assertSame(0.0, $this->net($code, $entity), "{$code} {$entity->code} harus nol setelah void");
            }
        }
        $this->assertEquals(0, IntercompanyEntry::sum('amount'));
        $this->assertAllBalanced();
    }

    public function test_full_return_clears_receivable_and_payable(): void
    {
        foreach (['sale_price', 'hpp'] as $basis) {
            Setting::set('intercompany_basis', $basis);
            $sale = $this->kampasSale();
            app(SaleJournalService::class)->createForCompletedSale($sale->fresh());
            app(SaleReturnService::class)->processReturn($sale->id, [
                ['sale_item_id' => $sale->items()->first()->id, 'quantity' => 6],
            ]);
        }

        $this->assertSame(0.0, $this->net('1-1260', $this->blm));
        $this->assertSame(0.0, $this->net('1-1260', $this->saldo));
        $this->assertSame(0.0, $this->net('2-1400', $this->abc));
        $this->assertSame(0.0, $this->net('5-1300'));
        $this->assertEquals(0, IntercompanyEntry::sum('amount'));
        $this->assertAllBalanced();
    }

    public function test_supplier_payment_from_abc_for_owner_invoice_is_intercompany(): void
    {
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-K95D', 'supplier_id' => $this->supplier->id, 'entity_id' => $this->blm->id,
            'warehouse_id' => null, 'total_akhir' => 500000, 'pajak_nominal' => 0,
            'received_by' => $this->user->id, 'received_date' => now(),
        ]);
        $payment = SupplierPayment::create([
            'goods_receiving_id' => $gr->id, 'amount' => 500000, 'paid_at' => now()->toDateString(),
            'account_code' => '1-1110', 'payer_entity_id' => $this->abc->id, 'created_by' => $this->user->id,
        ]);

        $entry = app(SupplierPaymentJournalService::class)->createForPayment($payment->fresh());

        // Jurnal pemilik memakai referensi pembayaran supaya hitungan sisa utang tetap menemukannya.
        $this->assertSame($this->blm->id, $entry->entity_id);
        $this->assertSame(SupplierPayment::class, $entry->reference_type);
        $this->assertSame(500000.0, $this->debit('2-1101', $this->blm));
        $this->assertSame(500000.0, $this->credit('2-1400', $this->blm));
        $this->assertSame(500000.0, $this->debit('1-1260', $this->abc));
        $this->assertSame(500000.0, $this->credit('1-1110', $this->abc));
        $row = IntercompanyEntry::firstOrFail();
        $this->assertSame($this->blm->id, $row->debtor_entity_id);
        $this->assertSame($this->abc->id, $row->creditor_entity_id);
        $this->assertAllBalanced();
    }

    public function test_supplier_payment_by_owner_itself_stays_single_entry(): void
    {
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-K95D2', 'supplier_id' => $this->supplier->id, 'entity_id' => $this->blm->id,
            'warehouse_id' => null, 'total_akhir' => 100000, 'pajak_nominal' => 0,
            'received_by' => $this->user->id, 'received_date' => now(),
        ]);
        $payment = SupplierPayment::create([
            'goods_receiving_id' => $gr->id, 'amount' => 100000, 'paid_at' => now()->toDateString(),
            'account_code' => '1-1110', 'payer_entity_id' => $this->blm->id, 'created_by' => $this->user->id,
        ]);

        app(SupplierPaymentJournalService::class)->createForPayment($payment->fresh());

        $this->assertSame(1, JournalEntry::count());
        $this->assertSame(0, IntercompanyEntry::count());
        $this->assertSame(100000.0, $this->credit('1-1110', $this->blm));
    }
}
