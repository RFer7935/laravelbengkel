<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** K101b: urut Daftar Staf / Kehadiran + template file Import Stock Opname. */
class K101bSortTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $role = Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);
        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    public function test_template_download_filled_in_passes_import_preview(): void
    {
        $this->actingAs($this->admin());
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        Product::create([
            'sku' => 'SKU-TPL-001', 'name' => 'Produk Template', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'Honda'])->id, 'base_unit_id' => $unit->id,
            'product_type' => 'product', 'price_tier_1' => 50000,
        ]);

        $res = $this->get('/api/warehouse/stock-opname/import-template');
        $res->assertOk();
        $this->assertStringContainsString('template_stock_opname.xlsx', $res->headers->get('content-disposition'));

        $book = IOFactory::load($res->baseResponse->getFile()->getPathname());
        $this->assertSame(['SKU / Barcode', 'Stok Fisik', 'Catatan'], array_slice($book->getSheet(0)->toArray()[0], 0, 3));
        $this->assertSame('Petunjuk', $book->getSheet(1)->getTitle());

        // Isi satu baris dari template, hapus baris contoh lain, unggah.
        $sheet = $book->getSheet(0);
        $sheet->setCellValueExplicit('A2', 'SKU-TPL-001', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('B2', 7);
        $sheet->setCellValue('C2', 'hitung ulang');
        $sheet->removeRow(3);
        $path = tempnam(sys_get_temp_dir(), 'opname_filled_') . '.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        $prev = $this->postJson('/api/warehouse/stock-opname/import-preview', [
            'file' => File::createWithContent('isi.xlsx', file_get_contents($path)),
        ]);
        $prev->assertOk()->assertJson(['success' => true, 'total_rows' => 1, 'valid_rows' => 1]);
        $this->assertSame('SKU-TPL-001', $prev->json('items.0.sku'));
        $this->assertEquals(7, $prev->json('items.0.actual_stock'));
        $this->assertSame('hitung ulang', $prev->json('items.0.notes'));
    }

    public function test_opname_modal_has_download_template_link(): void
    {
        $src = file_get_contents(resource_path('views/warehouse/stock-opname.blade.php'));
        $this->assertStringContainsString("route('warehouse.opname-import-template')", $src);
        $this->assertStringContainsString('Download Template', $src);
    }

    public function test_staff_list_has_sortable_headers_and_position_default(): void
    {
        $src = file_get_contents(resource_path('views/admin/employee.blade.php'));
        foreach (['name', 'position', 'username', 'base_salary', 'commission_percent', 'total_kasbon', 'last_pay'] as $k) {
            $this->assertStringContainsString('data-sort="' . $k . '"', $src);
        }
        $this->assertStringContainsString('EmployeeSort.byPosition', $src);
        $this->assertStringContainsString("localStorage.setItem(SORT_KEY", $src);
    }

    public function test_attendance_sorted_by_position_and_save_reads_row_ids(): void
    {
        $src = file_get_contents(resource_path('views/cashier/attendance.blade.php'));
        $this->assertStringContainsString('EmployeeSort.byPosition', $src);
        $this->assertStringContainsString('arrangeAttendance', $src);
        // Penyimpanan membaca data-id tiap baris, bukan urutan indeks.
        $this->assertStringContainsString('parseInt(row.dataset.id)', $src);
        $js = file_get_contents(public_path('js/employee-sort.js'));
        $this->assertMatchesRegularExpression("/ORDER = \['Kasir', 'Staf Gudang', 'Mekanik Utama'/", $js);
    }

    public function test_changelog_has_new_top_entry(): void
    {
        $log = require resource_path('data/changelog.php');
        // K102b menambah v2026.12.09 di atas; entri v2026.12.08 tetap ada di bawahnya.
        $entry = collect($log)->firstWhere('version', 'v2026.12.08');
        $this->assertSame('2026-12-06', $entry['date']);
        $this->assertContains('Import Stock Opname: tombol Download Template.', $entry['items']);
    }
}
