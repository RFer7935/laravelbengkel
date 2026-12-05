<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K100b: tab Produk / Jasa / Non-Inventaris difilter di server lewat product_type. */
class K100bProductTypeTabsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->value('id')]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs K100b'], ['abbreviation' => 'pcs']);
        $cat = Category::firstOrCreate(['name' => 'Kat K100b']);
        foreach ([['product', 5], ['service', 3], ['non_inventory', 2]] as [$type, $n]) {
            for ($i = 1; $i <= $n; $i++) {
                Product::create([
                    'sku' => strtoupper($type) . "-$i", 'name' => "Item $type $i",
                    'unit_id' => $unit->id, 'base_unit_id' => $unit->id, 'category_id' => $cat->id,
                    'product_type' => $type, 'price_tier_1' => 1000, 'is_active' => true,
                ]);
            }
        }
    }

    public function test_index_filters_by_type_with_pagination_meta_and_counts(): void
    {
        $r = $this->actingAs($this->admin)->getJson('/api/products?product_type=product&per_page=2&counts=1')->assertOk();
        $this->assertSame(5, $r->json('total'));
        $this->assertSame(3, $r->json('last_page'));
        $this->assertCount(2, $r->json('data'));
        $this->assertSame(['product'], collect($r->json('data'))->pluck('product_type')->unique()->values()->all());
        // jumlah tab tidak ikut filter tipe
        $this->assertSame(['product' => 5, 'service' => 3, 'non_inventory' => 2, 'bundle' => 0], $r->json('type_counts'));

        $s = $this->actingAs($this->admin)->getJson('/api/products?product_type=service')->assertOk();
        $this->assertSame(3, $s->json('total'));
        $this->assertSame(['service'], collect($s->json('data'))->pluck('product_type')->unique()->values()->all());

        $n = $this->actingAs($this->admin)->getJson('/api/products?product_type=non_inventory&q=Item')->assertOk();
        $this->assertSame(2, $n->json('total'));
        $this->assertArrayNotHasKey('type_counts', $n->json());
    }

    public function test_index_without_type_returns_all_and_rejects_bad_type(): void
    {
        $this->assertSame(10, $this->actingAs($this->admin)->getJson('/api/products')->json('total'));
        $this->actingAs($this->admin)->getJson('/api/products?product_type=bogus')->assertStatus(422);
    }

    public function test_catalog_preview_filters_by_type_and_never_lists_services(): void
    {
        $p = $this->actingAs($this->admin)->getJson('/api/catalog/preview?product_type=product')->assertOk();
        $this->assertSame(5, $p->json('total'));
        $this->assertSame(2, $this->actingAs($this->admin)->getJson('/api/catalog/preview?product_type=non_inventory')->json('total'));
        $this->assertSame(7, $this->actingAs($this->admin)->getJson('/api/catalog/preview')->json('total'));
        $this->actingAs($this->admin)->getJson('/api/catalog/preview?product_type=service')->assertStatus(422);
    }
}
