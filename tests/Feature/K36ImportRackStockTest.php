<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\StockBatch;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/** K36: impor master dengan RAK <KODE> dan STOK AWAL <KODE> per gudang. */
class K36ImportRackStockTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wa;
    private Warehouse $wb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $role = \App\Models\Role::where('name', 'super_admin')->first();
        $this->actingAs(\App\Models\User::create([
            'name' => 'Admin', 'username' => 'adm36i', 'email' => 'i36@test.local',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_active' => true,
        ]));
        \App\Models\Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        \App\Models\Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $this->wa = $this->wh('Billy', 'ZA-A');
        $this->wb = $this->wh('Usaha', 'ZA-B');
    }

    private function wh(string $name, string $code): Warehouse
    {
        $e = Entity::create(['name' => $name, 'is_active' => true]);
        return Warehouse::create(['entity_id' => $e->id, 'name' => $name, 'code' => $code, 'is_active' => true]);
    }

    private const HEADER = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;RAK ZA-A;RAK ZA-B;HARGA MODAL;HARGA JUAL;STOK AWAL ZA-A;STOK AWAL ZA-B';

    private function row(string $kode, string $rakA, string $rakB, string $modal, string $stokA, string $stokB): string
    {
        return "$kode;Busi $kode;Sparepart;;product;fifo;1;dijual;;;Busi $kode;;Pcs;$rakA;$rakB;$modal;10.000;$stokA;$stokB";
    }

    private function run_(array $rows, string $header = self::HEADER): array
    {
        $f = File::createWithContent('t.csv', $header . "\n" . implode("\n", $rows) . "\n")->mimeType('text/plain');
        $p = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $f]);
        $p->assertOk();
        $a = $this->postJson('/api/warehouse/import-excel', ['import_token' => $p->json('import_token')]);
        $a->assertOk();
        return [$p->json(), $a->json()];
    }

    public function test_template_has_rack_and_initial_stock_columns_per_warehouse_by_code(): void
    {
        $csv = $this->get(route('warehouse.import-template', ['format' => 'csv']))->assertOk()->getContent();
        $h = explode(';', trim(explode("\n", ltrim($csv, "\xEF\xBB\xBF"))[0]));
        $this->assertContains('RAK ZA-A', $h);
        $this->assertContains('STOK AWAL ZA-B', $h);
        $this->assertLessThan(array_search('RAK ZA-B', $h), array_search('RAK ZA-A', $h));
        $this->assertNotContains('RAK', $h);
    }

    public function test_import_sets_rack_per_warehouse_and_initial_stock_once(): void
    {
        [$prev, $apply] = $this->run_([$this->row('P1', 'RE-1', 'RU-4', '5.000', '7', '3')]);
        $this->assertSame(2, $prev['rak_diatur']);
        $this->assertSame(2, $prev['rak_baru']);
        $this->assertSame(2, $prev['stok_awal_baris']);

        $p = Product::where('sku', 'P1')->first();
        $this->assertSame('RE-1', RackLocation::find(ProductRack::where('product_id', $p->id)->where('warehouse_id', $this->wa->id)->value('rack_location_id'))->code);
        $this->assertSame($this->wb->id, RackLocation::where('code', 'RU-4')->value('warehouse_id'));
        $this->assertSame(2, $apply['summary']['rak_diatur']);
        $this->assertSame(2, $apply['summary']['stok_awal_dibuat']);

        $a = StockBatch::where('product_id', $p->id)->where('warehouse_id', $this->wa->id)->get();
        $this->assertCount(1, $a);
        $this->assertSame(7.0, (float) $a[0]->quantity_remaining);
        $this->assertSame(5000.0, (float) $a[0]->unit_cost);
        $this->assertSame(Entity::opening()->id, (int) $a[0]->entity_id); // K95: pemilik batch = SALDO-AWAL, bukan entitas gudang

        // impor ulang: tidak menambah stok, rak tetap
        [$prev2, $apply2] = $this->run_([$this->row('P1', 'RE-1', 'RU-4', '5.000', '7', '3')]);
        $this->assertSame(2, StockBatch::where('product_id', $p->id)->count());
        $this->assertSame(0, $apply2['summary']['stok_awal_dibuat']);
        $this->assertSame(2, $apply2['summary']['stok_awal_dilewati']);
        $this->assertSame(2, $prev2['stok_awal_sudah_ada']);
        $this->assertSame(2, ProductRack::where('product_id', $p->id)->count());
        $this->assertSame(1, RackLocation::where('code', 'RE-1')->count());
    }

    public function test_initial_stock_without_cost_is_counted_as_warning(): void
    {
        [$prev, $apply] = $this->run_([$this->row('P2', '', '', '', '4', '')]);
        $this->assertSame(1, $prev['stok_awal_tanpa_modal']);
        $this->assertSame(1, $apply['summary']['stok_awal_tanpa_modal']);
        $this->assertSame(0.0, (float) StockBatch::first()->unit_cost);
    }

    public function test_bad_initial_stock_is_fatal_and_foreign_rack_fails_only_that_product(): void
    {
        $f = File::createWithContent('t.csv', self::HEADER . "\n" . $this->row('P3', '', '', '1', 'abc', '') . "\n")->mimeType('text/plain');
        $p = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $f])->assertOk();
        $this->assertTrue(collect($p->json('masalah'))->contains(fn ($m) => ($m['fatal'] ?? false) && str_contains($m['pesan'], 'STOK AWAL ZA-A')));

        RackLocation::create(['code' => 'RX-1', 'entity_id' => $this->wb->entity_id, 'warehouse_id' => $this->wb->id]);
        [, $apply] = $this->run_([$this->row('P4', 'RX-1', '', '1', '', ''), $this->row('P5', 'RA-1', '', '1', '', '')]);
        $this->assertSame(1, $apply['summary']['gagal']);
        $this->assertStringContainsString('gudang lain', $apply['errors'][0]['alasan']);
        $this->assertNull(Product::where('sku', 'P4')->first());
        $this->assertNotNull(Product::where('sku', 'P5')->first());
    }

    public function test_legacy_rak_column_goes_to_warehouse_owning_the_rack(): void
    {
        RackLocation::create(['code' => 'OLD-1', 'entity_id' => $this->wb->entity_id, 'warehouse_id' => $this->wb->id]);
        $h = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;RAK;HARGA MODAL;HARGA JUAL';
        $this->run_(['L1;Kampas;Sparepart;;product;fifo;1;dijual;;;Kampas;;Pcs;OLD-1;1.000;10.000'], $h);
        $p = Product::where('sku', 'L1')->first();
        $pr = ProductRack::where('product_id', $p->id)->get();
        $this->assertCount(1, $pr);
        $this->assertSame($this->wb->id, (int) $pr[0]->warehouse_id);
        $this->assertSame(RackLocation::where('code', 'OLD-1')->value('id'), $p->rack_location_id);
    }
}
