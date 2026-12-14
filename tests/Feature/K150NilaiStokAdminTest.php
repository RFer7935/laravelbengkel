<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K150: total nilai stok (kartu beranda Gudang + kartu Laporan Stok) hanya untuk admin; peran lain tak melihat dan tak menerima angkanya. */
class K150NilaiStokAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $e = Entity::create(['name' => 'Toko', 'is_active' => true]);
        $w = Warehouse::create(['entity_id' => $e->id, 'name' => 'WH', 'code' => 'W1', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $p = Product::create([
            'name' => 'Oli', 'sku' => 'K150-1', 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 10000, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $e->id, 'warehouse_id' => $w->id,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Sup'], [])->id, 'purchase_price' => 5000, 'unit_cost' => 5000,
            'quantity_received' => 4, 'quantity_remaining' => 4, 'unit_id' => $unit->id, 'received_at' => now(),
        ]);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true]);
    }

    /** Kasir bawaan tak punya modul Gudang; beri dua izin bacaan agar bisa diuji. */
    private function kasirDenganModulGudang(): User
    {
        Role::where('name', 'kasir')->first()->permissions()->syncWithoutDetaching(
            Permission::whereIn('name', ['module_laporan_stok', 'module_dashboard_gudang'])->pluck('id')->all()
        );

        return $this->user('kasir');
    }

    public function test_admin_menerima_total_nilai_stok(): void
    {
        $a = $this->user('super_admin');

        $stats = $this->actingAs($a)->getJson('/api/warehouse/dashboard-stats')->assertOk()->json();
        $this->assertEquals(20000, $stats['total_value']);

        $sum = $this->actingAs($a)->getJson('/api/warehouse/stock-report')->assertOk()->json('summary');
        $this->assertEquals(20000, $sum['total_value_cost']);
        $this->assertEquals(40000, $sum['total_value_sell']);
    }

    public function test_gudang_dan_kasir_tidak_menerima_total_nilai_stok(): void
    {
        foreach ([$this->user('gudang'), $this->kasirDenganModulGudang()] as $u) {
            $stats = $this->actingAs($u)->getJson('/api/warehouse/dashboard-stats')->assertOk()->json();
            $this->assertArrayNotHasKey('total_value', $stats);
            $this->assertEquals(1, $stats['total_products']);

            $r = $this->actingAs($u)->getJson('/api/warehouse/stock-report')->assertOk()->json();
            $this->assertArrayNotHasKey('total_value_cost', $r['summary']);
            $this->assertArrayNotHasKey('total_value_sell', $r['summary']);
            $this->assertEquals(4, $r['summary']['total_stock']);
            $this->assertCount(1, $r['products']); // daftar per barang tetap (keputusan K74)
        }
    }

    public function test_halaman_menampilkan_kartu_hanya_untuk_admin(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->get('/dashboard-warehouse')->assertOk()->assertSee('Total Nilai Stok');
        $this->actingAs($admin)->get('/warehouse/stock-report')->assertOk()->assertSee('Nilai Stok (HPP)')->assertSee('Nilai Stok (Jual)');

        foreach ([$this->user('gudang'), $this->kasirDenganModulGudang()] as $u) {
            $this->actingAs($u)->get('/dashboard-warehouse')->assertOk()->assertDontSee('Total Nilai Stok')->assertDontSee('stat-total-value', false);
            $this->actingAs($u)->get('/warehouse/stock-report')->assertOk()
                ->assertDontSee('sum-total-value-cost', false)->assertDontSee('sum-total-value-sell', false)
                ->assertDontSee('Nilai Stok (Jual)')
                ->assertSee('Nilai Stok (HPP)'); // kepala kolom per baris tetap
        }
    }
}
