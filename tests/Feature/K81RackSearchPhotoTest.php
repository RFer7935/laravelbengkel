<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\ProductRack;
use App\Models\Warehouse;
use App\Models\RackLocation;

/** K81: daftar rak (cari + filter gudang + halaman) dan foto rak per gudang (bukan foto produk). */
class K81RackSearchPhotoTest extends K26SellFromLocationTest
{
    // K26 menaruh GA & GB di satu entitas; di data nyata tiap gudang punya entitas sendiri.
    private function otherWarehouse(): Warehouse
    {
        return Warehouse::create(['entity_id' => Entity::create(['name' => 'Toko Dua'])->id, 'name' => 'Gudang C', 'code' => 'GC']);
    }

    public function test_rack_list_search_warehouse_filter_and_paging_for_admin_and_gudang(): void
    {
        $w3 = $this->otherWarehouse();
        foreach (range(1, 30) as $i) {
            RackLocation::create(['code' => sprintf('A-%02d', $i), 'warehouse_id' => $this->w1->id]);
        }
        RackLocation::create(['code' => 'B-01', 'description' => 'Oli samping', 'warehouse_id' => $w3->id]);

        foreach (['super_admin', 'gudang'] as $role) {
            $u = $this->user($role, $role === 'gudang' ? $this->w1->id : null);
            $page = $this->actingAs($u)->getJson('/api/rack-locations?page=2&per_page=25')->assertOk()->json();
            $this->assertSame(31, $page['total']);
            $this->assertCount(6, $page['data']);

            $this->assertSame(['B-01'], array_column($this->actingAs($u)->getJson('/api/rack-locations?page=1&q=oli')->json('data'), 'code'));
            $this->assertSame(1, $this->actingAs($u)->getJson('/api/rack-locations?page=1&q=B-0')->json('total'));
            $this->assertSame(30, $this->actingAs($u)->getJson('/api/rack-locations?page=1&warehouse_id=' . $this->w1->id)->json('total'));
            $this->assertSame(1, $this->actingAs($u)->getJson('/api/rack-locations?page=1&entity_id=' . $w3->entity_id)->json('total'));
            $this->assertSame(0, $this->actingAs($u)->getJson('/api/rack-locations?page=1&q=A-%25')->json('total')); // % bukan wildcard
        }
        // tanpa page: tetap daftar penuh (pemilih rak di layar lain)
        $this->assertCount(31, $this->actingAs($this->user('super_admin', null))->getJson('/api/rack-locations')->json());
    }

    public function test_breakdown_rows_carry_own_rack_photo_never_product_image(): void
    {
        $w3 = $this->otherWarehouse();
        $p = $this->product([$this->w1->id => 5, $w3->id => 3]);
        $p->update(['image_path' => '/storage/products/p.webp']);
        $r = RackLocation::create(['code' => 'RK-1', 'warehouse_id' => $this->w1->id, 'image_path' => 'https://x.test/rak1.jpg']);
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $this->w1->id, 'rack_location_id' => $r->id]);

        $row = $this->actingAs($this->user('super_admin', null))->getJson('/api/warehouse/search-products?ids[]=' . $p->id)->assertOk()->json()[0];
        // K95: kunci per warehouse_id (w1 & w2 satu entitas, jadi entity_id tak unik).
        $by = array_column($row['stock_breakdown'], null, 'warehouse_id');
        $this->assertSame('https://x.test/rak1.jpg', $by[$this->w1->id]['image_url']);
        $this->assertNull($by[$w3->id]['image_url']);
        $this->assertNull($by[$w3->id]['rack_code']);

        $wh = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringNotContainsString('p.rack_image || p.image_url', $wh);
    }

    public function test_breakdown_hides_inactive_warehouse_unless_it_holds_stock(): void
    {
        $w3 = $this->otherWarehouse();
        $w3->update(['is_active' => false]);
        $p = $this->product([$this->w1->id => 5]);
        $u = $this->user('super_admin', null);

        $rows = $this->actingAs($u)->getJson('/api/warehouse/search-products?ids[]=' . $p->id)->assertOk()->json()[0]['stock_breakdown'];
        $this->assertNotContains($w3->id, array_column($rows, 'warehouse_id'));

        \App\Models\StockBatch::where('product_id', $p->id)->update(['warehouse_id' => $w3->id]);
        $by = array_column($this->actingAs($u)->getJson('/api/warehouse/search-products?ids[]=' . $p->id)->json()[0]['stock_breakdown'], null, 'warehouse_id');
        $this->assertStringEndsWith('(nonaktif)', $by[$w3->id]['entity_name']);
    }
}
