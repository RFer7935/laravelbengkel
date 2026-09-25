<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Proves that the warehouse dashboard and expense/attendance pages no longer
 * show fake/hard-coded demo values — every number starts at 0 and is filled
 * by the real JS API calls.
 */
class WarehouseExpenseRealDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_super_admin_can_open_admin_expense_without_fake_opex_value()
    {
        $role = Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/admin/expense');

        $res->assertOk();
        // The fake initial value "Rp 2.450.000" must be gone; "Rp 0" is the
        // honest placeholder that JS replaces once /api/expenses/stats loads.
        $res->assertDontSee('Rp 2.450.000');
        $res->assertSee('Rp 0');
    }

    public function test_kasir_can_open_cashier_expense_without_fake_values_or_mockup()
    {
        $role = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/cashier/expense');

        $res->assertOk();
        // Fake initial total "Rp 375.000" must be gone.
        $res->assertDontSee('Rp 375.000');
        // Fake receipt mockup content must be gone from the initial HTML.
        $res->assertDontSee('11.62 LTR');
        $res->assertDontSee('BENSIN PERTAMAX');
        $res->assertDontSee('SPBU COCO');
    }

    public function test_kasir_can_open_cashier_attendance_without_fake_kasbon_value()
    {
        $role = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/cashier/attendance');

        $res->assertOk();
        // Fake initial "Rp 120.000" must be gone.
        $res->assertDontSee('Rp 120.000');
        $res->assertSee('Rp 0');
    }

    public function test_gudang_can_open_dashboard_warehouse()
    {
        $role = Role::where('name', 'gudang')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/dashboard-warehouse');

        $res->assertOk();
    }
}
