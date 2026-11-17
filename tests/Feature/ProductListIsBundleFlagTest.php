<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Bundle;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test for F-R1: product list API must include `is_bundle` flag.
 * Bundle products (those with a Bundle record) must be flagged true;
 * ordinary products false.
 *
 * tests dir .gitignored; git add -f required.
 */
class ProductListIsBundleFlagTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Unit $unit;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $this->admin = User::factory()->create(['role_id' => $superAdminRole->id]);

        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $this->category = Category::create(['name' => 'Sparepart']);
    }

    public function test_regular_product_has_is_bundle_false(): void
    {
        Product::create([
            'sku'         => 'REG-001',
            'name'        => 'Oli Mesin',
            'category_id' => $this->category->id,
            'base_unit_id'=> $this->unit->id,
            'product_type'=> 'product',
            'price_tier_1'=> 100000,
            'search_text' => 'Oli Mesin',
        ]);

        $products = $this->actingAs($this->admin)
            ->get('/api/products')
            ->assertStatus(200)
            ->json('data');

        $product = collect($products)->firstWhere('sku', 'REG-001');
        $this->assertNotNull($product, 'Product should appear in /api/products');
        $this->assertArrayHasKey('is_bundle', $product, 'is_bundle field must exist on product JSON');
        $this->assertFalse($product['is_bundle'], 'Regular product must have is_bundle = false');
    }

    public function test_bundle_product_has_is_bundle_true(): void
    {
        $bundleProduct = Product::create([
            'sku'         => 'BNDL-001',
            'name'        => 'Paket Servis Lengkap',
            'category_id' => $this->category->id,
            'base_unit_id'=> $this->unit->id,
            'product_type'=> 'product',
            'price_tier_1'=> 500000,
            'search_text' => 'Paket Servis Lengkap',
        ]);

        Bundle::create([
            'product_id' => $bundleProduct->id,
            'name'       => 'Paket Servis Lengkap',
        ]);

        $products = $this->actingAs($this->admin)
            ->get('/api/products')
            ->assertStatus(200)
            ->json('data');

        $product = collect($products)->firstWhere('sku', 'BNDL-001');
        $this->assertNotNull($product, 'Bundle product should appear in /api/products');
        $this->assertArrayHasKey('is_bundle', $product, 'is_bundle field must exist on bundle product JSON');
        $this->assertTrue($product['is_bundle'], 'Bundle product must have is_bundle = true');
    }
}
