<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\MotorcycleType;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MasterDataGapsTest extends TestCase
{
    use RefreshDatabase;

    protected $adminUser;
    protected $category;
    protected $unit;
    protected $brand;

    protected function setUp(): void
    {
        parent::setUp();

        // Run migrations
        $this->artisan('migrate', ['--database' => 'testing'])->run();

        // Seed roles
        $this->seed(\Database\Seeders\RoleSeeder::class);

        // Create super_admin user for API testing
        $superAdminRole = Role::where('name', 'super_admin')->first();
        $this->adminUser = \App\Models\User::create([
            'name' => 'Test Admin',
            'username' => 'test_admin',
            'email' => 'test@test.local',
            'password' => Hash::make('password123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
        ]);

        // Create required lookup data
        $this->category = Category::create(['name' => 'Test Category', 'description' => 'Test Category Description']);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'P']);
        $this->brand = Brand::create(['name' => 'Test Brand']);
    }

    /** @test */
    public function pc_rejects_hpp_method_average_with_422()
    {
        $payload = [
            'name' => 'Test Product',
            'category_id' => $this->category->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
            'hpp_method' => 'average',
        ];

        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->postJson('/api/products', $payload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['hpp_method']);
    }

    /** @test */
    public function create_product_with_is_flagged_for_alert_true_stores_true()
    {
        $payload = [
            'name' => 'Alert Product',
            'category_id' => $this->category->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
            'is_flagged_for_alert' => true,
        ];

        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->postJson('/api/products', $payload);

        $response->assertStatus(201);

        $product = Product::where('name', 'Alert Product')->first();
        $this->assertNotNull($product);
        $this->assertTrue($product->is_flagged_for_alert === true || $product->is_flagged_for_alert === 1);
    }

    /** @test */
    public function update_with_motorcycle_type_ids_syncs_the_pivot()
    {
        // Create motorcycle types
        $mt1 = MotorcycleType::create(['name' => 'Vario']);
        $mt2 = MotorcycleType::create(['name' => 'Sonic']);

        // Create initial product
        $product = Product::create([
            'name' => 'Test Product for Types',
            'category_id' => $this->category->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
        ]);

        // Update with motorcycle_type_ids
        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->putJson("/api/products/{$product->id}", [
                'motorcycle_type_ids' => [$mt1->id, $mt2->id],
            ]);

        $response->assertStatus(200);

        // Verify sync
        $product->refresh();
        $this->assertEquals(2, $product->motorcycleTypes()->count());
        $this->assertTrue($product->motorcycleTypes->contains('id', $mt1->id));
        $this->assertTrue($product->motorcycleTypes->contains('id', $mt2->id));
    }

    /** @test */
    public function export_endpoint_does_not_error_on_substitutes()
    {
        // Create products with substitutes
        $product1 = Product::create([
            'name' => 'Product With Substitute',
            'category_id' => $this->category->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
        ]);

        $product2 = Product::create([
            'name' => 'Substitute Product',
            'category_id' => $this->category->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 5000,
            'price_tier_2' => 4500,
            'price_tier_3' => 4000,
            'price_tier_4' => 3500,
        ]);

        // Attach substitute relationship
        $product1->substitutes()->attach($product2->id);

        // Test export
        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->get('/api/export/products');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }
}