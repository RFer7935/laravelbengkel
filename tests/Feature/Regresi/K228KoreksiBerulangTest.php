<?php

namespace Tests\Feature\Regresi;

use App\Exceptions\JournalException;
use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceCostService;
use App\Services\JournalService;
use App\Services\SupplierPaymentJournalService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * K228: baris bon yang sama bisa dikoreksi berkali-kali; tiap koreksi punya jurnal sendiri, tanpa pencatatan ganda.
 */
class K228KoreksiBerulangTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Unit $unit;
    private Supplier $supplier;
    private Entity $entity;
    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'Supplier Uji']);
        $this->entity = Entity::where('code', 'MSY')->firstOrFail();
        $this->warehouse = Warehouse::create(['entity_id' => $this->entity->id, 'name' => 'Gudang Uji', 'code' => 'WH-UJI', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    private function makeProduct(string $name, string $type = 'product'): Product
    {
        return Product::create([
            'name' => $name . ' ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'price_tier_1' => 90000, 'product_type' => $type,
            'owner_entity_id' => $type === 'non_inventory' ? $this->entity->id : null,
        ]);
    }

    private function box(): Unit
    {
        return Unit::firstOrCreate(['name' => 'Box'], ['abbreviation' => 'BX']);
    }

    /** Produk dengan 1 Box = 12 Pcs. */
    private function produkBox(): Product
    {
        $p = $this->makeProduct('Barang Box');
        $p->unitConversions()->create(['from_unit_id' => $this->box()->id, 'to_unit_id' => $this->unit->id, 'conversion_factor' => 12]);

        return $p;
    }

    private function baris(Product $p, float $qty, float $harga, array $extra = []): array
    {
        return $extra + ['product_id' => $p->id, 'quantity' => $qty, 'unit_id' => $this->unit->id, 'purchase_price' => $harga];
    }

    private function makeBon(array $items, array $over = [], string $url = '/api/warehouse/receiving'): GoodsReceiving
    {
        $res = $this->postJson($url, $over + [
            'receipt_number' => 'GR-' . uniqid(), 'supplier_id' => $this->supplier->id, 'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id, 'received_date' => now()->toDateString(), 'tax_mode' => 'non', 'items' => $items,
        ])->assertOk();

        return GoodsReceiving::findOrFail($res->json('data.receiving_id'));
    }

    private function ppn(array $over = []): array
    {
        return $over + ['tax_mode' => 'include', 'pajak_persen' => 11];
    }

    /** Ubah Bon dengan isi bon sekarang; $ubah boleh mengganti daftar barisnya. */
    private function ubahBon(GoodsReceiving $bon, ?callable $ubah = null): TestResponse
    {
        $bon = $bon->fresh();
        $items = $bon->items()->orderBy('id')->get()->map(fn ($i) => [
            'id' => $i->id, 'product_id' => $i->product_id, 'quantity' => (float) $i->quantity, 'unit_id' => $i->unit_id,
            'purchase_price' => (float) $i->purchase_price, 'discount_percent' => (float) $i->discount_percent,
        ])->all();

        return $this->putJson('/api/warehouse/receiving/' . $bon->id, [
            'supplier_id' => $bon->supplier_id, 'warehouse_id' => $bon->warehouse_id,
            'received_date' => $bon->received_date->toDateString(), 'tax_mode' => $bon->tax_mode,
            'pot_faktur' => (float) $bon->pot_faktur, 'biaya_lain' => (float) $bon->biaya_lain,
            'pajak_persen' => (float) $bon->pajak_persen, 'pajak_nominal' => (float) $bon->pajak_nominal,
            'items' => $ubah ? $ubah($items) : $items,
        ]);
    }

    private function koreksi(GoodsReceivingItem $item, array $data): TestResponse
    {
        return $this->patchJson('/api/warehouse/receiving-item/' . $item->id, $data);
    }

    private function bayar(GoodsReceiving $bon, float $amount): TestResponse
    {
        return $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $bon->id, 'amount' => $amount, 'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ]);
    }

    private function sisa(GoodsReceiving $bon): array
    {
        return app(SupplierPaymentJournalService::class)->outstandingFor($bon->fresh());
    }

    private function item(GoodsReceiving $bon, int $n = 0): GoodsReceivingItem
    {
        return $bon->items()->orderBy('id')->get()[$n];
    }

    /** @return list<float> modal per baris: batch, atau item untuk Non-Inventaris */
    private function modal(GoodsReceiving $bon): array
    {
        $batch = $bon->batchesByItem();

        return $bon->items()->orderBy('id')->get()->map(fn ($i) => (float) ($batch[$i->id]?->unit_cost ?? $i->unit_cost))->all();
    }

    private function assertModal(array $harap, GoodsReceiving $bon, float $delta = 0.000001): void
    {
        $ada = $this->modal($bon);
        $this->assertCount(count($harap), $ada);
        foreach ($harap as $k => $v) {
            $this->assertEqualsWithDelta($v, $ada[$k], $delta, 'modal baris ' . $k);
        }
    }

    /** @return array<string, float> kode akun => debit - kredit seluruh buku */
    private function saldo(): array
    {
        $rows = JournalLine::join('chart_of_accounts as c', 'c.id', '=', 'journal_lines.account_id')
            ->groupBy('c.code')->selectRaw('c.code as code, SUM(debit) - SUM(credit) as n')->pluck('n', 'code');
        $out = [];
        foreach (['1-2010', '1-1410', '2-1101', '5-1310'] as $code) {
            $out[$code] = round((float) ($rows[$code] ?? 0), 2);
        }

        return $out;
    }

    /** Jurnal seimbang; Sisa Utang = total - bayar - retur = 2-1101; 1-1410 = jumlah pajak_nominal - PPN retur. */
    private function assertBuku(float $ppnRetur = 0): void
    {
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta($e->lines->sum('debit'), $e->lines->sum('credit'), 0.005, 'jurnal ' . $e->entry_number);
        }
        $utang = 0.0;
        foreach (GoodsReceiving::all() as $bon) {
            $os = $this->sisa($bon);
            $this->assertEqualsWithDelta((float) $bon->total_akhir, $os['total_payable'], 0.005, 'total utang = total bon');
            $this->assertEqualsWithDelta((float) $bon->total_akhir - $os['paid'] - $os['returned'], $os['outstanding'], 0.005, 'sisa utang');
            $utang += $os['outstanding'];
        }
        $this->assertEqualsWithDelta(-$utang, $this->saldo()['2-1101'], 0.005, 'sisa utang = buku besar');
        $this->assertEqualsWithDelta((float) GoodsReceiving::sum('pajak_nominal') - $ppnRetur, $this->saldo()['1-1410'], 0.005, 'PPN masukan = pajak bon');
    }

    private function bon(float $qty = 10, float $harga = 1000, array $over = []): GoodsReceiving
    {
        return $this->makeBon([$this->baris($this->makeProduct('A'), $qty, $harga)], $over);
    }

    /** @return list<array{0:int,1:string,2:list<array{0:int,1:float,2:float}>}> jurnal koreksi berlaku sebuah item */
    private function jurnal(GoodsReceivingItem $item): array
    {
        return JournalEntry::with('lines')->liveCorrections([$item->id])->orderBy('id')->get()
            ->map(fn ($e) => [$e->id, $e->reference_type, $e->lines->map(fn ($l) => [(int) $l->account_id, (float) $l->debit, (float) $l->credit])->all()])->all();
    }

    private function acuan(int $n): array
    {
        return array_map(fn ($i) => GoodsReceivingItem::class . ($i > 1 ? ':' . $i : ''), range(1, $n));
    }

    public function test_tiga_koreksi_pada_satu_baris_punya_jurnal_sendiri(): void
    {
        $box = $this->makeBon([$this->baris($this->produkBox(), 1, 12000, ['unit_id' => $this->box()->id])]);
        foreach ([[$this->bon(), 1200, 900, 2], [$this->bon(10, 1110, $this->ppn()), 2220, 999, 2], [$box, 13200, 11100, 12]] as [$bon, $naik, $turun, $delta]) {
            $item = $this->item($bon);
            $this->koreksi($item, ['purchase_price' => $naik])->assertOk();
            $this->koreksi($item, ['purchase_price' => $turun])->assertOk();
            $dua = $this->jurnal($item);

            $this->koreksi($item, ['delta_quantity' => $delta])->assertOk();

            $tiga = $this->jurnal($item);
            $this->assertSame($this->acuan(3), array_column($tiga, 1));
            $this->assertSame($dua, array_slice($tiga, 0, 2));
            $this->assertEqualsWithDelta((float) $item->fresh()->total_price, (float) $bon->fresh()->total_akhir, 0.005);
        }
        $this->assertBuku();
    }

    public function test_dua_baris_dikoreksi_bergantian(): void
    {
        $bon = $this->makeBon([$this->baris($this->makeProduct('A'), 10, 1000), $this->baris($this->makeProduct('B'), 5, 2000)]);
        foreach ([[0, 1100], [1, 2100], [0, 1200], [1, 2200]] as [$n, $harga]) {
            $this->koreksi($this->item($bon, $n), ['purchase_price' => $harga])->assertOk();
        }

        $this->assertSame($this->acuan(2), array_column($this->jurnal($this->item($bon, 0)), 1));
        $this->assertSame($this->acuan(2), array_column($this->jurnal($this->item($bon, 1)), 1));
        $this->assertEqualsWithDelta(23000, $this->sisa($bon)['outstanding'], 0.005);
        $this->assertBuku();
    }

    public function test_setelah_dua_koreksi_bisa_dilunasi_lalu_turun_ditolak_dan_naik_menyisakan_selisih(): void
    {
        $bon = $this->bon();
        $item = $this->item($bon);
        $this->koreksi($item, ['purchase_price' => 1100])->assertOk();
        $this->koreksi($item, ['purchase_price' => 1200])->assertOk();
        $this->bayar($bon, 12100)->assertStatus(422);
        $this->bayar($bon, 12000)->assertStatus(201);
        $sebelum = [$this->jurnal($item), $this->saldo(), $this->modal($bon), (float) $bon->fresh()->total_akhir];

        $this->koreksi($item, ['purchase_price' => 1000])->assertStatus(422)
            ->assertJsonPath('message', 'Total baru (Rp 10.000) lebih kecil dari yang sudah dibayar/diretur (Rp 12.000).');
        $this->assertSame($sebelum, [$this->jurnal($item), $this->saldo(), $this->modal($bon), (float) $bon->fresh()->total_akhir]);

        $this->koreksi($item, ['purchase_price' => 1300])->assertOk();
        $this->assertEqualsWithDelta(1000, $this->sisa($bon)['outstanding'], 0.005);
        $this->assertBuku();
    }

    public function test_ubah_bon_setelah_tiga_koreksi_membalik_semuanya(): void
    {
        foreach ([[], $this->ppn()] as $over) {
            $bon = $this->bon(10, 1000, $over);
            $item = $this->item($bon);
            foreach ([1100, 900, 1300] as $harga) {
                $this->koreksi($item, ['purchase_price' => $harga])->assertOk();
            }
            $ids = array_column($this->jurnal($item), 0);

            $this->ubahBon($bon)->assertOk();

            $this->assertSame([], $this->jurnal($item));
            foreach (JournalEntry::findMany($ids) as $e) {
                $this->assertStringEndsWith(':diganti', $e->reference_type);
                $this->assertTrue(JournalEntry::where('reference_type', JournalEntry::class)->where('reference_id', $e->id)->exists());
            }
            $this->assertEqualsWithDelta(13000, $this->sisa($bon)['outstanding'], 0.005);

            $this->koreksi($item, ['purchase_price' => 1400])->assertOk();
            $this->assertSame($this->acuan(1), array_column($this->jurnal($item), 1));
            $this->assertEqualsWithDelta(14000, $this->sisa($bon)['outstanding'], 0.005);
        }
        $this->assertBuku();
    }

    public function test_ubah_bon_membuang_baris_yang_dikoreksi_berulang(): void
    {
        $bon = $this->makeBon([$this->baris($this->makeProduct('A'), 10, 1000), $this->baris($this->makeProduct('B'), 5, 2000)]);
        $item = $this->item($bon);
        $this->koreksi($item, ['purchase_price' => 1500])->assertOk();
        $this->koreksi($item, ['purchase_price' => 1700])->assertOk();

        $this->ubahBon($bon, fn ($items) => [$items[1]])->assertOk();

        $this->assertEqualsWithDelta(10000, $this->sisa($bon)['outstanding'], 0.005);
        $this->assertBuku();
    }

    public function test_hapus_bon_setelah_beberapa_koreksi_naik_buku_kembali_nol(): void
    {
        foreach ([[], $this->ppn()] as $over) {
            $bon = $this->bon(10, 1000, $over);
            foreach ([1100, 1200, 1300] as $harga) {
                $this->koreksi($this->item($bon), ['purchase_price' => $harga])->assertOk();
            }

            $this->deleteJson("/api/warehouse/receiving/{$bon->id}")->assertOk();

            $this->assertSame(['1-2010' => 0.0, '1-1410' => 0.0, '2-1101' => 0.0, '5-1310' => 0.0], $this->saldo());
        }
    }

    private function jurnalManual(string $type, int $id, float $nilai): void
    {
        app(JournalService::class)->createEntry([
            'entity_id' => $this->entity->id, 'reference_type' => $type, 'reference_id' => $id,
            'entry_date' => now()->toDateString(), 'posting_period' => now()->format('Y-m'), 'description' => 'Uji', 'created_by' => $this->admin->id,
        ], [
            ['account_code' => '1-2010', 'debit' => $nilai, 'credit' => 0],
            ['account_code' => '2-1101', 'debit' => 0, 'credit' => $nilai],
        ]);
    }

    public function test_jurnal_diganti_dengan_id_sama_dengan_id_item_tidak_dihitung(): void
    {
        $bon = $this->bon();
        $item = $this->item($bon);
        $this->jurnalManual(GoodsReceivingItem::class . ':diganti', $item->id, 500);
        $this->jurnalManual(GoodsReceivingItem::class . ':2:diganti', $item->id, 700);

        $this->assertEqualsWithDelta(10000, $this->sisa($bon)['outstanding'], 0.005);
        $this->koreksi($item, ['purchase_price' => 1100])->assertOk();
        $this->assertSame($this->acuan(1), array_column($this->jurnal($item), 1));
        $this->assertEqualsWithDelta(11000, $this->sisa($bon)['outstanding'], 0.005);
    }

    public function test_jurnal_koreksi_lama_diikuti_koreksi_baru_dihitung_keduanya(): void
    {
        $bon = $this->bon();
        $item = $this->item($bon);
        $this->jurnalManual(GoodsReceivingItem::class, $item->id, 2000);
        DB::table('goods_receivings')->where('id', $bon->id)->update(['total_akhir' => 12000]);

        $this->koreksi($item, ['delta_quantity' => 1])->assertOk();

        $this->assertSame($this->acuan(2), array_column($this->jurnal($item), 1));
        $this->assertEqualsWithDelta(13000, $this->sisa($bon)['outstanding'], 0.005);
        $this->assertBuku();
    }

    public function test_kiriman_ulang_selisih_jumlah_ditolak(): void
    {
        $bon = $this->bon();
        $item = $this->item($bon);
        $data = ['delta_quantity' => 2, 'expected_received' => 10];
        $this->koreksi($item, $data)->assertOk();

        $res = $this->koreksi($item, $data)->assertStatus(422);

        $this->assertStringContainsString('Buka ulang popup', $res->json('message'));
        $this->assertEquals(12, (float) $item->fresh()->quantity);
        $this->assertSame(1, DB::table('batch_movements')->where('type', 'adjust')->count());
        $this->assertCount(1, $this->jurnal($item));
        $this->assertBuku();
    }

    public function test_penjualan_di_antara_tidak_menghalangi_dan_tanpa_expected_tetap_seperti_dulu(): void
    {
        $bon = $this->bon();
        $item = $this->item($bon);
        StockBatch::where('receiving_id', $bon->id)->update(['quantity_remaining' => 7]);

        $this->koreksi($item, ['delta_quantity' => 2, 'expected_received' => 10])->assertOk();
        $this->koreksi($item, ['delta_quantity' => 2])->assertOk();

        $batch = StockBatch::where('receiving_id', $bon->id)->firstOrFail();
        $this->assertEquals([14, 11], [(float) $batch->quantity_received, (float) $batch->quantity_remaining]);
    }

    public function test_koreksi_mengunci_bon_sebelum_batch_dan_sebelum_membacanya(): void
    {
        $bon = $this->bon();
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = strtolower($q->sql);
        });

        $this->koreksi($this->item($bon), ['delta_quantity' => 1])->assertOk();

        $kunciBon = array_key_first(array_filter($sql, fn ($s) => str_contains($s, 'from `goods_receivings`') && str_contains($s, 'for update')));
        $batch = array_key_first(array_filter($sql, fn ($s) => str_contains($s, 'from `stock_batches`')));
        $this->assertNotNull($kunciBon);
        $this->assertStringContainsString('for update', $sql[$batch]);
        $this->assertLessThan($batch, $kunciBon);
    }

    public function test_jurnal_jenis_lain_tetap_unik(): void
    {
        $bon = $this->bon();

        $this->expectException(JournalException::class);
        $this->jurnalManual(GoodsReceiving::class, $bon->id, 100);
    }

    public function test_popup_mengirim_expected_dan_tombol_tetap_mati_sampai_dimuat_ulang(): void
    {
        $view = File::get(resource_path('views/dashboard-warehouse.blade.php'));

        $this->assertStringContainsString('data-received="${it.quantity_received}"', $view);
        $this->assertStringContainsString('expected_received: parseFloat(btn.dataset.received)', $view);
        $this->assertStringContainsString("if (!saved) {\n                btn.disabled = false;", $view);
    }
}
