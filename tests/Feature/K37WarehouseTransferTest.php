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

class K37WarehouseTransferTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudang;
    protected Warehouse $wa;
    protected Warehouse $wb;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id]);
        $e = Entity::create(['name' => 'E1', 'type' => 'company']);
        $this->wa = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $e->id]);
        $this->wb = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'entity_id' => $e->id]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $sup = Supplier::create(['name' => 'Sup']);
        $this->product = Product::create([
            'name' => 'Oli K37', 'sku' => 'K37-1', 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        foreach ([[10, 4000], [20, 5000]] as [$q, $c]) {
            StockBatch::create([
                'product_id' => $this->product->id, 'entity_id' => $e->id, 'warehouse_id' => $this->wa->id,
                'supplier_id' => $sup->id, 'purchase_price' => $c, 'unit_cost' => $c,
                'quantity_received' => $q, 'quantity_remaining' => $q, 'unit_id' => $unit->id,
                'received_at' => now()->subDays(3 - $q / 10),
            ]);
        }
    }

    private function stock(Warehouse $w): float
    {
        return (float) StockBatch::where('product_id', $this->product->id)->where('warehouse_id', $w->id)->sum('quantity_remaining');
    }

    private function move(array $over = [])
    {
        return $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-move', array_merge([
            'type' => 'transfer', 'product_id' => $this->product->id, 'quantity' => 15,
            'from_warehouse_id' => $this->wa->id, 'to_warehouse_id' => $this->wb->id, 'notes' => 'uji',
        ], $over));
    }

    private function card(Warehouse $w): array
    {
        return $this->actingAs($this->gudang)->getJson('/api/warehouse/stock-card?product_id=' . $this->product->id . '&warehouse_id=' . $w->id)
            ->assertOk()->json('data');
    }

    public function test_transfer_moves_stock_keeps_cost_total_unchanged_no_journal(): void
    {
        $journals = JournalEntry::count();
        $this->move()->assertOk();

        $this->assertEquals(15, $this->stock($this->wa));
        $this->assertEquals(15, $this->stock($this->wb));
        // LIFO (K95b): 15 diambil dari batch terbaru 20 @5000, biayanya ikut pindah
        $costs = StockBatch::where('warehouse_id', $this->wb->id)->orderBy('id')->get(['unit_cost', 'quantity_remaining']);
        $this->assertEquals([5000], $costs->pluck('unit_cost')->map(fn ($c) => (float) $c)->all());
        $this->assertEquals([15], $costs->pluck('quantity_remaining')->map(fn ($c) => (float) $c)->all());
        $this->assertSame($journals, JournalEntry::count());
    }

    public function test_transfer_rejects_over_stock_same_warehouse_and_zero(): void
    {
        $this->move(['quantity' => 31])->assertStatus(422)->assertJsonPath('success', false);
        $this->move(['to_warehouse_id' => $this->wa->id])->assertStatus(422);
        $this->move(['quantity' => 0])->assertStatus(422);
        $this->assertEquals(30, $this->stock($this->wa));
        $this->assertEquals(0, $this->stock($this->wb));
    }

    public function test_stock_card_shows_out_on_source_and_in_on_destination(): void
    {
        $this->move()->assertOk();

        $a = $this->card($this->wa);
        $out = collect($a['ledger'])->firstWhere('type', 'Transfer Keluar');
        $this->assertEquals(15, $out['qty_out']);
        $this->assertStringContainsString('Transfer ke Gudang B', $out['description']);
        $this->assertEquals(15, $a['ending_stock']);
        $this->assertEquals(0, $a['variance']);

        $b = $this->card($this->wb);
        $this->assertCount(1, $b['ledger']);
        $in = $b['ledger'][0];
        $this->assertEquals('Transfer Masuk', $in['type']);
        $this->assertEquals(15, $in['qty_in']);
        $this->assertStringContainsString('Transfer dari Gudang A', $in['description']);
        $this->assertEquals(0, $b['variance']);
    }

    public function test_transfer_page_roles_redirect_sidebar_and_history(): void
    {
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);

        $this->actingAs($this->gudang)->get('/warehouse/transfer')->assertOk()
            ->assertSee('Transfer Item Antar Gudang')->assertDontSee('Perpindahan Rak');
        $this->actingAs($admin)->get('/warehouse/transfer')->assertOk()->assertSee('Transfer Item Antar Gudang');
        $this->actingAs($this->gudang)->get('/warehouse/rack')->assertRedirect('/warehouse/transfer');
        $this->actingAs($kasir)->get('/warehouse/transfer')->assertForbidden();

        $this->move()->assertOk();
        $this->actingAs($this->gudang)->getJson('/api/warehouse/transfer-history?per_page=5')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.from_name', 'Gudang A')
            ->assertJsonPath('data.0.to_name', 'Gudang B')
            ->assertJsonPath('data.0.quantity', 15)
            ->assertJsonPath('data.0.notes', 'uji');
    }
}
