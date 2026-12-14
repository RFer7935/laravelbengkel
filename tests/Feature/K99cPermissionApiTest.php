<?php

namespace Tests\Feature;

use App\Models\Brand;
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
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * K99c: peran yang diberi modul sebuah halaman harus bisa memuat data halaman itu (API baca),
 * sedangkan menulis tetap dijaga; lookup master data tidak N+1.
 */
class K99cPermissionApiTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wh;
    private Unit $unit;
    private Category $cat;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $e = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->wh = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->cat = Category::firstOrCreate(['name' => 'Sparepart']);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true]);
    }

    private function grant(User $u, string ...$modules): void
    {
        $u->role->permissions()->syncWithoutDetaching(Permission::whereIn('name', $modules)->pluck('id')->all());
    }

    private function revoke(User $u, string ...$modules): void
    {
        $u->role->permissions()->detach(Permission::whereIn('name', $modules)->pluck('id')->all());
    }

    private function product(int $stock = 5): Product
    {
        $this->seq++;
        $p = Product::create([
            'name' => 'Oli ' . $this->seq, 'sku' => 'K99C-' . $this->seq, 'category_id' => $this->cat->id, 'base_unit_id' => $this->unit->id,
            'price_tier_1' => 10000, 'price_tier_2' => 10000, 'product_type' => 'product',
            'min_stock_threshold' => 0, 'is_flagged_for_alert' => true,
        ]);
        if ($stock > 0) {
            StockBatch::create([
                'product_id' => $p->id, 'entity_id' => $this->wh->entity_id, 'warehouse_id' => $this->wh->id,
                'supplier_id' => Supplier::firstOrCreate(['name' => 'Sup'], [])->id, 'purchase_price' => 5000, 'unit_cost' => 5000,
                'quantity_received' => $stock, 'quantity_remaining' => $stock, 'unit_id' => $this->unit->id, 'received_at' => now(),
            ]);
        }
        return $p;
    }

    public function test_kasir_dengan_laporan_stok_memuat_halaman_dan_semua_api_baca(): void
    {
        $p = $this->product();
        $kasir = $this->user('kasir');
        $this->grant($kasir, 'module_laporan_stok'); // tanpa module_gudang / module_master_data
        $this->actingAs($kasir);

        $this->get('/warehouse/stock-report')->assertOk();
        foreach ([
            '/api/warehouse/stock-report', '/api/warehouse/stock-card?product_id=' . $p->id, '/api/warehouse/active-entity',
            '/api/warehouse/rack-locations', '/api/warehouse/products?ids[]=' . $p->id,
            '/api/categories', '/api/brands', '/api/warehouses', '/api/products?per_page=5',
        ] as $url) {
            $this->getJson($url)->assertOk();
        }
        $this->get('/api/warehouse/stock-report-csv')->assertOk();
    }

    public function test_tanpa_hak_laporan_stok_api_baca_tetap_403_dan_tulis_403(): void
    {
        $p = $this->product();
        $kasir = $this->user('kasir'); // kasir bawaan: tak punya modul gudang apa pun
        $this->actingAs($kasir);
        foreach (['/api/warehouse/stock-report', '/api/warehouse/stock-report-csv', '/api/warehouse/stock-card?product_id=' . $p->id,
            '/api/warehouse/active-entity', '/api/categories', '/api/brands', '/api/warehouses'] as $url) {
            $this->getJson($url)->assertForbidden();
        }

        // sudah diberi Laporan Stok: menulis (butuh module_gudang / module_master_data) tetap ditolak
        $this->grant($kasir, 'module_laporan_stok');
        $this->postJson('/api/warehouse/stock-adjust', ['product_id' => $p->id, 'warehouse_id' => $this->wh->id, 'new_quantity' => 1])->assertForbidden();
        $this->postJson('/api/warehouse/active-entity', ['warehouse_id' => $this->wh->id])->assertForbidden();
        $this->postJson('/api/categories', ['name' => 'Baru'])->assertForbidden();
        // id nyata: route-model binding berjalan sebelum EnsureRole (id fiktif = 404)
        $brand = Brand::create(['name' => 'Merk Uji']);
        $this->putJson('/api/brands/' . $brand->id, ['name' => 'X'])->assertForbidden();
        $this->deleteJson('/api/units/' . $this->unit->id)->assertForbidden();
    }

    public function test_pegawai_tidak_pernah_membaca_data_gudang(): void
    {
        $pegawai = $this->user('pegawai');
        $this->actingAs($pegawai);
        foreach (['/api/warehouse/stock-report', '/api/categories', '/api/warehouses', '/api/suppliers'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->getJson('/api/reports/stock-actual')->assertOk(); // modul stok pegawai
    }

    public function test_master_data_tanpa_modul_produk_dan_modul_halaman_lain_memuat_api_bacanya(): void
    {
        $this->product();
        $gudang = $this->user('gudang');
        $this->revoke($gudang, 'module_produk', 'module_gudang');
        $this->actingAs($gudang);
        foreach (['/api/products?per_page=5', '/api/suppliers', '/api/units', '/api/motorcycle-types', '/api/rack-locations',
            '/api/warehouse/entities', '/api/warehouse/product-notes?product_id=1'] as $url) {
            $this->getJson($url)->assertOk();
        }

        // dashboard kasir tanpa POS/antrean tetap memuat daftar penjualannya
        $kasir = $this->user('kasir');
        $this->revoke($kasir, 'module_pos');
        $this->actingAs($kasir)->getJson('/api/sales')->assertOk();
        $this->revoke($kasir, 'module_dashboard_kasir');
        $this->actingAs($kasir)->getJson('/api/sales')->assertForbidden();
    }

    // K150: total nilai hanya dikirim ke admin
    public function test_ringkasan_laporan_stok_tidak_menghitung_produk_terhapus(): void
    {
        $this->product(5);
        $gone = $this->product(7);
        $gone->delete(); // soft delete

        $r = $this->actingAs($this->user('super_admin'))->getJson('/api/warehouse/stock-report')->assertOk();
        $this->assertSame(1, $r->json('meta.total'));
        $this->assertSame(1, $r->json('summary.total_products'));
        $this->assertEquals(5, $r->json('summary.total_stock'));
        $this->assertEquals(5 * 5000, $r->json('summary.total_value_cost'));
        $this->assertEquals(5 * 10000, $r->json('summary.total_value_sell'));
    }

    /** Jumlah query satu permintaan GET (permintaan pertama memanaskan pelacak aktivitas). */
    private function queries(User $u, string $url): int
    {
        $this->actingAs($u)->getJson($url)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($u)->getJson($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        return $n;
    }

    public function test_lookup_dan_produk_memakai_jumlah_query_konstan(): void
    {
        $admin = $this->user('super_admin');
        $make = function (int $n) {
            for ($i = 0; $i < $n; $i++) {
                $this->seq++;
                $b = Brand::create(['name' => 'Merk ' . $this->seq]);
                Category::create(['name' => 'Kat ' . $this->seq]);
                Unit::create(['name' => 'Unit ' . $this->seq, 'abbreviation' => 'u' . $this->seq]);
                $this->product()->update(['brand_id' => $b->id]);
            }
        };
        $make(5);
        $urls = ['/api/brands', '/api/categories', '/api/units', '/api/products?per_page=50&page=1', '/api/warehouses', '/api/rack-locations'];
        $few = array_map(fn ($u) => $this->queries($admin, $u), $urls);
        $make(55);
        $many = array_map(fn ($u) => $this->queries($admin, $u), $urls);
        $this->assertSame($few, $many, 'jumlah query berubah menurut jumlah baris (N+1)');
    }
}
