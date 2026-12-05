<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K101c: Bayar Piutang gagal "CSRF token mismatch" karena halaman piutang tidak mengirim X-CSRF-TOKEN.
 * Perbaikan ada di pembungkus fetch pusat (partials/footer-scripts) yang dipakai semua halaman.
 */
class K101cCsrfPiutangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id]);
    }

    public function test_pembungkus_fetch_pusat_mengirim_token_csrf_dan_menangani_419()
    {
        $src = file_get_contents(resource_path('views/partials/footer-scripts.blade.php'));

        $this->assertStringContainsString("extra['X-CSRF-TOKEN']", $src);
        $this->assertStringContainsString('meta[name="csrf-token"]', $src);
        $this->assertStringContainsString('res.status !== 419', $src);
        $this->assertStringContainsString("'/csrf-token'", $src);
    }

    public function test_halaman_piutang_memakai_pembungkus_pusat_dan_punya_meta_csrf()
    {
        foreach (['admin' => ['super_admin', '/admin/receivables'], 'kasir' => ['kasir', '/cashier/receivables']] as [$role, $url]) {
            $res = $this->actingAs($this->userWithRole($role))->get($url);
            $res->assertOk();
            $res->assertSee('<meta name="csrf-token"', false);
            // footer-scripts (pembungkus fetch) ikut dimuat di halaman ini
            $res->assertSee('K101c: kirim X-CSRF-TOKEN', false);
            $res->assertSee("fetch('/api/customer-payments'", false);
        }
    }

    public function test_endpoint_token_segar_hanya_untuk_user_login()
    {
        $this->getJson('/csrf-token')->assertStatus(401);

        $res = $this->actingAs($this->userWithRole('kasir'))->getJson('/csrf-token');
        $res->assertOk()->assertJsonStructure(['token']);
        $this->assertNotEmpty($res->json('token'));
    }
}
