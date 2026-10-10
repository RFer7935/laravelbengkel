<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Brand;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K16bBarcodeClashTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Unit $pcs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();

        $adminRole = Role::firstOrCreate(
            ['name' => 'super_admin'],
            ['label' => 'Super Admin']
        );
        $this->user->role_id = $adminRole->id;
        $this->user->save();

        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    private function makeProduct(string $sku, string $name): Product
    {
        return Product::create([
            'sku' => $sku,
            'name' => $name,
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'Honda'])->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
        ]);
    }

    private function makeProductWithDetail(string $sku, string $name): Product
    {
        $product = $this->makeProduct($sku, $name);
        \App\Models\ProductDetail::create([
            'product_id' => $product->id,
            'is_default' => true,
            'title' => 'Utama',
            'price_tier_1' => 10000,
        ]);
        return $product;
    }

    public function test_resolve_barcode_clash_move_to_new_product(): void
    {
        $this->actingAs($this->user);

        $oldProduct = $this->makeProductWithDetail('SKU-OLD', 'Produk Lama');
        $newProduct = $this->makeProductWithDetail('SKU-NEW', 'Produk Baru');

        $detail = \App\Models\ProductDetail::where('product_id', $newProduct->id)->first();

        $barcode = ProductBarcode::create([
            'product_id' => $oldProduct->id,
            'barcode' => 'BARCODE-CLASH-001',
        ]);

        $response = $this->postJson('/api/warehouse/import-excel-clashes', [
            'choices' => [
                [
                    'barcode' => 'BARCODE-CLASH-001',
                    'choice' => 'move_new',
                    'row_product_id' => $newProduct->id,
                    'row_product_detail_id' => $detail->id,
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $barcode->refresh();
        $this->assertEquals($newProduct->id, $barcode->product_id, 'Barcode should be moved to new product');
        $this->assertEquals($detail->id, $barcode->product_detail_id, 'Barcode detail should be set to new product detail');
    }

    public function test_resolve_barcode_clash_keep_on_old_product(): void
    {
        $this->actingAs($this->user);

        $oldProduct = $this->makeProductWithDetail('SKU-OLD2', 'Produk Lama 2');
        $otherProduct = $this->makeProductWithDetail('SKU-OTHER', 'Produk Lain');

        $detail = \App\Models\ProductDetail::where('product_id', $otherProduct->id)->first();

        $barcode = ProductBarcode::create([
            'product_id' => $oldProduct->id,
            'barcode' => 'BARCODE-CLASH-002',
        ]);

        $response = $this->postJson('/api/warehouse/import-excel-clashes', [
            'choices' => [
                [
                    'barcode' => 'BARCODE-CLASH-002',
                    'choice' => 'keep_old',
                    'row_product_id' => $otherProduct->id,
                    'row_product_detail_id' => $detail->id,
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $barcode->refresh();
        $this->assertEquals($oldProduct->id, $barcode->product_id, 'Barcode should stay on old product');
    }
}
