<?php

namespace Tests\Feature;

use App\Models\ProductRack;
use App\Models\RackLocation;

/** K46: kartu produk seragam (kasir, gudang, admin): stok + rak semua gudang + harga. */
class K46ProductCardTest extends K26SellFromLocationTest
{
    public function test_search_and_pos_endpoints_return_all_warehouses_with_rack_and_prices(): void
    {
        $p = $this->product([$this->w1->id => 5]); // GB tanpa stok & tanpa rak
        $p->update(['het_price' => 12000]);
        $r = RackLocation::create(['code' => 'RK-9', 'warehouse_id' => $this->w1->id]);
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $this->w1->id, 'rack_location_id' => $r->id]);
        $u = $this->user('super_admin', null);

        $row = $this->actingAs($u)->getJson('/api/warehouse/search-products?ids[]=' . $p->id)->assertOk()->json()[0];
        $bd = array_values(array_filter($row['stock_breakdown'], fn ($b) => $b['entity_id'] === $this->w1->entity_id));
        $this->assertArrayHasKey('rack_code', $bd[0]);
        $this->assertEquals(12000, $row['het_price']);
        $this->assertEquals(10000, $row['price']);

        $pos = $this->actingAs($u)->getJson('/api/products?q=' . urlencode($p->name))->assertOk()->json('data.0');
        $this->assertSame(['GA', 'GB'], array_map(fn ($w) => $w['name'] === 'Gudang A' ? 'GA' : 'GB', $pos['stock_by_warehouse']));
        $this->assertSame('RK-9', $pos['stock_by_warehouse'][0]['rack_code']);
        $this->assertNull($pos['stock_by_warehouse'][1]['rack_code']);
        $this->assertEquals(12000, $pos['het_price']);
    }

    public function test_blades_use_shared_renderer_and_no_single_rack_line(): void
    {
        $js = file_get_contents(public_path('js/product-card.js'));
        $this->assertStringContainsString('window.renderProductSummary', $js);
        // K96f: the chip still shows the rack label, but the 'Rak ' prefix is skipped when the code already starts with "Rak".
        $this->assertStringContainsString("/^rak\\b/i.test(c.rack) ? '' : 'Rak '}\${rack}", $js);
        foreach (['dashboard-warehouse', 'pos-transaction'] as $v) {
            $html = file_get_contents(resource_path("views/$v.blade.php"));
            $this->assertStringContainsString('js/product-card.js', $html);
            $this->assertStringContainsString('renderProductSummary(', $html);
        }
        $wh = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringNotContainsString('Rak: <strong>${rk.code}</strong>', $wh);
        $this->assertStringContainsString('Habis di lokasi ini', $wh);
    }

    public function test_admin_master_data_uses_shared_card_and_search_has_racks_per_warehouse(): void
    {
        $html = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('js/product-card.js', $html);
        $this->assertStringContainsString('renderProductSummary(', $html);

        $p = $this->product([$this->w1->id => 2]);
        $r = RackLocation::create(['code' => 'RK-7', 'warehouse_id' => $this->w2->id]);
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $this->w2->id, 'rack_location_id' => $r->id]);
        $row = $this->actingAs($this->user('super_admin', null))->getJson('/api/products/search?q=' . urlencode($p->name))->assertOk()->json()[0];
        $this->assertSame([null, 'RK-7'], array_column($row['stock_by_warehouse'], 'rack_code'));
    }
}
