<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Sale;
use App\Models\User;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Employee;
use App\Models\Role;
use Database\Seeders\RoleSeeder;

class BarcodeSameProductDuplicateTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected User $user;
    protected Product $product1;
    protected Product $product2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $gudangRole = Role::where('name', 'gudang')->first();
        $this->user = User::factory()->create(['role_id' => $gudangRole->id]);
        $this->actingAs($this->user);

        $entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $supplier = Supplier::firstOrCreate(['name' => 'Supplier Test']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs Test'], ['abbreviation' => 'pcs']);
        $brand = Brand::firstOrCreate(['name' => 'BrandA']);
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);

        $this->product1 = Product::create([
            'name' => 'Produk 1', 'sku' => 'SKU-P1', 'unit_id' => $unit->id,
            'base_unit_id' => $unit->id, 'brand_id' => $brand->id, 'category_id' => $cat->id,
            'entity_id' => $entity->id, 'selling_price' => 100000, 'purchase_price' => 80000,
            'is_active' => true, 'price_tier_1' => 100000,
            'price_tier_2' => 100000, 'price_tier_3' => 100000, 'price_tier_4' => 100000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);

        $this->product2 = Product::create([
            'name' => 'Produk 2', 'sku' => 'SKU-P2', 'unit_id' => $unit->id,
            'base_unit_id' => $unit->id, 'brand_id' => $brand->id, 'category_id' => $cat->id,
            'entity_id' => $entity->id, 'selling_price' => 100000, 'purchase_price' => 80000,
            'is_active' => true, 'price_tier_1' => 100000,
            'price_tier_2' => 100000, 'price_tier_3' => 100000, 'price_tier_4' => 100000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);

        // Add a barcode to product2 first (for other-product test)
        ProductBarcode::create([
            'product_id' => $this->product2->id,
            'barcode' => 'BARCODE-EXISTING',
        ]);
    }

    public function test_post_duplicate_barcode_same_product_returns_422(): void
    {
        // First barcode on product1 succeeds
        $res = $this->postJson("/api/products/{$this->product1->id}/barcodes", [
            'barcode' => 'SAME-BARCODE',
        ]);
        $res->assertCreated();

        // Second add of same barcode on same product should return 422, not 500
        $res = $this->postJson("/api/products/{$this->product1->id}/barcodes", [
            'barcode' => 'SAME-BARCODE',
        ]);
        $res->assertStatus(422);
        $res->assertJson(['message' => 'Barcode sudah terdaftar pada produk ini.']);
        $this->assertStringNotContainsString('SQLSTATE', $res->content());
    }

    public function test_post_barcode_on_other_product_returns_422(): void
    {
        $res = $this->postJson("/api/products/{$this->product1->id}/barcodes", [
            'barcode' => 'BARCODE-EXISTING',
        ]);
        $res->assertStatus(422);
        $res->assertJson(['message' => 'Barcode sudah dipakai oleh produk lain.']);
    }

    public function test_put_rename_to_same_product_existing_barcode_returns_422(): void
    {
        $bc1 = ProductBarcode::create([
            'product_id' => $this->product1->id,
            'barcode' => 'PROD1-BC-1',
        ]);
        $bc2 = ProductBarcode::create([
            'product_id' => $this->product1->id,
            'barcode' => 'PROD1-BC-2',
        ]);

        // Rename bc2 to bc1's barcode — same product duplicate
        $res = $this->putJson("/api/products/{$this->product1->id}/barcodes/{$bc2->id}", [
            'barcode' => 'PROD1-BC-1',
        ]);
        $res->assertStatus(422);
        $res->assertJson(['message' => 'Barcode sudah terdaftar pada produk ini.']);
        $this->assertStringNotContainsString('SQLSTATE', $res->content());
    }

    public function test_put_rename_to_other_product_barcode_returns_422(): void
    {
        $bc = ProductBarcode::firstOrCreate([
            'product_id' => $this->product1->id,
            'barcode' => 'PROD1-BC-1',
        ]);

        // Rename product1's barcode to product2's barcode
        $res = $this->putJson("/api/products/{$this->product1->id}/barcodes/{$bc->id}", [
            'barcode' => 'BARCODE-EXISTING',
        ]);
        $res->assertStatus(422);
        $res->assertJson(['message' => 'Barcode sudah dipakai oleh produk lain.']);
    }

    public function test_happy_paths_still_work(): void
    {
        // POST a new barcode
        $res = $this->postJson("/api/products/{$this->product1->id}/barcodes", [
            'barcode' => 'NEW-BARCODE-1',
        ]);
        $res->assertCreated();

        // PUT rename to a unique barcode
        $bc = ProductBarcode::where('barcode', 'NEW-BARCODE-1')->first();
        $res = $this->putJson("/api/products/{$this->product1->id}/barcodes/{$bc->id}", [
            'barcode' => 'RENAMED-BARCODE',
        ]);
        $res->assertStatus(200);
    }

    public function test_kasir_cannot_write_barcodes(): void
    {
        // kasir lacks module_master_data permission → barcode writes forbidden (403)
        $kasirRole = Role::where('name', 'kasir')->first();
        $kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);

        $res = $this->actingAs($kasirUser)
            ->postJson("/api/products/{$this->product1->id}/barcodes", [
                'barcode' => 'KASIR-BARCODE',
            ]);

        $res->assertStatus(403);
    }
}
