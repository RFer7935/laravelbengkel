<?php

namespace Tests\Feature;

use App\Models\BatchMovement;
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

/** K95b: LIFO lintas gudang, saldo awal paling akhir, pemilik batch tetap pada transfer. */
class K95bLifoTest extends TestCase
{
    use RefreshDatabase;

    protected Warehouse $wa;
    protected Warehouse $wc;
    protected Product $kampas;
    protected Entity $blm;
    protected Entity $opening;
    protected Unit $unit;
    protected Supplier $sup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $legacy = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->wa = Warehouse::create(['entity_id' => $legacy->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->wc = Warehouse::create(['entity_id' => $legacy->id, 'name' => 'Gudang C', 'code' => 'GC']);
        $this->blm = Entity::where('code', 'BLM')->firstOrFail();
        $this->opening = Entity::opening();
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
        $this->kampas = Product::create([
            'name' => 'Kampas', 'sku' => 'KMP-1', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 80000, 'price_tier_2' => 80000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
    }

    private function batch(Entity $owner, Warehouse $wh, float $qty, float $cost, $receivedAt): StockBatch
    {
        return StockBatch::create([
            'product_id' => $this->kampas->id, 'entity_id' => $owner->id, 'warehouse_id' => $wh->id,
            'supplier_id' => $this->sup->id, 'purchase_price' => $cost, 'unit_cost' => $cost,
            'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $this->unit->id,
            'received_at' => $receivedAt,
        ]);
    }

    private function user(string $role, ?int $wh = null): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true, 'warehouse_id' => $wh]);
    }

    private function sell(User $u, float $qty)
    {
        return $this->actingAs($u)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => [['product_id' => $this->kampas->id, 'quantity' => $qty, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ]);
    }

    public function test_cashier_sale_is_lifo_across_warehouses_with_opening_last(): void
    {
        $open = $this->batch($this->opening, $this->wa, 10, 40000, now()->subMonths(2));
        $blm = $this->batch($this->blm, $this->wc, 4, 42000, now()->subDay());

        $this->sell($this->user('kasir', $this->wa->id), 6)->assertCreated();

        $this->assertEquals(0, $blm->fresh()->quantity_remaining);
        $this->assertEquals(8, $open->fresh()->quantity_remaining);

        $moves = BatchMovement::where('type', 'sale')->orderBy('id')->get();
        $this->assertCount(2, $moves);
        $this->assertEquals($this->blm->id, $moves[0]->entity_id);
        $this->assertEquals(-4.0, $moves[0]->qty);
        $this->assertEquals(42000.0, $moves[0]->unit_cost);
        $this->assertEquals($this->opening->id, $moves[1]->entity_id);
        $this->assertEquals(-2.0, $moves[1]->qty);

        // Sisa 8: menjual 11 lagi ditolak, stok tak berubah.
        $this->sell($this->user('kasir', $this->wa->id), 11)->assertStatus(422);
        $this->assertEquals(8, $open->fresh()->quantity_remaining);
    }

    public function test_transfer_keeps_owner_and_age(): void
    {
        $at = now()->subDays(20)->startOfSecond();
        $blm = $this->batch($this->blm, $this->wc, 5, 42000, $at);

        $this->actingAs($this->user('gudang'))->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer', 'product_id' => $this->kampas->id, 'quantity' => 3,
            'from_warehouse_id' => $this->wc->id, 'to_warehouse_id' => $this->wa->id,
        ])->assertOk();

        $dest = StockBatch::where('warehouse_id', $this->wa->id)->firstOrFail();
        $this->assertEquals($this->blm->id, $dest->entity_id);
        $this->assertEquals($at->timestamp, $dest->received_at->timestamp);
        $this->assertEquals(42000.0, (float) $dest->unit_cost);
        $this->assertEquals(2, $blm->fresh()->quantity_remaining);
        $this->assertEquals(['transfer_out', 'transfer_in'], BatchMovement::whereIn('type', ['transfer_out', 'transfer_in'])->orderBy('id')->pluck('type')->all());
    }

    public function test_stock_out_opening_first_consumes_opening_before_newer(): void
    {
        $open = $this->batch($this->opening, $this->wa, 10, 40000, now()->subMonths(2));
        $blm = $this->batch($this->blm, $this->wa, 4, 42000, now()->subDay());

        $this->actingAs($this->user('gudang'))->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $this->kampas->id, 'quantity' => 3,
            'from_warehouse_id' => $this->wa->id, 'opening_mode' => 'opening_first',
        ])->assertOk();

        $this->assertEquals(7, $open->fresh()->quantity_remaining);
        $this->assertEquals(4, $blm->fresh()->quantity_remaining);
    }

    public function test_stock_out_skip_opening_zeroes_opening_and_logs_it(): void
    {
        $open = $this->batch($this->opening, $this->wa, 10, 40000, now()->subMonths(2));
        $blm = $this->batch($this->blm, $this->wa, 4, 42000, now()->subDay());

        $this->actingAs($this->user('gudang'))->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $this->kampas->id, 'quantity' => 3,
            'from_warehouse_id' => $this->wa->id, 'opening_mode' => 'skip_opening',
        ])->assertOk();

        $this->assertEquals(0, $open->fresh()->quantity_remaining);
        $this->assertEquals(1, $blm->fresh()->quantity_remaining);
        $this->assertDatabaseHas('physical_stock_logs', ['product_id' => $this->kampas->id, 'event_type' => 'opening_exhausted']);
        $this->assertEquals(-10.0, (float) BatchMovement::where('type', 'opening_exhausted')->value('qty'));
    }

    public function test_stock_in_defaults_to_opening_owner_and_honours_requested_owner(): void
    {
        $this->batch($this->opening, $this->wa, 2, 40000, now()->subMonths(2));
        $gudang = $this->user('gudang');

        $this->actingAs($gudang)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $this->kampas->id, 'quantity' => 1, 'to_warehouse_id' => $this->wa->id, 'purchase_price' => 41000,
        ])->assertOk();
        $this->assertEquals($this->opening->id, StockBatch::orderByDesc('id')->first()->entity_id);

        $this->actingAs($gudang)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $this->kampas->id, 'quantity' => 1, 'to_warehouse_id' => $this->wa->id,
            'purchase_price' => 41000, 'entity_id' => $this->blm->id,
        ])->assertOk();
        $this->assertEquals($this->blm->id, StockBatch::orderByDesc('id')->first()->entity_id);
        $this->assertEquals(2, BatchMovement::where('type', 'in_stock')->count());
    }
}
