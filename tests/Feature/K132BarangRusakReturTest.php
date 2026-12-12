<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\DamagedItem;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\User;
use App\Services\DamagedItemService;
use App\Services\SaleJournalService;
use App\Services\SupplierPaymentJournalService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** K132: barang Rusak dari void masuk daftar Barang Rusak (Retur): parkir di 1-2050, lalu diretur ke supplier atau dibuang. */
class K132BarangRusakReturTest extends TestCase
{
    protected User $kasir;
    protected User $gudang;
    protected Entity $entity;
    protected Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id]);
        User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'void_pin' => Hash::make('1234')]);
        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->supplier = Supplier::create(['name' => 'Supplier Rusak']);
    }

    private function product(float $price, float $stock = 10, ?Entity $owner = null): Product
    {
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $p = Product::create([
            'name' => 'Test ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id, 'base_unit_id' => $unit->id,
            'price_tier_1' => $price, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => ($owner ?? $this->entity)->id, 'supplier_id' => $this->supplier->id,
            'purchase_price' => $price / 2, 'unit_cost' => $price / 2,
            'quantity_received' => $stock, 'quantity_remaining' => $stock,
            'unit_id' => $unit->id, 'received_at' => now()->subDay(),
        ]);
        return $p;
    }

    /** Bon selesai: tiap produk satu item (qty ke-i = i+1), stok terpotong, jurnal diposting. */
    private function makeSale(array $products): Sale
    {
        $subtotal = 0;
        foreach ($products as $i => $p) {
            $subtotal += (float) $p->price_tier_1 * ($i + 1);
        }
        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(), 'subtotal' => $subtotal, 'discount_amount' => 0, 'discount_type' => 'fixed',
            'tax_rate' => 0, 'tax_amount' => 0, 'grand_total' => $subtotal, 'payment_method' => 'cash', 'cash_received' => $subtotal,
            'change_amount' => 0, 'mode' => 'purchase', 'status' => Sale::STATUS_COMPLETED, 'bon_status' => 'lunas',
            'down_payment' => 0, 'cashier_id' => $this->kasir->id,
        ]);
        foreach ($products as $i => $p) {
            $qty = $i + 1;
            $item = SaleItem::create([
                'sale_id' => $sale->id, 'product_id' => $p->id, 'quantity' => $qty, 'unit_price' => $p->price_tier_1,
                'subtotal' => $p->price_tier_1 * $qty, 'discount_amount' => 0, 'discount_type' => 'fixed',
            ]);
            $batch = $p->stockBatches()->first();
            $batch->update(['quantity_remaining' => $batch->quantity_remaining - $qty]);
            $item->itemBatches()->create(['stock_batch_id' => $batch->id, 'quantity_deducted' => $qty, 'hpp_at_sale' => $batch->purchase_price]);
        }
        app(SaleJournalService::class)->createForCompletedSale($sale->fresh());
        return $sale->fresh();
    }

    private function void(Sale $sale, array $damaged)
    {
        return $this->actingAs($this->kasir)->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'Tes', 'pin' => '1234', 'damaged_items' => $damaged,
        ]);
    }

    private function net(string $code): float
    {
        $acct = ChartOfAccount::where('code', $code)->whereNull('entity_id')->first();
        $r = DB::table('journal_lines')->where('account_id', $acct->id)
            ->selectRaw('COALESCE(SUM(debit),0) as dr, COALESCE(SUM(credit),0) as cr')->first();
        return (float) $r->dr - (float) $r->cr;
    }

    private function assertBalanced(): void
    {
        $r = DB::table('journal_lines')->selectRaw('SUM(debit) as dr, SUM(credit) as cr')->first();
        $this->assertEqualsWithDelta((float) $r->dr, (float) $r->cr, 0.001);
        foreach (DB::table('journal_lines')->selectRaw('journal_entry_id, SUM(debit) as dr, SUM(credit) as cr')->groupBy('journal_entry_id')->get() as $e) {
            $this->assertEqualsWithDelta((float) $e->dr, (float) $e->cr, 0.001, 'jurnal #' . $e->journal_entry_id . ' tidak seimbang');
        }
    }

    /** Satu bon, produk a x1 (HPP 50.000) rusak; mengembalikan [sale, produk, baris damaged_items]. */
    private function voidedWithOneDamaged(): array
    {
        $a = $this->product(100000);
        $sale = $this->makeSale([$a]);
        $res = $this->void($sale, [$sale->items->first()->id])->assertOk();
        $this->assertStringContainsString('1 item dicatat Rusak (masuk daftar Barang Rusak/Retur)', $res->json('message'));
        return [$sale, $a, DamagedItem::firstOrFail()];
    }

    public function test_void_rusak_membuat_baris_menunggu_retur_dan_parkir_di_1_2050(): void
    {
        [$sale, $a, $d] = $this->voidedWithOneDamaged();

        $this->assertSame(DamagedItem::PENDING, $d->status);
        $this->assertEquals(1, $d->quantity);
        $this->assertEquals(50000, $d->unit_cost);
        $this->assertEquals(50000, $d->total_cost);
        $this->assertSame($sale->invoice_number, $d->invoice_number);
        $this->assertEquals($this->supplier->id, $d->supplier_id);
        $this->assertEquals(9, (float) $a->fresh()->total_stock); // stok tidak kembali
        $this->assertEqualsWithDelta(50000, $this->net('1-2050'), 0.001);
        $this->assertEqualsWithDelta(0, $this->net('6-4003'), 0.001);
        $this->assertEqualsWithDelta(-50000, $this->net('1-2010'), 0.001);
        $this->assertBalanced();
    }

    public function test_retur_tanpa_bon_mendebit_piutang_retur_supplier_tanpa_menyentuh_batch(): void
    {
        [, $a, $d] = $this->voidedWithOneDamaged();
        $before = StockBatch::where('product_id', $a->id)->value('quantity_remaining');
        $utang = $this->net('2-1101');
        $this->assertNull($d->receiving_id); // batch tanpa bon: tidak ada utang yang dikurangi

        $this->actingAs($this->gudang)->postJson('/api/warehouse/damaged-items/retur', [
            'ids' => [$d->id], 'supplier_id' => $this->supplier->id, 'date' => now()->toDateString(), 'note' => 'Dikembalikan',
        ])->assertOk()->assertJsonPath('success', true);

        $d->refresh();
        $this->assertSame(DamagedItem::RETURNED, $d->status);
        $this->assertEquals($this->supplier->id, $d->resolved_supplier_id);
        // K132 rev 1: tanpa bon utang -> utang usaha tak disentuh, klaim ke supplier (1-1240) didebit
        $this->assertEqualsWithDelta(0, $this->net('2-1101') - $utang, 0.001);
        $this->assertEqualsWithDelta(50000, $this->net('1-1240'), 0.001);
        $memo = DB::table('journal_lines')->where('account_id', ChartOfAccount::where('code', '1-1240')->value('id'))->value('memo');
        $this->assertStringContainsString('Supplier Rusak', $memo);
        $this->assertStringContainsString($d->invoice_number, $memo);
        $this->assertEqualsWithDelta(0, $this->net('1-2050'), 0.001);
        $this->assertEqualsWithDelta(0, $this->net('6-4003'), 0.001);
        $this->assertEquals($before, StockBatch::where('product_id', $a->id)->value('quantity_remaining'));
        $this->assertDatabaseCount('goods_returns', 0);
        $this->assertDatabaseHas('physical_stock_logs', ['event_type' => 'damaged_retur', 'product_id' => $a->id, 'qty_change' => 0]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Retur Barang Rusak', 'subject_id' => $d->id]);
        $this->assertBalanced();

        // sudah diproses: tidak bisa dua kali
        $this->actingAs($this->gudang)->postJson('/api/warehouse/damaged-items/retur', [
            'ids' => [$d->id], 'supplier_id' => $this->supplier->id,
        ])->assertStatus(422);
        $this->actingAs($this->gudang)->postJson('/api/warehouse/damaged-items/buang', ['ids' => [$d->id]])->assertStatus(422);
        $this->assertEqualsWithDelta(0, $this->net('1-2050'), 0.001);
    }

    /** Bon masuk 10 x 10.000 = 100.000 lewat API; satu unit dijual lalu di-void Rusak. */
    private function receivingWithDamaged(): array
    {
        $admin = User::whereHas('role', fn ($q) => $q->where('name', 'super_admin'))->first();
        $blm = Entity::where('code', 'BLM')->firstOrFail(); // Entitas Faktur wajib pemilik: batch bon ini dibukukan di buku pemilik
        $wh = Warehouse::create(['entity_id' => $blm->id, 'name' => 'WH', 'code' => 'WH', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $p = Product::create([
            'name' => 'Bon ' . uniqid(), 'sku' => 'SKU-' . uniqid(), 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 20000, 'product_type' => 'product',
        ]);
        $this->actingAs($admin)->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'BON-' . uniqid(), 'supplier_id' => $this->supplier->id, 'entity_id' => $blm->id, 'warehouse_id' => $wh->id,
            'received_date' => now()->toDateString(), 'tax_mode' => 'non', 'pot_faktur' => 0, 'biaya_lain' => 0,
            'items' => [['product_id' => $p->id, 'quantity' => 10, 'unit_id' => $unit->id, 'purchase_price' => 10000]],
        ])->assertOk();
        $g = \App\Models\GoodsReceiving::latest('id')->firstOrFail();
        $sale = $this->makeSale([$p]);
        $this->void($sale, [$sale->items->first()->id])->assertOk();
        return [$g, $admin, DamagedItem::firstOrFail()];
    }

    public function test_retur_dari_bon_mengurangi_sisa_utang_bon_dan_membatasi_pembayaran(): void
    {
        [$g, $admin, $d] = $this->receivingWithDamaged();
        $svc = app(SupplierPaymentJournalService::class);
        $this->assertEquals($g->id, $d->receiving_id);
        $this->assertEqualsWithDelta(10000, (float) $d->total_cost, 0.001);
        $this->assertEqualsWithDelta(100000, $svc->outstandingFor($g)['outstanding'], 0.001);

        $this->actingAs($this->gudang)->postJson('/api/warehouse/damaged-items/retur', ['ids' => [$d->id], 'supplier_id' => $this->supplier->id])->assertOk();

        $os = $svc->outstandingFor($g->fresh());
        $this->assertEqualsWithDelta(90000, $os['outstanding'], 0.001);
        $this->assertEqualsWithDelta(10000, $os['returned'], 0.001);
        $this->assertEqualsWithDelta(0, $this->net('1-1240'), 0.001); // ada bon: bukan klaim
        $this->actingAs($admin)->getJson("/api/warehouse/receivings/{$g->id}/outstanding")->assertOk()->assertJsonPath('data.outstanding', 90000);

        // membayar nilai penuh lama ditolak, sisa baru diterima
        $pay = fn ($amount) => $this->actingAs($admin)->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $g->id, 'amount' => $amount, 'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ]);
        $pay(100000)->assertStatus(422);
        $pay(90000)->assertStatus(201);
        $this->assertEqualsWithDelta(0, $svc->outstandingFor($g->fresh())['outstanding'], 0.001);
        $this->assertEqualsWithDelta(0, $this->net('2-1101'), 0.001);
        $this->assertBalanced();
    }

    public function test_retur_baris_bon_harus_ke_supplier_bon(): void
    {
        [, , $d] = $this->receivingWithDamaged();
        $lain = Supplier::create(['name' => 'Supplier Lain']);

        $this->actingAs($this->gudang)->postJson('/api/warehouse/damaged-items/retur', ['ids' => [$d->id], 'supplier_id' => $lain->id])
            ->assertStatus(422)->assertSee('Supplier Rusak');
        $this->assertSame(DamagedItem::PENDING, $d->fresh()->status);
        $this->assertDatabaseMissing('journal_entries', ['reference_type' => 'damaged_retur']);
    }

    public function test_buang_memindahkan_nilai_ke_beban_barang_rusak(): void
    {
        [, , $d] = $this->voidedWithOneDamaged();

        $this->actingAs($this->gudang)->postJson('/api/warehouse/damaged-items/buang', ['ids' => [$d->id], 'note' => 'Hancur'])
            ->assertOk();

        $this->assertSame(DamagedItem::DISCARDED, $d->fresh()->status);
        $this->assertEqualsWithDelta(50000, $this->net('6-4003'), 0.001);
        $this->assertEqualsWithDelta(0, $this->net('1-2050'), 0.001);
        $this->assertDatabaseHas('physical_stock_logs', ['event_type' => 'damaged_buang', 'qty_change' => 0]);
        $this->assertBalanced();
    }

    public function test_bundle_satu_baris_per_komponen(): void
    {
        [$a, $b] = [$this->product(100000), $this->product(60000)];
        $bundle = $this->makeSale([$a]); // satu item bon; tambahkan potongan batch komponen kedua ke item yang sama
        $item = $bundle->items->first();
        $bBatch = $b->stockBatches()->first();
        $bBatch->update(['quantity_remaining' => 8]);
        $item->itemBatches()->create(['stock_batch_id' => $bBatch->id, 'quantity_deducted' => 2, 'hpp_at_sale' => 30000]);

        DB::table('journal_entries')->delete(); // jurnal bon uji dibuat ulang agar sesuai dua komponen
        DB::table('journal_lines')->delete();
        app(SaleJournalService::class)->createForCompletedSale($bundle->fresh());

        $this->void($bundle, [$item->id])->assertOk();

        $rows = DamagedItem::orderBy('product_id')->get();
        $this->assertCount(2, $rows);
        $this->assertEqualsWithDelta(110000, (float) $rows->sum('total_cost'), 0.001); // 50.000 + 2 x 30.000
        $this->assertEquals([$a->id, $b->id], $rows->pluck('product_id')->sort()->values()->all());
        $this->assertEqualsWithDelta(110000, $this->net('1-2050'), 0.001);
        $this->assertBalanced();
    }

    public function test_backfill_data_k130_idempoten(): void
    {
        [$sale, , $d] = $this->voidedWithOneDamaged();
        // Tiru keadaan v2026.12.25: jurnal rusak ke 6-4003 dan belum ada baris damaged_items.
        $pending = ChartOfAccount::where('code', '1-2050')->whereNull('entity_id')->value('id');
        $expense = ChartOfAccount::where('code', '6-4003')->whereNull('entity_id')->value('id');
        DB::table('journal_lines')->where('account_id', $pending)->update(['account_id' => $expense]);
        $d->delete();
        $this->assertEqualsWithDelta(50000, $this->net('6-4003'), 0.001);

        $first = app(DamagedItemService::class)->backfill();
        $this->assertSame(['rows' => 1, 'reclass' => 1], $first);
        $this->assertSame(DamagedItem::PENDING, DamagedItem::firstOrFail()->status);
        $this->assertEqualsWithDelta(0, $this->net('6-4003'), 0.001);
        $this->assertEqualsWithDelta(50000, $this->net('1-2050'), 0.001);

        $this->assertSame(['rows' => 0, 'reclass' => 0], app(DamagedItemService::class)->backfill());
        $this->assertSame(1, DamagedItem::count());
        $this->assertEqualsWithDelta(0, $this->net('6-4003'), 0.001);
        $this->assertBalanced();

        // Void K132 baru (sudah di 1-2050) tidak direklasifikasi lagi
        $a2 = $this->product(100000);
        $sale2 = $this->makeSale([$a2]);
        $this->void($sale2, [$sale2->items->first()->id])->assertOk();
        $this->assertSame(['rows' => 0, 'reclass' => 0], app(DamagedItemService::class)->backfill());
        $this->assertEqualsWithDelta(100000, $this->net('1-2050'), 0.001);
    }

    public function test_buku_pemilik_dipakai_untuk_jurnal_penyelesaian(): void
    {
        $blm = Entity::where('code', 'BLM')->firstOrFail();
        $p = $this->product(100000, 10, $blm);
        $sale = $this->makeSale([$p]);
        $this->void($sale, [$sale->items->first()->id])->assertOk();
        $d = DamagedItem::firstOrFail();
        $this->assertEquals($blm->id, $d->owner_id);

        $this->actingAs($this->gudang)->postJson('/api/warehouse/damaged-items/buang', ['ids' => [$d->id]])->assertOk();

        $entry = DB::table('journal_entries')->where('reference_type', 'damaged_buang_ic_' . $blm->id)->where('reference_id', $d->id)->first();
        $this->assertNotNull($entry);
        $this->assertEquals($blm->id, $entry->entity_id);
        $this->assertEqualsWithDelta(0, $this->net('1-2050'), 0.001);
        $this->assertBalanced();
    }

    public function test_izin_halaman_dan_api(): void
    {
        [, , $d] = $this->voidedWithOneDamaged();

        $this->actingAs($this->kasir)->getJson('/api/warehouse/damaged-items')->assertForbidden();
        $this->actingAs($this->kasir)->postJson('/api/warehouse/damaged-items/buang', ['ids' => [$d->id]])->assertForbidden();
        $this->actingAs($this->kasir)->get('/warehouse/barang-rusak')->assertForbidden();
        $this->assertSame(DamagedItem::PENDING, $d->fresh()->status);

        $this->actingAs($this->gudang)->get('/warehouse/barang-rusak')->assertOk()->assertSee('Barang Rusak (Retur)');
        $res = $this->actingAs($this->gudang)->getJson('/api/warehouse/damaged-items?status=menunggu_retur')->assertOk();
        $this->assertCount(1, $res->json('data'));
        $this->assertEquals(50000, $res->json('totals.menunggu_retur.value'));
        $this->assertEquals(0, $res->json('totals.diretur.count'));
        $this->actingAs($this->gudang)->getJson('/api/warehouse/damaged-items?status=diretur')->assertOk()->assertJsonCount(0, 'data');
    }
}
