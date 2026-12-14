<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K138: opname dari beranda gudang (stock-move type=opname) harus masuk Riwayat Opname + bisa dikoreksi; gudang bawaan = gudang akun. */
class RegresiBOpnameBerandaTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $whA;
    private Warehouse $whB;
    private User $admin;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $entity = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->whA = Warehouse::create(['entity_id' => $entity->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->whB = Warehouse::create(['entity_id' => $entity->id, 'name' => 'Gudang B', 'code' => 'GB']);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true, 'warehouse_id' => $this->whB->id]);

        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->product = Product::create([
            'name' => 'Busi K138', 'sku' => 'K138-1', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 90000, 'price_tier_2' => 90000, 'het_price' => 150000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $entity->id, 'warehouse_id' => $this->whB->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $unit->id, 'received_at' => now()->subDay(),
        ]);
    }

    private function stok(Warehouse $w): float
    {
        return (float) StockBatch::where('product_id', $this->product->id)->where('warehouse_id', $w->id)->sum('quantity_remaining');
    }

    public function test_opname_beranda_masuk_riwayat_dan_bisa_dikoreksi(): void
    {
        // Formulir beranda hanya mengirim to_warehouse_id (gudang yang dipilih), bukan warehouse_id.
        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'opname', 'product_id' => $this->product->id, 'quantity' => 7,
            'to_warehouse_id' => $this->whB->id, 'notes' => 'cek rak',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertEquals(7.0, $this->stok($this->whB), 'stok gudang terpilih menjadi hasil hitung fisik');

        $opname = StockOpname::firstOrFail();
        $this->assertSame($this->whB->id, (int) $opname->warehouse_id);
        $item = StockOpnameItem::firstOrFail();
        $this->assertEquals([10.0, 7.0, -3.0], [(float) $item->system_stock, (float) $item->physical_stock, (float) $item->difference]);

        $riwayat = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-opname-history')->assertOk()->json();
        $this->assertCount(1, $riwayat);
        $this->assertSame(1, $riwayat[0]['items_count']);

        // Koreksi lewat alur yang sudah ada: fisik sebenarnya 9.
        $this->actingAs($this->admin)->patchJson('/api/warehouse/stock-opname-item/' . $item->id, ['physical_stock' => 9])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertEquals(9.0, $this->stok($this->whB));
        $this->assertSame(1, StockOpnameItem::where('parent_item_id', $item->id)->count());
    }

    public function test_riwayat_menampilkan_pembuat_dan_pengoreksi_beserta_waktu(): void
    {
        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'opname', 'product_id' => $this->product->id, 'quantity' => 7, 'to_warehouse_id' => $this->whB->id,
        ])->assertOk();
        $item = StockOpnameItem::firstOrFail();
        $opname = StockOpname::firstOrFail();

        $koreksi = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true, 'name' => 'Pengoreksi Uji']);
        $this->actingAs($koreksi)->patchJson('/api/warehouse/stock-opname-item/' . $item->id, ['physical_stock' => 9])->assertOk();
        $this->actingAs($koreksi)->patchJson('/api/warehouse/stock-opname-item/' . $item->id, ['notes' => 'dicek ulang'])->assertOk();

        $d = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-opname-history/' . $opname->id)->assertOk()->json();
        $this->assertSame($this->admin->name, $d['opname']['petugas']);
        $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $d['opname']['created_at']);
        $baris = $d['items'][0];
        $this->assertSame('Pengoreksi Uji', $baris['corrected_by'], 'catatan diubah oleh pengoreksi');
        $this->assertNotEmpty($baris['corrected_at']);
        $this->assertSame('Pengoreksi Uji', $baris['corrections'][0]['corrected_by'], 'baris koreksi stok mencatat akun pengoreksi');
        $this->assertNotEmpty($baris['corrections'][0]['corrected_at']);
    }

    public function test_opname_beranda_tanpa_selisih_tidak_membuat_riwayat(): void
    {
        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'opname', 'product_id' => $this->product->id, 'quantity' => 10, 'to_warehouse_id' => $this->whB->id,
        ])->assertOk();
        $this->assertSame(0, StockOpname::count());
    }

    public function test_gudang_bawaan_opname_adalah_gudang_akun_di_kedua_layar(): void
    {
        $this->actingAs($this->admin);
        $beranda = file_get_contents(base_path('resources/views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString("auth()->user()->warehouse_id ?? 0", $beranda);
        $this->assertStringContainsString("type === 'opname'", $beranda);
        $halaman = file_get_contents(base_path('resources/views/warehouse/stock-opname.blade.php'));
        $this->assertStringContainsString('@json(auth()->user()->warehouse_id)', $halaman);
        $this->get('/warehouse/stock-opname')->assertOk()->assertSee('const mine = ' . $this->whB->id . ';', false);
    }
}
