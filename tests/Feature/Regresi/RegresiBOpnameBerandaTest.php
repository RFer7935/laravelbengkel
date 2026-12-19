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

    public function test_koreksi_opname_hanya_menyentuh_gudang_opname(): void
    {
        $whC = Warehouse::create(['entity_id' => $this->whA->entity_id, 'name' => 'Gudang C', 'code' => 'GC']);
        $unit = Unit::first();
        foreach ([[$this->whA, 2], [$whC, 1]] as [$w, $q]) {
            StockBatch::create([
                'product_id' => $this->product->id, 'entity_id' => $w->entity_id, 'warehouse_id' => $w->id,
                'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => $q, 'quantity_remaining' => $q,
                'unit_id' => $unit->id, 'received_at' => now()->subDay(),
            ]);
        }
        // Gudang B (gudang opname) 10 -> opname 4; total semua gudang 7
        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'opname', 'product_id' => $this->product->id, 'quantity' => 4, 'to_warehouse_id' => $this->whB->id,
        ])->assertOk();
        $item = StockOpnameItem::firstOrFail();

        $this->actingAs($this->admin)->patchJson('/api/warehouse/stock-opname-item/' . $item->id, ['physical_stock' => 3])->assertOk();

        $koreksi = StockOpnameItem::where('parent_item_id', $item->id)->firstOrFail();
        $this->assertEquals([4.0, 3.0, -1.0], [(float) $koreksi->system_stock, (float) $koreksi->physical_stock, (float) $koreksi->difference]);
        $this->assertEquals(3.0, $this->stok($this->whB));
        $this->assertEquals(2.0, $this->stok($this->whA), 'gudang lain tidak tersentuh');
        $this->assertEquals(1.0, $this->stok($whC), 'gudang lain tidak tersentuh');

        // koreksi naik juga hanya di gudang opname
        $this->actingAs($this->admin)->patchJson('/api/warehouse/stock-opname-item/' . $item->id, ['physical_stock' => 5])->assertOk();
        $this->assertEquals(5.0, $this->stok($this->whB));
        $this->assertEquals(2.0, $this->stok($this->whA));
    }

    public function test_impor_opname_memakai_stok_gudang_terpilih_bukan_total(): void
    {
        $unit = Unit::first();
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $this->whA->entity_id, 'warehouse_id' => $this->whA->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 5, 'quantity_remaining' => 5,
            'unit_id' => $unit->id, 'received_at' => now()->subDay(),
        ]);
        // total 15, gudang B 10; fisik 15 di berkas = selisih +5 untuk gudang B
        $csv = \Illuminate\Http\UploadedFile::fake()->createWithContent('opname.csv', "sku,fisik\nK138-1,15\n");
        $res = $this->actingAs($this->admin)->post('/api/warehouse/stock-opname/import-preview', ['file' => $csv, 'warehouse_id' => $this->whB->id], ['Accept' => 'application/json']);
        $res->assertOk();
        $row = collect($res->json('items'))->firstWhere('product_id', $this->product->id);
        $this->assertNotNull($row);
        $this->assertEquals(10.0, (float) $row['system_stock']);
    }

    public function test_opname_beranda_tanpa_selisih_tidak_membuat_riwayat(): void
    {
        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'opname', 'product_id' => $this->product->id, 'quantity' => 10, 'to_warehouse_id' => $this->whB->id,
        ])->assertOk();
        $this->assertSame(0, StockOpname::count());
    }

    public function test_gudang_bawaan_opname_adalah_gudang_akun_di_halaman_opname(): void
    {
        $this->actingAs($this->admin);
        // K202: opname dari beranda gudang dihapus; gudang bawaan = gudang akun tinggal di halaman Stock Opname.
        $beranda = file_get_contents(base_path('resources/views/dashboard-warehouse.blade.php'));
        $this->assertStringNotContainsString("type === 'opname'", $beranda);
        $halaman = file_get_contents(base_path('resources/views/warehouse/stock-opname.blade.php'));
        $this->assertStringContainsString('@json(auth()->user()->warehouse_id)', $halaman);
        $this->get('/warehouse/stock-opname')->assertOk()->assertSee('const mine = ' . $this->whB->id . ';', false);
    }
}
