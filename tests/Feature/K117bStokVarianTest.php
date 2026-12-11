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

/** K117b: stok awal baris varian / barcode sama dijumlah, tidak terlewat. */
class K117bStokVarianTest extends TestCase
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

    public function test_same_name_different_barcode_rows_sum_stock(): void
    {
        [$prev] = $this->import([$this->row('Paking Set', '7001', '5.000', '4'), $this->row('Paking Set', '7002', '5.000', '4')]);

        $this->assertSame(1, Product::count());
        $this->assertEquals(8, (float) StockBatch::sum('quantity_remaining'));
        $this->assertEquals(8, (float) $prev['stok_awal_qty']);
    }

    public function test_different_name_same_barcode_merges_stock_and_warns(): void
    {
        [$prev] = $this->import([$this->row('Karet Footstep (SET)', '4355', '5.000', '4'), $this->row('Karet Footstep (PCS)', '4355', '5.000', '1')]);

        $this->assertSame(1, Product::count());
        $this->assertEquals(5, (float) StockBatch::sum('quantity_remaining'));
        $this->assertEquals(5, (float) $prev['stok_awal_qty']);
        $warn = collect($prev['masalah'])->first(fn($m) => str_contains($m['pesan'], 'barcode yang sama'));
        $this->assertNotNull($warn);
        $this->assertFalse($warn['fatal']);
    }

    public function test_reimport_does_not_add_summed_stock_again(): void
    {
        $rows = [$this->row('Paking Set', '7001', '5.000', '4'), $this->row('Paking Set', '7002', '5.000', '4'), $this->row('Karet (SET)', '4355', '5.000', '4'), $this->row('Karet (PCS)', '4355', '5.000', '1')];
        $this->import($rows);
        $this->assertEquals(13, (float) StockBatch::sum('quantity_remaining'));

        [, $second] = $this->import($rows);
        $this->assertEquals(13, (float) StockBatch::sum('quantity_remaining'));
        $this->assertSame(0, $second['summary']['stok_awal_dibuat']);
    }

    public function test_preview_total_equals_sum_of_all_stock_cells(): void
    {
        [$prev] = $this->import([$this->row('A', '1', '1.000', '3'), $this->row('A', '2', '1.000', '2'), $this->row('B', '3', '1.000', '7'), $this->row('C', '4', '1.000', '')]);

        $this->assertEquals(12, (float) $prev['stok_awal_qty']);
    }
}
