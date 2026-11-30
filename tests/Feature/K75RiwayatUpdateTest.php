<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class K75RiwayatUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $username): User
    {
        return User::factory()->create([
            'role_id' => Role::where('name', $role)->first()->id,
            'username' => $username,
            'is_active' => true,
        ]);
    }

    private function catat(string $versi): void
    {
        config(['app.version' => $versi]);
        $this->artisan('app:catat-versi')->assertSuccessful();
    }

    public function test_perintah_mencatat_sekali_per_versi_baru_dan_melewati_dev(): void
    {
        $this->catat('dev');
        $this->assertSame(0, DB::table('app_versions')->count());

        $this->catat('v2026.11.30.1');
        $this->catat('v2026.11.30.1');
        $this->assertSame(1, DB::table('app_versions')->count());

        $this->catat('v2026.12.01');
        $this->assertSame(['v2026.12.01', 'v2026.11.30.1'], DB::table('app_versions')->orderByDesc('id')->pluck('version')->all());
    }

    public function test_halaman_pengaturan_menampilkan_versi_riwayat_dan_changelog(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->catat('v2026.11.30.1');

        $this->actingAs($this->makeUser('super_admin', 'owner'))
            ->get('/admin/settings')
            ->assertOk()
            ->assertSee('Riwayat Update')
            ->assertSee('Versi terpasang', false)
            ->assertSee('v2026.11.30.1')
            ->assertSee('Dasbor pegawai tidak lagi menggantung');
    }

    public function test_kasir_tidak_bisa_membuka_pengaturan_tapi_melihat_versi_di_sidebar(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        config(['app.version' => 'v2026.11.30.1']);
        $kasir = $this->makeUser('kasir', 'kasir1');

        $this->actingAs($kasir)->get('/admin/settings')->assertForbidden();
        $this->actingAs($kasir)->get('/dashboard-cashier')->assertOk()->assertSee('Versi v2026.11.30.1');
    }
}
