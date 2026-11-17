<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/** K34: pratinjau impor ulang tidak menghitung kategori/brand/varian "baru" yang tidak dibuat saat apply. */
class K34ImportPreviewCountsTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $role = \App\Models\Role::where('name', 'super_admin')->first();
        $this->actingAs(\App\Models\User::create([
            'name' => 'Test Admin', 'username' => 'test_admin', 'email' => 'test@test.local',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_active' => true,
        ]));
        \App\Models\Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    private function csv(array $rows): File
    {
        return File::createWithContent('t.csv', self::HEADER . "\n" . implode("\n", $rows) . "\n")->mimeType('text/plain');
    }

    private function row(string $kode, string $jenis, string $merk, string $barcode): string
    {
        return "$kode;Oli $kode;$jenis;$merk;product;fifo;1;dijual;;;Oli $kode;$barcode;Pcs;5.000;12.000;10.000;8.000";
    }

    public function test_reimport_with_different_case_and_spacing_counts_nothing_new(): void
    {
        $first = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $this->csv([$this->row('K1', 'Oli Mesin', 'Yamalube', 'abc123')])])->assertOk();
        $this->postJson('/api/warehouse/import-excel', ['import_token' => $first->json('import_token')])->assertOk();
        $cats = Category::count();
        $brands = Brand::count();

        $rows = [$this->row('K1', ' OLI mesin ', 'YAMALUBE ', 'ABC123')];
        $prev = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $this->csv($rows)])->assertOk();
        $this->assertCount(0, $prev->json('new_categories'));
        $this->assertCount(0, $prev->json('new_brands'));
        $this->assertSame(0, $prev->json('varian_baru'));

        $this->postJson('/api/warehouse/import-excel', ['import_token' => $prev->json('import_token')])->assertOk();
        $this->assertSame($cats, Category::count());
        $this->assertSame($brands, Brand::count());
    }
}
