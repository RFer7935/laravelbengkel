<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\LocalNumberParser;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** K107: impor Excel membaca nilai mentah, bukan teks berformat ribuan ('1,170,000'). */
class K107ImportNumberFormatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $role = Role::where('name', 'super_admin')->first();
        $this->actingAs(User::create([
            'name' => 'Test Admin', 'username' => 'test_admin', 'email' => 'test@test.local',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_active' => true,
        ]));
        Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    private function xlsx(Spreadsheet $book): File
    {
        $path = tempnam(sys_get_temp_dir(), 'k107_') . '.xlsx';
        (new Xlsx($book))->save($path);
        return File::createWithContent('t.xlsx', file_get_contents($path))
            ->mimeType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_master_import_reads_numeric_cells_with_thousands_format(): void
    {
        $book = new Spreadsheet();
        $s = $book->getActiveSheet();
        $s->fromArray(['KODE ITEM', 'NAMA ITEM', 'JENIS', 'MERK', 'TIPE ITEM', 'SISTEM HPP', 'STOK MINIMUM',
            'STATUS JUAL', 'JUDUL ITEM', 'BARCODE', 'KEMASAN', 'HARGA MODAL', 'HARGA HET', 'HARGA JUAL'], null, 'A1');
        $rows = [
            ['K107A', 'Velg Mahal', 'Velg', 'Honda', 'product', 'fifo', 1, 'dijual', 'Velg Mahal', 8991234567890, 'Pcs', 900000, 1151000, 1170000],
            ['K107B', 'Oli Murah', 'Oli', 'Honda', 'product', 'fifo', 1, 'dijual', 'Oli Murah', 8990000000001, 'Pcs', 40000, 63000, 63000],
        ];
        foreach ($rows as $i => $r) {
            foreach ($r as $c => $v) {
                $s->setCellValue([$c + 1, $i + 2], $v);
            }
        }
        $s->getStyle('L2:N3')->getNumberFormat()->setFormatCode('#,##0');

        $prev = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $this->xlsx($book)])->assertOk();
        $fatal = array_filter($prev->json('masalah') ?? [], fn ($m) => ! empty($m['fatal']));
        $this->assertSame([], array_values($fatal), json_encode($prev->json('masalah')));

        $this->postJson('/api/warehouse/import-excel', ['import_token' => $prev->json('import_token')])->assertOk();

        $a = Product::where('sku', 'K107A')->firstOrFail();
        $b = Product::where('sku', 'K107B')->firstOrFail();
        $this->assertEquals(1170000, \App\Models\ProductDetail::where('product_id', $a->id)->value('price_tier_1'));
        $this->assertEquals(63000, \App\Models\ProductDetail::where('product_id', $b->id)->value('price_tier_1'));
        $this->assertTrue(ProductBarcode::where('barcode', '8991234567890')->exists());
    }

    public function test_opname_import_reads_numeric_cell_with_thousands_format(): void
    {
        $product = Product::create([
            'sku' => 'OP-1', 'name' => 'Item Opname', 'base_unit_id' => Unit::first()->id,
            'category_id' => \App\Models\Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'brand_id' => \App\Models\Brand::firstOrCreate(['name' => 'Honda'])->id,
            'product_type' => 'product', 'price_tier_1' => 1000,
        ]);
        $book = new Spreadsheet();
        $s = $book->getActiveSheet();
        $s->fromArray([['SKU', 'Stok Fisik', 'Catatan'], ['OP-1', 1500, 'ok']], null, 'A1');
        $s->getStyle('B2')->getNumberFormat()->setFormatCode('#,##0');

        $res = $this->postJson('/api/warehouse/stock-opname/import-preview', ['file' => $this->xlsx($book)])->assertOk();
        $item = $res->json('items.0');
        $this->assertTrue($item['valid']);
        $this->assertEquals(1500, $item['actual_stock']);
        $this->assertSame($product->id, $item['product_id']);
    }

    public function test_local_number_parser_thousands_comma_cases(): void
    {
        $this->assertSame(1170000.0, LocalNumberParser::toFloat('1,170,000'));
        $this->assertSame(12500000.0, LocalNumberParser::toFloat('12,500,000'));
        $this->assertSame(1170000.5, LocalNumberParser::toFloat('1,170,000.50'));
        // perilaku lama tidak berubah
        $this->assertSame(27.93, LocalNumberParser::toFloat('27,93'));
        $this->assertSame(63.0, LocalNumberParser::toFloat('63,000'));
        $this->assertSame(1234567.89, LocalNumberParser::toFloat('1.234.567,89'));
        $this->assertSame(211000.0, LocalNumberParser::toFloat('211.000'));
        $this->assertSame(211000.5, LocalNumberParser::toFloat('211.000,50'));
        $this->assertNull(LocalNumberParser::toFloat('1,17,000'));
    }
}
