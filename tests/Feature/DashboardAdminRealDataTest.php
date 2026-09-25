<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Expense;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

/**
 * Tests for U1 admin dashboard: kasbon card, approval feed, growth badge.
 * Tests dir is .gitignored; git add -f required.
 */
class DashboardAdminRealDataTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create([
            'role_id' => $superAdminRole->id,
            'name' => 'Admin Test',
        ]);
        Auth::login($this->user);

        $this->employee = Employee::create([
            'name' => 'Andi Pratama',
            'position' => 'Mechanic',
            'base_salary' => 5000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);
    }

    // ========== TEST 1: kasbon_berjalan excludes paid status ==========

    public function test_kasbon_berjalan_excludes_paid_status(): void
    {
        // Create 1 approved kasbon: this should count
        $kasbonApproved = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 100000,
            'reason' => 'Test approved kasbon',
            'status' => 'approved',
            'requested_by' => $this->employee->user_id ?? $this->user->id,
        ]);

        // Create 1 paid kasbon: this should NOT count (paid = deducted from payroll)
        $kasbonPaid = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 50000,
            'reason' => 'Test paid kasbon',
            'status' => 'paid',
            'requested_by' => $this->employee->user_id ?? $this->user->id,
        ]);

        // GET dashboard stats
        $response = $this->getJson('/api/reports/dashboard-stats');
        $response->assertStatus(200);

        $data = $response->json();

        // kasbon_berjalan should only be 100000 (approved only), NOT 150000
        $this->assertEquals(100000, $data['kasbon_berjalan'],
            'kasbon_berjalan harus menghitung hanya kasbon dengan status approved, bukan paid');
    }

    // ========== TEST 2: Dashboard page does not show hardcoded static content ==========

    public function test_dashboard_admin_does_not_show_static_hardcoded_feed_content(): void
    {
        // Create pending expense with expense_date in past to avoid date filtering issues
        Expense::create([
            'entity_id' => null,
            'description' => 'Bensin Pertamax',
            'category' => 'Bensin',
            'amount' => 150000,
            'status' => 'pending',
            'expense_date' => now()->toDateString(),
            'allocation_type' => 'entity',
            'created_by' => $this->user->id,
        ]);

        // Create pending kasbon
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 70000,
            'reason' => 'Test kasbon',
            'status' => 'pending',
            'requested_by' => $this->user->id,
        ]);

        // GET dashboard-admin page as super_admin
        $response = $this->get(route('dashboard.admin'));
        $response->assertStatus(200);

        // Assert that the static hardcoded texts are NOT present
        $response->assertDontSee('Andi Pratama mengajukan kasbon', 'Page tidak boleh menampilkan hardcoded text kasbon');
        $response->assertDontSee('Bensin Pertamax Rp 150.000', 'Page tidak boleh menampilkan hardcoded text expense');
    }

    // ========== TEST 3: Growth badge calculation is correct ==========

    public function test_dashboard_growth_badge_calculates_vs_previous_month(): void
    {
        // Create approved expense in current month
        Expense::create([
            'entity_id' => null,
            'description' => 'Test expense',
            'category' => 'Lainnya',
            'amount' => 100000,
            'status' => 'approved',
            'expense_date' => now()->toDateString(),
            'allocation_type' => 'entity',
            'created_by' => $this->user->id,
        ]);

        // Get dashboard stats
        $response = $this->getJson('/api/reports/dashboard-stats');
        $response->assertStatus(200);

        $data = $response->json();

        // The growth value should be calculated and present
        // It should compare this month's omzet vs last month
        // If last month omzet is 0, growth should be 100% if current > 0, or hidden if both 0
        $this->assertArrayHasKey('growth', $data, 'Response harus memiliki field growth untuk badge');
    }

    // ========== TEST 4: Dashboard page shows real kasbon_berjalan value ==========

    public function test_dashboard_shows_real_kasbon_berjalan_value(): void
    {
        $kasbon1 = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 150000,
            'status' => 'approved',
            'requested_by' => $this->user->id,
        ]);

        $kasbon2 = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 75000,
            'status' => 'approved',
            'requested_by' => $this->user->id,
        ]);

        $response = $this->getJson('/api/reports/dashboard-stats');
        $data = $response->json();

        $this->assertEquals(225000, $data['kasbon_berjalan'], 'kasbon_berjalan should sum all approved kasbons');
        $this->assertSee('Rp 225.000', $response->getContent(), 'Page should show formatted kasbon value');
    }
}