<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use Database\Seeders\RoleSeeder;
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
        $this->seed(RoleSeeder::class);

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

        // Create lookup data needed for product creation
        \App\Models\Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        \App\Models\Brand::create(['name' => 'Honda']);
        \App\Models\Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    /**
     * C7/D9: Import with 4-price row verifies correct tier mapping.
     * HARGA MODAL = hpp reference, HARGA JUAL → T1 & T2 (no HARGA BENGKEL), HARGA LANGGANAN → T3 & T4; HET is not a selling tier.
     *
     * Uses OLD header labels (HARGA MODAL (T1), HARGA HET (T2), etc.) which must
     * be accepted for backward compat.
     *
     * Expected after fix:
     *   hpp = 30000, T1 = 50000, T2 = 48000, T3 = 45000, T4 = 45000
     * Current (buggy) behavior: hpp not set, T1=30000(cost), T2=50000, T3=48000, T4=45000
     */
    public function test_import_4_price_row_maps_correct_tiers()
    {
        $this->actingAs($this->user);

        // CSV with old labels: HARGA MODAL=30000, HARGA HET=50000, HARGA JUAL=48000, HARGA LANGGANAN=45000
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (T1);HARGA HET (T2);HARGA JUAL (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "PROD-TIER;Oli Mesin;Sparepart;Honda;Oli Mesin Honda;1234567890001;30000;50000;48000;45000\n";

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

        // HARGA MODAL=30000 → hpp (reference cost, NOT a selling tier)
        $this->assertEquals(30000, (float) $product->hpp, 'hpp should be from HARGA MODAL (reference cost)');

        // HARGA JUAL=48000 → price_tier_1 (konsumen umum); HET 50000 bukan harga jual
        $this->assertEquals(48000, (float) $product->price_tier_1, 'price_tier_1 should be from HARGA JUAL');

        // Tanpa kolom HARGA BENGKEL → price_tier_2 ikut HARGA JUAL
        $this->assertEquals(48000, (float) $product->price_tier_2, 'price_tier_2 should fall back to HARGA JUAL');

        // HARGA LANGGANAN=45000 → price_tier_3 AND price_tier_4
        $this->assertEquals(45000, (float) $product->price_tier_3, 'price_tier_3 should be from HARGA LANGGANAN');
        $this->assertEquals(45000, (float) $product->price_tier_4, 'price_tier_4 should be from HARGA LANGGANAN');

        // Verify product_detail created with same tier mapping
        $detail = ProductDetail::where('product_id', $product->id)->first();
        $this->assertNotNull($detail, 'Product detail should be created');
        $this->assertEquals(48000, (float) $detail->price_tier_1, 'detail price_tier_1 should be from HARGA JUAL');
        $this->assertEquals(48000, (float) $detail->price_tier_2, 'detail price_tier_2 should be from HARGA JUAL');
        $this->assertEquals(45000, (float) $detail->price_tier_3, 'detail price_tier_3 should be from HARGA LANGGANAN');
        $this->assertEquals(45000, (float) $detail->price_tier_4, 'detail price_tier_4 should be from HARGA LANGGANAN');

        // Barcode created
        $barcode = ProductBarcode::where('product_id', $product->id)->first();
        $this->assertNotNull($barcode);
        $this->assertEquals('1234567890001', $barcode->barcode);
    }

    /**
     * C7: New header labels should also be accepted (HARGA MODAL (ACUAN HPP),
     * HARGA HET (T1), HARGA JUAL (T2), HARGA LANGGANAN (T3)/(T4)).
     */
    public function test_import_accepts_new_header_labels()
    {
        $this->actingAs($this->user);

        // CSV with NEW header labels
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (ACUAN HPP);HARGA HET (T1);HARGA JUAL (T2);HARGA LANGGANAN (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "PROD-NEW;New Label Test;Sparepart;Honda;New Label Test;BARCODE789;30000;50000;48000;45000;45000\n";

        $file = File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $product = Product::where('sku', 'PROD-NEW')->first();
        $this->assertNotNull($product);

        $this->assertEquals(30000, (float) $product->hpp);
        $this->assertEquals(48000, (float) $product->price_tier_1);
        $this->assertEquals(48000, (float) $product->price_tier_2);
        $this->assertEquals(45000, (float) $product->price_tier_3);
        $this->assertEquals(45000, (float) $product->price_tier_4);
    }

    /**
     * C27: Product created via POST /api/products without is_flagged_for_alert
     * should default to true (alert enabled for low stock).
     */
    public function test_product_created_without_alert_flag_defaults_to_true()
    {
        $this->actingAs($this->user);

        $category = \App\Models\Category::first();
        $unit = \App\Models\Unit::first();

        $response = $this->postJson('/api/products', [
            'name' => 'Alert Test Product',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
            // Note: is_flagged_for_alert is NOT specified
        ]);

        $response->assertStatus(201);

        $product = Product::where('name', 'Alert Test Product')->first();
        $this->assertNotNull($product, 'Product should be created');

        // C27: should be true by default
        $this->assertTrue($product->is_flagged_for_alert == true,
            'is_flagged_for_alert should default to true for new products');
    }

    /**
     * C27: When is_flagged_for_alert is explicitly false, it should be stored as false.
     */
    public function test_product_created_with_alert_false_stores_false()
    {
        $this->actingAs($this->user);

        $category = \App\Models\Category::first();
        $unit = \App\Models\Unit::first();

        $response = $this->postJson('/api/products', [
            'name' => 'Alert Off Product',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
            'is_flagged_for_alert' => false,
        ]);

        $response->assertStatus(201);

        $product = Product::where('name', 'Alert Off Product')->first();
        $this->assertNotNull($product);
        $this->assertTrue($product->is_flagged_for_alert == false,
            'is_flagged_for_alert should be false when explicitly set');
    }

    /**
     * C7/D9: Import UPDATE for existing product verifies tier mapping is correct.
     * Existing product should have its hpp and tiers updated from import values.
     */
    public function test_import_updates_existing_product_with_correct_tier_mapping()
    {
        $this->actingAs($this->user);

        // First, create a product with old values
        $existingProduct = Product::create([
            'sku' => 'PROD-EXISTING',
            'name' => 'Existing Product',
            'category_id' => \App\Models\Category::first()->id,
            'brand_id' => \App\Models\Brand::first()->id,
            'base_unit_id' => \App\Models\Unit::first()->id,
            'product_type' => 'product',
            'hpp_method' => 'fifo',
            'is_sellable' => true,
            'price_tier_1' => 10000, // old values
            'price_tier_2' => 9000,
            'price_tier_3' => 8000,
            'price_tier_4' => 7000,
        ]);
        // Set hpp via mutator
        $existingProduct->hpp = 8000;
        $existingProduct->save();

        // Import with NEW values: HARGA MODAL=20000, HARGA HET=40000, HARGA JUAL=35000, HARGA LANGGANAN=30000
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (T1);HARGA HET (T2);HARGA JUAL (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "PROD-EXISTING;Existing Product;Sparepart;Honda;Existing Prod;1111111111111;20000;40000;35000;30000\n";

        $file = File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $product = Product::where('sku', 'PROD-EXISTING')->first();
        $this->assertNotNull($product);

        // Verify UPDATED tier values
        $this->assertEquals(20000, (float) $product->hpp, 'hpp should be updated from HARGA MODAL');
        $this->assertEquals(35000, (float) $product->price_tier_1, 'price_tier_1 should be updated from HARGA JUAL');
        // K215: produk lama, kolom bengkel/dealer tidak ada di file = harga tersimpan tidak diubah
        $this->assertEquals(9000, (float) $product->price_tier_2, 'price_tier_2 unchanged');
        $this->assertEquals(30000, (float) $product->price_tier_3, 'price_tier_3 should be updated from HARGA LANGGANAN');
        $this->assertEquals(7000, (float) $product->price_tier_4, 'price_tier_4 unchanged');
    }

    /**
     * E2-18: HARGA DEALER column → Tier 4.
     * When HARGA DEALER is present, tier_4 = HARGA DEALER (not HARGA LANGGANAN).
     * When absent, tier_4 = HARGA LANGGANAN (backward compat).
     */
    public function test_import_harga_dealer_maps_to_tier4()
    {
        $this->actingAs($this->user);

        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (ACUAN HPP);HARGA HET (T1);HARGA JUAL (T2);HARGA LANGGANAN (T3);HARGA DEALER (T4)\n";
        $csvContent .= "PROD-DEALER;Dealer Tier Test;Sparepart;Honda;Dealer Tier;BARCODE-DEALER;20000;50000;40000;30000;55000\n";

        $file = File::createWithContent('products_dealer.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $product = Product::where('sku', 'PROD-DEALER')->first();
        $this->assertNotNull($product);

        $this->assertEquals(40000, (float) $product->price_tier_1, 'T1 from HARGA JUAL');
        $this->assertEquals(40000, (float) $product->price_tier_2, 'T2 from HARGA JUAL');
        $this->assertEquals(30000, (float) $product->price_tier_3, 'T3 from HARGA LANGGANAN');
        $this->assertEquals(55000, (float) $product->price_tier_4, 'T4 should be HARGA DEALER (55000), not HARGA LANGGANAN (30000)');
    }

    /**
     * E2-18: Without HARGA DEALER, tier_4 falls back to HARGA LANGGANAN.
     */
    public function test_import_without_harga_dealer_falls_back_to_langganan()
    {
        $this->actingAs($this->user);

        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (ACUAN HPP);HARGA HET (T1);HARGA JUAL (T2);HARGA LANGGANAN (T3)\n";
        $csvContent .= "PROD-NODEALER;No Dealer Column;Sparepart;Honda;No Dealer;BARCODE-NODEALER;20000;50000;40000;35000\n";

        $file = File::createWithContent('products_nodealer.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $product = Product::where('sku', 'PROD-NODEALER')->first();
        $this->assertNotNull($product);

        $this->assertEquals(35000, (float) $product->price_tier_3, 'T3 from HARGA LANGGANAN');
        $this->assertEquals(35000, (float) $product->price_tier_4, 'T4 should fall back to HARGA LANGGANAN when HARGA DEALER absent');
    }

    /** Data Koko: HET di bawah HARGA JUAL, kolom HARGA BENGKEL opsional, tier kosong tak boleh jadi Rp 0. */
    public function test_jual_is_consumer_price_and_blank_tiers_fall_back(): void
    {
        $this->actingAs($this->user);

        $csv = "KODE ITEM;NAMA ITEM;JENIS;JUDUL ITEM;BARCODE;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN\n"
            . "PROD-KOKO;Handgrip;Sparepart;Handgrip;BC-KOKO;26400;33000;50000;\n"
            . "PROD-BKL;Handgrip B;Sparepart;Handgrip B;BC-BKL;26400;33000;50000;45000\n";
        $csvB = "KODE ITEM;NAMA ITEM;JENIS;JUDUL ITEM;BARCODE;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA BENGKEL;HARGA LANGGANAN;HARGA DEALER\n"
            . "PROD-T2;Handgrip C;Sparepart;Handgrip C;BC-T2;26400;33000;50000;47000;45000;\n";

        foreach ([$csv, $csvB] as $c) {
            $this->postJson('/api/warehouse/import-excel', ['file' => File::createWithContent('k.csv', $c)->mimeType('text/csv')])->assertOk();
        }

        $tiers = fn ($sku) => array_map('floatval', Product::where('sku', $sku)->first()->only('price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4'));
        $this->assertSame([50000.0, 50000.0, 50000.0, 50000.0], array_values($tiers('PROD-KOKO')));
        $this->assertSame([50000.0, 50000.0, 45000.0, 45000.0], array_values($tiers('PROD-BKL')));
        $this->assertSame([50000.0, 47000.0, 45000.0, 45000.0], array_values($tiers('PROD-T2')));
        $this->assertEquals(26400, (float) Product::where('sku', 'PROD-KOKO')->first()->hpp);
    }
}
