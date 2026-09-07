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

class CatalogSearchTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Unit $unit;
    protected Brand $brand;
    protected Category $categoryA;
    protected Category $categoryB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $this->admin = User::factory()->create(['role_id' => $superAdminRole->id]);

        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $this->brand = Brand::create(['name' => 'Generic']);
        $this->categoryA = Category::create(['name' => 'Jaket']);
        $this->categoryB = Category::create(['name' => 'Helm']);
    }

    private function createProduct(string $name, string $sku, Category $category): Product
    {
        return Product::create([
            'sku'         => $sku,
            'name'        => $name,
            'category_id' => $category->id,
            'base_unit_id'=> $this->unit->id,
            'brand_id'    => $this->brand->id,
            'price_tier_1'=> 10000,
            'search_text' => $name . ' ' . $sku,
        ]);
    }

    /**
     * Pencarian cocok (nama maupun SKU) harus memfilter preview katalog.
     */
    public function test_search_matches_name_and_sku(): void
    {
        $this->createProduct('Jaket Kulit', 'JK-001', $this->categoryA);
        $this->createProduct('Helm Full Face', 'HF-001', $this->categoryB);

        // by name (LIKE fallback; fulltext only runs on mysql)
        $byName = $this->actingAs($this->admin)
            ->get('/api/catalog/preview?q=jaket&price_tier=1')
            ->assertStatus(200)
            ->json('products');
        $this->assertCount(1, $byName);
        $this->assertSame('JK-001', $byName[0]['sku']);

        // by SKU
        $bySku = $this->actingAs($this->admin)
            ->get('/api/catalog/preview?q=JK-001&price_tier=1')
            ->assertStatus(200)
            ->json('products');
        $this->assertCount(1, $bySku);
        $this->assertSame('Jaket Kulit', $bySku[0]['name']);
    }

    /**
     * Pencarian tidak cocok kembali nol produk.
     */
    public function test_search_no_match_returns_empty(): void
    {
        $this->createProduct('Jaket Kulit', 'JK-001', $this->categoryA);
        $this->createProduct('Helm Full Face', 'HF-001', $this->categoryB);

        $products = $this->actingAs($this->admin)
            ->get('/api/catalog/preview?q=xyznope&price_tier=1')
            ->assertStatus(200)
            ->json('products');

        $this->assertCount(0, $products);
        $this->assertSame(0, $this->actingAs($this->admin)
            ->get('/api/catalog/preview?q=xyznope&price_tier=1')->json('total'));
    }

    /**
     * Tanpa parameter q, preview mengembalikan seluruh produk (tidak memfilter).
     */
    public function test_empty_search_returns_all(): void
    {
        $this->createProduct('Jaket Kulit', 'JK-001', $this->categoryA);
        $this->createProduct('Helm Full Face', 'HF-001', $this->categoryB);

        $products = $this->actingAs($this->admin)
            ->get('/api/catalog/preview?price_tier=1')
            ->assertStatus(200)
            ->json('products');

        $this->assertCount(2, $products);
    }

    /**
     * Pencarian menyempit (AND) bersama filter kategori — bukan menggantikannya.
     */
    public function test_search_combined_with_category_filter(): void
    {
        $this->createProduct('Jaket Kulit', 'JK-001', $this->categoryA); // di kategori "Jaket"
        $this->createProduct('Helm Full Face', 'HF-001', $this->categoryB);

        // q=jaket + category=Helm (categoryB): tidak cocok karena produk jaket ada di categoryA
        $none = $this->actingAs($this->admin)
            ->get('/api/catalog/preview?q=jaket&category_id=' . $this->categoryB->id . '&price_tier=1')
            ->assertStatus(200)
            ->json('products');
        $this->assertCount(0, $none);

        // q=jaket + category=Jaket (categoryA): cocok
        $match = $this->actingAs($this->admin)
            ->get('/api/catalog/preview?q=jaket&category_id=' . $this->categoryA->id . '&price_tier=1')
            ->assertStatus(200)
            ->json('products');
        $this->assertCount(1, $match);
        $this->assertSame('JK-001', $match[0]['sku']);
    }
}
