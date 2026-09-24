<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeDebtCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->superAdmin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);

        $this->employee = Employee::create([
            'name' => 'Montir A',
            'position' => 'Mekanik',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);
    }

    // (a) POST /api/debts creates installments
    public function test_post_debts_creates_installments()
    {
        $res = $this->actingAs($this->superAdmin)->postJson('/api/debts', [
            'employee_id' => $this->employee->id,
            'total_amount' => 6000000,
            'installment_count' => 6,
            'description' => 'Pinjaman pulang pergi',
            'start_date' => '2026-09-01',
        ]);

        $res->assertCreated();

        $debtId = $res->json('id');
        $installments = DebtInstallment::where('debt_id', $debtId)->get();

        $this->assertCount(6, $installments);
        $this->assertEquals(1, $installments->first()->installment_number);
        $this->assertEquals(6, $installments->last()->installment_number);

        // Each installment has correct amount (6000000 / 6 = 1000000)
        $this->assertEquals(1000000.00, $installments->first()->amount);
        $this->assertEquals(1000000.00, $installments->last()->amount);

        // Verify debt record
        $debt = Debt::find($debtId);
        $this->assertEquals(6000000.00, $debt->total_amount);
        $this->assertEquals(6000000.00, $debt->remaining_amount);
        $this->assertEquals('active', $debt->status);
        $this->assertEquals(6, $debt->installment_count);
    }

    // (a) installments have correct due dates (first month = start_date, then monthly)
    public function test_debt_installments_have_correct_due_dates()
    {
        $res = $this->actingAs($this->superAdmin)->postJson('/api/debts', [
            'employee_id' => $this->employee->id,
            'total_amount' => 3000000,
            'installment_count' => 3,
            'start_date' => '2026-09-01',
        ]);

        $debtId = $res->json('id');
        $installments = DebtInstallment::where('debt_id', $debtId)->orderBy('installment_number')->get();

        $this->assertEquals('2026-09-01', $installments[0]->due_date->format('Y-m-d'));
        $this->assertEquals('2026-10-01', $installments[1]->due_date->format('Y-m-d'));
        $this->assertEquals('2026-11-01', $installments[2]->due_date->format('Y-m-d'));
    }

    // (b) GET /api/attendances?month=&employee_id= returns only that employee
    public function test_attendance_month_filter_with_employee_id_returns_only_that_employee()
    {
        $emp1 = Employee::create([
            'name' => 'Pegawai Satu', 'position' => 'Mekanik',
            'base_salary' => 3000000, 'commission_percent' => 10, 'is_active' => true,
        ]);
        $emp2 = Employee::create([
            'name' => 'Pegawai Dua', 'position' => 'Mekanik',
            'base_salary' => 3000000, 'commission_percent' => 10, 'is_active' => true,
        ]);

        // emp1: 3 attendances in September
        foreach (['10', '15', '20'] as $day) {
            Attendance::create([
                'employee_id' => $emp1->id,
                'date' => "2026-09-{$day}",
                'status' => 'Hadir',
                'recorded_by' => $this->superAdmin->id,
            ]);
        }
        // emp1: 1 attendance in August (should be excluded)
        Attendance::create([
            'employee_id' => $emp1->id, 'date' => '2026-08-15', 'status' => 'Hadir',
            'recorded_by' => $this->superAdmin->id,
        ]);
        // emp2: 2 attendances in September (should be excluded by employee_id filter)
        foreach (['12', '18'] as $day) {
            Attendance::create([
                'employee_id' => $emp2->id,
                'date' => "2026-09-{$day}",
                'status' => 'Hadir',
                'recorded_by' => $this->superAdmin->id,
            ]);
        }

        $res = $this->actingAs($this->superAdmin)->getJson('/api/attendances?month=2026-09&employee_id=' . $emp1->id);
        $res->assertOk();

        $data = $res->json();
        $this->assertCount(3, $data);
        foreach ($data as $row) {
            $this->assertEquals('2026-09', substr($row['date'], 0, 7));
            $this->assertEquals($emp1->id, $row['employee_id']);
        }
    }

    // (b) GET without employee_id returns all employees for that month
    public function test_attendance_month_filter_without_employee_id_returns_all()
    {
        $emp1 = Employee::create([
            'name' => 'Pegawai Satu', 'position' => 'Mekanik',
            'base_salary' => 3000000, 'commission_percent' => 10, 'is_active' => true,
        ]);
        $emp2 = Employee::create([
            'name' => 'Pegawai Dua', 'position' => 'Mekanik',
            'base_salary' => 3000000, 'commission_percent' => 10, 'is_active' => true,
        ]);

        Attendance::create([
            'employee_id' => $emp1->id, 'date' => '2026-09-10', 'status' => 'Hadir',
            'recorded_by' => $this->superAdmin->id,
        ]);
        Attendance::create([
            'employee_id' => $emp2->id, 'date' => '2026-09-12', 'status' => 'Izin',
            'recorded_by' => $this->superAdmin->id,
        ]);
        Attendance::create([
            'employee_id' => $emp1->id, 'date' => '2026-08-10', 'status' => 'Hadir',
            'recorded_by' => $this->superAdmin->id,
        ]);

        $res = $this->actingAs($this->superAdmin)->getJson('/api/attendances?month=2026-09');
        $res->assertOk();

        $data = $res->json();
        $this->assertCount(2, $data);
    }

    // (c) Admin employee page renders 200
    public function test_admin_employee_page_renders_200_for_super_admin()
    {
        $res = $this->actingAs($this->superAdmin)->get('/admin/employee');
        $res->assertOk();
        $res->assertSee('Utang Pegawai (Cicilan)', false);
        $res->assertSee('Kalender Absensi', false);
    }

    // (c) Pegawai dashboard-pegawai renders 200
    public function test_dashboard_pegawai_renders_200_for_pegawai()
    {
        $role = Role::where('name', 'pegawai')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/dashboard-pegawai');
        $res->assertOk();
        $res->assertSee('Riwayat Absensi', false);
        $res->assertSee('Kalender Absensi', false);
        $res->assertSee('pegawai-absensi-table', false);
    }

    // (c) guest cannot access dashboard-pegawai (redirected to login)
    public function test_dashboard_pegawai_redirects_guest_to_login()
    {
        $res = $this->get('/dashboard-pegawai');
        $res->assertRedirect(route('login'));
    }

    // (c) dashboard-pegawai shows "not linked" placeholder when no employee record
    public function test_dashboard_pegawai_page_contains_not_linked_placeholder()
    {
        $role = Role::where('name', 'pegawai')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/dashboard-pegawai');
        $res->assertOk();
        $res->assertSee('pegawai-not-linked', false);
        $res->assertSee('pegawai-data', false);
    }
}
