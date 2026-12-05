<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** K102c: HPP satuan opname terisi HET + template impor Data Master yang benar. */
class K102cOpnameTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::create([
            'name' => 'Admin', 'username' => 'adm102c', 'email' => 'k102c@test.local',
            'password' => bcrypt('password123'), 'role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true,
        ]));
        Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        foreach ([['Billy', 'ZB-A'], ['Usaha', 'ZB-B']] as [$n, $c]) {
            $e = Entity::create(['name' => $n, 'is_active' => true]);
            Warehouse::create(['entity_id' => $e->id, 'name' => $n, 'code' => $c, 'is_active' => true]);
        }
    }

    private function preview(string $name, string $content): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/warehouse/import-excel-preview', ['file' => File::createWithContent($name, $content)]);
    }

    public function test_xlsx_template_headers_and_examples_are_recognized_by_importer(): void
    {
        $res = $this->get(route('warehouse.import-template'))->assertOk();
        $this->assertStringContainsString('template_master_produk.xlsx', $res->headers->get('content-disposition'));
        $book = IOFactory::load($res->baseResponse->getFile()->getPathname());
        $rows = $book->getSheet(0)->toArray();
        foreach (['KODE ITEM', 'NAMA ITEM', 'JENIS', 'TIPE ITEM', 'RAK ZB-A', 'RAK ZB-B', 'HARGA HET', 'STOK AWAL ZB-A', 'STOK AWAL ZB-B'] as $h) {
            $this->assertContains($h, $rows[0]);
        }
        $this->assertGreaterThanOrEqual(3, count($rows)); // header + 2 contoh
        $this->assertSame('Petunjuk', $book->getSheet(1)->getTitle());

        // Template apa adanya (baris contoh) lolos pratinjau tanpa masalah fatal.
        $prev = $this->preview('t.xlsx', file_get_contents($res->baseResponse->getFile()->getPathname()));
        $prev->assertOk()->assertJson(['success' => true, 'produk_baru' => 2]);
    }

    public function test_csv_template_has_bom_semicolons_examples_and_round_trips(): void
    {
        $csv = $this->get(route('warehouse.import-template', ['format' => 'csv']))->assertOk()->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(explode("\n", substr($csv, 3))));
        $this->assertGreaterThanOrEqual(3, count($lines));
        $this->assertStringContainsString('RAK ZB-A', $lines[0]);

        // Isi satu produk baru memakai header template, unggah, terapkan.
        $header = $lines[0];
        $cols = explode(';', $header);
        $row = array_fill(0, count($cols), '');
        foreach (['KODE ITEM' => 'TPL-1', 'NAMA ITEM' => 'Kampas Rem Uji', 'JENIS' => 'Sparepart', 'TIPE ITEM' => 'Barang',
                  'SISTEM HPP' => 'lifo', 'HARGA HET' => '30000', 'HARGA JUAL' => '28000', 'STOK AWAL ZB-A' => '4'] as $k => $v) {
            $row[array_search($k, $cols)] = $v;
        }
        $prev = $this->preview('isi.csv', $header . "\n" . implode(';', $row) . "\n");
        $prev->assertOk()->assertJson(['success' => true, 'produk_baru' => 1]);
        $this->postJson('/api/warehouse/import-excel', ['import_token' => $prev->json('import_token')])->assertOk();

        $p = Product::where('sku', 'TPL-1')->first();
        $this->assertNotNull($p);
        $this->assertEquals(30000, $p->het_price);
    }

    public function test_opname_prefills_hpp_with_het(): void
    {
        $src = file_get_contents(resource_path('views/warehouse/stock-opname.blade.php'));
        $this->assertStringContainsString('het_price', $src);
        $this->assertStringContainsString('cc.cost = het; ci.value = het;', $src);
    }
}
