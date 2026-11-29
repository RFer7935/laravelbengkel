<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K58WarehouseTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudang;
    protected Warehouse $wa;
    protected Warehouse $wb;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id]);
        $e = Entity::create(['name' => 'E1', 'type' => 'company']);
        $this->wa = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $e->id]);
        $this->wb = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'entity_id' => $e->id]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
    }

    private function product(string $name, array $over = []): Product
    {
        return Product::create($over + [
            'name' => $name, 'sku' => 'K58-' . $name, 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
    }

    private function opname(Product $p, float $actual, ?float $cost = null)
    {
        return $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-opname', [
            'warehouse_id' => $this->wa->id,
            'adjustments' => [['product_id' => $p->id, 'actual_stock' => $actual, 'unit_cost' => $cost]],
        ]);
    }

    public function test_surplus_without_cost_needs_unit_cost_per_row(): void
    {
        $p = $this->product('Tanpa HPP');
        $row = $this->actingAs($this->gudang)->getJson('/api/warehouse/products?q=Tanpa&warehouse_id=' . $this->wa->id)->json('0');
        $this->assertTrue($row['needs_cost']);

        $this->opname($p, 5)->assertStatus(422)->assertJsonPath('product_id', $p->id);
        $this->assertSame(0, StockBatch::where('product_id', $p->id)->count());
    }

    public function test_surplus_with_given_cost_makes_batch_sets_hpp_and_journal(): void
    {
        $p = $this->product('Dengan HPP');
        $journals = JournalEntry::count();

        $this->opname($p, 5, 7000)->assertOk()->assertJsonPath('success', true);

        $b = StockBatch::where('product_id', $p->id)->first();
        $this->assertEquals(7000, (float) $b->unit_cost);
        $this->assertEquals(5, (float) $b->quantity_remaining);
        $this->assertEquals(7000, (float) $p->fresh()->hpp);
        $this->assertSame($journals + 1, JournalEntry::count());
        $this->assertFalse($this->actingAs($this->gudang)->getJson('/api/warehouse/products?q=Dengan')->json('0.needs_cost'));
    }

    public function test_filter_and_sort(): void
    {
        $b1 = Brand::create(['name' => 'Honda']);
        $c2 = Category::create(['name' => 'Ban']);
        $this->product('Bbb', ['brand_id' => $b1->id]);
        $this->product('Aaa', ['category_id' => $c2->id]);
        $this->product('Ccc');

        $names = fn (string $qs) => collect($this->actingAs($this->gudang)->getJson('/api/warehouse/products?' . $qs)->assertOk()->json())->pluck('name')->all();
        $this->assertSame(['Aaa'], $names('category_id=' . $c2->id));
        $this->assertSame(['Bbb'], $names('brand_id=' . $b1->id));
        $this->assertSame(['Ccc', 'Bbb', 'Aaa'], $names('sort=name&dir=desc'));
        $this->assertSame(['Aaa', 'Bbb', 'Ccc'], $names('sort=bogus; drop&dir=asc'));

        $stocked = Product::where('name', 'Ccc')->first();
        StockBatch::create(['product_id' => $stocked->id, 'entity_id' => $this->wa->entity_id, 'warehouse_id' => $this->wa->id,
            'purchase_price' => 1, 'unit_cost' => 1, 'quantity_received' => 9, 'quantity_remaining' => 9, 'unit_id' => $this->unit->id, 'received_at' => now()]);
        $this->assertSame('Ccc', $names('sort=stock&dir=desc&warehouse_id=' . $this->wa->id)[0]);

        $f = $this->actingAs($this->gudang)->getJson('/api/warehouse/product-filters')->assertOk()->json();
        $this->assertContains('Honda', collect($f['brands'])->pluck('name')->all());
    }

    public function test_search_with_page_is_paginated_and_warehouse_stock_follows_transfer(): void
    {
        foreach (range(1, 3) as $i) {
            $this->product("Kampas $i");
        }
        $r = $this->actingAs($this->gudang)->getJson('/api/warehouse/products?q=Kampas&per_page=2&page=2')->assertOk();
        $this->assertCount(1, $r->json());
        $this->assertSame('3', $r->headers->get('X-Total'));

        $p = Product::where('name', 'Kampas 1')->first();
        StockBatch::create(['product_id' => $p->id, 'entity_id' => $this->wa->entity_id, 'warehouse_id' => $this->wa->id,
            'purchase_price' => 1, 'unit_cost' => 1, 'quantity_received' => 10, 'quantity_remaining' => 10, 'unit_id' => $this->unit->id, 'received_at' => now()]);
        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer', 'product_id' => $p->id, 'quantity' => 4,
            'from_warehouse_id' => $this->wa->id, 'to_warehouse_id' => $this->wb->id,
        ])->assertOk();

        $rows = collect($this->actingAs($this->gudang)->getJson('/api/warehouse/product-warehouse-stock?product_id=' . $p->id)->assertOk()->json())->keyBy('warehouse_id');
        $this->assertEquals(6, $rows[$this->wa->id]['stock']);
        $this->assertEquals(4, $rows[$this->wb->id]['stock']);
    }
}
