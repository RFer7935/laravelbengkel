<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Bundle;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K103c: barcode + merk di pemilih komponen bundling; tab jenis barang di Dasbor Gudang. */
class K103cBundlingGudangUiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $gudang;
    private Product $comp;
    private Product $bundleProduct;
    private Bundle $bundle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->value('id')]);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->value('id')]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $cat = Category::firstOrCreate(['name' => 'Body']);
        $brand = Brand::firstOrCreate(['name' => 'YMH']);
        $mk = fn (string $sku, string $type, ?int $b = null) => Product::create([
            'sku' => $sku, 'name' => "Item $sku", 'category_id' => $cat->id, 'brand_id' => $b, 'base_unit_id' => $unit->id,
            'product_type' => $type, 'price_tier_1' => 1000, 'search_text' => "Item $sku",
        ]);
        $this->comp = $mk('K103C-COMP', 'product', $brand->id);
        $this->comp->barcodes()->create(['barcode' => '8991030000011']);
        $mk('K103C-JASA', 'service');
        $mk('K103C-NI1', 'non_inventory');
        $mk('K103C-NI2', 'non_inventory');
        $this->bundleProduct = $mk('K103C-PKT', 'product');
        $this->bundle = Bundle::create(['product_id' => $this->bundleProduct->id, 'name' => 'Item K103C-PKT']);
        $this->bundle->components()->create(['component_product_id' => $this->comp->id, 'quantity' => 2]);

        $entity = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse']);
        $wh = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $entity->id]);
        StockBatch::create([
            'product_id' => $this->comp->id, 'entity_id' => $entity->id, 'warehouse_id' => $wh->id,
            'purchase_price' => 500, 'unit_cost' => 500, 'discount_amount' => 0,
            'quantity_received' => 7, 'quantity_remaining' => 7, 'unit_id' => $unit->id, 'received_at' => now(),
        ]);
    }

    public function test_picker_search_api_returns_barcode_and_brand(): void
    {
        $rows = $this->actingAs($this->admin)->getJson('/api/products/search?q=K103C-COMP')->assertOk()->json();
        $this->assertSame('8991030000011', $rows[0]['barcodes'][0]['barcode']);
        $this->assertSame('YMH', $rows[0]['brand']['name']);
    }

    public function test_bundle_api_components_carry_barcode_and_brand_for_the_edit_form(): void
    {
        $rows = $this->actingAs($this->admin)->getJson('/api/bundles')->assertOk()->json();
        $cp = $rows[0]['components'][0]['component_product'];
        $this->assertSame('8991030000011', $cp['barcodes'][0]['barcode']);
        $this->assertSame('YMH', $cp['brand']['name']);
    }

    public function test_gudang_lists_each_type_with_counts(): void
    {
        $get = fn (string $qs) => $this->actingAs($this->gudang)->getJson('/api/warehouse/search-products?' . $qs)->assertOk()->json();

        $p = $get('counts=1&product_type=product');
        $this->assertSame(['product' => 1, 'service' => 1, 'non_inventory' => 2, 'bundle' => 1], $p['type_counts']);
        $this->assertSame(['K103C-COMP'], array_column($p['data'], 'sku')); // paket tidak ikut tab Produk

        $this->assertSame(['K103C-JASA'], array_column($get('product_type=service'), 'sku'));
        $this->assertCount(2, $get('product_type=non_inventory'));
        $this->assertSame(['K103C-COMP'], array_column($get(''), 'sku')); // tanpa parameter = perilaku lama

        $b = $get('product_type=bundle');
        $this->assertSame(['K103C-PKT'], array_column($b, 'sku'));
        $this->assertSame(3, $b[0]['bundle_available']); // floor(7 / 2)
        $this->assertTrue($b[0]['is_bundle']);
        $this->assertSame([], $b[0]['stock_breakdown']);

        // detail lewat ids tetap jalan untuk jenis apa pun
        $this->assertSame('K103C-JASA', $get('ids[]=' . Product::where('sku', 'K103C-JASA')->value('id'))[0]['sku']);
    }

    public function test_gudang_page_has_type_tabs_in_source(): void
    {
        $src = file_get_contents(base_path('resources/views/dashboard-warehouse.blade.php'));
        foreach (['product', 'service', 'non_inventory', 'bundle'] as $t) {
            $this->assertStringContainsString("data-ptype=\"$t\" onclick=\"setWhType('$t')\"", $src);
        }
        $this->assertStringContainsString('product_type=', $src);
        $this->assertStringContainsString('bundle_available', $src);

        $md = file_get_contents(base_path('resources/views/admin/master-data.blade.php'));
        $this->assertStringContainsString('Barcode: ${escapeHtmlProduct(p.barcode', $md);
    }
}
