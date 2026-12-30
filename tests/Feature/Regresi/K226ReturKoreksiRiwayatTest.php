<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\GoodsReturn;
use App\Models\GoodsReturnItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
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
 * K226: (1) produk sama di dua baris bon diretur dari batch masing-masing dan tak bisa membuat stok minus;
 * (2) Sisa Utang ikut Koreksi; (3) nama/kode tidak disisipkan ke JS di dalam atribut onclick.
 */
class K226ReturKoreksiRiwayatTest extends TestCase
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
        $this->supplier = Supplier::firstOrCreate(['name' => 'Supplier K226']);
        $this->entity = Entity::where('code', 'MSY')->firstOrFail();
        $this->warehouse = Warehouse::create(['entity_id' => $this->entity->id, 'name' => 'Gudang K226', 'code' => 'WH-K226', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    private function makeProduct(string $name, string $type = 'product'): Product
    {
        return Product::create([
            'name' => $name, 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'price_tier_1' => 90000, 'product_type' => $type,
            'owner_entity_id' => $type === 'non_inventory' ? $this->entity->id : null,
        ]);
    }

    /** @param list<array{0:Product,1:float,2:float,3?:int}> $lines elemen ke-4: satuan beli (default Pcs) */
    private function makeBon(array $lines, array $over = []): GoodsReceiving
    {
        $res = $this->postJson('/api/warehouse/receiving', $over + [
            'receipt_number' => 'GR-' . uniqid(), 'supplier_id' => $this->supplier->id, 'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id, 'received_date' => now()->toDateString(), 'tax_mode' => 'non',
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1], 'unit_id' => $l[3] ?? $this->unit->id, 'purchase_price' => $l[2]], $lines),
        ])->assertOk();

        return GoodsReceiving::findOrFail($res->json('data.receiving_id'));
    }

    private function detail(GoodsReceiving $bon): array
    {
        return $this->getJson('/api/warehouse/receiving-detail/' . $bon->id)->assertOk()->json('items');
    }

    private function retur(GoodsReceiving $bon, array $items): TestResponse
    {
        return $this->postJson('/api/warehouse/retur', ['receipt_number' => 'RET-' . uniqid(), 'receiving_id' => $bon->id, 'items' => $items]);
    }

    /** Baris retur batch seperti yang dikirim popup. */
    private function baris(array $row, float $qty): array
    {
        return ['stock_batch_id' => $row['batch_id'], 'quantity' => $qty];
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

    private function ubahBon(GoodsReceiving $bon, ?callable $ubah = null): TestResponse
    {
        $bon = $bon->fresh();
        $items = $bon->items()->orderBy('id')->get()->map(fn ($i) => [
            'id' => $i->id, 'product_id' => $i->product_id, 'quantity' => (float) $i->quantity, 'unit_id' => $i->unit_id,
            'purchase_price' => (float) $i->purchase_price,
        ])->all();

        return $this->putJson('/api/warehouse/receiving/' . $bon->id, [
            'supplier_id' => $bon->supplier_id, 'warehouse_id' => $bon->warehouse_id,
            'received_date' => $bon->received_date->toDateString(), 'tax_mode' => 'non',
            'items' => $ubah ? $ubah($items) : $items,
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

    /** @return list<float> sisa stok per batch, urut baris bon */
    private function stok(GoodsReceiving $bon): array
    {
        return StockBatch::where('receiving_id', $bon->id)->orderBy('id')->pluck('quantity_remaining')->map(fn ($v) => (float) $v)->all();
    }

    private function utangBukuBesar(): float
    {
        return (float) JournalLine::join('chart_of_accounts as c', 'c.id', '=', 'journal_lines.account_id')
            ->where('c.code', '2-1101')->selectRaw('COALESCE(SUM(credit),0) - COALESCE(SUM(debit),0) as n')->value('n');
    }

    private function assertJurnalSeimbang(): void
    {
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta($e->lines->sum('debit'), $e->lines->sum('credit'), 0.005, 'jurnal ' . $e->entry_number);
        }
    }

    /** Sisa Utang tiap bon = total - bayar - retur, dan jumlahnya = saldo 2-1101. */
    private function assertUtang(): void
    {
        $jumlah = 0.0;
        foreach (GoodsReceiving::all() as $bon) {
            $os = $this->sisa($bon);
            $this->assertEqualsWithDelta((float) $bon->total_akhir, $os['total_payable'], 0.005, 'total utang = total bon');
            $this->assertEqualsWithDelta((float) $bon->total_akhir - $os['paid'] - $os['returned'], $os['outstanding'], 0.005, 'sisa utang');
            $jumlah += $os['outstanding'];
        }
        $this->assertEqualsWithDelta($jumlah, $this->utangBukuBesar(), 0.005, 'sisa utang = buku besar');
        $this->assertJurnalSeimbang();
    }

    private function jejak(): array
    {
        return [
            GoodsReturn::count(), GoodsReturnItem::count(), JournalEntry::count(),
            DB::table('batch_movements')->count(), DB::table('physical_stock_logs')->count(),
            StockBatch::orderBy('id')->pluck('quantity_remaining')->all(),
            StockBatch::orderBy('id')->pluck('unit_cost')->all(),
            GoodsReceiving::orderBy('id')->pluck('total_akhir')->all(),
            GoodsReceivingItem::orderBy('id')->pluck('total_price')->all(),
        ];
    }

    // ── (1) retur dua baris ──

    public function test_tiap_baris_popup_membawa_batch_dan_modalnya_sendiri(): void
    {
        $p = $this->makeProduct('Oli Dua Baris');
        $rows = $this->detail($this->makeBon([[$p, 10, 1000], [$p, 5, 3000]]));

        $this->assertNotSame($rows[0]['batch_id'], $rows[1]['batch_id']);
        $this->assertEquals([10, 5], array_column($rows, 'quantity_received'));
        $this->assertEquals([10, 5], array_column($rows, 'quantity_remaining'));
        $this->assertEquals([1000, 3000], array_column($rows, 'unit_cost'));
    }

    public function test_retur_penuh_dua_baris_stok_nol_nilai_dan_sisa_utang_benar(): void
    {
        foreach ([[[], 25000], [['tax_mode' => 'exclude', 'pajak_persen' => 11, 'pajak_nominal' => 2750], 27750]] as [$over, $utang]) {
            $p = $this->makeProduct('Oli Penuh ' . $utang);
            $bon = $this->makeBon([[$p, 10, 1000], [$p, 5, 3000]], $over);
            $rows = $this->detail($bon);

            $res = $this->retur($bon, [$this->baris($rows[0], 10), $this->baris($rows[1], 5)])->assertOk();

            $this->assertEquals(25000, $res->json('data.total_return_value'));
            $this->assertEquals([0, 0], $this->stok($bon));
            $this->assertEqualsWithDelta($utang, $this->sisa($bon)['returned'], 0.005);
            $this->assertEqualsWithDelta(0, $this->sisa($bon)['outstanding'], 0.005);
            $this->assertSame(
                $bon->items()->orderBy('id')->pluck('id')->all(),
                GoodsReturnItem::where('goods_return_id', $res->json('data.return_id'))->orderBy('id')->pluck('receiving_item_id')->all()
            );
        }
        $this->assertUtang();
    }

    public function test_retur_sebagian_baris_kedua_tidak_menyentuh_baris_pertama(): void
    {
        $p = $this->makeProduct('Oli Sebagian');
        $bon = $this->makeBon([[$p, 10, 1000], [$p, 5, 3000]]);

        $res = $this->retur($bon, [$this->baris($this->detail($bon)[1], 2)])->assertOk();

        $this->assertEquals(6000, $res->json('data.total_return_value'));
        $this->assertEquals([10, 3], $this->stok($bon));
        $this->assertEqualsWithDelta(19000, $this->sisa($bon)['outstanding'], 0.005);
        $this->assertUtang();
    }

    public function test_jumlah_dua_baris_pada_satu_batch_melebihi_sisa_ditolak_tanpa_jejak(): void
    {
        $p = $this->makeProduct('Kampas Dobel');
        $bon = $this->makeBon([[$p, 10, 1000], [$p, 5, 3000]]);
        $first = $this->detail($bon)[0];
        $sebelum = $this->jejak();

        foreach ([[10, 5], [6, 5]] as [$a, $b]) {
            $res = $this->retur($bon, [$this->baris($first, $a), $this->baris($first, $b)])->assertStatus(422);
            $this->assertStringContainsString('Kampas Dobel', $res->json('message'));
            $this->assertSame($sebelum, $this->jejak());
        }

        $this->retur($bon, [$this->baris($first, 6), $this->baris($first, 4)])->assertOk();
        $this->assertEquals([0, 5], $this->stok($bon));
        $this->assertUtang();
    }

    public function test_dua_baris_non_inventaris_dijumlahkan(): void
    {
        $ni = $this->makeProduct('Baut Curah', 'non_inventory');
        $bon = $this->makeBon([[$ni, 100, 500]]);
        $id = $this->item($bon)->id;
        $sebelum = $this->jejak();

        $res = $this->retur($bon, [['receiving_item_id' => $id, 'quantity' => 60], ['receiving_item_id' => $id, 'quantity' => 50]])->assertStatus(422);
        $this->assertStringContainsString('Baut Curah', $res->json('message'));
        $this->assertSame($sebelum, $this->jejak());

        $this->retur($bon, [['receiving_item_id' => $id, 'quantity' => 60], ['receiving_item_id' => $id, 'quantity' => 40]])->assertOk();
        $this->assertUtang();
    }

    public function test_retur_mengunci_bon_dan_batch(): void
    {
        $p = $this->makeProduct('Busi Kunci');
        $bon = $this->makeBon([[$p, 10, 1000]]);
        $row = $this->detail($bon)[0];
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = strtolower($q->sql);
        });

        $this->retur($bon, [$this->baris($row, 1)])->assertOk();

        $locked = array_values(array_filter($sql, fn ($s) => str_contains($s, 'for update')));
        foreach (['goods_receivings', 'stock_batches'] as $table) {
            $this->assertNotEmpty(array_filter($locked, fn ($s) => str_contains($s, "from `$table`")), $table);
        }
    }

    public function test_retur_biasa_non_inventaris_dan_campuran_tetap_sama(): void
    {
        $p = $this->makeProduct('Ban Biasa');
        $ni = $this->makeProduct('Lem Curah', 'non_inventory');
        $bon = $this->makeBon([[$p, 10, 1000], [$ni, 100, 500]]);
        $row = $this->detail($bon)[0];
        $niRow = ['receiving_item_id' => $this->item($bon, 1)->id];

        $this->assertEquals(2000, $this->retur($bon, [$this->baris($row, 2)])->assertOk()->json('data.total_return_value'));
        $this->assertEquals(5000, $this->retur($bon, [$niRow + ['quantity' => 10]])->assertOk()->json('data.total_return_value'));
        $this->assertEquals(21000, $this->retur($bon, [$this->baris($row, 1), $niRow + ['quantity' => 40]])->assertOk()->json('data.total_return_value'));

        $this->assertEquals([7], $this->stok($bon));
        $this->assertEqualsWithDelta(60000 - 28000, $this->sisa($bon)['outstanding'], 0.005);
        $this->assertUtang();
    }

    public function test_koreksi_baris_kedua_mengubah_batch_kedua_saja(): void
    {
        $p = $this->makeProduct('Filter Koreksi');
        $bon = $this->makeBon([[$p, 10, 1000], [$p, 5, 3000]]);

        $this->koreksi($this->item($bon, 1), ['delta_quantity' => -1])->assertOk();

        $this->assertEquals([10, 4], $this->stok($bon));
        $this->assertUtang();
    }

    // ── (2) Sisa Utang setelah Koreksi ──

    public function test_koreksi_harga_dan_jumlah_pada_bon_belum_dibayar(): void
    {
        foreach ([[['purchase_price' => 1200], 12000], [['purchase_price' => 800], 8000], [['delta_quantity' => 2], 12000], [['delta_quantity' => -3], 7000]] as $i => [$data, $total]) {
            $bon = $this->makeBon([[$this->makeProduct("Aki $i"), 10, 1000]]);

            $this->koreksi($this->item($bon), $data)->assertOk();

            $this->assertEquals($total, (float) $bon->fresh()->total_akhir);
            $os = $this->getJson("/api/warehouse/receivings/{$bon->id}/outstanding")->assertOk()->json('data');
            $this->assertEqualsWithDelta($total, $os['outstanding'], 0.005);
            $this->assertEqualsWithDelta($total, $os['total_payable'], 0.005);
        }
        $this->assertUtang();
    }

    public function test_bon_dibayar_sebagian_sisa_baru_bisa_dilunasi_dan_tidak_lebih(): void
    {
        foreach ([[1200, 8000], [800, 4000]] as [$harga, $sisa]) {
            $bon = $this->makeBon([[$this->makeProduct("Rantai $harga"), 10, 1000]]);
            $this->bayar($bon, 4000)->assertStatus(201);

            $this->koreksi($this->item($bon), ['purchase_price' => $harga])->assertOk();

            $this->assertEqualsWithDelta($sisa, $this->sisa($bon)['outstanding'], 0.005);
            $this->bayar($bon, $sisa + 100)->assertStatus(422);
            $this->bayar($bon, $sisa)->assertStatus(201);
            $this->assertEqualsWithDelta(0, $this->sisa($bon)['outstanding'], 0.005);
        }
        $this->assertUtang();
    }

    public function test_bon_lunas_koreksi_turun_ditolak_dan_koreksi_naik_menyisakan_selisih(): void
    {
        $bon = $this->makeBon([[$this->makeProduct('Velg Lunas'), 10, 1000]]);
        $this->bayar($bon, 10000)->assertStatus(201);
        $sebelum = $this->jejak();

        foreach ([['purchase_price' => 900], ['delta_quantity' => -1]] as $data) {
            $this->koreksi($this->item($bon), $data)->assertStatus(422)
                ->assertJsonPath('message', 'Total baru (Rp 9.000) lebih kecil dari yang sudah dibayar/diretur (Rp 10.000).');
            $this->assertSame($sebelum, $this->jejak());
        }
        $this->ubahBon($bon, fn ($items) => [['purchase_price' => 900] + $items[0]])->assertStatus(422)
            ->assertJsonPath('message', 'Total baru (Rp 9.000) lebih kecil dari yang sudah dibayar/diretur (Rp 10.000).');
        $this->koreksi($this->item($bon), ['batch_code' => 'KODE-BARU'])->assertOk();

        $this->koreksi($this->item($bon), ['purchase_price' => 1100])->assertOk();
        $this->assertEqualsWithDelta(1000, $this->sisa($bon)['outstanding'], 0.005);
        $this->assertUtang();
    }

    /** Payload lengkap popup Koreksi: nilai tersimpan dikirim balik walau tidak diubah. */
    public function test_simpan_popup_tanpa_perubahan_pada_bon_lunas_tidak_menghitung_ulang_nilai(): void
    {
        $biaya = $this->makeBon([[$this->makeProduct('Seal Biaya Lain'), 10, 1000]], ['biaya_lain' => 500]);
        $p = $this->makeProduct('Seal Diskon Bertingkat');
        $diskon = $this->makeBon([[$p, 8, 12500]], ['items' => [[
            'product_id' => $p->id, 'quantity' => 8, 'unit_id' => $this->unit->id, 'purchase_price' => 12500,
            'discount_percent' => 25, 'second_discount_percent' => 10, 'third_discount_percent' => 5, 'fourth_discount_percent' => 2,
        ]]]);

        foreach ([[$biaya, 10500], [$diskon, 62842.5]] as [$bon, $total]) {
            $this->bayar($bon, $total)->assertStatus(201);
            $row = $this->detail($bon)[0];
            $sebelum = $this->jejak();

            $this->koreksi($this->item($bon), [
                'delta_quantity' => 0, 'purchase_price' => $row['purchase_price'], 'discount_percent' => $row['discount_percent'],
                'second_discount_percent' => $row['second_discount_percent'], 'batch_code' => 'KODE-POPUP',
            ])->assertOk();

            $this->assertSame($sebelum, $this->jejak());
            $this->assertSame('KODE-POPUP', StockBatch::where('receiving_id', $bon->id)->value('batch_code'));
            $this->assertEqualsWithDelta($total, (float) $bon->fresh()->total_akhir, 0.005);
            $this->assertEqualsWithDelta(0, $this->sisa($bon)['outstanding'], 0.005);
        }
        $this->assertUtang();
    }

    public function test_koreksi_di_bawah_nilai_retur_ditolak(): void
    {
        $bon = $this->makeBon([[$this->makeProduct('Gir Bayar'), 10, 1000]]);
        $this->retur($bon, [$this->baris($this->detail($bon)[0], 5)])->assertOk();
        $this->bayar($bon, 4000)->assertStatus(201);
        $sebelum = $this->jejak();

        $this->koreksi($this->item($bon), ['purchase_price' => 700])->assertStatus(422)
            ->assertJsonPath('message', 'Total baru (Rp 8.500) lebih kecil dari yang sudah dibayar/diretur (Rp 9.000).');
        $this->assertSame($sebelum, $this->jejak());
    }

    public function test_ubah_bon_setelah_koreksi_tidak_menghitung_dua_kali(): void
    {
        $bon = $this->makeBon([[$this->makeProduct('Jok A'), 10, 1000]]);
        $this->koreksi($this->item($bon), ['purchase_price' => 1200])->assertOk();

        $this->ubahBon($bon)->assertOk();

        $this->assertEqualsWithDelta(12000, $this->sisa($bon)['outstanding'], 0.005);
        $this->assertUtang();
    }

    public function test_ubah_bon_yang_membuang_item_terkoreksi_membalik_jurnal_koreksinya(): void
    {
        $bon = $this->makeBon([[$this->makeProduct('Jok B'), 10, 1000], [$this->makeProduct('Jok C'), 5, 2000]]);
        $this->koreksi($this->item($bon), ['purchase_price' => 1500])->assertOk();

        $this->ubahBon($bon, fn ($items) => [$items[1]])->assertOk();

        $this->assertEqualsWithDelta(10000, (float) $bon->fresh()->total_akhir, 0.005);
        $this->assertUtang();
    }

    public function test_jurnal_koreksi_lama_terbaca_tanpa_mengubah_data(): void
    {
        $bon = $this->makeBon([[$this->makeProduct('Knalpot Lama'), 10, 1000]]);
        app(JournalService::class)->createEntry([
            'entity_id' => $bon->entity_id, 'reference_type' => GoodsReceivingItem::class, 'reference_id' => $this->item($bon)->id,
            'entry_date' => now()->toDateString(), 'posting_period' => now()->format('Y-m'),
            'description' => 'Koreksi lama', 'created_by' => $this->admin->id,
        ], [
            ['account_code' => '1-2010', 'debit' => 2000, 'credit' => 0, 'memo' => 'x', 'sort_order' => 1],
            ['account_code' => '2-1101', 'debit' => 0, 'credit' => 2000, 'memo' => 'x', 'sort_order' => 2],
        ]);
        DB::table('goods_receivings')->where('id', $bon->id)->update(['total_akhir' => 12000]);

        $this->assertEqualsWithDelta(12000, $this->sisa($bon)['outstanding'], 0.005);
        $this->assertUtang();
    }

    // ── (4) Koreksi barang satuan konversi ──

    private function box(): Unit
    {
        return Unit::firstOrCreate(['name' => 'Box'], ['abbreviation' => 'BX']);
    }

    /** Produk dengan 1 Box = 12 Pcs. */
    private function produkBox(string $name): Product
    {
        $p = $this->makeProduct($name);
        $p->unitConversions()->create(['from_unit_id' => $this->box()->id, 'to_unit_id' => $this->unit->id, 'conversion_factor' => 12]);

        return $p;
    }

    private function bonBox(string $name, float $qty, array $over = [], float $harga = 12000): GoodsReceiving
    {
        return $this->makeBon([[$this->produkBox($name), $qty, $harga, $this->box()->id]], $over);
    }

    private function batch(GoodsReceiving $bon): StockBatch
    {
        return StockBatch::where('receiving_id', $bon->id)->firstOrFail();
    }

    private function assertBaris(GoodsReceiving $bon, float $qty, float $pcs, float $modal, float $total): void
    {
        $item = $this->item($bon);
        $batch = $this->batch($bon);
        $this->assertEqualsWithDelta($qty, (float) $item->quantity, 0.00001, 'jumlah satuan beli');
        $this->assertEqualsWithDelta($pcs, (float) $item->quantity_in_base_unit, 0.00001, 'jumlah satuan dasar');
        $this->assertEqualsWithDelta($pcs, (float) $batch->quantity_received, 0.00001, 'batch diterima');
        $this->assertEqualsWithDelta($pcs, (float) $batch->quantity_remaining, 0.00001, 'batch sisa');
        $this->assertEqualsWithDelta($modal, (float) $batch->unit_cost, 0.0000005, 'modal per satuan dasar');
        $this->assertEqualsWithDelta($total, (float) $item->total_price, 0.005, 'total baris');
        $this->assertEqualsWithDelta($total, (float) $bon->fresh()->total_akhir, 0.005, 'total bon');
    }

    /** @return array<string, array{0:float,1:float}> kode akun => [debit, kredit] jurnal Koreksi item */
    private function jurnalKoreksi(GoodsReceivingItem $item): array
    {
        return JournalLine::join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts as c', 'c.id', '=', 'journal_lines.account_id')
            ->where('e.reference_type', GoodsReceivingItem::class)->where('e.reference_id', $item->id)
            ->get(['c.code', 'journal_lines.debit', 'journal_lines.credit'])
            ->mapWithKeys(fn ($l) => [$l->code => [(float) $l->debit, (float) $l->credit]])->all();
    }

    public function test_koreksi_harga_satu_box_menghitung_modal_per_pcs(): void
    {
        foreach ([[13000, 1083.333333, 1083.33, [1000.0, 0.0], [0.0, 1000.0]], [11000, 916.666667, 916.67, [0.0, 1000.0], [1000.0, 0.0]]] as [$harga, $modal, $beli, $persediaan, $utang]) {
            $bon = $this->bonBox("Busi Box $harga", 1);

            $this->koreksi($this->item($bon), ['purchase_price' => $harga])->assertOk();

            $this->assertBaris($bon, 1, 12, $modal, $harga);
            $this->assertEqualsWithDelta($beli, (float) $this->batch($bon)->purchase_price, 0.005);
            $this->assertEqualsWithDelta($harga, (float) $this->item($bon)->purchase_price, 0.005);
            $jurnal = $this->jurnalKoreksi($this->item($bon));
            $this->assertEquals($persediaan, $jurnal['1-2010']);
            $this->assertEquals($utang, $jurnal['2-1101']);
            $os = $this->getJson("/api/warehouse/receivings/{$bon->id}/outstanding")->assertOk()->json('data');
            $this->assertEqualsWithDelta($harga, $os['outstanding'], 0.005);
        }
        $this->assertUtang();
    }

    public function test_koreksi_jumlah_dalam_pcs_mengikuti_faktor_baris(): void
    {
        foreach ([[12, 4, 48, 48000], [-12, 2, 24, 24000]] as [$delta, $qty, $pcs, $total]) {
            $bon = $this->bonBox("Lampu Box $delta", 3);

            $this->koreksi($this->item($bon), ['delta_quantity' => $delta])->assertOk();

            $this->assertBaris($bon, $qty, $pcs, 1000, $total);
            $this->assertEquals([(float) $delta], DB::table('batch_movements')->where('stock_batch_id', $this->batch($bon)->id)
                ->where('type', 'adjust')->pluck('qty')->map(fn ($v) => (float) $v)->all());
        }

        // Tidak habis dibagi: 1 box kurang 1 pcs.
        $bon = $this->bonBox('Lampu Ganjil', 1);
        $this->koreksi($this->item($bon), ['delta_quantity' => -1])->assertOk();
        $this->assertBaris($bon, 0.9167, 11, 1000, 11000);
        $this->assertUtang();
    }

    public function test_koreksi_box_hasilnya_sama_dengan_bon_baru_dan_ubah_bon(): void
    {
        $p = $this->produkBox('Kampas Box');
        $baris = fn (float $qty, float $harga) => ['items' => [[
            'product_id' => $p->id, 'quantity' => $qty, 'unit_id' => $this->box()->id, 'purchase_price' => $harga,
            'discount_percent' => 10, 'second_discount_percent' => 5,
        ]]];
        $lines = [[$p, 3, 12000]];

        $dikoreksi = $this->makeBon($lines, $baris(3, 12000));
        $this->koreksi($this->item($dikoreksi), ['delta_quantity' => 12, 'purchase_price' => 13000])->assertOk();
        $baru = $this->makeBon($lines, $baris(4, 13000));
        $diubah = $this->makeBon($lines, $baris(3, 12000));
        $this->ubahBon($diubah, fn ($items) => [['quantity' => 4, 'purchase_price' => 13000, 'discount_percent' => 10, 'second_discount_percent' => 5] + $items[0]])->assertOk();

        foreach ([$dikoreksi, $baru, $diubah] as $bon) {
            $this->assertBaris($bon, 4, 48, 926.25, 44460);
            $this->assertEqualsWithDelta(7540, (float) $this->item($bon)->discount_amount, 0.005);
            $this->assertEqualsWithDelta(1083.33, (float) $this->batch($bon)->purchase_price, 0.005);
            $this->assertEqualsWithDelta(44460, $this->sisa($bon)['outstanding'], 0.005);
        }
        $this->assertUtang();
    }

    public function test_koreksi_box_terjual_sebagian_hanya_menilai_sisa_stok(): void
    {
        $bon = $this->bonBox('Aki Box Terjual', 1);
        $this->batch($bon)->update(['quantity_remaining' => 9]);

        $this->koreksi($this->item($bon), ['purchase_price' => 13200])->assertOk();

        $this->assertEqualsWithDelta(1100, (float) $this->batch($bon)->unit_cost, 0.0000005);
        $this->assertEqualsWithDelta(12900, (float) $bon->fresh()->total_akhir, 0.005);
        $this->assertEquals([0.0, 900.0], $this->jurnalKoreksi($this->item($bon))['2-1101']);
        $this->assertUtang();
    }

    public function test_koreksi_box_pada_bon_dibayar_sebagian_dan_lunas(): void
    {
        $sebagian = $this->bonBox('Oli Box Cicil', 1);
        $this->bayar($sebagian, 4000)->assertStatus(201);
        $this->koreksi($this->item($sebagian), ['purchase_price' => 13000])->assertOk();
        $this->bayar($sebagian, 9100)->assertStatus(422);
        $this->bayar($sebagian, 9000)->assertStatus(201);

        $lunas = $this->bonBox('Oli Box Lunas', 1);
        $this->bayar($lunas, 12000)->assertStatus(201);
        $sebelum = $this->jejak();
        foreach ([['purchase_price' => 11000], ['delta_quantity' => -1]] as $data) {
            $this->koreksi($this->item($lunas), $data)->assertStatus(422)
                ->assertJsonPath('message', 'Total baru (Rp 11.000) lebih kecil dari yang sudah dibayar/diretur (Rp 12.000).');
            $this->assertSame($sebelum, $this->jejak());
        }
        $this->koreksi($this->item($lunas), ['purchase_price' => 13000])->assertOk();
        $this->assertEqualsWithDelta(1000, $this->sisa($lunas)['outstanding'], 0.005);
        $this->assertUtang();
    }

    public function test_koreksi_harga_memakai_faktor_bon_walau_master_konversi_berubah(): void
    {
        $bon = $this->bonBox('Rantai Box Lama', 1);
        DB::table('product_unit_conversions')->update(['conversion_factor' => 10]);

        $this->koreksi($this->item($bon), ['purchase_price' => 13000])->assertOk();

        $this->assertBaris($bon, 1, 12, 1083.333333, 13000);
        $this->assertUtang();
    }

    public function test_koreksi_satuan_tanpa_konversi_tetap_dua_desimal(): void
    {
        $bon = $this->makeBon([[$this->makeProduct('Mur Satuan'), 3, 1000.01]]);
        $this->koreksi($this->item($bon), ['discount_percent' => 33.33])->assertOk();
        $this->assertEqualsWithDelta(666.71, (float) $this->batch($bon)->unit_cost, 0.0000005);
        $this->assertEqualsWithDelta(1000.01, (float) $this->batch($bon)->purchase_price, 0.005);

        $bon = $this->makeBon([[$this->makeProduct('Ring Satuan'), 3, 1000]]);
        $this->koreksi($this->item($bon), ['delta_quantity' => 2])->assertOk();
        $this->assertBaris($bon, 5, 5, 1000, 5000);
        $this->assertUtang();
    }

    public function test_popup_koreksi_menampilkan_satuan_selisih(): void
    {
        $wh = File::get(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('const stockUnit = it.base_unit || it.unit;', $wh);
        $this->assertStringContainsString('selisih dalam ${escText(stockUnit)}', $wh);
    }

    // ── (3) handler inline ──

    public function test_nama_dan_kode_tidak_disisipkan_ke_js_di_atribut_onclick(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/(showProductLogWh|openImagePreviewModal)\([^)"\n]*[\'`]\$\{/', $file->getContents(), $file->getRelativePathname()
            );
        }
        $wh = File::get(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('data-name="${escText(p.name)}"', $wh);
        $this->assertStringContainsString('showProductLogWh(${p.id},this.dataset.name)', $wh);
        $this->assertSame(2, substr_count($wh, 'data-t="${escText(`Foto Rak ('));
        $this->assertSame(2, substr_count(File::get(resource_path('views/admin/master-data.blade.php')), 'data-t="Foto Rak: ${escapeHtmlProduct(item.code)}"'));
    }

    // ── Pesan penolakan Koreksi terbaca di atas popup ──

    public function test_pesan_sweetalert_di_atas_semua_popup_dan_penolakan_koreksi_berupa_dialog(): void
    {
        $head = File::get(resource_path('views/partials/head.blade.php'));
        $this->assertSame(1, preg_match('/\.swal2-container \{\s*z-index: (\d+);/', $head, $m));
        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/\bz-\[(\d+)\]/', $file->getContents(), $z);
            foreach ($z[1] as $lapisan) {
                $this->assertLessThan((int) $m[1], (int) $lapisan, $file->getRelativePathname());
            }
        }

        $wh = File::get(resource_path('views/dashboard-warehouse.blade.php'));
        $awal = strpos($wh, 'window.saveReceivingItemCorrection');
        $fungsi = substr($wh, $awal, strpos($wh, "\n    };", $awal) - $awal);
        $this->assertSame(2, substr_count($fungsi, "SwalError('Koreksi tidak tersimpan'"));
        $this->assertStringNotContainsString("'error')", $fungsi);
    }
}
