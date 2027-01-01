<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K230: saklar untuk hal yang selalu khusus Super Admin tidak ditampilkan dan tidak ikut diubah. */
class K230HakAksesKhususAdminTest extends TestCase
{
    use RefreshDatabase;

    private const SEMBUNYI = [
        'module_pengaturan', 'module_backup', 'module_pengguna',
        'module_katalog', 'module_laporan', 'ubah_hpp_produk',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    private function peran(string $name): Role
    {
        return Role::where('name', $name)->firstOrFail();
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => $this->peran($role)->id, 'is_active' => true]);
    }

    private function ids(array $names): array
    {
        return Permission::whereIn('name', $names)->pluck('id')->all();
    }

    private function izin(string $role): array
    {
        return $this->peran($role)->permissions()->pluck('name')->sort()->values()->all();
    }

    private function simpan(string $role, array $ids): void
    {
        $this->actingAs($this->user('super_admin'))
            ->putJson("/api/roles/{$role}/permissions", ['permission_ids' => $ids])
            ->assertOk();
    }

    private function urut(array $names): array
    {
        sort($names);

        return $names;
    }

    public function test_daftar_izin_tanpa_enam_saklar_dan_baris_tetap_ada(): void
    {
        $tampil = $this->actingAs($this->user('super_admin'))->getJson('/api/permissions')->assertOk()->json('*.name');

        $this->assertSame(
            Permission::pluck('name')->diff(self::SEMBUNYI)->sort()->values()->all(),
            $this->urut($tampil),
        );
        $this->assertSame(6, Permission::whereIn('name', self::SEMBUNYI)->count());
    }

    public function test_simpan_mempertahankan_izin_tersembunyi_yang_sudah_ada(): void
    {
        $punya = ['module_laporan', 'ubah_hpp_produk'];
        $this->peran('kasir')->permissions()->syncWithoutDetaching($this->ids($punya));
        $gudang = $this->izin('gudang');
        $pegawai = $this->izin('pegawai');
        $admin = $this->izin('super_admin');

        $this->simpan('kasir', $this->ids(['module_pos', 'module_pelanggan']));

        $this->assertSame($this->urut(['module_pos', 'module_pelanggan', ...$punya]), $this->izin('kasir'));
        $this->assertSame($gudang, $this->izin('gudang'));
        $this->assertSame($pegawai, $this->izin('pegawai'));
        $this->assertSame($admin, $this->izin('super_admin'));
    }

    public function test_izin_tersembunyi_kiriman_manual_diabaikan(): void
    {
        $this->simpan('kasir', $this->ids(['module_pos', ...self::SEMBUNYI]));

        $this->assertSame(['module_pos'], $this->izin('kasir'));
    }

    public function test_simpan_kosong_hanya_menyisakan_izin_tersembunyi_lama(): void
    {
        $this->peran('kasir')->permissions()->syncWithoutDetaching($this->ids(['module_backup']));

        $this->simpan('kasir', []);

        $this->assertSame(['module_backup'], $this->izin('kasir'));
    }

    public function test_simpan_super_admin_tetap_menyimpan_enam_baris_tersembunyi(): void
    {
        $this->simpan('super_admin', $this->ids(['module_pos']));

        $this->assertSame($this->urut(['module_pos', ...self::SEMBUNYI]), $this->izin('super_admin'));
    }

    public function test_peran_lain_tetap_ditolak_walau_punya_keenam_izin(): void
    {
        foreach (['kasir', 'gudang', 'pegawai'] as $role) {
            $this->peran($role)->permissions()->syncWithoutDetaching($this->ids(self::SEMBUNYI));
            $user = $this->user($role);
            foreach (['/admin/settings', '/admin/backup', '/admin/users', '/admin/catalog', '/admin/report', '/api/backups'] as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }

        Category::firstOrCreate(['name' => 'Sparepart'], ['description' => 'Sparepart']);
        Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);
        $p = Product::create([
            'name' => 'Busi', 'sku' => 'BUSI-1', 'category_id' => Category::first()->id,
            'base_unit_id' => Unit::first()->id, 'price_tier_1' => 150000, 'price_tier_2' => 150000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        $p->hpp = 100000;
        $p->save();

        $this->actingAs($this->user('gudang'))->putJson("/api/products/{$p->id}", ['hpp' => 90000])->assertForbidden();
        $this->assertEquals(100000, (float) $p->fresh()->hpp);
    }

    public function test_layar_hak_akses_menjelaskan_yang_khusus_super_admin(): void
    {
        $this->actingAs($this->user('super_admin'))->get('/admin/settings')->assertOk()
            ->assertSee('Pengaturan, Backup, Pengguna, Katalog, Laporan, dan Ubah Harga Modal khusus Super Admin.');
    }
}
