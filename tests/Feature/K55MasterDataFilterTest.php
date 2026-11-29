<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Supplier;
use App\Models\Unit;

/** K55: filter Jenis/Merk + urutan produk, filter katalog Gudang/Supplier, "Hapus semua" lookup. */
class K55MasterDataFilterTest extends K26SellFromLocationTest
{
    private function admin()
    {
        return $this->actingAs($this->user('super_admin', null));
    }

    public function test_product_filter_brand_category_sort_whitelist_and_pagination(): void
    {
        $b1 = Brand::create(['name' => 'Aspira']);
        $b2 = Brand::create(['name' => 'Federal']);
        $a = $this->product([$this->w1->id => 1]); $a->update(['brand_id' => $b1->id, 'name' => 'Aaa', 'price_tier_1' => 300]);
        $b = $this->product([$this->w1->id => 1]); $b->update(['brand_id' => $b2->id, 'name' => 'Bbb', 'price_tier_1' => 100]);
        $c = $this->product([$this->w1->id => 1]); $c->update(['brand_id' => $b2->id, 'name' => 'Ccc', 'price_tier_1' => 200]);
        $other = Category::create(['name' => 'Aksesoris']);
        $c->update(['category_id' => $other->id]);

        $names = fn (string $q) => array_column($this->admin()->getJson('/api/products?' . $q)->assertOk()->json('data'), 'name');

        $this->assertSame(['Bbb', 'Ccc'], $names('brand_id=' . $b2->id));
        $this->assertSame(['Ccc'], $names('brand_id=' . $b2->id . '&category_id=' . $other->id));
        $this->assertSame(['Bbb', 'Ccc', 'Aaa'], $names('sort=price_tier_1&dir=asc'));
        $this->assertSame(['Aaa', 'Ccc', 'Bbb'], $names('sort=price_tier_1&dir=desc'));
        $this->assertSame(['Aaa', 'Bbb', 'Ccc'], $names('sort=brand&dir=asc')); // Aspira, Federal, Federal
        $this->assertSame(['Aaa', 'Bbb', 'Ccc'], $names('sort=; drop table products&dir=desc')); // di luar whitelist: urutan nama
        $r = $this->admin()->getJson('/api/products?brand_id=' . $b2->id . '&sort=name&dir=desc&per_page=1&page=2')->assertOk();
        $this->assertSame(2, $r->json('total'));
        $this->assertSame(['Bbb'], array_column($r->json('data'), 'name'));
    }

    public function test_catalog_filters_by_warehouse_and_supplier(): void
    {
        $a = $this->product([$this->w1->id => 4]);
        $b = $this->product([$this->w2->id => 6]);
        $supB = Supplier::create(['name' => 'Sup Lain']);
        $b->suppliers()->attach($supB->id);

        $ids = fn (string $q) => array_column($this->admin()->getJson('/api/catalog/preview?' . $q)->assertOk()->json('products'), 'id');
        $this->assertSame([$a->id], $ids('warehouse_id=' . $this->w1->id));
        $this->assertSame([$b->id], $ids('warehouse_id=' . $this->w2->id));
        $this->assertSame([$b->id], $ids('supplier_id=' . $supB->id));
        $this->assertSame([], $ids('warehouse_id=' . $this->w1->id . '&supplier_id=' . $supB->id));
        $res = $this->admin()->getJson('/api/catalog/preview')->assertOk();
        $this->assertNotEmpty($res->json('warehouses'));
        $this->assertNotEmpty($res->json('suppliers'));
    }

    public function test_bulk_delete_skips_lookups_used_by_products(): void
    {
        $used = Brand::create(['name' => 'Dipakai']);
        Brand::create(['name' => 'Bebas1']);
        Brand::create(['name' => 'Bebas2']);
        $p = $this->product([]);
        $p->update(['brand_id' => $used->id]);

        $this->admin()->deleteJson('/api/lookups/brands')->assertOk()->assertJson(['deleted' => 2, 'skipped' => 1]);
        $this->assertSame(['Dipakai'], Brand::pluck('name')->all());
        $this->assertNotNull($p->fresh()->brand_id);

        $this->admin()->deleteJson('/api/lookups/units')->assertOk()->assertJson(['deleted' => 0]);
        $this->assertTrue(Unit::where('name', 'Pcs')->exists());
        $this->assertSame(1, Category::count()); // dipakai produk
        $this->admin()->deleteJson('/api/lookups/categories')->assertOk()->assertJson(['deleted' => 0, 'skipped' => 1]);
        $this->admin()->deleteJson('/api/lookups/warehouses')->assertNotFound();
    }

    public function test_bulk_delete_requires_master_data_permission(): void
    {
        $this->actingAs($this->user('kasir', null))->deleteJson('/api/lookups/brands')->assertForbidden();
    }

    public function test_rack_options_reload_when_product_form_opens(): void
    {
        $html = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('refreshRackOptions()', $html);
        $this->assertStringContainsString('async function editProduct', $html);
    }
}
