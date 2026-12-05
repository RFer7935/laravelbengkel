<?php

namespace Tests\Feature;

use App\Models\ProductRack;
use App\Models\RackLocation;

class K44FindingsTest extends K19StockMoveTest
{
    public function test_receipt_amounts_never_wrap_and_qty_is_formatted(): void
    {
        $html = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('td + td, .rec-nw { white-space: nowrap;', $html);
        $this->assertStringContainsString('function fmtQty(', $html);
        // K96b: baris bon memakai label satuan jual; tetap lewat fmtQty dan tidak pernah "Pcs x"
        $this->assertStringContainsString('${saleItemQtyLabel(item)} x ${formatRp(', $html);
        $this->assertStringContainsString('${cartQtyLabel(item)} x ${formatRp(', $html);
        $this->assertStringContainsString('fmtQty(item.display_quantity)', $html);
        $this->assertStringContainsString('fmtQty(item.quantity)', $html);
        $this->assertStringContainsString('fmtQty(item.qty)', $html);
        $this->assertStringNotContainsString('} Pcs x ${formatRp', $html);
    }

    public function test_receipt_simulation_follows_paper_and_footer_wraps(): void
    {
        $html = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('id="receipt-sim-ticket"', $html);
        $this->assertStringContainsString("getElementById('receipt-sim-ticket')", $html);
        // K92a: bon di layar lebar penuh (7 kolom); lebar kertas thermal hanya untuk cetak
        $this->assertStringNotContainsString("sim.style.width = RECEIPT_CFG.content_width", $html);
        $this->assertStringContainsString('@page { size: ${c.paper_width}mm auto', $html);
        $this->assertStringContainsString('bg-slate-50 flex flex-wrap justify-between gap-2', $html);
    }

    public function test_item_masuk_with_rack_writes_product_racks_for_warehouse(): void
    {
        $rack = RackLocation::create(['code' => 'RK-D1', 'entity_id' => $this->destWarehouse->entity_id, 'warehouse_id' => $this->destWarehouse->id]);
        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $this->product->id, 'quantity' => 2, 'purchase_price' => 1000,
            'to_warehouse_id' => $this->destWarehouse->id, 'to_rack_id' => $rack->id,
        ])->assertJson(['success' => true]);
        $this->assertSame($rack->id, ProductRack::where(['product_id' => $this->product->id, 'warehouse_id' => $this->destWarehouse->id])->value('rack_location_id'));
    }

    public function test_rack_counter_is_scoped_to_active_warehouse(): void
    {
        $rA = RackLocation::create(['code' => 'RA', 'entity_id' => $this->sourceWarehouse->entity_id, 'warehouse_id' => $this->sourceWarehouse->id]);
        $rB = RackLocation::create(['code' => 'RB', 'entity_id' => $this->destWarehouse->entity_id, 'warehouse_id' => $this->destWarehouse->id]);
        ProductRack::create(['product_id' => $this->product->id, 'warehouse_id' => $this->sourceWarehouse->id, 'rack_location_id' => $rA->id]);
        $this->actingAs($this->gudang);
        $all = $this->getJson('/api/warehouse/dashboard-stats')->json();
        $this->assertSame([1, 2], [$all['rack_filled'], $all['rack_total']]);
        $b = $this->withSession(['warehouse_active_warehouse_id' => $this->destWarehouse->id])->getJson('/api/warehouse/dashboard-stats')->json();
        $this->assertSame([0, 1], [$b['rack_filled'], $b['rack_total']]);
    }

    public function test_dashboard_filters_rack_options_and_uses_active_warehouse_stock(): void
    {
        $html = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('function refreshToRackOptions()', $html);
        $this->assertStringContainsString("getElementById('mv-to-warehouse').addEventListener('change', refreshToRackOptions)", $html);
        $this->assertStringContainsString('function shownStock(p)', $html);
        $this->assertStringContainsString('Stok: ${shownStock(p)}', $html);
    }

    public function test_import_opening_stock_card_label_and_customer_tier_hint(): void
    {
        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $this->product->id, 'quantity' => 3, 'purchase_price' => 500,
            'to_warehouse_id' => $this->destWarehouse->id, 'batch_code' => 'STOK-AWAL',
        ])->assertJson(['success' => true]);
        $rows = collect(app(\App\Services\StockCardService::class)->getStockCard($this->product->id, $this->destWarehouse->id)['ledger']);
        $row = $rows->firstWhere('type', 'Stok Awal (Impor)');
        $this->assertNotNull($row, 'label stok awal impor');
        $this->assertStringNotContainsString('Batch #', $row['description']);

        $html = file_get_contents(resource_path('views/admin/customer.blade.php'));
        $this->assertStringContainsString('(tier nonaktif)', $html);
        $this->assertStringContainsString('PRICE_TIERS[tier] && !PRICE_TIERS[tier].active', $html);
        $sr = file_get_contents(resource_path('views/warehouse/stock-report.blade.php'));
        $this->assertStringContainsString('D7: pencarian/filter dikerjakan server', $sr); // K99b: filter pindah ke server
    }
}
