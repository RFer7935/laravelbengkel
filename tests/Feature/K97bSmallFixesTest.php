<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K97b: Item Keluar dari gudang pilihan, opname stok lebih dengan pemilik per baris. */
class K97bSmallFixesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Warehouse $whA;
    protected Warehouse $whB;
    protected Unit $unit;
    protected Supplier $sup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $legacy = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->whA = Warehouse::create(['entity_id' => $legacy->id, 'name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $this->whB = Warehouse::create(['entity_id' => $legacy->id, 'name' => 'Gudang B', 'code' => 'GB', 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
    }

    private function product(string $sku): Product
    {
        return Product::create([
            'name' => 'Barang ' . $sku, 'sku' => $sku, 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 80000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
    }

    private function batch(Product $p, Warehouse $wh, Entity $owner, float $qty): StockBatch
    {
        return StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $owner->id, 'warehouse_id' => $wh->id,
            'supplier_id' => $this->sup->id, 'purchase_price' => 10000, 'unit_cost' => 10000,
            'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $this->unit->id,
            'received_at' => now()->subDay(),
        ]);
    }

    public function test_stock_out_only_cuts_batches_of_chosen_warehouse(): void
    {
        $p = $this->product('K97B-1');
        $msy = Entity::where('code', 'MSY')->firstOrFail();
        $a = $this->batch($p, $this->whA, $msy, 10);
        $b = $this->batch($p, $this->whB, $msy, 10);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $p->id, 'quantity' => 4, 'from_warehouse_id' => $this->whA->id,
        ])->assertOk();

        $this->assertEquals(6, (float) $a->fresh()->quantity_remaining);
        $this->assertEquals(10, (float) $b->fresh()->quantity_remaining);
    }

    public function test_stock_out_shortage_names_the_chosen_warehouse(): void
    {
        $p = $this->product('K97B-2');
        $this->batch($p, $this->whA, Entity::where('code', 'MSY')->firstOrFail(), 10);

        $res = $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $p->id, 'quantity' => 5, 'from_warehouse_id' => $this->whB->id,
        ]);
        $res->assertStatus(422);
        $this->assertStringContainsString('Gudang B', $res->json('message'));
    }

    public function test_opname_surplus_rows_go_to_saldo_awal_ignoring_row_owner(): void
    {
        $p1 = $this->product('K97B-3');
        $p2 = $this->product('K97B-4');
        $blm = Entity::where('code', 'BLM')->firstOrFail();
        $dnl = Entity::where('code', 'DNL')->firstOrFail();

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-opname', [
            'warehouse_id' => $this->whA->id,
            'adjustments' => [
                ['product_id' => $p1->id, 'actual_stock' => 3, 'unit_cost' => 5000, 'entity_id' => $blm->id],
                ['product_id' => $p2->id, 'actual_stock' => 2, 'unit_cost' => 5000, 'entity_id' => $dnl->id],
            ],
        ])->assertOk();

        $this->assertEquals(Entity::opening()->id, StockBatch::where('product_id', $p1->id)->value('entity_id'));
        $this->assertEquals(Entity::opening()->id, StockBatch::where('product_id', $p2->id)->value('entity_id'));
    }
}
