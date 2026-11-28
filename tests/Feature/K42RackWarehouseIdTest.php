<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Product;
use App\Models\RackLocation;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K42: rak live hanya punya entity_id; warehouse_id harus terisi. */
class K42RackWarehouseIdTest extends TestCase
{
    use RefreshDatabase;

    protected function wh(): Warehouse
    {
        $e = Entity::create(['name' => 'E' . uniqid(), 'is_active' => true]);
        return Warehouse::create(['entity_id' => $e->id, 'name' => $e->name, 'code' => 'W' . uniqid(), 'is_active' => true]);
    }

    protected function legacyRack(Warehouse $w): int
    {
        return DB::table('rack_locations')->insertGetId(['code' => 'L-' . uniqid(), 'entity_id' => $w->entity_id, 'warehouse_id' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_migration_fills_warehouse_id_and_product_racks(): void
    {
        $w = $this->wh();
        $rid = $this->legacyRack($w);
        $cat = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = \App\Models\Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);
        $p = Product::create(['sku' => 'K42-1', 'name' => 'Busi', 'category_id' => $cat->id, 'base_unit_id' => $unit->id, 'price_tier_1' => 1000, 'rack_location_id' => $rid]);
        $this->assertNull(DB::table('rack_locations')->where('id', $rid)->value('warehouse_id'));

        (require database_path('migrations/2026_11_28_000100_fill_rack_locations_warehouse_id.php'))->up();
        (require database_path('migrations/2026_11_28_000100_fill_rack_locations_warehouse_id.php'))->up(); // idempoten

        $this->assertEquals($w->id, DB::table('rack_locations')->where('id', $rid)->value('warehouse_id'));
        $this->assertDatabaseHas('product_racks', ['product_id' => $p->id, 'warehouse_id' => $w->id, 'rack_location_id' => $rid]);
        $this->assertSame(1, DB::table('product_racks')->where('product_id', $p->id)->count());
    }

    public function test_create_with_only_entity_or_only_warehouse_fills_the_other(): void
    {
        $w = $this->wh();
        $a = RackLocation::create(['code' => 'A-1', 'entity_id' => $w->entity_id]);
        $b = RackLocation::create(['code' => 'B-1', 'warehouse_id' => $w->id]);
        $this->assertEquals($w->id, $a->fresh()->warehouse_id);
        $this->assertEquals($w->entity_id, $b->fresh()->entity_id);
    }

    public function test_legacy_racks_are_included_in_warehouse_rack_lookup_after_migration(): void
    {
        $w = $this->wh();
        $rid = $this->legacyRack($w);
        (require database_path('migrations/2026_11_28_000100_fill_rack_locations_warehouse_id.php'))->up();
        $this->assertTrue(RackLocation::where('warehouse_id', $w->id)->where('id', $rid)->exists());
    }
}
