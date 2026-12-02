<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\JournalEntry;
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

/** K95n: Item Masuk tanpa harga memakai modal terakhir; gudang nonaktif tidak jadi tujuan. */
class K95nStockInCostTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
    }

    private function product(?float $lastCost): array
    {
        $wh = Warehouse::create(['name' => 'Gudang N', 'code' => 'WH-N', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $p = Product::create([
            'name' => 'Oli N', 'sku' => 'OLI-N', 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 50000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        if ($lastCost !== null) {
            StockBatch::create([
                'product_id' => $p->id, 'entity_id' => Entity::opening()->id, 'warehouse_id' => $wh->id,
                'supplier_id' => Supplier::firstOrCreate(['name' => 'Sup'], [])->id, 'purchase_price' => $lastCost, 'unit_cost' => $lastCost,
                'quantity_received' => 5, 'quantity_remaining' => 5, 'unit_id' => $unit->id, 'received_at' => '2026-12-01',
            ]);
        }
        return [$p, $wh];
    }

    public function test_stock_in_without_price_uses_last_unit_cost_and_journal_value(): void
    {
        [$p, $wh] = $this->product(37000);
        $dest = Warehouse::create(['name' => 'Gudang D', 'code' => 'WH-D', 'is_active' => true]);

        $res = $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $p->id, 'quantity' => 2, 'to_warehouse_id' => $dest->id, 'purchase_price' => 0,
        ])->assertOk();
        $this->assertStringContainsString('37.000', $res->json('message'));

        $b = StockBatch::where('warehouse_id', $dest->id)->firstOrFail();
        $this->assertEquals(37000, (float) $b->unit_cost);
        $this->assertEquals(37000, (float) $b->purchase_price);

        $je = JournalEntry::latest('id')->firstOrFail();
        $this->assertEquals(74000, (float) $je->lines()->where('account_id', \App\Models\ChartOfAccount::where('code', '1-2010')->value('id'))->sum('debit'));
    }

    public function test_stock_in_without_price_and_without_history_is_rejected(): void
    {
        [$p, $wh] = $this->product(null);
        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $p->id, 'quantity' => 2, 'to_warehouse_id' => $wh->id,
        ])->assertStatus(422)->assertJsonFragment(['message' => 'Harga beli wajib diisi']);
    }

    public function test_stock_in_to_inactive_warehouse_is_422(): void
    {
        [$p, $wh] = $this->product(37000);
        $off = Warehouse::create(['name' => 'Gudang Off', 'code' => 'WH-OFF', 'is_active' => false]);
        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $p->id, 'quantity' => 2, 'to_warehouse_id' => $off->id, 'purchase_price' => 1000,
        ])->assertStatus(422);
        $this->assertSame(0, StockBatch::where('warehouse_id', $off->id)->count());
    }

    public function test_warehouse_picker_api_excludes_inactive(): void
    {
        Warehouse::create(['name' => 'Gudang On', 'code' => 'WH-ON', 'is_active' => true]);
        Warehouse::create(['name' => 'Gudang Off', 'code' => 'WH-OFF', 'is_active' => false]);

        $codes = collect($this->actingAs($this->admin)->getJson('/api/warehouses?active=1')->assertOk()->json())->pluck('code');
        $this->assertTrue($codes->contains('WH-ON'));
        $this->assertFalse($codes->contains('WH-OFF'));

        $all = collect($this->actingAs($this->admin)->getJson('/api/warehouses')->json())->pluck('code');
        $this->assertTrue($all->contains('WH-OFF'));

        $hdr = collect($this->actingAs($this->admin)->getJson('/api/warehouse/active-entity')->json('warehouses'))->pluck('code');
        $this->assertFalse($hdr->contains('WH-OFF'));
    }
}
