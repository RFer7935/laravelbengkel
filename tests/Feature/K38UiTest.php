<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;

class K38UiTest extends K26SellFromLocationTest
{
    public function test_receiving_prefill_uses_het_and_has_no_rack_field(): void
    {
        $html = file_get_contents(resource_path('views/warehouse/receiving-create.blade.php'));
        $this->assertStringContainsString('parseFloat(p?.het_price)', $html);
        $this->assertStringNotContainsString('p?.last_purchase_price_base', $html);
        $this->assertStringNotContainsString('id="rak_select"', $html);
        $this->assertStringNotContainsString('Lokasi Rak', $html);
    }

    public function test_product_picker_api_returns_het_price(): void
    {
        $p = Product::create([
            'name' => 'AKI GTZ-5S', 'sku' => 'AKI-1', 'product_type' => 'product',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs'])->id,
            'price_tier_1' => 130000, 'price_tier_2' => 130000, 'het_price' => 124201,
        ]);
        $u = $this->user('super_admin', null);
        $rows = $this->actingAs($u)->getJson('/api/warehouse/products?ids[]=' . $p->id)->assertOk()->json();
        $this->assertEquals(124201, $rows[0]['het_price']);
    }

    public function test_warehouses_and_entities_ordered_by_code_not_name(): void
    {
        \App\Models\Warehouse::query()->delete();
        \App\Models\Entity::query()->delete();
        foreach ([['WH-C', 'STOK'], ['WH-A', 'BILLY MOTOR'], ['WH-B', 'USAHA BARU']] as [$code, $name]) {
            $e = \App\Models\Entity::create(['name' => $name, 'is_active' => true]);
            \App\Models\Warehouse::create(['entity_id' => $e->id, 'name' => $name, 'code' => $code]);
        }
        $u = $this->user('super_admin', null);
        $want = ['BILLY MOTOR', 'USAHA BARU', 'STOK']; // kode A, B, C; urutan nama akan berbeda
        $this->assertSame($want, collect($this->actingAs($u)->getJson('/api/warehouse/entities')->assertOk()->json())->pluck('name')->all());
        $this->assertSame($want, collect($this->actingAs($u)->getJson('/api/warehouse/active-entity')->assertOk()->json('warehouses'))->pluck('name')->all());
        $this->assertSame($want, collect($this->actingAs($u)->getJson('/api/warehouses')->assertOk()->json())->pluck('name')->all());
        $this->assertSame($want, collect($this->actingAs($u)->getJson('/api/expenses/entities')->assertOk()->json())->pluck('name')->all());
    }

    public function test_warehouse_dashboard_has_grid_list_toggle_and_search_returns_het(): void
    {
        $html = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        foreach (["setProductView('grid')", "setProductView('list')", 'wh_product_view', 'Harga Jual', 'b.rack_code'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $p = Product::create([
            'name' => 'AKI LIST', 'sku' => 'AKI-L', 'product_type' => 'product',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs'])->id,
            'price_tier_1' => 130000, 'price_tier_2' => 130000, 'het_price' => 124201, 'hpp_method' => 'fifo',
        ]);
        $u = $this->user('gudang', $this->w1->id);
        $row = collect($this->actingAs($u)->getJson('/api/warehouse/search-products?q=AKI+LIST')->assertOk()->json())->firstWhere('id', $p->id);
        $this->assertEquals(124201, $row['het_price']);
        $this->assertEquals(130000, $row['price']);
        $this->assertArrayNotHasKey('hpp', $row);
    }

    public function test_receipt_print_has_page_size_for_58_and_80mm(): void
    {
        $html = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('@page { size: ${w}mm auto; margin: 0 }', $html);
        $this->assertStringContainsString("const w = receiptPaper() === '58' ? 58 : 80;", $html);
        $this->assertStringContainsString('pos_receipt_paper', $html);
        $this->assertStringNotContainsString('width: 80mm', $html); // tak ada lebar kaku lagi
        $this->assertSame(2, substr_count($html, '${receiptPrintCss()}')); // pratinjau + cetak ulang riwayat
        $this->assertSame(2, substr_count($html, 'class="receipt-paper-select'));
    }
}
