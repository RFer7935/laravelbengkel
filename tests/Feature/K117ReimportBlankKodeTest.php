<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\StockBatch;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/** K117: impor ulang file dengan KODE ITEM kosong tidak membuat produk/stok dobel. */
class K117ReimportBlankKodeTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA JUAL;STOK AWAL ZA-A';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $role = \App\Models\Role::where('name', 'super_admin')->first();
        $this->actingAs(\App\Models\User::create([
            'name' => 'Admin', 'username' => 'adm117r', 'email' => 'r117@test.local',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_active' => true,
        ]));
        \App\Models\Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        \App\Models\Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $e = Entity::create(['name' => 'Billy', 'is_active' => true]);
        Warehouse::create(['entity_id' => $e->id, 'name' => 'Billy', 'code' => 'ZA-A', 'is_active' => true]);
    }

    private function row(string $nama, string $barcode, string $modal = '5.000', string $stok = '4'): string
    {
        return ";$nama;Sparepart;;product;fifo;1;dijual;;;$nama;$barcode;Pcs;$modal;10.000;$stok";
    }

    private function import(array $rows)
    {
        $f = File::createWithContent('t.csv', self::HEADER . "\n" . implode("\n", $rows) . "\n")->mimeType('text/plain');
        $p = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $f])->assertOk();
        $a = $this->postJson('/api/warehouse/import-excel', ['import_token' => $p->json('import_token')])->assertOk();
        return [$p->json(), $a->json()];
    }

    public function test_importing_same_blank_kode_file_twice_creates_no_duplicates(): void
    {
        $rows = [$this->row('Busi A', '8001'), $this->row('Busi A', '8002', '5.000', ''), $this->row('Oli B', '8003', '7.000', '6')];

        [, $first] = $this->import($rows);
        $products = Product::count();
        $barcodes = ProductBarcode::count();
        $stock = (float) StockBatch::sum('quantity_remaining');
        $this->assertSame(2, $products);
        $this->assertEquals(10, $stock);

        [$prev, $second] = $this->import($rows);
        $this->assertSame(0, $prev['produk_baru']);
        $this->assertSame(2, $prev['produk_diperbarui']);
        $this->assertSame(0, $second['summary']['gagal']);
        $this->assertSame($products, Product::count());
        $this->assertSame($barcodes, ProductBarcode::count());
        $this->assertEquals($stock, (float) StockBatch::sum('quantity_remaining'));
        $this->assertSame(0, $second['summary']['stok_awal_dibuat']);
    }

    public function test_blank_kode_row_with_known_barcode_updates_that_product(): void
    {
        $this->import([$this->row('Kampas Lama', '9001')]);
        $sku = Product::where('name', 'Kampas Lama')->value('sku');

        [$prev] = $this->import([$this->row('Kampas Baru', '9001', '6.000', '')]);

        $this->assertSame(1, $prev['produk_diperbarui']);
        $this->assertSame(1, Product::count());
        $this->assertSame('Kampas Baru', Product::where('sku', $sku)->value('name'));
    }

    public function test_barcodes_of_two_existing_products_are_reported_not_guessed(): void
    {
        $this->import([$this->row('Produk X', '7001'), $this->row('Produk Y', '7002')]);

        $f = File::createWithContent('t.csv', self::HEADER . "\n" . $this->row('Produk Z', '7001', '5.000', '') . "\n" . $this->row('Produk Z', '7002', '5.000', '') . "\n")->mimeType('text/plain');
        $p = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $f])->assertOk();

        $this->assertStringContainsString('produk berbeda', collect($p->json('masalah'))->pluck('pesan')->implode(' '));
        $this->assertSame(0, $p->json('produk_baru'));
        $this->assertSame(2, Product::count());
    }
}
