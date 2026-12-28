<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\DamagedItem;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReturn;
use App\Models\GoodsReturnItem;
use App\Models\Permission;
use App\Models\PhysicalStockLog;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockCardService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * K225: alasan retur tampil di kartu stok (juga retur lama), Detail Bon punya Riwayat Retur,
 * halaman Barang Rusak (Retur) punya tab "Retur dari Bon". Hanya baca; stok dan jurnal tak berubah.
 */
class K225TampilanReturPembelianTest extends TestCase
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
        $this->admin = $this->userOfRole('super_admin');
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'Supplier K225']);
        $this->entity = Entity::where('code', 'MSY')->firstOrFail();
        $this->warehouse = Warehouse::create(['entity_id' => $this->entity->id, 'name' => 'Gudang K225', 'code' => 'WH-K225', 'is_active' => true]);
    }

    private function userOfRole(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true]);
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

    /** @param list<array{0:Product,1:float,2:float}> $lines */
    private function makeBon(array $lines): GoodsReceiving
    {
        $res = $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'GR-' . uniqid(), 'supplier_id' => $this->supplier->id, 'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id, 'received_date' => now()->toDateString(), 'tax_mode' => 'non',
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1], 'unit_id' => $this->unit->id, 'purchase_price' => $l[2]], $lines),
        ])->assertOk();

        return GoodsReceiving::findOrFail($res->json('data.receiving_id'));
    }

    /** @param list<array{0:Product,1:float,2:?string}> $lines */
    private function makeReturn(GoodsReceiving $bon, array $lines): GoodsReturn
    {
        $items = array_map(function ($l) use ($bon) {
            $row = ['quantity' => $l[1], 'reason' => $l[2]];
            if ($l[0]->isNonInventory()) {
                return $row + ['receiving_item_id' => $bon->items()->where('product_id', $l[0]->id)->value('id')];
            }

            return $row + ['stock_batch_id' => StockBatch::where('receiving_id', $bon->id)->where('product_id', $l[0]->id)->value('id')];
        }, $lines);

        $res = $this->actingAs($this->admin)->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(), 'receiving_id' => $bon->id, 'items' => $items,
        ])->assertOk();

        return GoodsReturn::findOrFail($res->json('data.return_id'));
    }

    /** @return list<string> keterangan baris retur, urut id log */
    private function returnTexts(Product $p, array $query = []): array
    {
        $url = '/api/warehouse/stock-card?' . http_build_query(['product_id' => $p->id] + $query);
        $ledger = $this->actingAs($this->admin)->getJson($url)->assertOk()->json('data.ledger');

        return collect($ledger)->where('source_type', 'purchase_return')->sortBy('document_no', SORT_NATURAL)->pluck('description')->values()->all();
    }

    private function plain(GoodsReceiving $bon): string
    {
        return 'Retur ke Supplier - Bon asal: ' . $bon->receipt_number;
    }

    private function revoke(string $role, string $permission): void
    {
        Role::where('name', $role)->first()->permissions()->detach(Permission::where('name', $permission)->value('id'));
    }

    private function grant(string $role, string $permission): void
    {
        Role::where('name', $role)->first()->permissions()->syncWithoutDetaching([Permission::where('name', $permission)->value('id')]);
    }

    public function test_kartu_stok_menampilkan_alasan_dan_tanpa_alasan_teks_tetap(): void
    {
        $p = $this->makeProduct('Oli A');
        $bon = $this->makeBon([[$p, 10, 1000]]);
        $this->makeReturn($bon, [[$p, 1, '  Kemasan bocor ']]);
        $this->makeReturn($bon, [[$p, 1, null]]);
        $this->makeReturn($bon, [[$p, 1, '   ']]);

        $this->assertSame([$this->plain($bon) . ' | Alasan: Kemasan bocor', $this->plain($bon), $this->plain($bon)], $this->returnTexts($p));
        $this->assertSame(3, PhysicalStockLog::where('event_type', 'purchase_return')->where('notes', $this->plain($bon))->count());
    }

    public function test_retur_lama_yang_ditulis_langsung_menampilkan_alasan(): void
    {
        $p = $this->makeProduct('Oli Lama');
        $bon = $this->makeBon([[$p, 10, 1000]]);
        $batch = StockBatch::where('receiving_id', $bon->id)->firstOrFail();
        $return = GoodsReturn::create([
            'receipt_number' => 'RET-LAMA', 'receiving_id' => $bon->id, 'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id, 'warehouse_id' => $this->warehouse->id, 'created_by' => $this->admin->id,
            'return_date' => now()->subMonth()->toDateString(),
        ]);
        GoodsReturnItem::create(['goods_return_id' => $return->id, 'stock_batch_id' => $batch->id, 'product_id' => $p->id, 'quantity' => 2, 'unit_cost' => 1000, 'reason' => 'Salah kirim']);
        $log = PhysicalStockLog::record([
            'product_id' => $p->id, 'warehouse_id' => $this->warehouse->id, 'reference_type' => GoodsReturn::class,
            'reference_id' => $return->id, 'event_type' => 'purchase_return', 'qty_change' => -2, 'notes' => $this->plain($bon),
        ]);

        $this->assertSame([$this->plain($bon) . ' | Alasan: Salah kirim'], $this->returnTexts($p));
        $this->assertSame($this->plain($bon), $log->fresh()->notes);
    }

    public function test_produk_sama_dua_kali_tiap_baris_membawa_alasannya_sendiri_juga_saat_difilter(): void
    {
        $p = $this->makeProduct('Busi B');
        $bon = $this->makeBon([[$p, 10, 1000]]);
        $this->makeReturn($bon, [[$p, 1, 'Retak'], [$p, 2, 'Karat']]);
        $this->makeReturn($bon, [[$p, 1, 'Penyok'], [$p, 1, null]]);
        $base = $this->plain($bon);

        $this->assertSame([$base . ' | Alasan: Retak', $base . ' | Alasan: Karat', $base . ' | Alasan: Penyok', $base], $this->returnTexts($p));

        // log pertama di luar filter tanggal: pasangan log kedua tidak boleh bergeser
        $first = PhysicalStockLog::where('event_type', 'purchase_return')->orderBy('id')->first();
        DB::table('physical_stock_logs')->where('id', $first->id)->update(['created_at' => now()->subDays(10)]);
        $this->assertSame([$base . ' | Alasan: Karat', $base . ' | Alasan: Penyok', $base], $this->returnTexts($p, ['date_from' => now()->toDateString()]));
    }

    public function test_pasangan_tak_cocok_tidak_menebak_alasan(): void
    {
        $p = $this->makeProduct('Kampas C');
        $bon = $this->makeBon([[$p, 20, 1000]]);
        $berbeda = $this->makeReturn($bon, [[$p, 1, 'Satu'], [$p, 2, 'Dua']]);
        $sama = $this->makeReturn($bon, [[$p, 1, 'Cacat'], [$p, 2, 'Cacat']]);
        foreach ([$berbeda, $sama] as $r) {
            DB::table('physical_stock_logs')->where('reference_type', GoodsReturn::class)->where('reference_id', $r->id)->orderByDesc('id')->limit(1)->delete();
        }

        $this->assertSame([$this->plain($bon), $this->plain($bon) . ' | Alasan: Cacat'], $this->returnTexts($p));
    }

    public function test_jumlah_query_tetap_dan_saldo_kartu_cocok_dengan_stok(): void
    {
        $p = $this->makeProduct('Filter D');
        $bon = $this->makeBon([[$p, 20, 1000]]);
        $this->makeReturn($bon, [[$p, 1, 'x']]);
        $count = function () use ($p) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(StockCardService::class)->getStockCard($p->id);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $one = $count();
        foreach (range(1, 3) as $i) {
            $this->makeReturn($bon, [[$p, 1, "alasan $i"]]);
        }
        $this->assertSame($one, $count());

        $card = app(StockCardService::class)->getStockCard($p->id);
        $this->assertEquals(16, (float) StockBatch::where('product_id', $p->id)->sum('quantity_remaining'));
        $this->assertEquals(20, $card['total_in']);
        $this->assertEquals(4, $card['total_out']);
        $this->assertEquals(16, $card['ending_stock']);
        $this->assertEquals(0, $card['variance']);
    }

    public function test_detail_bon_memuat_riwayat_retur_barang_stok_dan_non_inventaris(): void
    {
        $p = $this->makeProduct('Ban E');
        $ni = $this->makeProduct('Baut E', 'non_inventory');
        $bon = $this->makeBon([[$p, 10, 1500], [$ni, 100, 500]]);
        $lain = $this->makeBon([[$p, 5, 1500]]);
        $url = '/api/warehouse/receiving-detail/' . $bon->id;

        $this->assertSame([], $this->actingAs($this->admin)->getJson($url)->assertOk()->json('returns'));
        $this->makeReturn($bon, [[$p, 2, 'Sobek'], [$ni, 40, 'Ulir rusak']]);
        $sku = $p->sku;
        $p->delete();
        $this->assertStringContainsString('~dihapus-', DB::table('products')->where('id', $p->id)->value('sku'));

        $rows = collect($this->actingAs($this->admin)->getJson($url)->assertOk()->json('returns'))->keyBy('product_name');
        $this->assertCount(2, $rows);
        $this->assertSame($sku, $rows['Ban E']['sku']);
        $tab = $this->actingAs($this->admin)->getJson('/api/warehouse/damaged-items/retur-bon?q=' . $sku)->assertOk()->json('data');
        $this->assertSame([$sku], array_column($tab, 'sku'));
        $this->assertSame(now()->toDateString(), $rows['Ban E']['return_date']);
        $this->assertEquals(2, $rows['Ban E']['quantity']);
        $this->assertSame('Pcs', $rows['Ban E']['base_unit']);
        $this->assertEquals(3000, $rows['Ban E']['value']);
        $this->assertSame('Sobek', $rows['Ban E']['reason']);
        $this->assertSame($this->admin->name, $rows['Ban E']['user_name']);
        $this->assertTrue($rows['Baut E']['non_inventory']);
        $this->assertEquals(20000, $rows['Baut E']['value']);
        $this->assertSame([], $this->actingAs($this->admin)->getJson('/api/warehouse/receiving-detail/' . $lain->id)->json('returns'));

        $this->revoke('gudang', 'lihat_harga_modal');
        $hidden = $this->actingAs($this->userOfRole('gudang'))->getJson($url)->assertOk()->json('returns');
        foreach ($hidden as $row) {
            $this->assertArrayNotHasKey('value', $row);
            $this->assertArrayNotHasKey('unit_cost', $row);
        }
    }

    public function test_popup_retur_mengenali_non_inventaris_dan_sisanya_berkurang(): void
    {
        $p = $this->makeProduct('Ban J');
        $ni = $this->makeProduct('Baut J', 'non_inventory');
        $bon = $this->makeBon([[$p, 10, 1500], [$ni, 100, 500]]);
        $bon->items()->where('product_id', $ni->id)->update(['quantity' => 1]); // seperti 1 dus isi 100: jumlah bon beda dari satuan dasar
        $detail = fn () => collect($this->actingAs($this->admin)->getJson('/api/warehouse/receiving-detail/' . $bon->id)->assertOk()->json('items'))->keyBy('product_name');

        $rows = $detail();
        $this->assertFalse($rows['Ban J']['non_inventory']);
        $this->assertTrue($rows['Baut J']['non_inventory']);
        $this->assertEquals([100, 100], [$rows['Baut J']['quantity_received'], $rows['Baut J']['quantity_remaining']]);

        // isi kiriman disusun dari JSON itu, sama seperti submitReturn di receiving.blade.php
        $line = fn (array $r, float $qty) => $r['non_inventory']
            ? ['receiving_item_id' => $r['id'], 'quantity' => $qty, 'reason' => 'Rusak']
            : ['stock_batch_id' => $r['batch_id'], 'quantity' => $qty, 'reason' => 'Rusak'];
        $send = fn (array $items) => $this->actingAs($this->admin)->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(), 'receiving_id' => $bon->id, 'items' => $items,
        ]);
        $send([$line($rows['Baut J'], 1)])->assertOk();
        $send([$line($rows['Ban J'], 2), $line($rows['Baut J'], 39)])->assertOk();

        $rows = $detail();
        $this->assertEquals(8, $rows['Ban J']['quantity_remaining']);
        $this->assertEquals([100, 60], [$rows['Baut J']['quantity_received'], $rows['Baut J']['quantity_remaining']]);
        $send([$line($rows['Baut J'], 61)])->assertStatus(422);
        $this->assertEquals(
            (float) DB::table('journal_lines')->sum('debit'),
            (float) DB::table('journal_lines')->sum('credit')
        );
    }

    public function test_daftar_retur_dari_bon_filter_dan_halaman(): void
    {
        $p = $this->makeProduct('Lampu F');
        $q = $this->makeProduct('Aki G');
        $bon = $this->makeBon([[$p, 10, 1000], [$q, 10, 2000]]);
        $indexBefore = $this->actingAs($this->admin)->getJson('/api/warehouse/damaged-items')->assertOk()->json();
        $this->makeReturn($bon, [[$p, 1, 'Mati'], [$q, 2, null]]);
        $this->assertSame($indexBefore, $this->actingAs($this->admin)->getJson('/api/warehouse/damaged-items')->json());
        $this->assertSame(0, DamagedItem::count());

        $get = fn (array $query) => $this->actingAs($this->admin)->getJson('/api/warehouse/damaged-items/retur-bon?' . http_build_query($query))->assertOk()->json();
        $all = $get([]);
        $this->assertSame(['current_page' => 1, 'last_page' => 1, 'total' => 2], $all['meta']);
        $this->assertSame('Aki G', $all['data'][0]['product_name']); // id terbaru dulu
        $this->assertSame($bon->receipt_number, $all['data'][0]['receipt_number']);
        $this->assertSame('Gudang K225', $all['data'][0]['warehouse']);
        $this->assertSame('Supplier K225', $all['data'][0]['supplier']);
        $this->assertEquals(4000, $all['data'][0]['value']);

        $today = now()->toDateString();
        $this->assertSame(2, $get(['from' => $today, 'to' => $today])['meta']['total']);
        $this->assertSame(0, $get(['from' => now()->addDay()->toDateString()])['meta']['total']);
        $this->assertSame(0, $get(['to' => now()->subDay()->toDateString()])['meta']['total']);
        $this->assertSame(2, $get(['supplier_id' => $this->supplier->id])['meta']['total']);
        $this->assertSame(0, $get(['supplier_id' => $this->supplier->id + 99])['meta']['total']);
        $this->assertSame(1, $get(['q' => 'Lampu'])['meta']['total']);
        $this->assertSame(1, $get(['q' => $q->sku])['meta']['total']);
        $this->assertSame(2, $get(['q' => $bon->receipt_number])['meta']['total']);
        $this->assertSame([], $get(['page' => 2])['data']);
    }

    public function test_izin_daftar_retur_dan_nilai_tersembunyi(): void
    {
        $this->assertContains($this->getJson('/api/warehouse/damaged-items/retur-bon')->status(), [302, 401, 403]);

        $p = $this->makeProduct('Rantai H');
        $this->makeReturn($this->makeBon([[$p, 5, 1000]]), [[$p, 1, 'Putus']]);
        $this->revoke('kasir', 'module_barang_rusak');
        $this->actingAs($this->userOfRole('kasir'))->getJson('/api/warehouse/damaged-items/retur-bon')->assertForbidden();

        $this->grant('gudang', 'module_barang_rusak');
        $this->revoke('gudang', 'lihat_harga_modal');
        $gudang = $this->userOfRole('gudang');
        $row = $this->actingAs($gudang)->getJson('/api/warehouse/damaged-items/retur-bon')->assertOk()->json('data.0');
        $this->assertArrayNotHasKey('value', $row);
        $this->assertArrayNotHasKey('unit_cost', $row);
        $this->actingAs($gudang)->get('/warehouse/barang-rusak')->assertOk()->assertDontSee('>Nilai</th>', false);
    }

    public function test_halaman_punya_dua_tab_dan_alasan_selalu_di_escape(): void
    {
        $this->actingAs($this->admin)->get('/warehouse/barang-rusak')->assertOk()
            ->assertSee('Barang Rusak (Void)')->assertSee('Retur dari Bon')->assertSee('Dua sumber barang di halaman ini.')
            ->assertSee('>Nilai</th>', false);

        $view = fn (string $v) => file_get_contents(resource_path("views/$v.blade.php"));
        $this->assertStringContainsString('${escText(row.description)}', $view('dashboard-warehouse'));
        $this->assertStringNotContainsString('(${row.description})', $view('dashboard-warehouse'));
        $this->assertStringContainsString("esc(x.reason || '-')", $view('warehouse/receiving'));
        $this->assertStringContainsString("esc(r.reason || '-')", $view('warehouse/barang-rusak'));

        // alasan panjang dipatahkan antar kata, bukan di tengah kata
        $this->assertStringContainsString("break-words\">\${esc(x.reason || '-')}", $view('warehouse/receiving'));
        $this->assertStringContainsString("break-words\">\${esc(r.reason || '-')}", $view('warehouse/barang-rusak'));

        // pindah tab kembali ke halaman 1; halaman yang melewati batas filter tidak tampil sebagai tabel kosong
        $this->assertStringContainsString('tab = name; page = 1; rtPage = 1;', $view('warehouse/barang-rusak'));
        $this->assertStringContainsString('if (page > last) { page = last; return load(); }', $view('warehouse/barang-rusak'));
        $this->assertStringContainsString('if (rtPage > rtLast) { rtPage = rtLast; return loadReturns(); }', $view('warehouse/barang-rusak'));

        // Kartu Stok meng-escape, bukan membuang tanda baca; judul Swal dirender sebagai HTML jadi ikut di-escape
        $report = $view('warehouse/stock-report');
        $this->assertMatchesRegularExpression("/function escHtml\\(t\\).*'&': '&amp;'.*'<': '&lt;'.*'\"': '&quot;'/", $report);
        $this->assertStringContainsString('${escHtml(row.description)}', $report);
        $this->assertStringNotContainsString('${docNo', $report);
    }

    public function test_membaca_tidak_mengubah_data(): void
    {
        $p = $this->makeProduct('Kabel I');
        $bon = $this->makeBon([[$p, 5, 1000]]);
        $this->makeReturn($bon, [[$p, 1, 'Putus']]);
        $snapshot = fn () => [
            DB::table('journal_entries')->count(), DB::table('physical_stock_logs')->count(),
            DB::table('batch_movements')->count(), DB::table('stock_batches')->orderBy('id')->pluck('quantity_remaining')->all(),
        ];
        $before = $snapshot();

        foreach (['/api/warehouse/stock-card?product_id=' . $p->id, '/api/warehouse/receiving-detail/' . $bon->id, '/api/warehouse/damaged-items/retur-bon'] as $url) {
            $this->actingAs($this->admin)->getJson($url)->assertOk();
        }
        $this->assertSame($before, $snapshot());
    }
}
