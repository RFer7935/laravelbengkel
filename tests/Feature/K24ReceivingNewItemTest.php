<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Role;
use App\Models\Category;
use App\Models\Unit;
use Database\Seeders\RoleSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class K24ReceivingNewItemTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudang;
    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->gudang = User::factory()->create([
            'role_id' => Role::where('name', 'gudang')->first()->id,
            'is_active' => true,
        ]);
        $this->superAdmin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
            'is_active' => true,
        ]);
    }

    /**
     * GET /warehouse/receiving as gudang must render the new-item UI.
     */
    public function test_receiving_page_contains_new_item_ui(): void
    {
        $response = $this->actingAs($this->gudang)->get('/warehouse/receiving/create');
        $response->assertStatus(200);

        $html = $response->getContent();
        $this->assertStringContainsString('openNewItemModal', $html);
        $this->assertStringContainsString('Item Baru', $html);
        $this->assertStringContainsString('Item belum terdaftar', $html);
        // K24b fix assertions
        // K34: hint only on zero results
        $this->assertStringNotContainsString('Tidak menemukan item yang dicari?', $html);
        $this->assertStringContainsString('M12 4.5v15m7.5-7.5h-15', $html);
        $this->assertStringContainsString('reloadMasterKeepingBon', $html);
    }

    /**
     * POST /api/products as admin returns 201 and product appears in warehouse list.
     */
    public function test_admin_create_product_appears_in_warehouse_products(): void
    {
        $category = Category::create(['name' => 'Sparepart']);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $response = $this->actingAs($this->superAdmin)->postJson('/api/products', [
            'name' => 'Bearing Roldana Baru',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9000,
            'price_tier_3' => 8000,
            'price_tier_4' => 7000,
        ]);

        $response->assertStatus(201);
        $product = $response->json();
        $this->assertNotNull($product['id']);

        $listResponse = $this->actingAs($this->superAdmin)->getJson('/api/warehouse/products');
        $listResponse->assertStatus(200);

        $found = collect($listResponse->json())->firstWhere('id', $product['id']);
        $this->assertNotNull($found, 'Created product must appear in GET /api/warehouse/products');
    }
}
