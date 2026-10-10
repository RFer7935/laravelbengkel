<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class K16bProductSaveTest extends TestCase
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
    }

    private function makeProductData(): array
    {
        return [
            'name' => 'Produk Test',
            'sku' => 'SKU-TEST-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'Honda'])->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 50000,
            'price_tier_2' => 55000,
            'price_tier_3' => 60000,
            'price_tier_4' => 45000,
        ];
    }

    public function test_create_product_with_image_and_booleans_and_specification(): void
    {
        $this->actingAs($this->user);

        $data = $this->makeProductData();
        $data['is_flagged_for_alert'] = '1';
        $data['is_original'] = '1';
        $data['specification'] = 'Spesifikasi detail produk';
        $data['barcodes'] = ['BARCODE-001'];
        $data['image'] = UploadedFile::fake()->image('product.jpg');

        $response = $this->postJson('/api/products', $data);

        $response->assertStatus(201);

        $product = Product::where('sku', $data['sku'])->first();
        $this->assertNotNull($product);
        $this->assertTrue((bool) $product->is_flagged_for_alert, 'is_flagged_for_alert should be true');
        $this->assertEquals('Spesifikasi detail produk', $product->specification, 'specification should be saved');
    }

    public function test_update_without_barcodes_key_keeps_all_barcodes(): void
    {
        $this->actingAs($this->user);

        $product = Product::create(array_merge($this->makeProductData(), [
            'name' => 'Produk Multi-Barcode',
            'sku' => 'SKU-MULTI',
        ]));

        // Create 3 barcodes
        $product->barcodes()->create(['barcode' => 'BARCODE-A']);
        $product->barcodes()->create(['barcode' => 'BARCODE-B']);
        $product->barcodes()->create(['barcode' => 'BARCODE-C']);

        $this->assertCount(3, $product->barcodes()->get());

        // Update WITHOUT sending barcodes key — should keep all 3
        $response = $this->putJson('/api/products/' . $product->id, [
            'name' => 'Produk Multi-Barcode Updated',
        ]);

        $response->assertStatus(200);
        $product->refresh();
        $this->assertCount(3, $product->barcodes()->get(), 'All 3 barcodes should be preserved when barcodes key is absent');
        $this->assertEquals('BARCODE-A', $product->barcodes()->get()[0]->barcode);
        $this->assertEquals('BARCODE-B', $product->barcodes()->get()[1]->barcode);
        $this->assertEquals('BARCODE-C', $product->barcodes()->get()[2]->barcode);
    }

    public function test_create_product_with_multiple_barcodes_array(): void
    {
        $this->actingAs($this->user);

        $data = $this->makeProductData();
        $data['barcodes'] = ['BARCODE-A', 'BARCODE-B', 'BARCODE-C'];

        $response = $this->postJson('/api/products', $data);

        $response->assertStatus(201);

        $product = Product::where('sku', $data['sku'])->first();
        $this->assertNotNull($product, 'Product should be created');

        $barcodes = $product->barcodes()->get();
        $this->assertCount(3, $barcodes, 'Should have 3 barcodes created');
        $this->assertEquals('BARCODE-A', $barcodes[0]->barcode);
        $this->assertEquals('BARCODE-B', $barcodes[1]->barcode);
        $this->assertEquals('BARCODE-C', $barcodes[2]->barcode);
    }
}
