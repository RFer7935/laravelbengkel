<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K100c: saklar "Lihat Kartu Stok" per peran; tombol/tab disembunyikan dan API 403 tanpa izin. */
class K100cKartuStokPermissionTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp(); // TestCase menjalankan RoleSeeder + PermissionSeeder
        $e = Entity::create(['name' => 'Toko', 'is_active' => true]);
        Warehouse::create(['entity_id' => $e->id, 'name' => 'WH', 'code' => 'W1', 'is_active' => true]);
        $this->product = Product::create([
            'name' => 'Oli', 'sku' => 'K100C-1', 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs'])->id,
            'price_tier_1' => 1000, 'product_type' => 'product',
        ]);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true]);
    }

    private function revoke(string $role): void
    {
        Role::where('name', $role)->first()->permissions()->detach(Permission::where('name', 'lihat_kartu_stok')->value('id'));
    }

    public function test_seeder_default_super_admin_kasir_gudang_ya_pegawai_tidak(): void
    {
        foreach (['super_admin' => 1, 'kasir' => 1, 'gudang' => 1, 'pegawai' => 0] as $role => $expected) {
            $this->assertSame($expected, DB::table('role_permission')
                ->where('role_id', Role::where('name', $role)->value('id'))
                ->where('permission_id', Permission::where('name', 'lihat_kartu_stok')->value('id'))->count(), $role);
        }
        $this->assertSame('Lihat Kartu Stok', Permission::where('name', 'lihat_kartu_stok')->value('label'));
    }

    public function test_kasir_dengan_dan_tanpa_izin_api_dan_halaman_pos(): void
    {
        $url = '/api/pos/stock-card?product_id=' . $this->product->id;
        $this->actingAs($this->user('kasir'))->getJson($url)->assertOk();
        $this->actingAs($this->user('kasir'))->get('/pos-transaction')->assertOk()->assertSee('const CAN_STOCK_CARD = true;', false);

        $this->revoke('kasir');
        $this->actingAs($this->user('kasir'))->getJson($url)->assertForbidden();
        $this->actingAs($this->user('kasir'))->get('/pos-transaction')->assertOk()->assertSee('const CAN_STOCK_CARD = false;', false);
    }

    public function test_gudang_dengan_dan_tanpa_izin_api_dan_tab(): void
    {
        $url = '/api/warehouse/stock-card?product_id=' . $this->product->id;
        $this->actingAs($this->user('gudang'))->getJson($url)->assertOk();
        $this->actingAs($this->user('gudang'))->get('/warehouse/stock-report')->assertOk()->assertSee('id="tab_btn_card"', false);

        $this->revoke('gudang');
        $this->actingAs($this->user('gudang'))->getJson($url)->assertForbidden();
        $this->actingAs($this->user('gudang'))->get('/warehouse/stock-report')->assertOk()->assertDontSee('id="tab_btn_card"', false);
    }

    public function test_super_admin_selalu_boleh_dan_pegawai_tidak(): void
    {
        $this->actingAs($this->user('super_admin'))->getJson('/api/warehouse/stock-card?product_id=' . $this->product->id)->assertOk();
        $this->actingAs($this->user('pegawai'))->getJson('/api/pos/stock-card?product_id=' . $this->product->id)->assertForbidden();
    }

    public function test_admin_bisa_mencabut_lewat_endpoint_hak_akses(): void
    {
        $perm = Permission::where('name', 'lihat_kartu_stok')->first();
        $this->actingAs($this->user('super_admin'))->putJson('/api/roles/kasir/permissions', ['permission_ids' => []])->assertOk();
        $this->assertFalse(Role::where('name', 'kasir')->first()->permissions()->where('permissions.id', $perm->id)->exists());
    }

    public function test_migration_idempotent_dan_tidak_menimpa_pilihan_admin(): void
    {
        $m = require database_path('migrations/2026_12_06_000200_create_lihat_kartu_stok_permission.php');
        $m->up();
        $m->up();
        $this->assertSame(1, Permission::where('name', 'lihat_kartu_stok')->count());

        // izin sudah ada + admin mencabut dari kasir: migrasi ulang tidak memberi lagi
        $this->revoke('kasir');
        $m->up();
        $this->assertFalse(Role::where('name', 'kasir')->first()->permissions()->where('name', 'lihat_kartu_stok')->exists());

        // DB live: izin belum ada -> terbuat dan diberikan ke super_admin, kasir, gudang saja
        $m->down();
        $this->assertSame(0, Permission::where('name', 'lihat_kartu_stok')->count());
        $m->up();
        $granted = Role::whereHas('permissions', fn ($q) => $q->where('name', 'lihat_kartu_stok'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['gudang', 'kasir', 'super_admin'], $granted);
    }
}
