<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Category;
use App\Models\Unit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * E3: Multi-barcode CRUD from master catalog.
 * Tests: listing, adding, editing, deleting barcodes with global uniqueness validation.
 */
class ProductBarcodeCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed roles and permissions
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
        $this->category = Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        $this->brand = \App\Models\Brand::create(['name' => 'Honda']);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    /**
     * Create a product with an initial barcode for testing.
     */
    protected function createProductWithBarcode(string $sku, string $name, string $barcode): Product
    {
        $product = Product::create([
            'sku' => $sku,
            'name' => $name,
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
        ]);

        $product->barcodes()->create(['barcode' => $barcode]);
        $product->load('barcodes');

        return $product;
    }

    #[Test]
    public function listing_a_product_barcode_returns_all_of_them()
    {
        $this->actingAs($this->user);

        $product = $this->createProductWithBarcode('SKU-TEST-001', 'Produk Test', '1111111111111');
        $product->barcodes()->create(['barcode' => '2222222222222']);

        $response = $this->getJson("/api/products/{$product->id}/barcodes");

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.barcode', '1111111111111');
        $response->assertJsonPath('data.1.barcode', '2222222222222');
    }

    #[Test]
    public function adding_a_second_barcode_succeeds()
    {
        $this->actingAs($this->user);

        $product = $this->createProductWithBarcode('SKU-TEST-002', 'Produk Test 2', '3333333333333');

        $response = $this->postJson("/api/products/{$product->id}/barcodes", [
            'barcode' => '4444444444444',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.barcode', '4444444444444');

        $this->assertDatabaseHas('product_barcodes', ['barcode' => '4444444444444', 'product_id' => $product->id]);
    }

    #[Test]
    public function adding_a_barcode_that_exists_for_another_product_is_rejected_with_indonesian_message()
    {
        $this->actingAs($this->user);

        // Product A has barcode 5555555555555
        $productA = $this->createProductWithBarcode('SKU-A', 'Produk A', '5555555555555');

        // Product B doesn't have any barcode yet
        $productB = Product::create([
            'sku' => 'SKU-B',
            'name' => 'Produk B',
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
        ]);

        // Try to add barcode 5555555555555 to Product B - should fail
        $response = $this->postJson("/api/products/{$productB->id}/barcodes", [
            'barcode' => '5555555555555',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Barcode sudah dipakai oleh produk lain.');

        // Ensure the barcode was NOT added to Product B
        $this->assertDatabaseMissing('product_barcodes', [
            'barcode' => '5555555555555',
            'product_id' => $productB->id,
        ]);

        // Product A still has the barcode
        $this->assertDatabaseHas('product_barcodes', [
            'barcode' => '5555555555555',
            'product_id' => $productA->id,
        ]);
    }

    #[Test]
    public function editing_barcode_number_2_works()
    {
        $this->actingAs($this->user);

        $product = $this->createProductWithBarcode('SKU-TEST-003', 'Produk Test 3', '6666666666666');
        $barcode2 = $product->barcodes()->create(['barcode' => '7777777777777']);

        $response = $this->putJson("/api/products/{$product->id}/barcodes/{$barcode2->id}", [
            'barcode' => '8888888888888',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.barcode', '8888888888888');

        $this->assertDatabaseHas('product_barcodes', ['id' => $barcode2->id, 'barcode' => '8888888888888']);
        $this->assertDatabaseMissing('product_barcodes', ['id' => $barcode2->id, 'barcode' => '7777777777777']);
    }

    #[Test]
    public function deleting_barcode_number_2_works()
    {
        $this->actingAs($this->user);

        $product = $this->createProductWithBarcode('SKU-TEST-004', 'Produk Test 4', '9999999999999');
        $barcode2 = $product->barcodes()->create(['barcode' => '1010101010101']);

        $response = $this->deleteJson("/api/products/{$product->id}/barcodes/{$barcode2->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('message', 'Barcode berhasil dihapus');

        $this->assertDatabaseMissing('product_barcodes', ['id' => $barcode2->id]);
    }

    #[Test]
    public function deleting_the_last_remaining_barcode_is_rejected()
    {
        $this->actingAs($this->user);

        $product = $this->createProductWithBarcode('SKU-TEST-005', 'Produk Test 5', '1212121212121');
        $barcode = $product->barcodes()->first();

        $response = $this->deleteJson("/api/products/{$product->id}/barcodes/{$barcode->id}");

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Tidak dapat menghapus barcode terakhir.');

        $this->assertDatabaseHas('product_barcodes', ['id' => $barcode->id]);
    }
}