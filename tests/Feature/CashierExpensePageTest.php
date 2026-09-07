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
 * expense ledger table's click-to-edit markup (just migrated to the global
 * data-editable mechanism) is present, not just that the route returns 200.
 */
class CashierExpensePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_kasir_can_open_the_page_and_it_actually_renders()
    {
        $role = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/cashier/expense');

        $res->assertOk();
        $res->assertSee('Catat Pengeluaran Operasional', false);
        $res->assertSee('expense-table-body', false);
        $res->assertSee('js/inline-table-tools.js', false);
    }

    public function test_gudang_role_is_not_allowed()
    {
        $role = Role::where('name', 'gudang')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/cashier/expense');

        $res->assertStatus(403);
    }

    public function test_expense_table_is_wired_to_the_global_click_to_edit_mechanism()
    {
        $role = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/cashier/expense');

        $res->assertOk();
        $res->assertSee('data-editable', false);
        $res->assertSee('data-resource="/api/expenses"', false);
        $res->assertSee('data-field="description"', false);
        $res->assertSee('data-options="expenseCategoryOptions"', false);
    }
}
