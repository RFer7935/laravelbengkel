<?php

namespace Tests\Feature;

use App\Models\ProductRack;
use App\Models\RackLocation;

/** K40: rak di laporan stok per gudang (product_racks). */
class K40StockReportRackTest extends K36RackPerWarehouseTest
{
    public function test_save_for_active_warehouse_b_leaves_a_untouched_and_report_shows_per_warehouse(): void
    {
        $this->admin();
        [$eA, $wA] = $this->wh('A', 'WH-A');
        [$eB, $wB] = $this->wh('B', 'WH-B');
        $rA = RackLocation::create(['code' => 'RE-1', 'entity_id' => $eA->id, 'warehouse_id' => $wA->id]);
        $rB = RackLocation::create(['code' => 'RU-4', 'entity_id' => $eB->id, 'warehouse_id' => $wB->id]);
        $p = $this->product();
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $wA->id, 'rack_location_id' => $rA->id]);

        // semua gudang: daftar read-only per gudang
        $row = collect($this->getJson('/api/warehouse/stock-report')->assertOk()->json('products'))->firstWhere('id', $p->id);
        $this->assertSame('WH-A: RE-1', $row['rack']);
        $this->assertNull($row['rack_location_id']);

        $this->withSession(['warehouse_active_warehouse_id' => $wB->id]);
        // rak gudang A ditolak di gudang aktif B
        $this->putJson("/api/products/{$p->id}", ['active_rack_location_id' => $rA->id])->assertStatus(422);
        $this->putJson("/api/products/{$p->id}", ['active_rack_location_id' => $rB->id])->assertOk();

        $this->assertSame($rA->id, ProductRack::where('product_id', $p->id)->where('warehouse_id', $wA->id)->value('rack_location_id'));
        $this->assertSame($rB->id, ProductRack::where('product_id', $p->id)->where('warehouse_id', $wB->id)->value('rack_location_id'));

        $row = collect($this->getJson('/api/warehouse/stock-report')->json('products'))->firstWhere('id', $p->id);
        $this->assertSame('RU-4', $row['rack']);
        $this->assertSame($rB->id, $row['rack_location_id']);

        // kosongkan = hapus baris B saja
        $this->putJson("/api/products/{$p->id}", ['active_rack_location_id' => null])->assertOk();
        $this->assertSame(1, ProductRack::where('product_id', $p->id)->count());
    }

    public function test_without_active_warehouse_save_is_refused_and_page_options_are_per_warehouse(): void
    {
        $this->admin();
        [$eA, $wA] = $this->wh('A', 'WH-A');
        $rA = RackLocation::create(['code' => 'RE-1', 'entity_id' => $eA->id, 'warehouse_id' => $wA->id]);
        $p = $this->product();
        $this->putJson("/api/products/{$p->id}", ['active_rack_location_id' => $rA->id])->assertStatus(422);
        $this->assertSame(0, ProductRack::count());

        $html = file_get_contents(resource_path('views/warehouse/stock-report.blade.php'));
        $this->assertStringContainsString('String(r.warehouse_id) === String(srActiveWarehouseId)', $html);
    }
}
