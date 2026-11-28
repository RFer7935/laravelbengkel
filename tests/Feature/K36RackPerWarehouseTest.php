<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K36: satu produk punya rak berbeda di tiap gudang. */
class K36RackPerWarehouseTest extends TestCase
{
    use RefreshDatabase;

    private function wh(string $name, string $code): array
    {
        $e = Entity::create(['name' => $name, 'is_active' => true]);
        $w = Warehouse::create(['entity_id' => $e->id, 'name' => $name, 'code' => $code, 'is_active' => true]);
        return [$e, $w];
    }

    private function product(array $extra = []): Product
    {
        $cat = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = \App\Models\Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);
        return Product::create($extra + ['sku' => 'K36-' . uniqid(), 'name' => 'Busi', 'category_id' => $cat->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 1000]);
    }

    public function test_breakdown_has_rack_code_per_warehouse_ordered_by_code(): void
    {
        [$eB, $wB] = $this->wh('AAA Terakhir', 'WH-B');
        [$eA, $wA] = $this->wh('ZZZ Pertama', 'WH-A');
        $rA = RackLocation::create(['code' => 'RE-1', 'entity_id' => $eA->id, 'warehouse_id' => $wA->id]);
        $rB = RackLocation::create(['code' => 'RU-4', 'entity_id' => $eB->id, 'warehouse_id' => $wB->id]);
        $p = $this->product();
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $wA->id, 'rack_location_id' => $rA->id]);
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $wB->id, 'rack_location_id' => $rB->id]);

        $bd = Product::find($p->id)->stock_breakdown;
        $mine = array_values(array_filter($bd, fn ($b) => in_array($b['entity_id'], [$eA->id, $eB->id])));
        $this->assertSame([$eA->id, $eB->id], array_column($mine, 'entity_id')); // WH-A sebelum WH-B walau nama terbalik
        $this->assertSame(['RE-1', 'RU-4'], array_column($mine, 'rack_code'));

        // ganti nama tidak mengubah urutan; tanpa baris rak = null
        $wA->update(['name' => 'AAAA']);
        Entity::find($eA->id)->update(['name' => 'AAAA']);
        $q = $this->product();
        $mine = array_values(array_filter(Product::find($q->id)->stock_breakdown, fn ($b) => in_array($b['entity_id'], [$eA->id, $eB->id])));
        $this->assertSame([$eA->id, $eB->id], array_column($mine, 'entity_id'));
        $this->assertSame([null, null], array_column($mine, 'rack_code'));
    }

    public function test_page_context_has_no_per_product_queries(): void
    {
        [$e, $w] = $this->wh('Satu', 'WH-1');
        $r = RackLocation::create(['code' => 'R-1', 'entity_id' => $e->id, 'warehouse_id' => $w->id]);
        $ps = [$this->product(), $this->product(), $this->product()];
        foreach ($ps as $p) {
            ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $w->id, 'rack_location_id' => $r->id]);
        }
        $ids = array_map(fn ($p) => $p->id, $ps);
        Product::preloadPageContext($ids);
        try {
            $models = Product::whereIn('id', $ids)->get();
            DB::enableQueryLog();
            foreach ($models as $m) {
                $this->assertSame('R-1', collect($m->stock_breakdown)->firstWhere('entity_id', $e->id)['rack_code']);
            }
            $rackQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'product_racks'))->count();
            $this->assertSame(0, $rackQueries);
        } finally {
            Product::$pageCtx = null;
        }
    }

    public function test_migration_backfills_legacy_rack_into_owning_warehouse(): void
    {
        [$e, $w] = $this->wh('Satu', 'WH-1');
        $r = RackLocation::create(['code' => 'R-9', 'entity_id' => $e->id, 'warehouse_id' => $w->id]);
        $orphan = RackLocation::create(['code' => 'R-0', 'entity_id' => $e->id]);
        $p = $this->product(['rack_location_id' => $r->id]);
        $q = $this->product(['rack_location_id' => $orphan->id]);
        DB::table('product_racks')->delete();

        (include base_path('database/migrations/2026_11_28_000000_create_product_racks_table.php'))->up();

        $this->assertSame(1, ProductRack::where('product_id', $p->id)->where('warehouse_id', $w->id)->where('rack_location_id', $r->id)->count());
        $this->assertSame(0, ProductRack::where('product_id', $q->id)->count());
        $this->assertSame($r->id, $p->fresh()->rack_location_id); // kolom lama utuh
    }
}
