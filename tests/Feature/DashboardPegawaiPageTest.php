<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Per the standing lesson from this session (catalog and cashier/attendance were both
 * routed but silently broken/unreachable): proves dashboard-pegawai.blade.php actually
 * renders real content for both roles allowed to see it, not just HTTP 200.
 */
class DashboardPegawaiPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_pegawai_can_open_the_page_and_it_actually_renders()
    {
        $role = Role::where('name', 'pegawai')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/dashboard-pegawai');

        $res->assertOk();
        $res->assertSee('Riwayat Absensi', false);
        $res->assertSee('pegawai-absensi-table', false);
        $res->assertSee('js/inline-table-tools.js', false);
    }

    public function test_admin_can_open_the_page_and_it_actually_renders()
    {
        $role = Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/dashboard-pegawai');

        $res->assertOk();
        $res->assertSee('Riwayat Absensi', false);
    }

    public function test_guest_is_redirected_to_login()
    {
        // /dashboard-pegawai only sits behind the 'auth' middleware group. The
        // allowedRoles=['admin', 'pegawai'] passed to partials.head is NOT enforced
        // anywhere in that partial -- it's decorative today, so any authenticated
        // role (not just admin/pegawai) can currently open this page. Reported to the
        // orchestrator as a pre-existing finding rather than silently "fixed" here,
        // since it's a page-access-control decision (which dashboards should be
        // role-restricted) bigger than this table-editability sweep.
        $res = $this->get('/dashboard-pegawai');

        $res->assertRedirect(route('login'));
    }

    public function test_the_pegawai_sidebar_links_to_the_page()
    {
        $role = Role::where('name', 'pegawai')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/dashboard-pegawai');

        $res->assertOk();
        $res->assertSee(route('dashboard.pegawai'), false);
    }

    public function test_riwayat_absensi_table_is_explicitly_marked_readonly_not_unmarked()
    {
        $role = Role::where('name', 'pegawai')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/dashboard-pegawai');

        $res->assertOk();
        $res->assertSee('data-readonly-table', false);
    }
}
