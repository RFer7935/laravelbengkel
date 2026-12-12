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

/** K126: bucket Stok Awal (<2027) / Stok 2027 ditentukan server menurut jenis alur, tanpa pilihan operator. */
class K126AutoBucketTest extends TestCase
{
    use RefreshDatabase;

    protected Warehouse $wh;
    protected Product $p;
    protected Entity $opening;
    protected Entity $blm;
    protected Unit $unit;
    protected User $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $legacy = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->wh = Warehouse::create(['entity_id' => $legacy->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->opening = Entity::opening();
        $this->blm = Entity::where('code', 'BLM')->firstOrFail();
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->p = Product::create([
            'name' => 'Kampas', 'sku' => 'KMP-126', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 80000, 'price_tier_2' => 80000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id, 'is_active' => true]);
    }

    private function batch(Entity $owner, float $qty, $at): StockBatch
    {
        return StockBatch::create([
            'product_id' => $this->p->id, 'entity_id' => $owner->id, 'warehouse_id' => $this->wh->id,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Sup'], [])->id, 'purchase_price' => 40000, 'unit_cost' => 40000,
            'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $this->unit->id, 'received_at' => $at,
        ]);
    }

    private function move(array $body)
    {
        return $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-move', $body + ['product_id' => $this->p->id]);
    }

    private function doc(string $type, array $items, array $over = [])
    {
        return $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-documents', array_merge([
            'type' => $type, 'doc_date' => now()->toDateString(), 'warehouse_id' => $this->wh->id, 'items' => $items,
        ], $over));
    }

    public function test_item_masuk_dokumen_selalu_stok_awal_walau_klien_kirim_pemilik(): void
    {
        $this->doc('in', [['product_id' => $this->p->id, 'qty' => 4, 'unit_price' => 41000]], ['entity_id' => $this->blm->id])->assertOk();

        $b = StockBatch::where('product_id', $this->p->id)->firstOrFail();
        $this->assertEquals($this->opening->id, $b->entity_id);
        $this->assertEquals(4, $b->quantity_remaining);
    }

    public function test_item_masuk_stock_move_dan_surplus_penyesuaian_masuk_stok_awal(): void
    {
        $this->batch($this->blm, 2, now()->subDay()); // sudah ada stok 2027; Item Masuk tetap ke Stok Awal
        $this->move(['type' => 'in', 'quantity' => 3, 'to_warehouse_id' => $this->wh->id, 'purchase_price' => 41000, 'entity_id' => $this->blm->id])->assertOk();
        $this->assertEquals($this->opening->id, StockBatch::orderByDesc('id')->first()->entity_id);

        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->p->id, 'stock' => 10, 'warehouse_id' => $this->wh->id, 'owner_entity_id' => $this->blm->id,
        ])->assertOk();
        $last = StockBatch::orderByDesc('id')->first();
        $this->assertEquals($this->opening->id, $last->entity_id);
        $this->assertEquals(5, $last->quantity_remaining);
    }

    public function test_item_keluar_memotong_stok_awal_dulu_lalu_2027(): void
    {
        $open = $this->batch($this->opening, 3, now()->subMonths(2));
        $r = $this->batch($this->blm, 5, now()->subDay());

        $this->doc('out', [['product_id' => $this->p->id, 'qty' => 4]])->assertOk();

        $this->assertEquals(0, $open->fresh()->quantity_remaining);
        $this->assertEquals(4, $r->fresh()->quantity_remaining);
    }

    public function test_item_keluar_stock_move_sama_dan_skip_opening_dari_klien_diabaikan(): void
    {
        $open = $this->batch($this->opening, 3, now()->subMonths(2));
        $r = $this->batch($this->blm, 5, now()->subDay());

        $this->move(['type' => 'out', 'quantity' => 4, 'from_warehouse_id' => $this->wh->id, 'opening_mode' => 'skip_opening'])->assertOk();

        $this->assertEquals(0, $open->fresh()->quantity_remaining);
        $this->assertEquals(4, $r->fresh()->quantity_remaining);
        $this->assertDatabaseMissing('physical_stock_logs', ['event_type' => 'opening_exhausted']);
    }

    public function test_item_keluar_mode_auto_dari_klien_lama_tidak_mengubah_aturan(): void
    {
        $open = $this->batch($this->opening, 3, now()->subMonths(2));
        $r = $this->batch($this->blm, 5, now()->subDay());

        $this->doc('out', [['product_id' => $this->p->id, 'qty' => 2, 'opening_mode' => 'auto']])->assertOk();

        $this->assertEquals(1, $open->fresh()->quantity_remaining);
        $this->assertEquals(5, $r->fresh()->quantity_remaining);
    }

    public function test_ubah_dokumen_item_keluar_menerapkan_aturan_otomatis(): void
    {
        $open = $this->batch($this->opening, 3, now()->subMonths(2));
        $r = $this->batch($this->blm, 5, now()->subDay());
        $id = $this->doc('out', [['product_id' => $this->p->id, 'qty' => 1]])->assertOk()->json('id');

        $this->actingAs($this->gudang)->putJson("/api/warehouse/stock-documents/{$id}", [
            'doc_date' => now()->toDateString(), 'warehouse_id' => $this->wh->id,
            'items' => [['product_id' => $this->p->id, 'qty' => 4, 'opening_mode' => 'skip_opening']],
        ])->assertOk();

        $this->assertEquals(0, $open->fresh()->quantity_remaining);
        $this->assertEquals(4, $r->fresh()->quantity_remaining);
    }

    public function test_opname_kurang_stok_awal_dulu_lalu_2027_dan_lebih_ke_stok_awal(): void
    {
        $open = $this->batch($this->opening, 3, now()->subMonths(2));
        $r = $this->batch($this->blm, 5, now()->subDay());

        // fisik 4 dari sistem 8 -> kurang 4
        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-opname', [
            'warehouse_id' => $this->wh->id,
            'adjustments' => [['product_id' => $this->p->id, 'actual_stock' => 4, 'entity_id' => $this->blm->id]],
            'opening_mode' => 'skip_opening',
        ])->assertOk();
        $this->assertEquals(0, $open->fresh()->quantity_remaining);
        $this->assertEquals(4, $r->fresh()->quantity_remaining);

        // fisik 9 dari sistem 4 -> lebih 5, jadi batch Stok Awal baru
        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-opname', [
            'warehouse_id' => $this->wh->id,
            'adjustments' => [['product_id' => $this->p->id, 'actual_stock' => 9, 'entity_id' => $this->blm->id]],
        ])->assertOk();
        $new = StockBatch::orderByDesc('id')->first();
        $this->assertEquals($this->opening->id, $new->entity_id);
        $this->assertEquals(5, $new->quantity_remaining);
    }

    public function test_opname_satuan_kurang_dan_lebih(): void
    {
        $open = $this->batch($this->opening, 3, now()->subMonths(2));
        $r = $this->batch($this->blm, 5, now()->subDay());

        $this->move(['type' => 'opname', 'quantity' => 6, 'warehouse_id' => $this->wh->id])->assertOk();
        $this->assertEquals(1, $open->fresh()->quantity_remaining);
        $this->assertEquals(5, $r->fresh()->quantity_remaining);

        $this->move(['type' => 'opname', 'quantity' => 8, 'warehouse_id' => $this->wh->id, 'entity_id' => $this->blm->id])->assertOk();
        $this->assertEquals($this->opening->id, StockBatch::orderByDesc('id')->first()->entity_id);
    }

    public function test_penjualan_tetap_2027_dulu_lalu_stok_awal(): void
    {
        $open = $this->batch($this->opening, 10, now()->subMonths(2));
        $r = $this->batch($this->blm, 4, now()->subDay());
        $kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);

        $this->actingAs($kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => [['product_id' => $this->p->id, 'quantity' => 6, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ])->assertCreated();

        $this->assertEquals(0, $r->fresh()->quantity_remaining);
        $this->assertEquals(8, $open->fresh()->quantity_remaining);
    }

    public function test_halaman_tanpa_popup_dan_ada_petunjuk(): void
    {
        $js = file_get_contents(public_path('js/stock-document.js'));
        $this->assertStringContainsString('otomatis masuk Stok Awal', $js);
        $this->assertStringContainsString('otomatis memotong Stok Awal', $js);
        $this->assertStringNotContainsString('askOwner', $js);
        $partial = file_get_contents(resource_path('views/partials/k95-stock-owner.blade.php'));
        $this->assertStringNotContainsString('askOpeningMode', $partial);
        $this->assertStringNotContainsString('skip_opening', $partial);
    }
}
