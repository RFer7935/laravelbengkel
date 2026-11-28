<?php

namespace Tests\Feature;

use App\Models\RackLocation;

class K31bWarehouseNoFullCatalogTest extends K26SellFromLocationTest
{
    public function test_unfiltered_products_is_paginated_with_total_header(): void
    {
        for ($i = 0; $i < 120; $i++) { $this->product([$this->w1->id => 3]); }
        $u = $this->user('super_admin', null);

        $r = $this->actingAs($u)->getJson('/api/warehouse/products')->assertOk();
        $this->assertCount(50, $r->json());
        $this->assertSame('120', $r->headers->get('X-Total'));
        $this->assertSame('3', $r->headers->get('X-Last-Page'));

        $r3 = $this->actingAs($u)->getJson('/api/warehouse/products?page=3&per_page=50&warehouse_id=' . $this->w1->id)->assertOk();
        $this->assertCount(20, $r3->json());
        $this->assertSame('1', $this->actingAs($u)->getJson('/api/warehouse/products?per_page=9999')->headers->get('X-Last-Page'), 'per_page dibatasi 200');
    }

    public function test_opname_list_per_warehouse_paginated_and_search(): void
    {
        for ($i = 0; $i < 60; $i++) { $this->product([$this->w1->id => 2]); }
        $odd = $this->product([$this->w2->id => 7]);
        $odd->update(['name' => 'Kampas Unik']);
        $odd->load(['barcodes', 'aliases'])->rebuildSearchText();
        $odd->saveQuietly();
        $u = $this->user('super_admin', null);

        $r = $this->actingAs($u)->getJson('/api/warehouse/products?per_page=50&warehouse_id=' . $this->w2->id . '&q=Kampas')->assertOk();
        $this->assertCount(1, $r->json());
        $this->assertSame(7.0, (float) $r->json()[0]['stock']);
    }

    public function test_dashboard_stats_rack_filled_counts_distinct_racks_with_stock(): void
    {
        $r1 = RackLocation::create(['code' => 'R1', 'warehouse_id' => $this->w1->id]);
        $r2 = RackLocation::create(['code' => 'R2', 'warehouse_id' => $this->w1->id]);
        RackLocation::create(['code' => 'R3', 'warehouse_id' => $this->w1->id]);
        $a = $this->product([$this->w1->id => 5]); $b = $this->product([$this->w1->id => 5]);
        $c = $this->product([$this->w1->id => 0]);
        foreach ([[$a, $r1], [$b, $r1], [$c, $r2]] as [$p, $r]) {
            \App\Models\ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $this->w1->id, 'rack_location_id' => $r->id]);
        }

        $s = $this->actingAs($this->user('super_admin', null))->getJson('/api/warehouse/dashboard-stats')->assertOk()->json();
        $this->assertSame(3, $s['rack_total']);
        $this->assertSame(1, $s['rack_filled']);
    }

    public function test_search_products_accepts_ids(): void
    {
        $a = $this->product([$this->w1->id => 1]); $this->product([$this->w1->id => 1]);
        $rows = $this->actingAs($this->user('super_admin', null))->getJson('/api/warehouse/search-products?ids[]=' . $a->id)->assertOk()->json();
        $this->assertCount(1, $rows);
        $this->assertSame($a->id, $rows[0]['id']);
    }
}
