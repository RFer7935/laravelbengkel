<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Unit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/**
 * E1: Master import UI + semicolon barcodes.
 * tests dir is .gitignored; git add -f required.
 */
class MasterImportTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed roles
        $this->seed(RoleSeeder::class);

        // Create admin user (has module_master_data + module_gudang via super_admin)
        $adminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = \App\Models\User::create([
            'name' => 'Test Admin',
            'username' => 'test_admin',
            'email' => 'test@test.local',
            'password' => bcrypt('password123'),
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);

        // Lookup data
        \App\Models\Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        \App\Models\Brand::create(['name' => 'Honda']);
        \App\Models\Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    /**
     * (a) Posting a 17-column file to the master preview route returns the
     * parsed rows and the problem list.
     */
    public function test_preview_returns_parsed_rows_and_problem_list()
    {
        $this->actingAs($this->user);

        // 17-column MASTER_BARU: KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;
        //   STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;
        //   HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN\n";
        $csvContent .= "PROD-PREVIEW;Oli Mesin;Sparepart;Honda;product;fifo;5;dijual;-;olius;Oli Mesin Honda;111;Botol;5000;10000;8000;7000\n";

        $file = File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel-preview', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $data = $response->json();
        $this->assertEquals(1, $data['row_count'], 'row_count should be 1');
        $this->assertNotEmpty($data['rows'], 'rows should not be empty');
        $this->assertArrayHasKey('masalah', $data);
        $this->assertArrayHasKey('new_categories', $data);
        $this->assertArrayHasKey('new_brands', $data);
        $this->assertArrayHasKey('headers', $data);

        // The parsed row should contain the barcode and price fields
        $row = $data['rows'][0];
        $this->assertEquals('PROD-PREVIEW', $row['kode_item']);
        $this->assertEquals('111', $row['barcode']);
        $this->assertEquals(8000, (float) $row['harga_jual']);
        $this->assertEquals(10000, (float) $row['harga_het']);
        $this->assertEquals(7000, (float) $row['harga_langganan']);
    }

    /**
     * (b) A BARCODE cell `111;222` creates TWO barcodes for the same variant.
     */
    public function test_semicolon_barcode_creates_multiple_barcodes()
    {
        $this->actingAs($this->user);

        // 17 columns, semicolon delimiter. Quote the barcode cell to include semicolon within value.
        // Format: KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;
        //         PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN\n";
        $csvContent .= 'PROD-BC;Oli Semiot;Sparepart;Honda;product;fifo;5;dijual;-;olius;Oli Semiot;"111;222";Botol;5000;10000;8000;7000' . "\n";

        $file = File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        // First verify preview shows the split barcodes
        $response = $this->postJson('/api/warehouse/import-excel-preview', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $data = $response->json();

        // The row should expose parsed barcodes array
        $row = $data['rows'][0];
        $this->assertArrayHasKey('barcodes', $row, 'Preview should expose barcodes array when semicolon split is implemented');
        $this->assertCount(2, $row['barcodes'], 'Barcode cell 111;222 should produce 2 barcodes');
        $this->assertEquals('111', $row['barcodes'][0]);
        $this->assertEquals('222', $row['barcodes'][1]);

        // Apply the import
        $file2 = File::createWithContent('products_apply.csv', $csvContent)
            ->mimeType('text/csv');

        $applyResponse = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file2,
        ]);

        $applyResponse->assertStatus(200);
        $applyData = $applyResponse->json();
        $this->assertTrue($applyData['success'], 'Import should succeed');

        // Two barcodes should be created for the same variant
        $product = Product::where('sku', 'PROD-BC')->first();
        $this->assertNotNull($product, 'Product should be created');

        $barcodes = ProductBarcode::where('product_id', $product->id)->pluck('barcode')->all();
        $this->assertCount(2, $barcodes, 'Two barcodes should be created for semicolon-separated cell');
        $this->assertContains('111', $barcodes);
        $this->assertContains('222', $barcodes);
    }

    /**
     * (c) A row whose barcode is blank is still reported as fatal.
     */
    public function test_blank_barcode_is_fatal()
    {
        $this->actingAs($this->user);

        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN\n";
        $csvContent .= "PROD-BLANK;Oli Tanpa Barcode;Sparepart;Honda;product;fifo;5;dijual;-;olius;Oli Tanpa Barcode;;Botol;5000;10000;8000;7000\n";

        $file = File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        // Preview should report the blank barcode as a fatal problem
        $response = $this->postJson('/api/warehouse/import-excel-preview', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $data = $response->json();

        $barcodeProblems = array_filter($data['masalah'], fn($m) => $m['kolom'] === 'barcode');
        $this->assertNotEmpty($barcodeProblems, 'Blank barcode should produce a problem');
        $hasFatal = false;
        foreach ($barcodeProblems as $p) {
            if ($p['fatal'] ?? false) {
                $hasFatal = true;
                break;
            }
        }
        $this->assertTrue($hasFatal, 'Blank barcode must be reported as fatal');

        // Import should be blocked (422)
        $file2 = File::createWithContent('products_apply.csv', $csvContent)
            ->mimeType('text/csv');

        $applyResponse = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file2,
        ]);

        $applyResponse->assertStatus(422);
        $applyData = $applyResponse->json();
        $this->assertFalse($applyData['success'], 'Import with blank barcode should be rejected');
    }

    /**
     * (d) Applying the import creates the product with its category, brand,
     *    and the four price tiers.
     */
    public function test_apply_creates_product_with_category_brand_and_price_tiers()
    {
        $this->actingAs($this->user);

        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN\n";
        $csvContent .= "PROD-APPLY;Oli Apply;Sparepart;Honda;product;fifo;5;dijual;-;olius;Oli Apply;111;Botol;5000;10000;8000;7000\n";

        $file = File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $product = Product::where('sku', 'PROD-APPLY')->first();
        $this->assertNotNull($product, 'Product should be created');

        // Check category resolution
        $category = Category::where('name', 'Sparepart')->first();
        $this->assertEquals($category->id, $product->category_id, 'Category should be set');

        // Check brand resolution
        $brand = Brand::where('name', 'Honda')->first();
        $this->assertEquals($brand->id, $product->brand_id, 'Brand should be set');

        // Check price tiers (HARGA MODAL→hpp, HARGA JUAL→T1&T2, HARGA LANGGANAN→T3&T4; HET bukan harga jual)
        $this->assertEquals(5000, (float) $product->hpp, 'hpp should be from HARGA MODAL');
        $this->assertEquals(8000, (float) $product->price_tier_1, 'price_tier_1 should be from HARGA JUAL');
        $this->assertEquals(8000, (float) $product->price_tier_2, 'price_tier_2 should fall back to HARGA JUAL');
        $this->assertEquals(7000, (float) $product->price_tier_3, 'price_tier_3 should be from HARGA LANGGANAN');
        $this->assertEquals(7000, (float) $product->price_tier_4, 'price_tier_4 should be from HARGA LANGGANAN');

        // Product detail should exist
        $detail = ProductDetail::where('product_id', $product->id)->first();
        $this->assertNotNull($detail, 'Product detail should be created');

        // Barcode should exist
        $barcode = ProductBarcode::where('product_id', $product->id)->first();
        $this->assertNotNull($barcode, 'Barcode should be created');
        $this->assertEquals('111', $barcode->barcode);
    }
}
