<?php

namespace Tests\Feature;

class K26ProductStockByWarehouseTest extends K26SellFromLocationTest
{
    public function test_products_api_stock_by_warehouse_and_no_cost_leak(): void
    {
        $p = $this->product([$this->w1->id => 5, $this->w2->id => 10]);
        $p->update(['het_price' => 12500]);

        $r = $this->actingAs($this->user('kasir', $this->w1->id))->getJson('/api/products')->assertOk();
        $row = collect($r->json('data'))->firstWhere('id', $p->id);
        $this->assertEquals(12500, $row['het_price']);
        $this->assertEquals(5, $row['saleable_stock']); // K129: kasir ber-gudang hanya melihat/menjual stok gudangnya (Gudang A = 5)
        $this->assertEquals([
            ['warehouse_id' => $this->w1->id, 'name' => 'Gudang A', 'qty' => 5.0, 'rack_code' => null, 'rack_image_url' => null, 'is_active' => true], // K95: baris stok kini memuat is_active
            ['warehouse_id' => $this->w2->id, 'name' => 'Gudang B', 'qty' => 10.0, 'rack_code' => null, 'rack_image_url' => null, 'is_active' => true], // K95: baris stok kini memuat is_active
        ], $row['stock_by_warehouse']);
        // K74/K178: kasir melihat HPP terkunci (hpp_locked=true) sebelum password admin dimasukkan
        $this->assertTrue($row['hpp_locked']);
        $this->assertArrayNotHasKey('hpp', $row);

        $r = $this->actingAs($this->user('super_admin', null))->getJson('/api/products/search?q=Oli')->assertOk();
        $this->assertEquals(15, collect($r->json())->firstWhere('id', $p->id)["saleable_stock"]);
    }

    public function test_het_price_saved_via_store(): void
    {
        $p = $this->product([]);
        $admin = $this->user('super_admin', null);
        $this->actingAs($admin)->putJson("/api/products/{$p->id}", ['het_price' => 9000])->assertOk();
        $this->assertEquals(9000, $p->fresh()->het_price);
        $this->actingAs($admin)->putJson("/api/products/{$p->id}", ['het_price' => -1])->assertStatus(422);
    }
}
