<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K25BarcodeColumnTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Product $multi;
    protected Product $noBarcode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $unit = Unit::firstOrCreate(['name' => 'P'], ['abbreviation' => 'pcs']);
        $brand = Brand::firstOrCreate(['name' => 'B']);
        $cat = Category::firstOrCreate(['name' => 'C']);
        $base = ['unit_id' => $unit->id, 'base_unit_id' => $unit->id, 'brand_id' => $brand->id, 'category_id' => $cat->id, 'product_type' => 'product', 'price_tier_1' => 10000, 'is_active' => true];

        $this->multi = Product::create(['sku' => 'K25-MULTI', 'name' => 'Multi Barcode'] + $base);
        ProductBarcode::create(['product_id' => $this->multi->id, 'barcode' => 'AAA']);
        ProductBarcode::create(['product_id' => $this->multi->id, 'barcode' => 'BBB']);

        $this->noBarcode = Product::create(['sku' => 'K25-NOBC', 'name' => 'No Barcode'] + $base);
    }

    public function test_catalog_preview_barcode_field(): void
    {
        $rows = $this->actingAs($this->admin)->getJson('/api/catalog/preview?price_tier=1')->assertOk()->json('products');
        $this->assertEquals('AAA; BBB', collect($rows)->firstWhere('sku', 'K25-MULTI')['barcode']);
        $this->assertEquals('', collect($rows)->firstWhere('sku', 'K25-NOBC')['barcode']);
    }

    public function test_stock_report_barcode_field(): void
    {
        $rows = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-report')->assertOk()->json('products');
        $this->assertEquals('AAA; BBB', collect($rows)->firstWhere('sku', 'K25-MULTI')['barcode']);
        $this->assertEquals('', collect($rows)->firstWhere('sku', 'K25-NOBC')['barcode']);
    }

    public function test_catalog_pdf_has_barcode_header(): void
    {
        // Need at least 1 product to render the table (thead is inside @foreach loop)
        $html = view('exports.catalog-pdf', [
            'products' => collect([['sku' => 'TEST-SKU', 'name' => 'Test Product', 'barcode' => 'TEST-BC', 'brand' => '-', 'unit' => 'Pcs', 'price' => 10000, 'stock' => 5]]),
            'price_tier' => 1, 'bengkel_name' => 'T',
            'bengkel_address' => '', 'bengkel_phone' => '',
            'filters' => [], 'generated_at' => 'now',
        ])->render();

        $this->assertStringContainsString('>SKU<', $html);
        $this->assertStringContainsString('>Barcode<', $html);
        $this->assertStringContainsString('>Nama Produk<', $html);
    }

    public function test_admin_catalog_has_barcode_th_after_sku(): void
    {
        $body = $this->actingAs($this->admin)->get('/admin/catalog')->assertOk()->getContent();
        $this->assertTrue((bool) preg_match('/<th[^>]*data-field="sku"[^>]*>SKU<\/th>\s*<th[^>]*data-readonly[^>]*>Barcode<\/th>/s', $body));
    }
}
