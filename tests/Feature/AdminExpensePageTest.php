<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Per the standing lesson from this session (dead/broken pages found in catalog and
 * cashier/attendance): proves this page actually renders real content, and that the
 * OPEX ledger table (just migrated to the global data-editable mechanism, and split
 * description/category into separate <td>s so each carries its own data-field) is
 * present, not just that the route returns 200.
 */
class AdminExpensePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_super_admin_can_open_the_page_and_it_actually_renders()
    {
        $role = Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/admin/expense');

        $res->assertOk();
        $res->assertSee('opex-table-body', false);
        $res->assertSee('js/inline-table-tools.js', false);
    }

    public function test_kasir_role_is_not_allowed()
    {
        $role = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/admin/expense');

        $res->assertStatus(403);
    }

    public function test_opex_table_is_wired_to_the_global_click_to_edit_mechanism()
    {
        $role = Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/admin/expense');

        $res->assertOk();
        $res->assertSee('data-editable', false);
        $res->assertSee('data-resource="/api/expenses"', false);
        $res->assertSee('data-field="description"', false);
        $res->assertSee('data-field="category"', false);
        // A2: allocation is wired by its own handler (not the generic one-field PUT) so
        // allocation_type and entity_id are always saved together.
        $res->assertSee("isPending ? 'data-alloc-cell' : ''", false);
        $res->assertSee("wireAllocationCell(tr.querySelector('[data-alloc-cell]'), exp, renderOpex)", false);
        $res->assertSee("allocation_type: shared ? 'Dibagi Rata' : 'entity',", false);
        $res->assertSee('entity_id: shared ? null : parseInt(val, 10),', false);
    }
}
