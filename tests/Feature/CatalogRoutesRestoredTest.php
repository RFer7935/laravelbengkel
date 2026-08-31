<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/catalog/preview, /api/catalog/pdf, /api/catalog/excel were silently
 * dropped from routes/web.php in commit 57ac8be (23 Jul) during a refactor,
 * leaving admin/catalog.blade.php completely dead (preview never loaded,
 * PDF/Excel buttons did nothing) for ~5 weeks -- this is what the user actually
 * ran into ("kenapa semua tidak bisa di select edit"), not (only) the Tier B
 * misclassification. Restored the routes; this test proves they're really
 * live again (not just registered) and are behind the same role:super_admin
 * restriction as the /admin/catalog page itself, since this data includes
 * per-tier sell prices and (as of the click-to-edit work) can change them.
 */
class CatalogRoutesRestoredTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasirUser;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);

        $unit = Unit::firstOrCreate(['name' => 'Pcs Test'], ['abbreviation' => 'pcs']);
        $brand = Brand::firstOrCreate(['name' => 'BrandCatalog']);
        $category = Category::firstOrCreate(['name' => 'KategoriCatalog']);

        $this->product = Product::create([
            'sku' => 'CAT-001', 'name' => 'Produk Katalog Test',
            'unit_id' => $unit->id, 'base_unit_id' => $unit->id,
            'brand_id' => $brand->id, 'category_id' => $category->id,
            'product_type' => 'product',
            'price_tier_1' => 100000, 'price_tier_2' => 95000,
            'price_tier_3' => 90000, 'price_tier_4' => 85000,
            'is_active' => true,
        ]);
    }

    public function test_preview_returns_real_product_data_for_super_admin()
    {
        $res = $this->actingAs($this->superAdmin)->getJson('/api/catalog/preview?price_tier=1');

        $res->assertOk();
        $res->assertJsonFragment(['sku' => 'CAT-001']);
        $body = $res->json();
        $row = collect($body['products'])->firstWhere('sku', 'CAT-001');
        $this->assertNotNull($row, 'product row missing from preview response');
        $this->assertEquals($this->product->id, $row['id']);
        $this->assertEquals($this->product->category_id, $row['category_id']);
        $this->assertEquals($this->product->brand_id, $row['brand_id']);
        $this->assertEquals(1, $row['price_tier']);
        $this->assertEquals(100000, $row['price']);
    }

    public function test_preview_price_tier_param_selects_the_right_column()
    {
        $res = $this->actingAs($this->superAdmin)->getJson('/api/catalog/preview?price_tier=3');

        $res->assertOk();
        $row = collect($res->json('products'))->firstWhere('sku', 'CAT-001');
        $this->assertEquals(3, $row['price_tier']);
        $this->assertEquals(90000, $row['price']);
    }

    public function test_pdf_download_produces_a_real_pdf_file()
    {
        $res = $this->actingAs($this->superAdmin)->get('/api/catalog/pdf?price_tier=1');

        $res->assertOk();
        $content = $res->getContent();
        $this->assertStringStartsWith('%PDF-', $content, 'response body is not a real PDF (missing %PDF- magic bytes)');
        $this->assertGreaterThan(1000, strlen($content), 'PDF content suspiciously small/empty');
    }

    public function test_excel_download_produces_a_real_xlsx_file()
    {
        $res = $this->actingAs($this->superAdmin)->get('/api/catalog/excel?price_tier=1');

        $res->assertOk();
        $path = $res->getFile()->getPathname();
        $this->assertFileExists($path);
        $handle = fopen($path, 'rb');
        $magic = fread($handle, 4);
        fclose($handle);
        // .xlsx is a zip container -- 'PK\x03\x04' is the zip local-file-header signature.
        $this->assertEquals("PK\x03\x04", $magic, 'response file is not a real xlsx/zip (bad magic bytes)');
        $this->assertGreaterThan(1000, filesize($path), 'xlsx file suspiciously small/empty');
    }

    public function test_click_to_edit_save_round_trips_through_preview()
    {
        // Closes the loop the brief asked about: the click-to-edit code added in
        // a76fc12 (admin/catalog.blade.php) reads category_id/brand_id/price from
        // preview and PUTs back to /api/products/{id} -- confirm that full cycle
        // actually persists and is reflected on the next preview call, now that the
        // preview route is alive again.
        $newCategory = Category::create(['name' => 'KategoriBaru']);

        $this->actingAs($this->superAdmin)->putJson("/api/products/{$this->product->id}", [
            'category_id' => $newCategory->id,
            'price_tier_1' => 120000,
        ])->assertOk();

        $res = $this->actingAs($this->superAdmin)->getJson('/api/catalog/preview?price_tier=1');
        $row = collect($res->json('products'))->firstWhere('sku', 'CAT-001');

        $this->assertEquals($newCategory->id, $row['category_id']);
        $this->assertEquals('KategoriBaru', $row['category']);
        $this->assertEquals(120000, $row['price']);
    }

    public function test_routes_are_restricted_to_super_admin()
    {
        $this->actingAs($this->kasirUser)->getJson('/api/catalog/preview')->assertStatus(403);
        $this->actingAs($this->kasirUser)->get('/api/catalog/pdf')->assertStatus(403);
        $this->actingAs($this->kasirUser)->get('/api/catalog/excel')->assertStatus(403);
    }

    public function test_guest_is_rejected()
    {
        // Unauthenticated requests fail at the outer 'auth' middleware (this route is
        // nested inside Route::middleware(['auth'])) before ever reaching 'role', so
        // this is 401 (unauthenticated), not 403 (authenticated but forbidden).
        $this->getJson('/api/catalog/preview')->assertStatus(401);
    }
}
