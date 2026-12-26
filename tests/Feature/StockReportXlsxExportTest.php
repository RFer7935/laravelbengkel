<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

class StockReportXlsxExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Warehouse $warehouse;
    private Product $productA;
    private Product $productB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->warehouse = Warehouse::create(['entity_id' => $entity->id, 'name' => 'Gudang Utama', 'code' => 'WH-A']);
        $cat = Category::firstOrCreate(['name' => 'Oli']);
        $cat2 = Category::firstOrCreate(['name' => 'Bearing']);
        $brand = Brand::firstOrCreate(['name' => 'Yamaha']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $rack = RackLocation::create(['code' => 'RE-9', 'warehouse_id' => $this->warehouse->id]);
        $supplier = Supplier::firstOrCreate(['name' => 'Supplier Test']);

        $this->productA = Product::create([
            'name'                => 'Aki & Oli <Special>',
            'sku'                 => '0123',
            'category_id'         => $cat->id,
            'brand_id'            => $brand->id,
            'base_unit_id'        => $unit->id,
            'unit_id'             => $unit->id,
            'product_type'        => 'product',
            'het_price'           => 85500,
            'price_tier_1'        => 100000,
            'price_tier_2'        => 100000,
            'min_stock_threshold' => 2,
            'is_active'           => true,
        ]);
        $this->productA->hpp = 68400;
        $this->productA->save();
        ProductBarcode::create(['product_id' => $this->productA->id, 'barcode' => '9330608200012']);
        ProductRack::create(['product_id' => $this->productA->id, 'warehouse_id' => $this->warehouse->id, 'rack_location_id' => $rack->id]);
        StockBatch::create([
            'product_id'         => $this->productA->id,
            'entity_id'          => $entity->id,
            'warehouse_id'       => $this->warehouse->id,
            'supplier_id'        => $supplier->id,
            'unit_id'            => $unit->id,
            'quantity_received'  => 2,
            'quantity_remaining' => 2,
            'purchase_price'     => 68400,
            'unit_cost'          => 68400,
            'received_at'        => now(),
        ]);

        $this->productB = Product::create([
            'name'                => 'Laher Kosong',
            'sku'                 => 'SKU-999',
            'category_id'         => $cat2->id,
            'brand_id'            => $brand->id,
            'base_unit_id'        => $unit->id,
            'unit_id'             => $unit->id,
            'product_type'        => 'product',
            'het_price'           => 20000,
            'price_tier_1'        => 30000,
            'price_tier_2'        => 30000,
            'min_stock_threshold' => 5,
            'is_active'           => true,
        ]);
        $this->productB->hpp = 15000;
        $this->productB->save();

        $this->admin = User::factory()->create([
            'role_id'   => Role::where('name', 'super_admin')->first()->id,
            'is_active' => true,
        ]);
    }

    public function test_stock_report_xlsx_matches_client_format_and_styles(): void
    {
        $res = $this->actingAs($this->admin)->get('/api/warehouse/stock-report-xlsx');
        $res->assertOk();
        $res->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('laporan-stok-' . now()->format('Y-m-d') . '.xlsx', (string) $res->headers->get('Content-Disposition'));

        $tmp = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        file_put_contents($tmp, $res->getFile()->getContent());

        try {
            $spreadsheet = IOFactory::load($tmp);
            $sheet = $spreadsheet->getActiveSheet();
            $this->assertSame('laporan-stok-' . now()->format('Y-m-d'), $sheet->getTitle());

            $expectedHeaders = ['SKU', 'Barcode', 'Nama Produk', 'Kategori', 'Merek', 'Stok', 'Min Stok', 'Harga Modal', 'HET', 'Harga Jual', 'Nilai Stok', 'Lokasi Rak', 'Status'];
            foreach ($expectedHeaders as $i => $h) {
                $col = chr(65 + $i);
                $this->assertSame($h, (string) $sheet->getCell($col . '1')->getValue());
            }

            // Row 2 = Aki & Oli <Special>
            $this->assertSame(DataType::TYPE_INLINE, $sheet->getCell('A2')->getDataType());
            $this->assertSame('0123', (string) $sheet->getCell('A2')->getValue());
            $this->assertSame(DataType::TYPE_INLINE, $sheet->getCell('B2')->getDataType());
            $this->assertSame('9330608200012', (string) $sheet->getCell('B2')->getValue()); // bukan formula ="..."
            $this->assertSame('Aki & Oli <Special>', (string) $sheet->getCell('C2')->getValue());
            $this->assertSame(2, (int) $sheet->getCell('F2')->getValue());
            $this->assertSame(2, (int) $sheet->getCell('G2')->getValue());
            $this->assertSame(68400, (int) $sheet->getCell('H2')->getValue());
            $this->assertSame(85500, (int) $sheet->getCell('I2')->getValue());
            $this->assertSame(100000, (int) $sheet->getCell('J2')->getValue());
            $this->assertSame(200000, (int) $sheet->getCell('K2')->getValue());
            $this->assertSame('WH-A: RE-9', (string) $sheet->getCell('L2')->getValue());
            $this->assertSame('Menipis', (string) $sheet->getCell('M2')->getValue());

            // Row 3 = Laher Kosong (stok 0 -> Nilai Stok 0, Status Kosong)
            $this->assertSame(0, (int) $sheet->getCell('F3')->getValue());
            $this->assertSame(0, (int) $sheet->getCell('K3')->getValue());
            $this->assertSame('Kosong', (string) $sheet->getCell('M3')->getValue());

            // Format cell: A & B = @ (Text), H..K = numFmt 41
            $this->assertSame('@', $sheet->getStyle('A2')->getNumberFormat()->getFormatCode());
            $this->assertSame('@', $sheet->getStyle('B2')->getNumberFormat()->getFormatCode());
            foreach (['H2', 'I2', 'J2', 'K2'] as $coord) {
                $fmt = $sheet->getStyle($coord)->getNumberFormat()->getFormatCode();
                $this->assertStringContainsString('#,##0', (string) $fmt, "Format angka salah di {$coord}");
            }

            // Pastikan XML berisi <cols> auto-width untuk 13 kolom & tanpa formula ="..."
            $zip = new ZipArchive();
            $zip->open($tmp);
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            $this->assertStringContainsString('<cols>', $sheetXml);
            $this->assertSame(13, substr_count($sheetXml, '<col '));
            $this->assertStringNotContainsString('<f>', $sheetXml);
        } finally {
            @unlink($tmp);
        }
    }

    public function test_stock_report_xlsx_respects_filters_and_hpp_visibility(): void
    {
        // Filter by category_id
        $res = $this->actingAs($this->admin)->get('/api/warehouse/stock-report-xlsx?category_id=' . $this->productB->category_id);
        $res->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'test_xlsx_f_');
        file_put_contents($tmp, $res->getFile()->getContent());
        try {
            $sheet = IOFactory::load($tmp)->getActiveSheet();
            $this->assertSame(2, $sheet->getHighestRow());
            $this->assertSame('Laher Kosong', (string) $sheet->getCell('C2')->getValue());
        } finally {
            @unlink($tmp);
        }

        // Pegawai tanpa izin laporan stok -> 403
        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $pegawai = User::factory()->create(['role_id' => $pegawaiRole->id, 'is_active' => true]);
        $this->actingAs($pegawai)->get('/api/warehouse/stock-report-xlsx')->assertStatus(403);

        // Pegawai dengan izin module_laporan_stok saja -> 200, kolom Harga Modal tidak ada (H = HET)
        $perm = Permission::firstOrCreate(['name' => 'module_laporan_stok'], ['label' => 'Laporan Stok']);
        $pegawaiRole->permissions()->syncWithoutDetaching([$perm->id]);
        $pegawai->refresh();

        // Halaman laporan stok menampilkan tombol Export Excel (bukan Export CSV)
        $this->actingAs($this->admin)->get('/warehouse/stock-report')
            ->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('/api/warehouse/stock-report-xlsx')
            ->assertDontSee('Export CSV');

        $res2 = $this->actingAs($pegawai)->get('/api/warehouse/stock-report-xlsx')->assertOk();
        $tmp2 = tempnam(sys_get_temp_dir(), 'test_xlsx_p_');
        file_put_contents($tmp2, $res2->getFile()->getContent());
        try {
            $sheet2 = IOFactory::load($tmp2)->getActiveSheet();
            $this->assertSame('HET', (string) $sheet2->getCell('H1')->getValue());
            $this->assertSame(85500, (int) $sheet2->getCell('H2')->getValue());
        } finally {
            @unlink($tmp2);
        }
    }
}
