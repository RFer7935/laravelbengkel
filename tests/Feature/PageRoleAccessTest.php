<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PageRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasir;
    protected User $gudang;
    protected User $pegawai;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $gudangRole = Role::where('name', 'gudang')->first();
        $pegawaiRole = Role::where('name', 'pegawai')->first();

        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasir = User::factory()->create(['role_id' => $kasirRole->id]);
        $this->gudang = User::factory()->create(['role_id' => $gudangRole->id]);
        $this->pegawai = User::factory()->create(['role_id' => $pegawaiRole->id]);
    }

    public static function pageProvider(): array
    {
        return [
            '/dashboard-admin' => ['/dashboard-admin', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
            '/dashboard-cashier' => ['/dashboard-cashier', ['superAdmin', 'kasir'], ['gudang', 'pegawai']],
            '/dashboard-pegawai' => ['/dashboard-pegawai', ['superAdmin', 'pegawai'], ['kasir', 'gudang']],
            '/pegawai/antrean' => ['/pegawai/antrean', ['superAdmin', 'pegawai'], ['kasir', 'gudang']],
            '/pegawai/riwayat' => ['/pegawai/riwayat', ['superAdmin', 'pegawai'], ['kasir', 'gudang']],
            '/pegawai/stok' => ['/pegawai/stok', ['superAdmin', 'pegawai'], ['kasir', 'gudang']],
            '/audit-logs' => ['/audit-logs', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
            '/dashboard-warehouse' => ['/dashboard-warehouse', ['superAdmin', 'gudang'], ['kasir', 'pegawai']],
            '/warehouse/receiving' => ['/warehouse/receiving', ['superAdmin', 'gudang'], ['kasir', 'pegawai']],
            '/warehouse/transfer' => ['/warehouse/transfer', ['superAdmin', 'gudang'], ['kasir', 'pegawai']],
            '/warehouse/stock-opname' => ['/warehouse/stock-opname', ['superAdmin', 'gudang'], ['kasir', 'pegawai']],
            '/warehouse/stock-report' => ['/warehouse/stock-report', ['superAdmin', 'gudang'], ['kasir', 'pegawai']],
            '/admin/master-data' => ['/admin/master-data', ['superAdmin', 'gudang'], ['kasir', 'pegawai']],
            '/pos-transaction' => ['/pos-transaction', ['superAdmin', 'kasir'], ['gudang', 'pegawai']],
            '/cashier/expense' => ['/cashier/expense', ['superAdmin', 'kasir'], ['gudang', 'pegawai']],
            '/admin/customer' => ['/admin/customer', ['superAdmin', 'kasir'], ['gudang', 'pegawai']],
            '/admin/employee' => ['/admin/employee', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
            '/admin/expense' => ['/admin/expense', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
            '/admin/report' => ['/admin/report', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
            '/admin/settings' => ['/admin/settings', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
            '/admin/backup' => ['/admin/backup', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
            '/admin/catalog' => ['/admin/catalog', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
            '/admin/users' => ['/admin/users', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
            '/admin/entities' => ['/admin/entities', ['superAdmin'], ['kasir', 'gudang', 'pegawai']],
        ];
    }

    #[DataProvider('pageProvider')]
    public function test_allowed_roles_get_200(string $url, array $allowed, array $denied): void
    {
        foreach ($allowed as $roleProperty) {
            $response = $this->actingAs($this->{$roleProperty})
                ->get($url, ['Accept' => 'application/json']);
            $response->assertStatus(200);
        }
    }

    #[DataProvider('pageProvider')]
    public function test_denied_roles_get_403(string $url, array $allowed, array $denied): void
    {
        foreach ($denied as $roleProperty) {
            $response = $this->actingAs($this->{$roleProperty})
                ->get($url, ['Accept' => 'application/json']);
            $response->assertStatus(403);
        }
    }

    #[DataProvider('pageProvider')]
    public function test_guest_is_redirected_to_login(string $url, array $allowed, array $denied): void
    {
        $response = $this->get($url);
        $response->assertRedirect(route('login'));
    }

    /**
     * The antrean/riwayat/stok views are intentionally static "under
     * development" placeholders with no API/data layer. Assert the route
     * renders real page content — not just a 200 status (guard against the
     * "routed but empty" bug seen previously in the katalog modul).
     */
    public function test_pegawai_placeholder_pages_render_content(): void
    {
        foreach ([
            ['/pegawai/antrean', 'Antrean Servis'],
            ['/pegawai/riwayat', 'Riwayat Pengerjaan'],
            ['/pegawai/stok', 'Cek Stok'],
        ] as [$url, $label]) {
            $response = $this->actingAs($this->pegawai)->get($url);
            $response->assertStatus(200);
            $response->assertSee($label);
        }
    }
}
