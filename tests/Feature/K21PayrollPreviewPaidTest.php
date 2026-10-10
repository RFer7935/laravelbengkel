<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Payroll;
use App\Models\Sale;
use App\Models\Customer;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

/**
 * E-29: Payroll preview of already-paid period returns saved values.
 * tests dir is git-ignored; git add -f required.
 */
class K21PayrollPreviewPaidTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $role = Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $role->id]);
        Auth::login($this->user);

        $this->employee = Employee::create([
            'name' => 'Test Pegawai',
            'position' => 'Mekanik',
            'base_salary' => 5000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);
    }

    public function test_preview_paid_period_returns_saved_values_and_already_paid(): void
    {
        // Create a saved payroll (already paid) for 2026-09
        Payroll::create([
            'employee_id'        => $this->employee->id,
            'period_month'       => '2026-09',
            'base_salary'        => 5000000,
            'commission_amount'  => 3750,
            'kasbon_deduction'   => 656000,
            'debt_deduction'     => 0,
            'net_salary'         => 3847400,
            'pph21_amount'       => 0,
            'status'             => 'paid',
            'paid_at'            => now(),
            'paid_by'            => $this->user->id,
        ]);

        // Approve a kasbon (500,000) to ensure recompute would differ
        Kasbon::create([
            'employee_id'   => $this->employee->id,
            'amount'        => 500000,
            'reason'        => 'Test kasbon for preview',
            'status'        => 'approved',
            'requested_by'  => $this->user->id,
            'approved_by'   => $this->user->id,
            'approved_at'   => now(),
        ]);

        $response = $this->getJson('/api/payrolls/preview?employee_id=' . $this->employee->id . '&month=2026-09');
        $response->assertStatus(200);

        $data = $response->json();

        // Should return saved values, not recomputed
        $this->assertTrue($data['already_paid'], 'Preview of paid period should set already_paid=true');
        $this->assertEquals(3847400, $data['net_salary'], 'Net salary must match saved payroll value');
        $this->assertEquals(656000, $data['kasbon_deduction'], 'Kasbon must be the saved 656,000 not recomputed 500,000');
    }

    public function test_preview_unpaid_period_returns_recomputed_values_and_not_already_paid(): void
    {
        // Approve a kasbon 232,000 for recompute
        Kasbon::create([
            'employee_id'   => $this->employee->id,
            'amount'        => 232000,
            'reason'        => 'Test kasbon',
            'status'        => 'approved',
            'requested_by'  => $this->user->id,
            'approved_by'   => $this->user->id,
            'approved_at'   => now(),
        ]);

        // No payroll created for 2026-09 → unpaid
        $response = $this->getJson('/api/payrolls/preview?employee_id=' . $this->employee->id . '&month=2026-09');
        $response->assertStatus(200);

        $data = $response->json();

        $this->assertFalse($data['already_paid'], 'Preview of unpaid period should set already_paid=false');
        $this->assertEquals(232000, $data['kasbon_deduction']); // Approved kasbon 232,000
        // base_salary 5,000,000 + 0 commission - 232,000 kasbon - 0 debt - 0 pph21 = 4,768,000
        $this->assertEquals(4768000, $data['net_salary']);
    }
}
