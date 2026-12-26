<?php

namespace Tests\Feature\Regresi;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** K214: saklar "Lihat Harga Modal & Modal Faktur" + preview gambar + harga di Detail Produk gudang. */
class K214IzinModalPreviewTest extends TestCase
{
    private const HPP = 61234;       // angka khas: tak boleh muncul di mana pun tanpa izin
    private const UNIT_COST = 57913;

    private Product $p;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp(); // TestCase menjalankan RoleSeeder + PermissionSeeder
        $this->admin = $this->user('super_admin', ['password' => Hash::make('admin-pass-123')]);
        $e = Entity::create(['name' => 'MSY', 'is_active' => true, 'kind' => 'owner']);
        $wh = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'WH-A', 'is_active' => true]);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $this->p = Product::create([
            'sku' => 'SKU-K214', 'name' => 'Oli K214',
            'category_id' => Category::create(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::create(['name' => 'Honda'])->id,
            'base_unit_id' => $unit->id, 'product_type' => 'product',
            'price_tier_1' => 90000, 'price_tier_2' => 85000,
        ]);
        $this->p->hpp = self::HPP; // `hpp` bukan fillable: Product::create membuangnya diam-diam
        $this->p->save();
        $this->assertEquals(self::HPP, $this->p->fresh()->hpp);
        StockBatch::create([
            'product_id' => $this->p->id, 'entity_id' => $e->id, 'warehouse_id' => $wh->id, 'unit_id' => $unit->id,
            'quantity_received' => 7, 'quantity_remaining' => 7,
            'purchase_price' => self::UNIT_COST, 'unit_cost' => self::UNIT_COST, 'received_at' => now(),
        ]);
    }

    private function user(string $role, array $attrs = []): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true] + $attrs);
    }

    private function revoke(string $role): void
    {
        Role::where('name', $role)->first()->permissions()->detach(Permission::where('name', 'lihat_harga_modal')->value('id'));
    }

    private function unlock(): void
    {
        $this->postJson('/api/hpp/unlock', ['password' => 'admin-pass-123'])->assertOk();
    }

    private function assertNoCost(string $body, string $where): void
    {
        foreach ([(string) self::HPP, (string) self::UNIT_COST, '"hpp"', 'harga_modal_faktur', 'hpp_locked', 'price_code', 'cost_value', 'unit_cost', 'purchase_price'] as $needle) {
            $this->assertStringNotContainsString($needle, $body, "$where memuat $needle");
        }
    }

    /** @return array<string,string> semua respons yang bisa memuat modal untuk peran ini */
    private function costResponses(string $role): array
    {
        $urls = [
            '/api/products?per_page=50', '/api/products/search?q=SKU-K214', "/api/products/{$this->p->id}",
        ];
        if ($role === 'gudang') {
            $urls = array_merge($urls, [
                '/api/warehouse/search-products?ids[]=' . $this->p->id, '/api/warehouse/products?q=SKU-K214',
                '/api/warehouse/stock-report', '/api/warehouse/stock-card?product_id=' . $this->p->id,
                '/api/warehouse/product-stock-detail?product_id=' . $this->p->id,
            ]);
        }
        $out = [];
        foreach ($urls as $url) {
            $out[$url] = $this->getJson($url)->assertOk()->getContent();
        }

        return $out;
    }

    private function xlsxText(string $url): string
    {
        $file = $this->get($url)->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($file));
        $text = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $text .= $zip->getFromIndex($i);
        }
        $zip->close();

        return $text;
    }

    public function test_bawaan_super_admin_kasir_gudang_ya_lainnya_tidak(): void
    {
        foreach (['super_admin' => true, 'kasir' => true, 'gudang' => true, 'pegawai' => false] as $role => $expected) {
            $this->assertSame($expected, Product::hppVisibleTo($this->user($role)), $role);
        }
        $lain = Role::create(['name' => 'peran_lain', 'label' => 'Lain']);
        $this->assertFalse(Product::hppVisibleTo(User::factory()->create(['role_id' => $lain->id])));
        $this->assertSame('Lihat Harga Modal & Modal Faktur (buka-tutup sandi)', Permission::where('name', 'lihat_harga_modal')->value('label'));
    }

    public function test_izin_menyala_perilaku_lama_terkunci_lalu_bisa_dibuka(): void
    {
        foreach (['kasir', 'gudang'] as $role) {
            $this->actingAs($this->user($role));
            $this->postJson('/api/hpp/lock')->assertOk();
            $locked = $this->getJson("/api/products/{$this->p->id}")->assertOk()->json();
            $this->assertArrayNotHasKey('hpp', $locked, $role);
            $this->assertTrue($locked['hpp_locked'], $role);
            $this->unlock();
            $this->assertEquals(self::HPP, $this->getJson("/api/products/{$this->p->id}")->json('hpp'), $role);
        }
    }

    public function test_izin_dicabut_tak_ada_modal_walau_sesi_masih_terbuka(): void
    {
        foreach (['kasir', 'gudang'] as $role) {
            $this->actingAs($this->user($role));
            $this->unlock();
            $this->revoke($role);
            foreach ($this->costResponses($role) as $url => $body) {
                $this->assertNoCost($body, "$role $url");
            }
            $this->getJson('/api/hpp/status')->assertOk()->assertJson(['can_unlock' => false, 'unlocked' => false]);
            $this->postJson('/api/hpp/unlock', ['password' => 'admin-pass-123'])->assertForbidden();
            $this->getJson("/api/warehouse/products/{$this->p->id}/harga-modal-faktur")->assertForbidden();
        }
    }

    public function test_ekspor_dan_laporan_tanpa_izin_tak_memuat_modal(): void
    {
        $this->actingAs($this->user('gudang'));
        $this->unlock();
        $this->assertStringContainsString((string) self::HPP, $this->get('/api/warehouse/stock-report-csv')->assertOk()->streamedContent());
        $this->get('/api/warehouse/export-saldo-awal')->assertOk();

        $this->revoke('gudang');
        $csv = $this->get('/api/warehouse/stock-report-csv')->assertOk()->streamedContent();
        $this->assertStringNotContainsString((string) self::HPP, $csv);
        $this->assertStringNotContainsString((string) self::HPP, $this->xlsxText('/api/warehouse/stock-report-xlsx'));
        $this->get('/api/warehouse/export-saldo-awal')->assertForbidden();
        $this->get('/warehouse/laporan-mutasi')->assertOk()->assertDontSee('promptUnlock().then', false);
        $this->get('/warehouse/stock-report')->assertOk()->assertDontSee('Harga Modal</th>', false)->assertDontSee('Nilai Stok (HPP)</th>', false);
        $this->get('/warehouse/barang-rusak')->assertOk()->assertDontSee('>HPP</th>', false);
    }

    public function test_super_admin_tidak_terpengaruh(): void
    {
        $this->revoke('super_admin');
        $this->actingAs($this->admin);
        $this->assertEquals(self::HPP, $this->getJson("/api/products/{$this->p->id}")->assertOk()->json('hpp'));
        $row = $this->getJson('/api/warehouse/stock-report')->assertOk()->json('products.0');
        $this->assertEquals(7 * self::UNIT_COST, $row['cost_value']);
    }

    public function test_simpan_produk_tanpa_izin_tidak_mengubah_modal(): void
    {
        $this->revoke('gudang');
        $this->actingAs($this->user('gudang'))->putJson("/api/products/{$this->p->id}", ['name' => 'Oli K214 baru'])->assertOk();
        $this->assertEquals(self::HPP, $this->p->fresh()->hpp);
    }

    public function test_migrasi_diulang_tidak_menyalakan_kembali(): void
    {
        $this->revoke('kasir');
        (require database_path('migrations/2026_12_26_000100_create_lihat_harga_modal_permission.php'))->up();
        $this->assertSame(0, DB::table('role_permission')
            ->where('role_id', Role::where('name', 'kasir')->value('id'))
            ->where('permission_id', Permission::where('name', 'lihat_harga_modal')->value('id'))->count());
    }

    public function test_search_products_memuat_harga_bengkel(): void
    {
        $row = $this->actingAs($this->user('gudang'))->getJson('/api/warehouse/search-products?ids[]=' . $this->p->id)->assertOk()->json('0');
        $this->assertEquals(85000, $row['price_tier_2']);
    }

    public function test_view_foto_bisa_diklik_dan_harga_di_detail(): void
    {
        $wh = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('openImagePreviewModal(this.dataset.src, this.dataset.t, event)" aria-label="Perbesar gambar', $wh);
        $this->assertStringContainsString('function detailPricesHtml', $wh);
        $this->assertStringContainsString('id="detail-prices"', $wh);

        $pos = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('showPosImage(this.firstElementChild.src, this.dataset.t)', $pos);
    }

    /** K216: buka/tutup modal di Detail Produk kasir tak boleh menimpa stok gudang & satuan jual data katalog. */
    public function test_buka_modal_di_detail_kasir_hanya_memperbarui_modal(): void
    {
        $lain = Warehouse::create(['entity_id' => Entity::first()->id, 'name' => 'Gudang B', 'code' => 'WH-B', 'is_active' => true]);
        $this->actingAs($this->user('kasir', ['warehouse_id' => $lain->id]));
        $katalog = $this->getJson('/api/products?q=SKU-K214')->assertOk()->json('data.0');
        $this->assertEquals(0, $katalog['saleable_stock']); // stok 7 ada di gudang lain
        $detail = $this->getJson("/api/products/{$this->p->id}")->assertOk()->json();
        foreach (['saleable_stock', 'stock_by_warehouse', 'sale_units'] as $k) {
            $this->assertArrayHasKey($k, $katalog);
            $this->assertArrayNotHasKey($k, $detail); // sebab respons ini tak boleh jadi data katalog
        }

        $pos = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertSame(1, preg_match("/addEventListener\\('hpp:changed'.*?\\n        }\\);/s", $pos, $m));
        $this->assertStringNotContainsString('registerProduct', $m[0]);
        $this->assertStringContainsString('Object.assign(productById.get(id), { modal, modalLocked, modalFaktur });', $m[0]);
    }
}
