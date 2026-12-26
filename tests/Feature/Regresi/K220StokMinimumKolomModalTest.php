<?php

namespace Tests\Feature\Regresi;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** K220: stok minimum asli di Detail Produk gudang; Laporan Stok tanpa izin modal tak memuat kolom Harga Modal. */
class K220StokMinimumKolomModalTest extends TestCase
{
    private const HPP = 61234;

    private const HEADERS = ['SKU', 'Barcode', 'Nama Produk', 'Kategori', 'Merek', 'Stok', 'Min Stok', 'Harga Modal', 'HET', 'Harga Jual', 'Nilai Stok', 'Lokasi Rak', 'Status'];

    private Product $p;
    private Product $nol;

    protected function setUp(): void
    {
        parent::setUp(); // TestCase menjalankan RoleSeeder + PermissionSeeder
        Entity::create(['name' => 'MSY', 'is_active' => true, 'kind' => 'owner']);
        $this->user('super_admin', ['password' => Hash::make('admin-pass-123')]);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $base = [
            'category_id' => Category::create(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::create(['name' => 'Honda'])->id,
            'base_unit_id' => $unit->id, 'product_type' => 'product', 'price_tier_1' => 90000, 'het_price' => 85500,
        ];
        $this->p = Product::create(['sku' => 'K220-A', 'name' => 'A Oli K220', 'min_stock_threshold' => 3] + $base);
        $this->p->hpp = self::HPP;
        $this->p->save();
        $this->nol = Product::create(['sku' => 'K220-B', 'name' => 'B Oli K220', 'min_stock_threshold' => 0] + $base);
    }

    private function user(string $role, array $attrs = []): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true] + $attrs);
    }

    /** @return string[][] */
    private function csv(): array
    {
        $body = $this->get('/api/warehouse/stock-report-csv')->assertOk()->streamedContent();

        return array_map(fn ($l) => str_getcsv($l, ';', '"', ''), preg_split('/\r?\n/', trim(substr($body, 3))));
    }

    private function xlsx(): array
    {
        $path = $this->get('/api/warehouse/stock-report-xlsx')->assertOk()->baseResponse->getFile()->getPathname();
        $sheet = IOFactory::load($path)->getActiveSheet();
        $zip = new \ZipArchive();
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        return [$sheet, $xml];
    }

    public function test_detail_produk_memakai_stok_minimum_asli(): void
    {
        $this->actingAs($this->user('gudang'));
        $rows = $this->getJson("/api/warehouse/search-products?ids[]={$this->p->id}&ids[]={$this->nol->id}")->assertOk()->json();
        $this->assertSame([3, 0], array_column($rows, 'min_stock_threshold'));

        $view = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringNotContainsString('min_stock_threshold || 10', $view);
        $this->assertSame(2, substr_count($view, 'STOK MINIMUM : ${p.min_stock_threshold ?? 0}'));
    }

    public function test_tanpa_izin_kolom_harga_modal_tidak_ditulis(): void
    {
        Role::where('name', 'gudang')->first()->permissions()->detach(Permission::where('name', 'lihat_harga_modal')->value('id'));
        $this->actingAs($this->user('gudang'));
        $headers = array_values(array_diff(self::HEADERS, ['Harga Modal']));

        $csv = $this->csv();
        $this->assertSame($headers, $csv[0]);
        foreach ($csv as $row) {
            $this->assertCount(12, $row);
        }

        [$sheet, $xml] = $this->xlsx();
        $rows = $sheet->toArray(null, false, false);
        $this->assertSame($headers, $rows[0]);
        $row = array_combine($headers, $rows[1]);
        $this->assertEquals(85500, $row['HET']);
        $this->assertEquals(90000, $row['Harga Jual']);
        $this->assertEquals(0, $row['Nilai Stok']);
        $this->assertSame('Kosong', $row['Status']);
        foreach (['H2', 'I2', 'J2'] as $cell) {
            $this->assertStringContainsString('#,##0', $sheet->getStyle($cell)->getNumberFormat()->getFormatCode(), $cell);
        }
        $this->assertSame(12, substr_count($xml, '<col '));
    }

    public function test_dengan_izin_kolom_tetap_ada_kosong_saat_terkunci(): void
    {
        $this->actingAs($this->user('gudang'));
        foreach ([false, true] as $unlocked) {
            if ($unlocked) {
                $this->postJson('/api/hpp/unlock', ['password' => 'admin-pass-123'])->assertOk();
            }
            $this->assertModalColumn($unlocked ? self::HPP : null);
        }

        $this->actingAs($this->user('super_admin'));
        $this->assertModalColumn(self::HPP);
    }

    private function assertModalColumn(?int $hpp): void
    {
        $csv = $this->csv();
        $this->assertSame(self::HEADERS, $csv[0]);
        $this->assertCount(13, $csv[1]);
        [$sheet] = $this->xlsx();
        $this->assertSame('Harga Modal', (string) $sheet->getCell('H1')->getValue());
        if ($hpp === null) {
            $this->assertSame('', $csv[1][7]);
            $this->assertNull($sheet->getCell('H2')->getValue());
        } else {
            $this->assertEquals($hpp, (float) $csv[1][7]);
            $this->assertEquals($hpp, $sheet->getCell('H2')->getValue());
        }
    }
}
