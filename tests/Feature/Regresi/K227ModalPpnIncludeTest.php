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
 * K227: pada bon PPN Include PPN dibagi proporsional per baris; Koreksi memberi angka yang sama dengan bon baru dan Ubah Bon.
 */
class K227ModalPpnIncludeTest extends TestCase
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

    private function duaBaris(float $qtyA = 2, array $over = [], string $url = '/api/warehouse/receiving'): GoodsReceiving
    {
        return $this->makeBon([
            $this->baris($this->makeProduct('A'), $qtyA, 1110), $this->baris($this->makeProduct('B'), 1, 3330),
        ], $this->ppn($over), $url);
    }

    public function test_modal_include_proporsional_di_kedua_endpoint(): void
    {
        foreach (['/api/warehouse/receiving', '/api/warehouse/receiving-batch'] as $url) {
            foreach ([[1, 4440, 440, 4000], [2, 5550, 550, 5000]] as [$qty, $total, $pajak, $persediaan]) {
                $awal = $this->saldo();

                $bon = $this->duaBaris($qty, [], $url);

                $this->assertModal([1000, 3000], $bon);
                $this->assertEqualsWithDelta($total, (float) $bon->total_akhir, 0.005);
                $this->assertEqualsWithDelta($pajak, (float) $bon->pajak_nominal, 0.005);
                $akhir = $this->saldo();
                $this->assertEqualsWithDelta($persediaan, $akhir['1-2010'] - $awal['1-2010'], 0.005);
                $this->assertEqualsWithDelta($pajak, $akhir['1-1410'] - $awal['1-1410'], 0.005);
                $this->assertEqualsWithDelta(-$total, $akhir['2-1101'] - $awal['2-1101'], 0.005);
            }
        }
        $this->assertBuku();
    }

    public function test_tiga_baris_potongan_biaya_satuan_konversi_sama_di_bon_baru_ubah_bon_dan_cbd(): void
    {
        $items = [
            $this->baris($this->makeProduct('A'), 3, 1000, ['discount_percent' => 10]),
            $this->baris($this->produkBox(), 1, 12000, ['unit_id' => $this->box()->id]),
            $this->baris($this->makeProduct('C'), 7, 333),
        ];
        $footer = $this->ppn(['pot_faktur' => 1000, 'biaya_lain' => 500]);

        $bon = $this->makeBon($items, $footer);

        // Harapan: nilai baris x (17031 - 1000 + 500) / 17031, dikeluarkan PPN 11%, dibagi satuan dasar.
        $harap = array_map(fn ($b) => $b[0] * 16531 / 17031 * 100 / 111 / $b[1], [[2700, 3], [12000, 12], [2331, 7]]);
        $this->assertModal($harap, $bon, 0.01);
        $nilai = array_sum(array_map(fn ($q, $m) => $q * $m, [3, 12, 7], $this->modal($bon)));
        $this->assertEqualsWithDelta((float) $bon->total_akhir - (float) $bon->pajak_nominal, $nilai, 0.005);

        $modal = $this->modal($bon);
        $this->ubahBon($bon)->assertOk();
        $this->assertModal($modal, $bon->fresh());

        $cbd = $this->makeBon($items, $footer + ['arrival_status' => 'in_transit']);
        $this->postJson("/api/warehouse/receiving/{$cbd->id}/arrive")->assertOk();
        $this->assertModal($modal, $cbd->fresh());
        $this->assertBuku();
    }

    public function test_bonus_di_posisi_mana_pun_bermodal_nol(): void
    {
        foreach ([0, 1, 2] as $posisi) {
            foreach ([[], ['pot_faktur' => 100, 'biaya_lain' => 37]] as $footer) {
                $items = [$this->baris($this->makeProduct('A'), 2, 1110), $this->baris($this->makeProduct('B'), 1, 3330)];
                array_splice($items, $posisi, 0, [$this->baris($this->makeProduct('Bonus'), 3, 0)]);

                $bon = $this->makeBon($items, $this->ppn($footer));

                $modal = $this->modal($bon);
                $this->assertSame(0.0, $modal[$posisi]);
                $this->assertGreaterThanOrEqual(0, min($modal));
                if (! $footer) {
                    array_splice($modal, $posisi, 1);
                    $this->assertEqualsWithDelta(1000, $modal[0], 0.000001);
                    $this->assertEqualsWithDelta(3000, $modal[1], 0.000001);
                }
            }
        }
        $this->assertBuku();
    }

    public function test_semua_baris_nol_satu_baris_dan_ppn_nol_persen(): void
    {
        $nol = $this->makeBon([$this->baris($this->makeProduct('A'), 1, 0), $this->baris($this->makeProduct('B'), 2, 0)], $this->ppn(['biaya_lain' => 111]));
        $this->assertModal([0, 50], $nol);

        $satu = $this->makeBon([$this->baris($this->makeProduct('C'), 3, 1000)], $this->ppn());
        $this->assertModal([900.9], $satu);

        $tanpa = $this->duaBaris(1, ['pajak_persen' => 0]);
        $this->assertModal([1110, 3330], $tanpa);
        $this->assertEqualsWithDelta(0, (float) $tanpa->pajak_nominal, 0.005);
        $this->assertBuku();
    }

    public function test_non_inventaris_dan_stok_masing_masing_tanpa_ppn(): void
    {
        $bon = $this->makeBon([
            $this->baris($this->makeProduct('NI', 'non_inventory'), 100, 11.10), $this->baris($this->makeProduct('Stok'), 1, 3330),
        ], $this->ppn());

        $this->assertModal([10, 3000], $bon);
        $this->assertSame(['1-2010' => 3000.0, '1-1410' => 440.0, '2-1101' => -4440.0, '5-1310' => 1000.0], $this->saldo());
        $this->assertBuku();
    }

    public function test_bon_exclude_dan_non_sama_dengan_rumus_lama(): void
    {
        $items = [
            $this->baris($this->makeProduct('A'), 4, 750),
            $this->baris($this->produkBox(), 1, 9000, ['unit_id' => $this->box()->id]),
            $this->baris($this->makeProduct('Bonus'), 2, 0),
        ];
        foreach ([[['tax_mode' => 'exclude', 'pajak_persen' => 11, 'pajak_nominal' => 1232], 12432, 1232], [['tax_mode' => 'non'], 11200, 0]] as [$over, $total, $pajak]) {
            $awal = $this->saldo();

            $bon = $this->makeBon($items, $over + ['pot_faktur' => 1200, 'biaya_lain' => 400]);

            $this->assertModal([700, 700, 0], $bon);
            $this->assertEqualsWithDelta($total, (float) $bon->total_akhir, 0.005);
            $this->assertEqualsWithDelta($pajak, (float) $bon->pajak_nominal, 0.005);
            $akhir = $this->saldo();
            $this->assertEqualsWithDelta(11200, $akhir['1-2010'] - $awal['1-2010'], 0.005);
            $this->assertEqualsWithDelta($pajak, $akhir['1-1410'] - $awal['1-1410'], 0.005);
        }

        // Sisa pembulatan tetap di baris terakhir: 100 dibagi tiga = 33,33 + 33,33 + 33,34.
        $bulat = $this->makeBon([
            $this->baris($this->makeProduct('D'), 3, 1000), $this->baris($this->makeProduct('E'), 3, 1000), $this->baris($this->makeProduct('F'), 3, 1000),
        ], ['pot_faktur' => 100]);
        $this->assertModal([988.89, 988.89, 988.886667], $bulat);
        $this->assertBuku();
    }

    public function test_harga_modal_faktur_tetap_termasuk_ppn(): void
    {
        $bon = $this->duaBaris();
        $rows = array_values(app(InvoiceCostService::class)->forReceiving($bon));

        $this->assertEquals([1110, 3330], array_column($rows, 'modal'));
    }

    public function test_retur_sebagian_baris_pertama_senilai_harga_faktur(): void
    {
        $bon = $this->duaBaris();
        $batch = $bon->batchesByItem()[$this->item($bon)->id];

        $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(), 'receiving_id' => $bon->id, 'items' => [['stock_batch_id' => $batch->id, 'quantity' => 1]],
        ])->assertOk();

        $this->assertEqualsWithDelta(1110, $this->sisa($bon)['returned'], 0.005);
        $this->assertEqualsWithDelta(440, $this->saldo()['1-1410'], 0.005);
        $this->assertBuku(110);
    }

    // ── Koreksi pada bon Include ──

    /** @return array{modal: list<float>, total: list<float>, bon: list<float>, saldo: array<string, float>} */
    private function hasil(GoodsReceiving $bon, array $saldoAwal): array
    {
        $bon = $bon->fresh();
        $saldo = $this->saldo();
        foreach ($saldo as $k => $v) {
            $saldo[$k] = round($v - $saldoAwal[$k], 2);
        }

        return [
            'modal' => $this->modal($bon),
            'total' => $bon->items()->orderBy('id')->pluck('total_price')->map(fn ($v) => (float) $v)->all(),
            'bon'   => [(float) $bon->total_akhir, (float) $bon->pajak_nominal, (float) $this->sisa($bon)['outstanding']],
            'saldo' => $saldo,
        ];
    }

    /** Koreksi satu baris = bon baru dan Ubah Bon dengan angka yang sama. */
    private function assertKoreksiSama(array $items, array $footer, int $baris, array $koreksi, array $ubah): void
    {
        $akhir = $items;
        $akhir[$baris] = $ubah + $akhir[$baris];
        $ganti = fn ($rows) => array_replace($rows, [$baris => $ubah + $rows[$baris]]);
        $cara = [
            'koreksi' => function () use ($items, $footer, $baris, $koreksi) {
                $bon = $this->makeBon($items, $footer);
                $this->koreksi($this->item($bon, $baris), $koreksi)->assertOk();

                return $bon;
            },
            'bon baru'  => fn () => $this->makeBon($akhir, $footer),
            'ubah bon'  => function () use ($items, $footer, $ganti) {
                $bon = $this->makeBon($items, $footer);
                $this->ubahBon($bon, $ganti)->assertOk();

                return $bon;
            },
        ];
        $hasil = [];
        foreach ($cara as $nama => $buat) {
            $awal = $this->saldo();
            $hasil[$nama] = $this->hasil($buat(), $awal);
        }
        foreach (['bon baru', 'ubah bon'] as $nama) {
            foreach (['modal', 'total', 'bon', 'saldo'] as $kunci) {
                $this->assertEqualsWithDelta($hasil[$nama][$kunci], $hasil['koreksi'][$kunci], 0.000001, "$kunci vs $nama " . json_encode([$baris, $koreksi, $footer]));
            }
        }
    }

    public function test_koreksi_include_sama_dengan_bon_baru_dan_ubah_bon(): void
    {
        $items = [$this->baris($this->makeProduct('A'), 2, 1110), $this->baris($this->makeProduct('B'), 1, 3330)];
        $kasus = [
            [0, ['purchase_price' => 2220], ['purchase_price' => 2220]],
            [1, ['purchase_price' => 1665], ['purchase_price' => 1665]],
            [0, ['delta_quantity' => 1], ['quantity' => 3]],
            [0, ['delta_quantity' => -1], ['quantity' => 1]],
            [1, ['delta_quantity' => 2], ['quantity' => 3]],
            [1, ['discount_percent' => 10], ['discount_percent' => 10]],
        ];
        foreach ([$this->ppn(), $this->ppn(['pot_faktur' => 333, 'biaya_lain' => 111])] as $footer) {
            foreach ($kasus as [$baris, $koreksi, $ubah]) {
                $this->assertKoreksiSama($items, $footer, $baris, $koreksi, $ubah);
            }
        }
        $this->assertBuku();
    }

    public function test_koreksi_include_satuan_konversi_dan_non_inventaris(): void
    {
        $box = [$this->baris($this->makeProduct('A'), 2, 1110), $this->baris($this->produkBox(), 1, 13320, ['unit_id' => $this->box()->id])];
        $this->assertKoreksiSama($box, $this->ppn(), 1, ['delta_quantity' => 12], ['quantity' => 2]);
        $this->assertKoreksiSama($box, $this->ppn(['pot_faktur' => 500]), 1, ['purchase_price' => 14000], ['purchase_price' => 14000]);

        $ni = [$this->baris($this->makeProduct('Stok'), 1, 3330), $this->baris($this->makeProduct('NI', 'non_inventory'), 100, 11.10)];
        $this->assertKoreksiSama($ni, $this->ppn(['pot_faktur' => 444]), 0, ['purchase_price' => 4440], ['purchase_price' => 4440]);
        $this->assertBuku();
    }

    public function test_koreksi_include_terjual_sebagian_hanya_menilai_sisa_stok(): void
    {
        $bon = $this->duaBaris();
        $bon->batchesByItem()[$this->item($bon)->id]->update(['quantity_remaining' => 1]);
        $awal = $this->saldo();

        $this->koreksi($this->item($bon), ['purchase_price' => 2220])->assertOk();

        $this->assertModal([2000, 3000], $bon);
        $this->assertEqualsWithDelta(6660, (float) $bon->fresh()->total_akhir, 0.005);
        $this->assertEqualsWithDelta(660, (float) $bon->fresh()->pajak_nominal, 0.005);
        $this->assertEqualsWithDelta(1000, $this->saldo()['1-2010'] - $awal['1-2010'], 0.005);
        $this->assertBuku();
    }

    public function test_bon_lama_salah_bagi_utang_hanya_bergerak_senilai_koreksi_dan_modal_dibetulkan(): void
    {
        $bon = $this->duaBaris();
        foreach ([1110, 2780] as $n => $lama) {
            $bon->batchesByItem()[$this->item($bon, $n)->id]->update(['unit_cost' => $lama]);
        }

        $this->koreksi($this->item($bon), ['delta_quantity' => 1])->assertOk();

        $this->assertModal([1000, 3000], $bon);
        $this->assertEqualsWithDelta(6660, (float) $bon->fresh()->total_akhir, 0.005);
        $this->assertEqualsWithDelta(660, (float) $bon->fresh()->pajak_nominal, 0.005);
        $this->assertBuku();
    }

    public function test_koreksi_exclude_dan_non_tidak_berubah(): void
    {
        foreach ([[['tax_mode' => 'non'], 12000, 0], [['tax_mode' => 'exclude', 'pajak_persen' => 11, 'pajak_nominal' => 1045], 13045, 1045]] as [$over, $total, $pajak]) {
            $bon = $this->makeBon([$this->baris($this->makeProduct('A'), 10, 1000)], $over + ['pot_faktur' => 500]);
            $this->assertModal([950], $bon);
            $awal = $this->saldo();

            $this->koreksi($this->item($bon), ['purchase_price' => 1200])->assertOk();

            $this->assertModal([1200], $bon);
            $this->assertEqualsWithDelta($total, (float) $bon->fresh()->total_akhir, 0.005);
            $this->assertEqualsWithDelta($pajak, (float) $bon->fresh()->pajak_nominal, 0.005);
            $this->assertEqualsWithDelta(2500, $this->saldo()['1-2010'] - $awal['1-2010'], 0.005);
        }
        $this->assertBuku();
    }
}
