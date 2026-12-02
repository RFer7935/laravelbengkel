<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Role;
use App\Models\OwnerSettlement;
use App\Services\EntityMutationReportService;
use App\Services\IntercompanyService;
use App\Services\OwnerSettlementService;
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
 * K95h: jasa dibagi rata ke pemilik, Setoran Tutup Toko, Modal Awal sebagai sumber bayar, posisi bersih ABC.
 * tests/ di-gitignore: git add -f.
 *
 * Contoh Ko: 6 Kampas @60.000 tunai tanpa PPN; slice BLM 4 @42.000 + SALDO-AWAL 2 @40.000.
 */
class K95hSetoranTest extends TestCase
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
    private function kampasSale(float $taxRate = 0, float $fee = 0): Sale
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
            'grand_total' => 360000 + $tax + $fee, 'payment_method' => 'cash', 'cash_received' => 360000 + $tax + $fee, 'change_amount' => 0,
            'mode' => 'purchase', 'service_fee' => $fee, 'service_name' => $fee > 0 ? 'Pasang' : null, 'status' => Sale::STATUS_COMPLETED, 'bon_status' => 'lunas',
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

    private function owner(string $code): Entity
    {
        return Entity::where('code', $code)->firstOrFail();
    }

    private function position(Entity $e): float
    {
        return app(OwnerSettlementService::class)->outstanding($e->id);
    }

    private function koSale(): Sale
    {
        $sale = $this->kampasSale(0, 30000);
        app(SaleJournalService::class)->createForCompletedSale($sale->fresh());

        return $sale;
    }

    public function test_service_revenue_is_split_equally_to_owners_and_not_kept_by_abc(): void
    {
        $this->koSale();

        $this->assertSame(0.0, $this->credit('4-2000', $this->abc));
        foreach (['MSY', 'BLM', 'DNL'] as $code) {
            $this->assertSame(10000.0, $this->credit('4-2000', $this->owner($code)), "jasa {$code}");
        }
        $this->assertSame(10000.0, $this->debit('1-1260', $this->owner('MSY')));
        $this->assertSame(250000.0, $this->debit('1-1260', $this->blm)); // 240.000 barang + 10.000 jasa
        $this->assertSame(390000.0, $this->debit('1-1110', $this->abc));
        $this->assertSame(390000.0, $this->credit('2-1400', $this->abc));
        $this->assertSame(3, IntercompanyEntry::where('memo', 'jasa')->count());

        // Ko: BLM 240.000 + 10.000, SALDO-AWAL 120.000, MSY 10.000, DNL 10.000
        $this->assertSame(250000.0, $this->position($this->blm));
        $this->assertSame(120000.0, $this->position($this->saldo));
        $this->assertSame(10000.0, $this->position($this->owner('MSY')));
        $this->assertSame(10000.0, $this->position($this->owner('DNL')));
        $this->assertAllBalanced();
    }

    public function test_service_split_rounding_remainder_goes_to_last_owner_and_abc_setting_keeps_old_behaviour(): void
    {
        $shares = app(IntercompanyService::class)->serviceShares(100000, 0);
        $this->assertSame([33333.33, 33333.33, 33333.34], array_values(array_column($shares, 'rev')));

        Setting::set('service_revenue_split', 'abc');
        $this->assertSame([], app(IntercompanyService::class)->serviceShares(100000, 0));
        $this->koSale();
        $this->assertSame(30000.0, $this->credit('4-2000', $this->abc));
        $this->assertSame(0, IntercompanyEntry::where('memo', 'jasa')->count());
    }

    public function test_void_of_sale_with_service_reverses_service_split(): void
    {
        $sale = $this->koSale();
        $sale->update(['status' => Sale::STATUS_VOIDED, 'voided_at' => now(), 'voided_by' => $this->user->id]);
        app(SaleJournalService::class)->createReverseForVoidedSale($sale->fresh());

        foreach (['4-2000', '1-1260', '2-1400', '1-1110'] as $code) {
            $this->assertSame(0.0, $this->net($code), "{$code} harus nol");
        }
        foreach ([$this->blm, $this->saldo, $this->owner('MSY'), $this->owner('DNL')] as $e) {
            $this->assertSame(0.0, $this->position($e));
        }
        $this->assertSame(0.0, round((float) IntercompanyEntry::where('memo', 'jasa')->sum('amount'), 2));
        $this->assertAllBalanced();
    }

    public function test_return_of_service_item_mirrors_the_split(): void
    {
        $svc = Product::create([
            'name' => 'Servis ' . uniqid(), 'sku' => 'SRV-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Jasa'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'service',
        ]);
        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(), 'subtotal' => 100000, 'discount_amount' => 0, 'discount_type' => 'fixed',
            'tax_mode' => 'none', 'tax_rate' => 0, 'tax_amount' => 0, 'grand_total' => 100000, 'payment_method' => 'cash',
            'cash_received' => 100000, 'change_amount' => 0, 'mode' => 'purchase', 'service_fee' => 0,
            'status' => Sale::STATUS_COMPLETED, 'bon_status' => 'lunas', 'down_payment' => 0, 'cashier_id' => $this->user->id,
        ]);
        $item = SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $svc->id, 'quantity' => 1, 'unit_price' => 100000,
            'subtotal' => 100000, 'tax_amount' => 0, 'tax_rate' => 0,
        ]);
        app(SaleJournalService::class)->createForCompletedSale($sale->fresh());
        $this->assertSame(100000.0, $this->net('4-2000') * -1);

        app(SaleReturnService::class)->processReturn($sale->id, [['sale_item_id' => $item->id, 'quantity' => 1]]);

        // pendapatan jasa 4-2000 tetap tercatat; retur dibukukan sebagai 4-1600 di buku pemilik (bukan ABC)
        $this->assertSame(-100000.0, $this->net('4-2000'));
        $this->assertSame(100000.0, $this->net('4-1600'));
        $this->assertSame(0.0, $this->net('4-1600', $this->abc));
        foreach (['MSY', 'BLM', 'DNL'] as $code) {
            $this->assertSame(0.0, $this->position($this->owner($code)), "posisi {$code}");
        }
        $this->assertAllBalanced();
    }

    public function test_full_setoran_clears_outstanding_and_moves_cash_without_changing_consolidated_cash(): void
    {
        $this->koSale();
        $svc = app(OwnerSettlementService::class);
        $before = $this->net('1-1110');

        $s = $svc->post($this->blm->id, 250000, now()->toDateString(), '1-1110', null, $this->user->id);

        $this->assertSame(0.0, $this->position($this->blm));
        $this->assertSame(140000.0, $this->net('1-1110', $this->abc));
        $this->assertSame(250000.0, $this->net('1-1110', $this->blm));
        $this->assertSame($before, $this->net('1-1110'));
        $this->assertSame(0.0, $this->net('1-1260', $this->blm));
        $row = IntercompanyEntry::where('source_type', 'OwnerSettlement')->firstOrFail();
        $this->assertEquals(-250000, $row->amount);
        $this->assertSame($this->abc->id, $row->debtor_entity_id);
        $this->assertNotNull($s->abc_journal_entry_id);
        $this->assertAllBalanced();
    }

    public function test_partial_setoran_leaves_remainder_and_overpayment_is_rejected(): void
    {
        $this->koSale();
        $svc = app(OwnerSettlementService::class);

        $svc->post($this->blm->id, 100000, now()->toDateString(), '1-1110', null, $this->user->id);
        $this->assertSame(150000.0, $this->position($this->blm));

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $svc->post($this->blm->id, 150001, now()->toDateString(), '1-1110', null, $this->user->id);
    }

    public function test_setoran_api_returns_422_when_amount_exceeds_outstanding_and_kasir_cannot_post(): void
    {
        $this->koSale();
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $body = ['rows' => [['to_entity_id' => $this->blm->id, 'amount' => 999999]]];

        $this->actingAs($admin)->postJson('/api/owner-settlements', $body)->assertStatus(422);
        $this->actingAs($kasir)->postJson('/api/owner-settlements', $body)->assertStatus(403);
        $this->actingAs($kasir)->getJson('/api/owner-settlements/overview')->assertOk()
            ->assertJsonPath('creditors.0.code', 'MSY');

        $this->actingAs($admin)->postJson('/api/owner-settlements', ['rows' => [['to_entity_id' => $this->blm->id, 'amount' => 250000]]])
            ->assertStatus(201);
        $this->assertSame(0.0, $this->position($this->blm));
        $this->actingAs($admin)->get('/admin/setoran/' . OwnerSettlement::firstOrFail()->id . '/slip')->assertOk();
    }

    public function test_void_setoran_restores_outstanding(): void
    {
        $this->koSale();
        $svc = app(OwnerSettlementService::class);
        $s = $svc->post($this->saldo->id, 120000, now()->toDateString(), '1-1110', null, $this->user->id);
        $this->assertSame(0.0, $this->position($this->saldo));

        $svc->void($s, $this->user->id);

        $this->assertSame(120000.0, $this->position($this->saldo));
        $this->assertSame(0.0, $this->net('1-1110', $this->saldo));
        $this->assertNotNull($s->fresh()->voided_at);
        $this->assertAllBalanced();
    }

    public function test_overview_breaks_down_today_per_creditor(): void
    {
        $this->koSale();
        $ov = app(OwnerSettlementService::class)->overview(now()->toDateString());
        $by = collect($ov['creditors'])->keyBy('code');

        $this->assertSame(168000.0, $by['BLM']['today']['modal']);
        $this->assertSame(240000.0, $by['BLM']['today']['omzet']);
        $this->assertSame(10000.0, $by['BLM']['today']['jasa']);
        $this->assertSame(250000.0, $by['BLM']['today']['total']);
        $this->assertSame('MODAL AWAL (<2027)', $by['SALDO-AWAL']['name']);
        $this->assertSame(390000.0, $ov['abc_cash']['cash']);
    }

    public function test_position_nets_expenses_paid_by_abc_and_includes_modal_awal_in_report(): void
    {
        $this->koSale();
        $msy = $this->owner('MSY');
        // ABC membayar biaya milik MSY 50.000: MSY berutang ke ABC (arah kebalikan)
        app(IntercompanyService::class)->settle($this->abc, $msy, 50000, 'ExpenseAllocation', 1, now(), 'Biaya uji', '6-4002');

        $this->assertSame(-40000.0, $this->position($msy)); // 10.000 jasa - 50.000

        $report = app(EntityMutationReportService::class)->abc(['from' => now()->toDateString(), 'to' => now()->toDateString()]);
        $by = collect($report['intercompany'])->keyBy('code');
        $this->assertSame(-40000.0, $by['MSY']['closing']);
        $this->assertSame(250000.0, $by['BLM']['closing']);
        $this->assertSame(120000.0, $by['SALDO-AWAL']['closing']);
        $this->assertSame('MODAL AWAL (<2027)', $by['SALDO-AWAL']['name']);
        $this->assertSame(10000.0, $by['DNL']['closing']);
    }

    public function test_abc_cash_in_shows_refunds_and_net(): void
    {
        $sale = $this->kampasSale();
        app(SaleJournalService::class)->createForCompletedSale($sale->fresh());
        app(SaleReturnService::class)->processReturn($sale->id, [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 2]]);

        $kas = app(EntityMutationReportService::class)->abc(['from' => now()->toDateString(), 'to' => now()->toDateString()])['kas'];

        $this->assertSame(360000.0, $kas['cash']);
        $this->assertSame(120000.0, $kas['refund_cash']);
        $this->assertSame(240000.0, $kas['net_cash']);
        $this->assertSame(240000.0, $kas['net_total']);
    }

    public function test_supplier_payment_from_modal_awal_is_intercompany_to_owner(): void
    {
        $gr = GoodsReceiving::create([
            'receipt_number' => 'GR-K95H', 'supplier_id' => $this->supplier->id, 'entity_id' => $this->blm->id,
            'warehouse_id' => null, 'total_akhir' => 300000, 'pajak_nominal' => 0,
            'received_by' => $this->user->id, 'received_date' => now(),
        ]);
        $payment = SupplierPayment::create([
            'goods_receiving_id' => $gr->id, 'amount' => 300000, 'paid_at' => now()->toDateString(),
            'account_code' => '1-1110', 'payer_entity_id' => $this->saldo->id, 'created_by' => $this->user->id,
        ]);

        app(SupplierPaymentJournalService::class)->createForPayment($payment->fresh());

        $this->assertSame(300000.0, $this->debit('1-1260', $this->saldo));
        $this->assertSame(300000.0, $this->credit('1-1110', $this->saldo));
        $this->assertSame(300000.0, $this->debit('2-1101', $this->blm));
        $row = IntercompanyEntry::firstOrFail();
        $this->assertSame($this->blm->id, $row->debtor_entity_id);
        $this->assertSame($this->saldo->id, $row->creditor_entity_id);
    }

    public function test_payer_options_label_modal_awal_with_cash(): void
    {
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $list = collect($this->actingAs($admin)->getJson('/api/entities/bookable?payer=1')->assertOk()->json())->keyBy('code');

        $this->assertSame('MODAL AWAL (<2027)', $list['SALDO-AWAL']['label']);
        $this->assertArrayHasKey('cash', $list['ABC']);
    }
}
