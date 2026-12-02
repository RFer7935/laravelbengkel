<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K95kBreakdownWarehouseTest extends TestCase
{
    use RefreshDatabase;

    public function test_breakdown_per_gudang_tanpa_entity_id_dan_rak_per_warehouse_id(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $w1 = Warehouse::create(['entity_id' => null, 'name' => 'Gudang Baru 1', 'code' => 'N1']);
        $w2 = Warehouse::create(['entity_id' => null, 'name' => 'Gudang Baru 2', 'code' => 'N2']);
        $owner = Entity::where('code', 'BLM')->firstOrFail();
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
        $p = Product::create([
            'name' => 'Kampas', 'sku' => 'KMP-K', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 80000, 'price_tier_2' => 80000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        foreach ([[$w1, 7], [$w2, 3]] as [$wh, $qty]) {
            StockBatch::create([
                'product_id' => $p->id, 'entity_id' => $owner->id, 'warehouse_id' => $wh->id,
                'supplier_id' => $sup->id, 'purchase_price' => 1000, 'unit_cost' => 1000,
                'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $unit->id,
                'received_at' => now(),
            ]);
        }
        $rack = RackLocation::create(['code' => 'R-N2', 'warehouse_id' => $w2->id]);
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $w2->id, 'rack_location_id' => $rack->id]);

        $rows = collect(Product::find($p->id)->stock_breakdown)->keyBy('warehouse_id');

        $this->assertCount(2, $rows);
        $this->assertEquals(7, $rows[$w1->id]['base_qty']);
        $this->assertEquals(3, $rows[$w2->id]['base_qty']);
        $this->assertNull($rows[$w1->id]['rack_code']);
        $this->assertSame('R-N2', $rows[$w2->id]['rack_code']);
        $this->assertNull($rows[$w2->id]['entity_id']);
    }

    public function test_ui_gudang_mencocokkan_baris_lewat_warehouse_id(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $u = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id, 'is_active' => true]);

        $html = $this->actingAs($u)->get('/dashboard-warehouse')->assertOk()->getContent();
        $this->assertStringContainsString('String(x.warehouse_id) === String(activeWarehouseId)', $html);
        $this->assertStringContainsString('.json()).warehouse_id ?? null', $html);
        $this->assertStringNotContainsString('activeEntityId', $html);
        $this->assertStringNotContainsString('x.entity_id) === String(active', $html);

        $js = file_get_contents(public_path('js/product-card.js'));
        $this->assertStringContainsString('String(b.warehouse_id) === String(activeId)', $js);
        $this->assertStringNotContainsString('b.entity_id', $js);
    }
}
