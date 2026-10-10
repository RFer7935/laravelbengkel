<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for A3: Attendance save, HR, employee privacy, payslip fixes.
 * Each defect has a test that FAILS on old code, then passes after fix.
 * tests dir .gitignored; git add -f required.
 */
class RepairHrTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasirUser;
    protected Employee $employee1;
    protected Employee $employee2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $superAdminRole = Role::where('name', 'super_admin')->first();

        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);

        $this->employee1 = Employee::create([
            'name' => 'Pegawai Satu',
            'position' => 'Mekanik',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $this->employee2 = Employee::create([
            'name' => 'Pegawai Dua',
            'position' => 'Mekanik',
            'base_salary' => 3500000,
            'commission_percent' => 5,
            'is_active' => true,
        ]);

        // Link employee1 to pegawai user for privacy tests
        $this->pegawaiUser = User::factory()->create(['role_id' => $pegawaiRole->id]);
        $this->employee1->update(['user_id' => $this->pegawaiUser->id]);

        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
    }

    // ===== C2: Cashier attendance save payload fix =====
    public function test_c2_cashier_attendance_saves_with_correct_payload()
    {
        // Use Jakarta timezone for date (Asia/Jakarta is UTC+7)
        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');

        $payload = [
            'date' => $today,
            'records' => [
                ['employee_id' => $this->employee1->id, 'status' => 'Hadir'],
                ['employee_id' => $this->employee2->id, 'status' => 'Hadir'],
            ],
        ];

        $res = $this->actingAs($this->kasirUser)
            ->postJson('/api/attendances/bulk', $payload);

        $res->assertOk();

        // Verify rows saved
        $this->assertDatabaseHas('attendances', [
            'employee_id' => $this->employee1->id,
            'date' => $today,
            'status' => 'Hadir',
        ]);
        $this->assertDatabaseHas('attendances', [
            'employee_id' => $this->employee2->id,
            'date' => $today,
            'status' => 'Hadir',
        ]);
    }

    public function test_c2_attendance_shows_server_error_message_on_failure()
    {
        // Send invalid employee_id to trigger server error
        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');

        $payload = [
            'date' => $today,
            'records' => [
                ['employee_id' => 99999, 'status' => 'Hadir'], // Invalid employee
            ],
        ];

        $res = $this->actingAs($this->kasirUser)
            ->postJson('/api/attendances/bulk', $payload);

        $res->assertStatus(422);
        $this->assertArrayHasKey('message', $res->json());
    }

    // ===== C33: KPI "Hadir Hari Ini" shows saved state =====
    public function test_c33_kpi_shows_saved_attendance_count()
    {
        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');

        // Create some saved attendance records
        Attendance::create([
            'employee_id' => $this->employee1->id,
            'date' => $today,
            'status' => 'Hadir',
            'recorded_by' => $this->kasirUser->id,
        ]);

        Attendance::create([
            'employee_id' => $this->employee2->id,
            'date' => $today,
            'status' => 'Izin',
            'recorded_by' => $this->kasirUser->id,
        ]);

        // API should return saved attendance count
        $res = $this->actingAs($this->kasirUser)
            ->getJson("/api/attendances?date={$today}");

        $res->assertOk();

        $data = $res->json();
        $this->assertIsArray($data);

        // Count only "Hadir" status
        $hadirCount = collect($data)->where('status', 'Hadir')->count();
        $this->assertEquals(1, $hadirCount, 'Only 1 employee marked Hadir');

        // Total staf should be count of active employees
        $activeEmployees = Employee::where('is_active', true)->count();
        $this->assertEquals(2, $activeEmployees, '2 active employees total');
    }

    // ===== C11: Privacy - pegawai sees only own data =====
    public function test_c11_pegawai_cannot_list_employees()
    {
        // pegawai no longer has module_karyawan permission → 403 on employee listing
        $res = $this->actingAs($this->pegawaiUser)
            ->getJson('/api/employees');

        $res->assertStatus(403);
    }

    public function test_c11_admin_can_see_all_employees_with_salaries()
    {
        // super_admin (admin) should see all employees including base_salary
        $res = $this->actingAs($this->superAdmin)
            ->getJson('/api/employees');

        $res->assertOk();

        $data = $res->json();
        $this->assertIsArray($data);
        $this->assertNotEmpty($data);

        // Admin should see base_salary
        foreach ($data as $emp) {
            $this->assertArrayHasKey('base_salary', $emp, 'base_salary must be visible to admin');
        }
    }

    public function test_c11_pegawai_sees_only_own_attendance()
    {
        // Create attendance for another employee (employee2, not linked to pegawai)
        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');

        Attendance::create([
            'employee_id' => $this->employee2->id,
            'date' => $today,
            'status' => 'Hadir',
            'recorded_by' => $this->kasirUser->id,
        ]);

        // pegawai tries to view other employee's attendance
        $res = $this->actingAs($this->pegawaiUser)
            ->getJson("/api/attendances?employee_id={$this->employee2->id}&date={$today}");

        // Should return 403 or empty for other employee's data
        // pegawai only sees their own attendance (employee1)
        $res->assertStatus(403);
    }

    public function test_c11_pegawai_sees_own_attendance_ok()
    {
        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');

        Attendance::create([
            'employee_id' => $this->employee1->id,
            'date' => $today,
            'status' => 'Hadir',
            'recorded_by' => $this->kasirUser->id,
        ]);

        // pegawai views their own attendance
        $res = $this->actingAs($this->pegawaiUser)
            ->getJson("/api/attendances?employee_id={$this->employee1->id}&date={$today}");

        $res->assertOk();
        $data = $res->json();
        $this->assertIsArray($data);
    }

    public function test_c11_admin_and_kasir_can_view_all_attendances()
    {
        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');

        // super_admin (admin) can view all
        $res = $this->actingAs($this->superAdmin)
            ->getJson("/api/attendances?date={$today}");

        $res->assertOk();

        // kasir can view all
        $res = $this->actingAs($this->kasirUser)
            ->getJson("/api/attendances?date={$today}");

        $res->assertOk();
    }

    // ===== C12: pegawai cannot request kasbon for others =====
    public function test_c12_pegawai_kasbon_for_other_is_created_for_self()
    {
        // pegawai sends another employee's id; server ignores it and creates for caller's OWN employee (employee1)
        $payload = [
            'employee_id' => $this->employee2->id,  // Not pegawai's own employee — ignored per new rules
            'amount'      => 500000,
            'reason'      => 'Ulangan birin',
        ];

        $res = $this->actingAs($this->pegawaiUser)
            ->postJson('/api/kasbons', $payload);

        $res->assertStatus(201);

        // Kasbon created for pegawai's OWN employee (employee1), not employee2
        $this->assertEquals($this->employee1->id, $res->json('employee_id'));

        $this->assertDatabaseHas('kasbons', [
            'employee_id'  => $this->employee1->id,
            'amount'       => 500000,
            'reason'       => 'Ulangan birin',
            'requested_by' => $this->pegawaiUser->id,
        ]);
        $this->assertDatabaseMissing('kasbons', [
            'employee_id' => $this->employee2->id,
        ]);
    }

    public function test_c12_pegawai_can_request_kasbon_for_self()
    {
        $payload = [
            'employee_id' => $this->employee1->id,  // pegawai's own employee
            'amount' => 500000,
            'reason' => 'Ulangan birin',
        ];

        $res = $this->actingAs($this->pegawaiUser)
            ->postJson('/api/kasbons', $payload);

        $res->assertCreated();
    }

    // ===== C24: Kasbon amount minimum =====
    public function test_c24_kasbon_minimum_amount_1000()
    {
        $payload = [
            'employee_id' => $this->employee1->id,
            'amount' => 0,  // Below minimum
            'reason' => 'Test',
        ];

        $res = $this->actingAs($this->kasirUser)
            ->postJson('/api/kasbons', $payload);

        $res->assertStatus(422);
        $this->assertArrayHasKey('errors', $res->json());
    }

    public function test_c24_kasbon_accepts_amount_1000()
    {
        $payload = [
            'employee_id' => $this->employee1->id,
            'amount' => 1000,  // Exactly minimum
            'reason' => 'Test minimal',
        ];

        $res = $this->actingAs($this->kasirUser)
            ->postJson('/api/kasbons', $payload);

        $res->assertCreated();
    }

    // ===== C22: Pay vs Print Slip separation =====
    public function test_c22_cetak_slip_loads_saved_payroll_for_paid_month()
    {
        // First, create a payroll
        $today = Carbon::now();
        $month = $today->format('Y-m');

        $payrollRes = $this->actingAs($this->superAdmin)
            ->postJson('/api/payrolls', [
                'employee_id' => $this->employee1->id,
                'month' => $month,
            ]);

        $payrollRes->assertCreated();
        $payroll = $payrollRes->json('data');

        // Now try to GET the payroll (for printing) - this should work for already paid
        $res = $this->actingAs($this->superAdmin)
            ->getJson("/api/payrolls?employee_id={$this->employee1->id}&month={$month}");

        $res->assertOk();
        $data = $res->json();
        $this->assertIsArray($data);
        $this->assertEquals($month, $data[0]['period_month']);
        $this->assertEquals('paid', $data[0]['status']);
    }

    public function test_c22_payroll_show_endpoint_exists()
    {
        $today = Carbon::now();
        $month = $today->format('Y-m');

        // Create payroll
        $this->actingAs($this->superAdmin)
            ->postJson('/api/payrolls', [
                'employee_id' => $this->employee1->id,
                'month' => $month,
            ]);

        // Get the payroll ID
        $payrollRes = $this->actingAs($this->superAdmin)
            ->getJson("/api/payrolls?employee_id={$this->employee1->id}&month={$month}");

        $payroll = $payrollRes->json()[0] ?? null;
        $this->assertNotNull($payroll);

        // GET /api/payrolls/{payroll} should work
        $res = $this->actingAs($this->superAdmin)
            ->getJson("/api/payrolls/{$payroll['id']}");

        $res->assertOk();
        $this->assertEquals($this->employee1->id, $res->json('employee_id'));
    }
}