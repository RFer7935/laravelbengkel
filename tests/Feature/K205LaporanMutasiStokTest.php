<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Role;
use App\Models\StockDocument;
use App\Models\StockDocumentItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * K205: Laporan Mutasi Stok (Item Masuk, Item Keluar, Transfer Item, Stock Opname). Data dibuat lewat API dokumen stok
 * dan API opname sungguhan; yang diuji: kolom persis permintaan Ko, filter, total, ekspor xlsx, HPP tersembunyi, hak akses.
 */
class K205LaporanMutasiStokTest extends TestCase
{
    private User $admin;
    private User $gudang;
    private Warehouse $wa;
    private Warehouse $wb;
    private Product $p1; // Oli / Yamaha
    private Product $p2; // Ban / Federal
    /** @var array<string,string> */
    private array $no = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('super_admin');
        $this->gudang = $this->user('gudang');
        $this->wa = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $this->wb = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->p1 = Product::create(['name' => 'Oli Mesin', 'sku' => 'OLI-1', 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'Yamaha'])->id, 'base_unit_id' => $unit->id, 'price_tier_1' => 50000, 'is_tax_exempt' => false, 'product_type' => 'product']);
        $this->p2 = Product::create(['name' => 'Ban Luar', 'sku' => 'BAN-1', 'category_id' => Category::firstOrCreate(['name' => 'Ban'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'Federal'])->id, 'base_unit_id' => $unit->id, 'price_tier_1' => 90000, 'is_tax_exempt' => false, 'product_type' => 'product']);
        ProductBarcode::create(['product_id' => $this->p1->id, 'barcode' => '8991234567890']);

        $this->no['in1'] = $this->doc('in', '2026-12-01', $this->wa, [[$this->p1, 10, 1000], [$this->p2, 5, 2000]], null, 'masuk awal');
        $this->no['inx'] = $this->doc('in', '2026-12-02', $this->wa, [[$this->p1, 1, 999]]);
        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-documents/' . StockDocument::where('number', $this->no['inx'])->value('id') . '/cancel')->assertOk();
        $this->no['in2'] = $this->doc('in', '2026-12-10', $this->wb, [[$this->p1, 4, 1500]]);
        $this->no['out1'] = $this->doc('out', '2026-12-11', $this->wa, [[$this->p1, 3]]);
        $this->no['out2'] = $this->doc('out', '2026-12-12', $this->wb, [[$this->p1, 1]]);
        $this->no['tr1'] = $this->doc('transfer', '2026-12-13', $this->wa, [[$this->p2, 2]], $this->wb);
        $this->no['tr2'] = $this->doc('transfer', '2026-12-14', $this->wb, [[$this->p1, 1]], $this->wa);
        // Gudang A: Oli 10 - 3 + 1 = 8 -> fisik 5 (selisih -3). Gudang B: Ban 2 -> fisik 4 (selisih +2).
        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-opname', ['warehouse_id' => $this->wa->id,
            'adjustments' => [['product_id' => $this->p1->id, 'actual_stock' => 5]]])->assertOk();
        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-opname', ['warehouse_id' => $this->wb->id,
            'adjustments' => [['product_id' => $this->p2->id, 'actual_stock' => 4, 'unit_cost' => 2500]]])->assertOk();
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->firstOrFail()->id, 'is_active' => true]);
    }

    /** @param list<array{0:Product,1:float,2?:float}> $lines */
    private function doc(string $type, string $date, Warehouse $wh, array $lines, ?Warehouse $to = null, ?string $note = null): string
    {
        $res = $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-documents', array_filter([
            'type' => $type, 'doc_date' => $date, 'warehouse_id' => $wh->id, 'to_warehouse_id' => $to?->id, 'note' => $note,
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'qty' => $l[1], 'unit_price' => $l[2] ?? null], $lines),
        ], fn ($v) => $v !== null));

        return $res->assertOk()->json('number');
    }

    private function page(string $tab, array $q = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->get('/warehouse/laporan-mutasi?' . http_build_query(['tab' => $tab] + $q));
    }

    private function rows(string $tab, array $q = []): array
    {
        return $this->page($tab, $q)->assertOk()->viewData('rows');
    }

    public function test_item_masuk_kolom_urutan_isi_total_dan_dokumen_batal_tidak_ikut(): void
    {
        $res = $this->page('in')->assertOk();
        $res->assertSeeInOrder(['NOMOR TRANSAKSI', 'GUDANG', 'TANGGAL & WAKTU', 'BARCODE', 'NAMA ITEM', 'JUMLAH', 'HPP', 'KETERANGAN']);
        $res->assertDontSee($this->no['inx']); // dokumen batal: efek stok sudah dibalik
        $rows = $res->viewData('rows');

        $this->assertCount(3, $rows);
        $this->assertSame(['number', 'warehouse', 'at', 'barcode', 'name', 'qty', 'hpp', 'note'], array_keys($res->viewData('columns'))); // urutan kolom di layar
        $this->assertEqualsCanonicalizing(array_keys($res->viewData('columns')), array_keys($rows[0]));
        $this->assertSame($this->no['in2'], $rows[0]['number']); // terbaru dulu
        $this->assertSame('Gudang B', $rows[0]['warehouse']);
        $this->assertStringStartsWith('10/12/2026 ', $rows[0]['at']);
        $this->assertSame('8991234567890', $rows[0]['barcode']);
        $this->assertEquals([4, 1500], [$rows[0]['qty'], $rows[0]['hpp']]);
        $this->assertSame([$this->no['in1'], 'Oli Mesin', 10.0, 1000.0, 'masuk awal'], [$rows[1]['number'], $rows[1]['name'], $rows[1]['qty'], $rows[1]['hpp'], $rows[1]['note']]);
        $this->assertSame(['Ban Luar', '', 2000.0], [$rows[2]['name'], $rows[2]['barcode'], $rows[2]['hpp']]);
        $this->assertEquals(19, $res->viewData('total'));
        $res->assertSee('TOTAL (semua baris sesuai filter)');
    }

    public function test_item_masuk_filter_periode_nomor_gudang_jenis_merek(): void
    {
        $in = fn (array $q) => array_column($this->rows('in', $q), 'name');
        $this->assertCount(1, $this->rows('in', ['from' => '2026-12-05']));
        $this->assertCount(2, $this->rows('in', ['to' => '2026-12-05']));
        $this->assertCount(1, $this->rows('in', ['from' => '2026-12-10', 'to' => '2026-12-10']));

        $this->assertCount(1, $this->rows('in', ['no_from' => $this->no['in2']]));
        $this->assertCount(2, $this->rows('in', ['no_to' => 'MSK-20261201'])); // awalan nomor ikut terbaca
        $this->assertCount(2, $this->rows('in', ['no_to' => $this->no['in1']]));
        $this->assertCount(0, $this->rows('in', ['no_from' => 'MSK-20261211']));

        $this->assertCount(2, $this->rows('in', ['warehouse_id' => $this->wa->id]));
        $this->assertCount(1, $this->rows('in', ['warehouse_id' => $this->wb->id]));

        $this->assertSame(['Ban Luar'], $in(['category_id' => $this->p2->category_id]));
        $this->assertSame(['Oli Mesin', 'Oli Mesin'], $in(['brand_id' => $this->p1->brand_id]));
        $this->assertSame([], $in(['category_id' => $this->p2->category_id, 'brand_id' => $this->p1->brand_id]));
    }

    public function test_item_keluar_hpp_dari_batch_yang_dipotong_dan_filter(): void
    {
        $res = $this->page('out');
        $rows = $res->viewData('rows');
        $this->assertCount(2, $rows);
        $this->assertEquals([$this->no['out2'], 1, 1500], [$rows[0]['number'], $rows[0]['qty'], $rows[0]['hpp']]); // gudang B: batch Rp1.500
        $this->assertEquals([$this->no['out1'], 3, 1000], [$rows[1]['number'], $rows[1]['qty'], $rows[1]['hpp']]); // gudang A: batch Rp1.000
        $this->assertEquals(4, $res->viewData('total'));

        $this->assertCount(1, $this->rows('out', ['warehouse_id' => $this->wa->id]));
        $this->assertCount(1, $this->rows('out', ['no_from' => $this->no['out2']]));
        $this->assertCount(1, $this->rows('out', ['from' => '2026-12-12']));
        $this->assertCount(2, $this->rows('out', ['category_id' => $this->p1->category_id]));
        $this->assertCount(0, $this->rows('out', ['brand_id' => $this->p2->brand_id]));
    }

    public function test_transfer_item_kolom_dari_tujuan_tanpa_hpp_dan_filter(): void
    {
        $res = $this->page('transfer');
        $res->assertSeeInOrder(['NO TRANSAKSI', 'DARI', 'TUJUAN', 'TANGGAL & WAKTU', 'BARCODE', 'NAMA ITEM', 'JUMLAH', 'KETERANGAN']);
        $rows = $res->viewData('rows');
        $this->assertCount(2, $rows);
        $this->assertSame(['number', 'warehouse', 'to_warehouse', 'at', 'barcode', 'name', 'qty', 'note'], array_keys($res->viewData('columns')));
        $this->assertEqualsCanonicalizing(array_keys($res->viewData('columns')), array_keys($rows[0]));
        $this->assertSame([$this->no['tr2'], 'Gudang B', 'Gudang A', 'Oli Mesin'], [$rows[0]['number'], $rows[0]['warehouse'], $rows[0]['to_warehouse'], $rows[0]['name']]);
        $this->assertSame([$this->no['tr1'], 'Gudang A', 'Gudang B', 'Ban Luar'], [$rows[1]['number'], $rows[1]['warehouse'], $rows[1]['to_warehouse'], $rows[1]['name']]);
        $this->assertEquals(3, $res->viewData('total'));

        $this->assertCount(1, $this->rows('transfer', ['warehouse_id' => $this->wa->id]));
        $this->assertCount(1, $this->rows('transfer', ['to_warehouse_id' => $this->wa->id]));
        $this->assertCount(0, $this->rows('transfer', ['warehouse_id' => $this->wa->id, 'to_warehouse_id' => $this->wa->id]));
        $this->assertCount(1, $this->rows('transfer', ['no_from' => $this->no['tr2']]));
        $this->assertCount(1, $this->rows('transfer', ['to' => '2026-12-13']));
        $this->assertCount(1, $this->rows('transfer', ['category_id' => $this->p2->category_id]));
        $this->assertCount(1, $this->rows('transfer', ['brand_id' => $this->p1->brand_id]));
    }

    public function test_stock_opname_kolom_sebelum_fisik_selisih_satuan_dan_filter(): void
    {
        $res = $this->page('opname');
        $res->assertSeeInOrder(['GUDANG', 'TANGGAL & WAKTU', 'BARCODE', 'NAMA ITEM', 'SEBELUM', 'FISIK', 'SELISIH', 'SATUAN']);
        $res->assertDontSee('No Transaksi'); // opname tak punya nomor transaksi
        $rows = $res->viewData('rows');
        $this->assertCount(2, $rows);
        $this->assertSame(['warehouse', 'at', 'barcode', 'name', 'before', 'physical', 'diff', 'unit'], array_keys($res->viewData('columns')));
        $this->assertEqualsCanonicalizing(array_keys($res->viewData('columns')), array_keys($rows[0]));
        $byName = array_column($rows, null, 'name');
        $this->assertEquals(['Gudang A', 8, 5, -3, 'pcs'], [$byName['Oli Mesin']['warehouse'], $byName['Oli Mesin']['before'], $byName['Oli Mesin']['physical'], $byName['Oli Mesin']['diff'], $byName['Oli Mesin']['unit']]);
        $this->assertEquals(['Gudang B', 2, 4, 2], [$byName['Ban Luar']['warehouse'], $byName['Ban Luar']['before'], $byName['Ban Luar']['physical'], $byName['Ban Luar']['diff']]);
        $this->assertEquals(-1, $res->viewData('total'));

        $this->assertSame(['Oli Mesin'], array_column($this->rows('opname', ['warehouse_id' => $this->wa->id]), 'name'));
        $this->assertSame(['Ban Luar'], array_column($this->rows('opname', ['category_id' => $this->p2->category_id]), 'name'));
        $this->assertSame(['Oli Mesin'], array_column($this->rows('opname', ['brand_id' => $this->p1->brand_id]), 'name'));
        $this->assertCount(2, $this->rows('opname', ['from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()]));
        $this->assertCount(0, $this->rows('opname', ['from' => now()->addDays(2)->toDateString()]));
    }

    public function test_paginasi_server_total_mencakup_semua_halaman(): void
    {
        $doc = StockDocument::create(['type' => 'in', 'number' => 'MSK-20261220-001', 'doc_date' => '2026-12-20', 'warehouse_id' => $this->wa->id, 'status' => 'posted']);
        for ($i = 0; $i < 55; $i++) {
            StockDocumentItem::create(['stock_document_id' => $doc->id, 'product_id' => $this->p1->id, 'qty' => 1, 'sort_order' => $i]);
        }

        $p1 = $this->page('in')->assertOk();
        $this->assertCount(50, $p1->viewData('rows'));
        $this->assertEquals(74, $p1->viewData('total')); // 19 + 55, bukan hanya halaman ini
        $this->assertSame(58, $p1->viewData('page')->total());
        $this->assertCount(8, $this->page('in', ['page' => 2])->viewData('rows'));
        $p1->assertSee('halaman 1 dari 2');
    }

    public function test_hpp_tersembunyi_untuk_gudang_sampai_password_admin_dimasukkan(): void
    {
        $locked = $this->page('in', [], $this->gudang)->assertOk();
        $this->assertArrayNotHasKey('hpp', $locked->viewData('columns'));
        $this->assertArrayNotHasKey('hpp', $locked->viewData('rows')[0]);
        $locked->assertDontSee('>HPP<', false)->assertSee('Tampilkan HPP');
        $this->assertArrayNotHasKey('hpp', $this->page('out', [], $this->gudang)->viewData('columns'));

        $open = $this->actingAs($this->gudang)->withSession(['hpp_unlocked_until' => time() + 600])->get('/warehouse/laporan-mutasi?tab=in')->assertOk();
        $this->assertArrayHasKey('hpp', $open->viewData('columns'));
        $this->assertEquals(1500, $open->viewData('rows')[0]['hpp']);
        $this->assertArrayHasKey('hpp', $this->page('in')->viewData('columns')); // super admin selalu
    }

    public function test_ekspor_xlsx_jumlah_baris_sama_dengan_layar_plus_judul_dan_total(): void
    {
        $filters = ['in' => ['warehouse_id' => $this->wa->id], 'out' => [], 'transfer' => ['to_warehouse_id' => $this->wb->id], 'opname' => []];
        foreach ($filters as $tab => $q) {
            $screen = $this->page($tab, $q)->assertOk();
            $res = $this->actingAs($this->admin)->get('/warehouse/laporan-mutasi/export?' . http_build_query(['tab' => $tab] + $q))->assertOk();
            $res->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertStringContainsString('.xlsx', (string) $res->headers->get('Content-Disposition'));

            $sheet = $this->sheet($res);
            $this->assertSame(count($screen->viewData('rows')) + 2, $sheet->getHighestRow(), $tab);
            $this->assertSame(array_values($screen->viewData('columns')), array_slice(array_map(fn ($c) => (string) $c, $sheet->rangeToArray('A1:' . $sheet->getHighestColumn() . '1')[0]), 0, count($screen->viewData('columns'))), $tab);
            $nameCol = chr(65 + array_search('name', array_keys($screen->viewData('columns'))));
            $this->assertSame('TOTAL', (string) $sheet->getCell($nameCol . $sheet->getHighestRow())->getValue(), $tab);
        }

        $sheet = $this->sheet($this->actingAs($this->admin)->get('/warehouse/laporan-mutasi/export?tab=in&warehouse_id=' . $this->wa->id));
        $this->assertSame(DataType::TYPE_INLINE, $sheet->getCell('D2')->getDataType());
        $this->assertSame('8991234567890', (string) $sheet->getCell('D2')->getValue()); // BARCODE sebagai teks
        $this->assertSame('@', $sheet->getStyle('D2')->getNumberFormat()->getFormatCode());
        $this->assertSame(1000, (int) $sheet->getCell('G2')->getValue());
        $this->assertStringContainsString('#,##0', $sheet->getStyle('G2')->getNumberFormat()->getFormatCode()); // HPP berformat ribuan
        $this->assertSame(15, (int) $sheet->getCell('F4')->getValue()); // total JUMLAH gudang A: 10 + 5
    }

    public function test_ekspor_tanpa_izin_hpp_tidak_memuat_kolom_hpp(): void
    {
        $sheet = $this->sheet($this->actingAs($this->gudang)->get('/warehouse/laporan-mutasi/export?tab=in'));
        $this->assertSame('G', $sheet->getHighestColumn());
        $this->assertSame('KETERANGAN', (string) $sheet->getCell('G1')->getValue());
        $this->assertSame('JUMLAH', (string) $sheet->getCell('F1')->getValue());

        $sheet = $this->sheet($this->actingAs($this->gudang)->withSession(['hpp_unlocked_until' => time() + 600])->get('/warehouse/laporan-mutasi/export?tab=in'));
        $this->assertSame('H', $sheet->getHighestColumn());
        $this->assertSame('HPP', (string) $sheet->getCell('G1')->getValue());
    }

    public function test_kasir_dan_pegawai_ditolak_gudang_dan_admin_melihat_menu(): void
    {
        foreach (['kasir', 'pegawai'] as $role) {
            $u = $this->user($role);
            $this->actingAs($u)->get('/warehouse/laporan-mutasi')->assertForbidden();
            $this->actingAs($u)->get('/warehouse/laporan-mutasi/export?tab=in')->assertForbidden();
        }
        foreach ([$this->admin, $this->gudang] as $u) {
            $this->actingAs($u)->get('/warehouse/laporan-mutasi')->assertOk()
                ->assertSee(route('warehouse.mutation-report'), false)->assertSee('Laporan Mutasi Stok');
        }
    }

    private function sheet($response): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $response->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'k205_xlsx_');
        file_put_contents($tmp, $response->getFile()->getContent());
        try {
            return IOFactory::load($tmp)->getActiveSheet();
        } finally {
            @unlink($tmp);
        }
    }
}
