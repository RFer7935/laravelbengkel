<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K99a: sidebar hanya bergantung pada siapa yang login (peran + modul yang diberikan admin),
 * bukan pada halaman yang dibuka.
 */
class K99aSidebarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id]);
    }

    private function grant(User $u, string ...$modules): void
    {
        $u->role->permissions()->syncWithoutDetaching(Permission::whereIn('name', $modules)->pluck('id')->all());
    }

    private function revoke(User $u, string ...$modules): void
    {
        $u->role->permissions()->detach(Permission::whereIn('name', $modules)->pluck('id')->all());
    }

    public function test_kasir_di_halaman_admin_tetap_melihat_sidebar_kasir_dengan_modul_yang_diberikan(): void
    {
        $kasir = $this->user('kasir');
        $this->grant($kasir, 'module_master_data', 'module_laporan_stok');

        $res = $this->actingAs($kasir)->get('/admin/master-data')->assertOk();
        $res->assertSee('data-sidebar="kasir"', false)->assertDontSee('data-sidebar="admin"', false);
        $res->assertSee(route('warehouse.stock-report'), false);
        $res->assertSee(route('cashier.expense'), false);
        // menu hanya milik admin tidak boleh ada
        foreach (['admin.settings', 'admin.backup', 'admin.tutup-buku', 'admin.report', 'admin.catalog'] as $r) {
            $res->assertDontSee(route($r), false);
        }
        $res->assertDontSee('Tutup Buku', false);
        // halaman aktif ditandai di sidebar kasir
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('admin.master-data'), '#').'" class="[^"]*bg-white/15#', $res->getContent());
    }

    public function test_modul_tanpa_hak_akses_tidak_muncul_di_sidebar_kasir(): void
    {
        $kasir = $this->user('kasir');
        $this->grant($kasir, 'module_laporan_stok');
        $this->actingAs($kasir)->get('/pos-transaction')->assertOk()->assertSee(route('warehouse.stock-report'), false);

        $this->revoke($kasir, 'module_laporan_stok');
        $res = $this->actingAs($kasir)->get('/pos-transaction')->assertOk();
        $res->assertSee('data-sidebar="kasir"', false)->assertDontSee(route('warehouse.stock-report'), false);
        $res->assertDontSee(route('admin.master-data'), false); // kasir bawaan tak punya module_master_data
    }

    public function test_piutang_kasir_menyorot_menu_piutang(): void
    {
        $res = $this->actingAs($this->user('kasir'))->get('/cashier/receivables')->assertOk();
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('cashier.receivables'), '#').'" class="[^"]*bg-white/15#', $res->getContent());
    }

    public function test_gudang_di_halaman_admin_dan_kasir_tetap_sidebar_gudang(): void
    {
        $gudang = $this->user('gudang');
        $this->grant($gudang, 'module_pos', 'module_expense');

        foreach (['/admin/master-data', '/pos-transaction', '/cashier/expense'] as $url) {
            $res = $this->actingAs($gudang)->get($url)->assertOk();
            $res->assertSee('data-sidebar="gudang"', false)
                ->assertDontSee('data-sidebar="admin"', false)->assertDontSee('data-sidebar="kasir"', false);
            $res->assertSee(route('warehouse.receiving'), false);
            $res->assertSee(route('pos.transaction'), false);
            $res->assertSee(route('cashier.expense'), false);
            $res->assertDontSee(route('admin.backup'), false);
        }

        $this->revoke($gudang, 'module_pos', 'module_expense');
        $res = $this->actingAs($gudang)->get('/warehouse/stock-report')->assertOk();
        $res->assertDontSee(route('pos.transaction'), false)->assertDontSee(route('cashier.expense'), false);
    }

    public function test_pegawai_tetap_sidebar_pegawai_dan_modul_tambahan_muncul(): void
    {
        $pegawai = $this->user('pegawai');
        $res = $this->actingAs($pegawai)->get('/pegawai/stok')->assertOk();
        $res->assertSee('data-sidebar="pegawai"', false)->assertDontSee(route('pos.transaction'), false);

        $this->grant($pegawai, 'module_pos');
        $this->actingAs($pegawai)->get('/pegawai/stok')->assertOk()->assertSee(route('pos.transaction'), false);
    }

    public function test_super_admin_selalu_sidebar_admin_termasuk_di_halaman_kasir(): void
    {
        $admin = $this->user('super_admin');
        foreach (['/pos-transaction', '/cashier/expense', '/warehouse/stock-report', '/admin/customer', '/admin/setoran'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()
                ->assertSee('data-sidebar="admin"', false)
                ->assertDontSee('data-sidebar="kasir"', false)->assertDontSee('data-sidebar="gudang"', false);
        }
        $this->actingAs($admin)->get('/pos-transaction')->assertSee(route('admin.tutup-buku'), false);
    }
}
