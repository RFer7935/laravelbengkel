<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\ProductDetail as ProductDetailModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/**
 * Tests for Excel import: B3 master-data import tier mapping.
 * tests dir .gitignored; git add -f required.
 */
class ImportMasterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed roles
        $this->seed(\Database\Seeders\RoleSeeder::class);

        // Create super_admin user for API testing
        $adminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = \App\Models\User::create([
            'name' => 'Test Admin',
            'username' => 'test_admin',
            'email' => 'test@test.local',
            'password' => bcrypt('password123'),
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);
    }

    /**
     * C7/D9: Import with 4-price row verifies correct tier mapping.
     * HARGA MODAL = hpp reference, HARGA HET → T1, HARGA JUAL → T2, HARGA LANGGANAN → T3 & T4.
     */
    public function test_import_4_price_row_maps_correct_tiers()
    {
        $this->actingAs($this->user);

        // Create test user to get logged in state
        $this->assertNotNull($this->user);

        // CSV with new header labels (HARGA MODAL (ACUAN HPP), HARGA HET (T1), HARGA JUAL (T2), HARGA LANGGANAN (T3) & (T4))
        // Prices: HARGA MODAL=30000, HARGA HET=50000, HARGA JUAL=48000, HARGA LANGGANAN=45000
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (ACUAN HPP);HARGA HET (T1);HARGA JUAL (T2);HARGA LANGGANAN (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "PROD-TEST;Test Product;Sparepart;BrandX;Test Product Variant;BARCODE123;30000;50000;48000;45000;45000\n";

        $file = File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel-preview', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Check preview mapping
        $rows = $response->json('rows');
        $this->assertCount(1, $rows);
        $this->assertEquals(30000, $rows[0]['hpp']); // HARGA MODAL → hpp reference
        $this->assertEquals(50000, $rows[0]['harga_het']); // HARGA HET → T1
        $this->assertEquals(48000, $rows[0]['harga_jual']); // HARGA JUAL → T2
        $this->assertEquals(45000, $rows[0]['harga_langganan']); // HARGA LANGGANAN → T3/T4
    }

    /**
     * Import creates product with correct price tier mapping.
     */
    public function test_import_creates_product_with_correct_tier_mapping()
    {
        $this->actingAs($this->user);

        // CSV with new header labels
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (ACUAN HPP);HARGA HET (T1);HARGA JUAL (T2);HARGA LANGGANAN (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "PROD-TIER;Oli Mesin;Sparepart;Honda;Oli Mesin Honda;1234567890001;30000;50000;48000;45000;45000\n";

        $file = File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Verify product created with correct tier values
        $product = Product::where('sku', 'PROD-TIER')->first();
        $this->assertNotNull($product, 'Product should be created');

        // Check HPP (reference cost from HARGA MODAL)
        $this->assertEquals(30000, (float) $product->hpp);

        // Check price tiers:
        // HARGA HET=50000 → price_tier_1
        // HARGA JUAL=48000 → price_tier_2
        // HARGA LANGGANAN=45000 → price_tier_3 AND price_tier_4
        $this->assertEquals(50000, (float) $product->price_tier_1);
        $this->assertEquals(48000, (float) $product->price_tier_2);
        $this->assertEquals(45000, (float) $product->price_tier_3);
        $this->assertEquals(45000, (float) $product->price_tier_4);

        // Verify product_detail created with same tier mapping
        $detail = ProductDetail::where('product_id', $product->id)->first();
        $this->assertNotNull($detail, 'Product detail should be created');
        $this->assertEquals(50000, (float) $detail->price_tier_1);
        $this->assertEquals(48000, (float) $detail->price_tier_2);
        $this->assertEquals(45000, (float) $detail->price_tier_3);
        $this->assertEquals(45000, (float) $detail->price_tier_4);

        // Barcode created
        $barcode = ProductBarcode::where('product_id', $product->id)->first();
        $this->assertNotNull($barcode);
        $this->assertEquals('1234567890001', $barcode->barcode);
    }

    /**
     * Backward compatibility: Accept old labels (HARGA MODAL (T1), HARGA HET (T2), etc.)
     * which should be treated the same as new labels.
     */
    public function test_import_accepts_old_header_labels()
    {
        $this->actingAs($this->user);

        // CSV with OLD header labels
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (T1);HARGA HET (T2);HARGA JUAL (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "PROD-OLD;Sparepart Test;Sparepart;BrandY;Sparepart Test;BARCODE456;25000;45000;42000;40000\n";

        $file = File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $product = Product::where('sku', 'PROD-OLD')->first();
        $this->assertNotNull($product);

        // Same expected mappings: HARGA MODAL=25000 → hpp, HARGA HET=45000 → T1, etc.
        $this->assertEquals(25000, (float) $product->hpp);
        $this->assertEquals(45000, (float) $product->price_tier_1);
        $this->assertEquals(42000, (float) $product->price_tier_2);
        $this->assertEquals(40000, (float) $product->price_tier_3);
        $this->assertEquals(40000, (float) $product->price_tier_4);
    }
}