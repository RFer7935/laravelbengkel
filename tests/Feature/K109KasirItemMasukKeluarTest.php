<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\StockDocument;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K109: saklar Item Masuk / Item Keluar untuk kasir; jenis dokumen ditegakkan di server. */
class K109KasirItemMasukKeluarTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wh;
    private Product $product;
    private Entity $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->wh = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->owner = Entity::where('code', 'MSY')->firstOrFail();
        $this->product = Product::create([
            'name' => 'Kampas', 'sku' => 'K109-1', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 80000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $this->owner->id, 'warehouse_id' => $this->wh->id,
            'purchase_price' => 1000, 'unit_cost' => 1000, 'quantity_received' => 20, 'quantity_remaining' => 20,
            'unit_id' => $unit->id, 'received_at' => '2026-12-01',
        ]);
    }

    private function user(string $role, array $grant = []): User
    {
        $r = Role::where('name', $role)->firstOrFail();
        if ($grant) {
            $r->permissions()->syncWithoutDetaching(Permission::whereIn('name', $grant)->pluck('id')->all());
        }

        return User::factory()->create(['role_id' => $r->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
    }

    private function body(string $type): array
    {
        return array_merge([
            'type' => $type, 'doc_date' => '2026-12-08', 'warehouse_id' => $this->wh->id,
            'items' => [['product_id' => $this->product->id, 'qty' => 2, 'unit_price' => 1000]],
        ], $type === 'in' ? ['entity_id' => $this->owner->id] : [], $type === 'transfer' ? ['to_warehouse_id' => Warehouse::where('code', 'GB')->value('id')] : []);
    }

    public function test_tanpa_izin_halaman_dan_api_403_serta_menu_tak_tampil(): void
    {
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->get('/warehouse/item-stok')->assertForbidden();
        $this->actingAs($kasir)->postJson('/api/warehouse/stock-documents', $this->body('in'))->assertForbidden();
        $this->actingAs($kasir)->getJson('/api/warehouse/stock-documents')->assertForbidden();
        $this->actingAs($kasir)->get('/dashboard-cashier')->assertOk()->assertDontSee('Item Masuk / Keluar');
    }

    public function test_item_masuk_saja_hanya_boleh_jenis_in(): void
    {
        $kasir = $this->user('kasir', ['item_masuk']);
        $this->actingAs($kasir)->get('/dashboard-cashier')->assertOk()->assertSee('Item Masuk / Keluar');
        $this->actingAs($kasir)->get('/warehouse/item-stok')->assertOk()->assertSee('data-tab="in"', false)->assertDontSee('data-tab="out"', false);

        $id = $this->actingAs($kasir)->postJson('/api/warehouse/stock-documents', $this->body('in'))->assertOk()->json('id');
        $this->actingAs($kasir)->postJson('/api/warehouse/stock-documents', $this->body('out'))->assertForbidden();
        $this->actingAs($kasir)->postJson('/api/warehouse/stock-documents', $this->body('transfer'))->assertForbidden();

        // riwayat hanya jenis yang diizinkan; dokumen out buatan gudang tak terbaca
        $outId = $this->actingAs($this->user('gudang'))->postJson('/api/warehouse/stock-documents', $this->body('out'))->assertOk()->json('id');
        $rows = collect($this->actingAs($kasir)->getJson('/api/warehouse/stock-documents')->assertOk()->json('data'));
        $this->assertSame(['in'], $rows->pluck('type')->unique()->values()->all());
        $this->actingAs($kasir)->getJson('/api/warehouse/stock-documents/' . $id)->assertOk();
        $this->actingAs($kasir)->getJson('/api/warehouse/stock-documents/' . $outId)->assertForbidden();
        $this->actingAs($kasir)->postJson('/api/warehouse/stock-documents/' . $outId . '/cancel')->assertForbidden();

        // pembacaan untuk form tersedia; bagian gudang lain tetap tertutup
        $this->actingAs($kasir)->getJson('/api/warehouses?active=1')->assertOk();
        $this->actingAs($kasir)->getJson('/api/warehouse/products?warehouse_id=' . $this->wh->id)->assertOk();
        $this->actingAs($kasir)->postJson('/api/warehouse/stock-move', [])->assertForbidden();
        $this->actingAs($kasir)->getJson('/api/warehouse/purchase-summary')->assertForbidden();
    }

    public function test_item_keluar_saja_hanya_jenis_out_dan_ubah_batal_butuh_ubah_item_keluar(): void
    {
        $kasir = $this->user('kasir', ['item_keluar']);
        $this->actingAs($kasir)->get('/warehouse/item-stok')->assertOk()->assertSee('data-tab="out"', false)->assertDontSee('data-tab="in"', false);

        $id = $this->actingAs($kasir)->postJson('/api/warehouse/stock-documents', $this->body('out'))->assertOk()->json('id');
        $this->actingAs($kasir)->postJson('/api/warehouse/stock-documents', $this->body('in'))->assertForbidden();

        // tanpa ubah_item_keluar: tak boleh ubah/batal
        $this->actingAs($kasir)->putJson('/api/warehouse/stock-documents/' . $id, $this->body('out'))->assertForbidden();
        $this->actingAs($kasir)->postJson('/api/warehouse/stock-documents/' . $id . '/cancel')->assertForbidden();

        Role::where('name', 'kasir')->first()->permissions()->attach(Permission::where('name', 'ubah_item_keluar')->value('id'));
        $this->actingAs($kasir)->postJson('/api/warehouse/stock-documents/' . $id . '/cancel')->assertOk();
        $this->assertSame('cancelled', StockDocument::find($id)->status);
    }

    public function test_gudang_tetap_bisa_semua_jenis(): void
    {
        $gudang = $this->user('gudang');
        foreach (['in', 'out', 'transfer'] as $t) {
            $this->actingAs($gudang)->postJson('/api/warehouse/stock-documents', $this->body($t))->assertOk();
        }
        $this->assertCount(3, $this->actingAs($gudang)->getJson('/api/warehouse/stock-documents')->json('data'));
    }

    public function test_migrasi_idempoten_dan_bawaan_mati_untuk_kasir(): void
    {
        $m = require database_path('migrations/2026_12_08_000100_create_item_masuk_keluar_permissions.php');
        $m->up();
        $m->up();
        $this->assertSame(1, Permission::where('name', 'item_masuk')->count());
        $this->assertSame(1, Permission::where('name', 'item_keluar')->count());
        $this->assertSame('Item Masuk (tanpa faktur)', Permission::where('name', 'item_masuk')->value('label'));

        $m->down();
        $this->assertSame(0, Permission::whereIn('name', ['item_masuk', 'item_keluar'])->count());
        $m->up();
        $granted = Role::whereHas('permissions', fn ($q) => $q->where('name', 'item_masuk'))->pluck('name')->all();
        $this->assertSame(['super_admin'], $granted);
    }
}
