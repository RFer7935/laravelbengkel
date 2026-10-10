<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class K16bOpnameImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Unit $pcs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();
        $adminRole = Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);
        $this->user->role_id = $adminRole->id;
        $this->user->save();

        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        Category::firstOrCreate(['name' => 'Sparepart']);
        Brand::firstOrCreate(['name' => 'Honda']);

        Product::create([
            'sku' => 'SKU-TEST-001',
            'name' => 'Test Product',
            'category_id' => Category::first()->id,
            'brand_id' => Brand::first()->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 50000,
        ]);
    }

    private function makeXlsx(array $rows): File
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($rows);
        $tempFile = tempnam(sys_get_temp_dir(), 'opname_') . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempFile);
        return File::createWithContent(basename($tempFile), file_get_contents($tempFile))
            ->mimeType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_wrong_headers_rejected(): void
    {
        $this->actingAs($this->user);

        $file = $this->makeXlsx([
            ['FOO', 'BAR', 'BAZ'],
            ['SKU-TEST-001', 'abc', 'test'],
        ]);

        $response = $this->postJson('/api/warehouse/stock-opname/import-preview', [
            'file' => $file,
        ]);

        $response->assertStatus(422);
        $response->assertJson(['success' => false]);
        $this->assertStringContainsString('Format kolom tidak dikenali', $response->json('message'));
    }

    public function test_non_numeric_physical_stock_marked_invalid(): void
    {
        $this->actingAs($this->user);

        $file = $this->makeXlsx([
            ['SKU', 'Stok Fisik', 'Catatan'],
            ['SKU-TEST-001', 'abc', 'test row'],
        ]);

        $response = $this->postJson('/api/warehouse/stock-opname/import-preview', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $items = $response->json('items');
        $this->assertCount(1, $items);
        $this->assertFalse($items[0]['valid']);
        $this->assertStringContainsString('bukan angka', $items[0]['notes']);
    }

    public function test_valid_row_with_numeric_stock_passes(): void
    {
        $this->actingAs($this->user);

        $file = $this->makeXlsx([
            ['SKU', 'Stok Fisik'],
            ['SKU-TEST-001', '50'],
        ]);

        $response = $this->postJson('/api/warehouse/stock-opname/import-preview', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $items = $response->json('items');
        $this->assertCount(1, $items);
        $this->assertTrue($items[0]['valid']);
        $this->assertEquals(50, $items[0]['actual_stock']);
    }
}
