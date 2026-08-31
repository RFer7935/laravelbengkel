<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * cashier/attendance.blade.php had NO route anywhere in routes/web.php -- the page
 * (and its kasbon click-to-edit work) was never reachable by any user. This proves
 * the newly-added GET /cashier/attendance route actually renders the real page for
 * both roles allowed to see it, not just that it returns HTTP 200 -- asserts the
 * page contains its real markup (title, kasbon table headers, the click-to-edit
 * script) rather than an error page that also happens to return 200.
 */
class CashierAttendancePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_route_is_named_cashier_attendance()
    {
        $this->assertEquals('/cashier/attendance', route('cashier.attendance', [], false));
    }

    public function test_kasir_can_open_the_page_and_it_actually_renders()
    {
        $kasirRole = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $kasirRole->id]);

        $res = $this->actingAs($user)->get('/cashier/attendance');

        $res->assertOk();
        $res->assertSee('Manajemen Absensi', false);
        $res->assertSee('Pencatatan Kasbon Cepat', false);
        $res->assertSee('kasbon-table-body', false);
        $res->assertSee('js/inline-table-tools.js', false);
    }

    public function test_super_admin_can_open_the_page_and_it_actually_renders()
    {
        $adminRole = Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $adminRole->id]);

        $res = $this->actingAs($user)->get('/cashier/attendance');

        $res->assertOk();
        $res->assertSee('Manajemen Absensi', false);
        $res->assertSee('kasbon-table-body', false);
    }

    public function test_gudang_role_is_not_allowed()
    {
        $gudangRole = Role::where('name', 'gudang')->first();
        $user = User::factory()->create(['role_id' => $gudangRole->id]);

        $res = $this->actingAs($user)->get('/cashier/attendance');

        // partials.head's allowedRoles=['admin','kasir'] check -- not a 200.
        $res->assertStatus(403);
    }

    public function test_the_cashier_sidebar_links_to_the_page()
    {
        $kasirRole = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $kasirRole->id]);

        // Any page using sidebar-universal for a kasir user renders sidebar-cashier,
        // which should now contain a link to attendance.
        $res = $this->actingAs($user)->get('/cashier/expense');

        $res->assertOk();
        $res->assertSee(route('cashier.attendance'), false);
    }

    public function test_the_admin_sidebar_also_links_to_the_page()
    {
        // Employees can't edit their own attendance (server-guarded) -- admin is the
        // only role that can correct it, so admin needs an actual way to reach this
        // page, not just the unrelated "Pegawai & Payroll" entry.
        $adminRole = Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $adminRole->id]);

        $res = $this->actingAs($user)->get('/admin/employee');

        $res->assertOk();
        $res->assertSee(route('cashier.attendance'), false);
    }

    public function test_kasbon_table_is_wired_to_the_global_click_to_edit_mechanism()
    {
        $kasirRole = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $kasirRole->id]);

        $res = $this->actingAs($user)->get('/cashier/attendance');

        $res->assertOk();
        $res->assertSee('data-editable', false);
        $res->assertSee('data-resource="/api/kasbons"', false);
        $res->assertSee('data-field="amount"', false);
        $res->assertSee('data-field="reason"', false);
    }
}
