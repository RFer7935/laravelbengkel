<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Unit;
use App\Models\Entity;
use App\Models\StockBatch;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/**
 * F-35: Downloaded import template (semicolon CSV) cannot be uploaded again.
 */
class ImportSemicolonCsvTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $adminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = \App\Models\User::create([
            'name' => 'Test Admin',
            'username' => 'test_admin',
            'email' => 'test@test.local',
            'password' => bcrypt('password123'),
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);

        \App\Models\Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        \App\Models\Brand::create(['name' => 'Honda']);
        \App\Models\Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    /**
     * (a) A semicolon-separated CSV with the exact template header and one valid row
     *     must be accepted by the preview endpoint — even when sniffed as text/plain
     *     (which is what happens when a browser uploads a semicolon CSV in production).
     */
    public function test_preview_accepts_semicolon_csv_with_text_plain_mime(): void
    {
        $this->actingAs($this->user);

        $header = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;'
            . 'STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;'
            . 'BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN';
        $row = 'PROD-SEMICOLON;Oli Mesin;Sparepart;Honda;product;fifo;5;dijual;-;olius;Oli Mesin Honda;111;Botol;5000;10000;8000;7000';
        $csvContent = $header . "\n" . $row . "\n";

        // Simulate the real-world scenario: browser uploads .csv file but PHP sniffs it as text/plain
        $file = File::createWithContent('template_master_produk.csv', $csvContent)
            ->mimeType('text/plain');

        $response = $this->postJson('/api/warehouse/import-excel-preview', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertTrue($data['success']);
        $this->assertEquals(1, $data['produk_baru'], 'Should detect 1 new product');
        $this->assertEquals(1, $data['row_count']);
    }

    /**
     * (b) Applying the import with the same semicolon CSV creates the product.
     */
    public function test_apply_creates_product_from_semicolon_csv(): void
    {
        $this->actingAs($this->user);

        $header = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;'
            . 'STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;'
            . 'BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN';
        $row = 'PROD-APPLY-CSV;Oli Apply CSV;Sparepart;Honda;product;fifo;5;dijual;-;olius;Oli Apply CSV;999;Botol;5000;10000;8000;7000';
        $csvContent = $header . "\n" . $row . "\n";

        $file = File::createWithContent('template.csv', $csvContent)
            ->mimeType('text/plain');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertTrue($data['success']);

        $product = Product::where('sku', 'PROD-APPLY-CSV')->first();
        $this->assertNotNull($product, 'Product should be created from semicolon CSV');
        $this->assertNotNull($product->category_id, 'Category should be resolved');
    }

    /**
     * (c) A .txt file must be rejected with Indonesian message.
     */
    public function test_txt_file_is_rejected_with_indonesian_message(): void
    {
        $this->actingAs($this->user);

        $csvContent = "KODE ITEM;NAMA ITEM;JENIS\nTEST;Test;Sparepart\n";

        $file = File::createWithContent('template.txt', $csvContent)
            ->mimeType('text/plain');

        $response = $this->postJson('/api/warehouse/import-excel-preview', [
            'file' => $file,
        ]);

        $response->assertStatus(422);
        $response->assertJson(['message' => 'File harus berformat xlsx, xls, atau csv.']);
    }
}
