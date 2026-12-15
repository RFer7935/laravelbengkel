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

/** K155: Detail paket di Gudang menampilkan komponen penyusun + tersedia per gudang seperti Detail Produk kasir. */
class K155DetailBundleGudangTest extends TestCase
{
    use RefreshDatabase;

    public function test_gudang_gets_bundle_detail_with_components_by_ids(): void
    {
        $this->seed(RoleSeeder::class);
        $gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->value('id')]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $cat = Category::firstOrCreate(['name' => 'Body']);
        $brand = Brand::firstOrCreate(['name' => 'YMH']);
        $mk = fn (string $sku, ?int $b = null) => Product::create([
            'sku' => $sku, 'name' => "Item $sku", 'category_id' => $cat->id, 'brand_id' => $b, 'base_unit_id' => $unit->id,
            'product_type' => 'product', 'price_tier_1' => 1500, 'het_price' => 2000, 'search_text' => "Item $sku",
        ]);
        $comp = $mk('K155-COMP', $brand->id);
        $comp->barcodes()->create(['barcode' => '8991550000011']);
        $pkt = $mk('K155-PKT');
        Bundle::create(['product_id' => $pkt->id, 'name' => 'Item K155-PKT'])->components()->create(['component_product_id' => $comp->id, 'quantity' => 2]);

        $entity = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse']);
        $wh = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $entity->id]);
        StockBatch::create([
            'product_id' => $comp->id, 'entity_id' => $entity->id, 'warehouse_id' => $wh->id,
            'purchase_price' => 500, 'unit_cost' => 500, 'discount_amount' => 0,
            'quantity_received' => 7, 'quantity_remaining' => 7, 'unit_id' => $unit->id, 'received_at' => now(),
        ]);

        $row = $this->actingAs($gudang)->getJson('/api/warehouse/search-products?ids[]=' . $pkt->id)->assertOk()->json()[0];
        $this->assertTrue($row['is_bundle']);
        $this->assertSame(3, $row['bundle_available']); // floor(7 / 2)
        $c = $row['bundle_detail'][0];
        $this->assertSame('8991550000011', $c['barcode']);
        $this->assertSame('Item K155-COMP', $c['name']);
        $this->assertSame('YMH', $c['brand']);
        $this->assertEquals(7, $c['stock']);
        $this->assertEquals(2000, $c['het_price']);
        $this->assertEquals(1500, $c['price']);
        $this->assertEquals(2, $c['quantity']);
        $this->assertArrayNotHasKey('hpp', $c); // modal komponen tak dibocorkan
        $this->assertEquals([['warehouse_id' => $wh->id, 'name' => 'Gudang A', 'rack_code' => null, 'qty' => 3.0, 'is_active' => true]], $row['stock_by_warehouse']);

        // tab Bundling memuat data yang sama
        $tab = $this->actingAs($gudang)->getJson('/api/warehouse/search-products?product_type=bundle')->assertOk()->json();
        $this->assertSame('Item K155-COMP', $tab[0]['bundle_detail'][0]['name']);
    }

    public function test_gudang_modal_source_renders_component_table(): void
    {
        $src = file_get_contents(base_path('resources/views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('function bundleDetailHtml(p)', $src);
        $this->assertStringContainsString('if (p.is_bundle) {', $src);
        $this->assertStringContainsString('p.bundle_detail', $src);
        $this->assertStringContainsString('Komponen penyusun', $src);
        $this->assertStringContainsString("th('Qty/Paket', true)", $src);
        $this->assertStringContainsString('barcode-text', $src);
        $this->assertStringContainsString("TERSEDIA: \${n(p.bundle_available", $src);
    }
}
