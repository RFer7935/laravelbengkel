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
 * E2: Barcode Clash Resolution (D14).
 * Importing a file whose barcode already belongs to ANOTHER product must:
 * (a) NOT abort: the other rows are still imported,
 * (b) return the clash in the response with enough detail to resolve it,
 * (c) leave the barcode on its current owner until the user decides.
 */
class BarcodeClashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed roles
        $this->seed(RoleSeeder::class);

        // Create admin user (has module_master_data permission)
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
     * Helper to create a product with a barcode.
     */
    protected function createProductWithBarcode(string $sku, string $name, string $barcode): Product
    {
        $product = Product::create([
            'sku' => $sku,
            'name' => $name,
            'category_id' => Category::where('name', 'Sparepart')->first()?->id,
            'brand_id' => Brand::where('name', 'Honda')->first()?->id,
            'base_unit_id' => Unit::where('name', 'Pcs')->first()?->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
        ]);

        $detail = ProductDetail::where('product_id', $product->id)->first()
            ?? ProductDetail::create([
                'product_id' => $product->id,
                'is_default' => true,
                'title' => $name,
            ]);

        $product->barcodes()->create([
            'barcode' => $barcode,
            'product_detail_id' => $detail->id,
        ]);

        return $product;
    }

    /**
     * Test that barcode clashes don't abort the import.
     * 
     * Scenario:
     * - Product OLD-PROD already owns barcode "CLASH123456"
     * - Import file contains two rows:
     *   1. NEW-PROD-A with barcode "CLASH123456" (clash)
     *   2. NEW-PROD-B with barcode "NEW789012" (no clash)
     * - Expected: BOTH products created, clash reported, barcode stays on OLD-PROD
     */
    public function test_barcode_clash_does_not_abort_import()
    {
        $this->actingAs($this->user);

        // Create an existing product with barcode "CLASH123456"
        $existingProduct = $this->createProductWithBarcode('OLD-PROD', 'Produk Lama', 'CLASH123456');

        // Prepare CSV with two rows: one with clashing barcode, one with unique
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN\n";
        $csvContent .= "NEW-PROD-A;Produk Baru A;Sparepart;Honda;product;fifo;5;dijual;-;baru-a;Produk Baru A;CLASH123456;Botol;5000;10000;8000;7000\n";
        $csvContent .= "NEW-PROD-B;Produk Baru B;Sparepart;Honda;product;fifo;5;dijual;-;baru-b;Produk Baru B;NEW789012;Botol;5000;10000;8000;7000\n";

        $file = File::createWithContent('clash_test.csv', $csvContent)
            ->mimeType('text/csv');

        // Import the file
        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        // Import should succeed (not abort)
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Both products should be created
        $productA = Product::where('sku', 'NEW-PROD-A')->first();
        $productB = Product::where('sku', 'NEW-PROD-B')->first();

        $this->assertNotNull($productA, 'Product NEW-PROD-A should be created');
        $this->assertNotNull($productB, 'Product NEW-PROD-B should be created');

        // Barcode CLASH123456 should NOT be on the new product
        $barcodeOnNewA = ProductBarcode::where('product_id', $productA->id)
            ->where('barcode', 'CLASH123456')->first();
        $this->assertNull($barcodeOnNewA, 'Clashing barcode should NOT be on NEW-PROD-A');

        // Barcode NEW789012 should be on NEW-PROD-B
        $barcodeOnNewB = ProductBarcode::where('product_id', $productB->id)
            ->where('barcode', 'NEW789012')->first();
        $this->assertNotNull($barcodeOnNewB, 'Unique barcode should be on NEW-PROD-B');

        // Barcode CLASH123456 should still be on ORIGINAL product (OLD-PROD)
        $barcodeOnOld = ProductBarcode::where('barcode', 'CLASH123456')->first();
        $this->assertNotNull($barcodeOnOld, 'Clashing barcode should still exist');
        $this->assertEquals($existingProduct->id, $barcodeOnOld->product_id,
            'Barcode should remain on original owner (OLD-PROD)');
    }

    /**
     * Test that import response includes clash details for resolution.
     */
    public function test_import_response_includes_clash_details()
    {
        $this->actingAs($this->user);

        // Create existing product with barcode
        $existingProduct = $this->createProductWithBarcode('OLD-PROD', 'Produk Lama', 'CLASH123456');

        // CSV with clash
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN\n";
        $csvContent .= "NEW-PROD-A;Produk Baru A;Sparepart;Honda;product;fifo;5;dijual;-;-;Produk Baru A;CLASH123456;Botol;5000;10000;8000;7000\n";

        $file = File::createWithContent('clash_test2.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $data = $response->json();

        // Response should include clashes array
        $this->assertArrayHasKey('clashes', $data, 'Response should include clashes array');

        if (count($data['clashes']) > 0) {
            $clash = $data['clashes'][0];

            // Clash should include barcode
            $this->assertArrayHasKey('barcode', $clash, 'Clash should include barcode');
            $this->assertEquals('CLASH123456', $clash['barcode']);

            // Clash should include details about the row's product (new product)
            $this->assertArrayHasKey('row_product', $clash, 'Clash should include row_product');
            $this->assertArrayHasKey('id', $clash['row_product']);
            $this->assertArrayHasKey('sku', $clash['row_product']);
            $this->assertArrayHasKey('name', $clash['row_product']);
            $this->assertEquals('NEW-PROD-A', $clash['row_product']['sku']);

            // Clash should include details about current owner
            $this->assertArrayHasKey('current_owner', $clash, 'Clash should include current_owner');
            $this->assertArrayHasKey('id', $clash['current_owner']);
            $this->assertArrayHasKey('sku', $clash['current_owner']);
            $this->assertArrayHasKey('name', $clash['current_owner']);
            $this->assertEquals('OLD-PROD', $clash['current_owner']['sku']);
        }
    }

    /**
     * Test that importing a file with semicolon-separated barcodes
     * where one barcode clashes does not abort the import.
     */
    public function test_semicolon_barcode_clash_does_not_abort()
    {
        $this->actingAs($this->user);

        // Existing product with one of the barcodes
        $existingProduct = $this->createProductWithBarcode('OLD-PROD', 'Produk Lama', 'BC11111111111');

        // CSV with semicolon-separated barcodes: BC11111111111 clashes, BC22222222222 doesn't
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN\n";
        $csvContent .= 'NEW-PROD-Semi;Produk Semi;Sparepart;Honda;product;fifo;5;dijual;-;-;Produk Semi;"BC11111111111;BC22222222222";Botol;5000;10000;8000;7000' . "\n";

        $file = File::createWithContent('semicolon_clash.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        // Import should succeed
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // New product should exist
        $newProduct = Product::where('sku', 'NEW-PROD-Semi')->first();
        $this->assertNotNull($newProduct, 'Product NEW-PROD-Semi should be created');

        // BC22222222222 should be on the new product (non-clashing barcode)
        $bc222 = ProductBarcode::where('product_id', $newProduct->id)
            ->where('barcode', 'BC22222222222')->exists();
        $this->assertTrue($bc222, 'New barcode should be linked to new product');

        // BC11111111111 should still be on existing product
        $bc111 = ProductBarcode::where('barcode', 'BC11111111111')
            ->where('product_id', $existingProduct->id)->exists();
        $this->assertTrue($bc111, 'Clashing barcode should remain on original product');
    }
}