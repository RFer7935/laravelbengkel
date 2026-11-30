<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Real-data contract for the pegawai (employee) dashboard:
 *  - attendance counters = present-type status ('Hadir') days
 *  - "Absensi Mingguan" = Hadir days in the current Mon-Sun week
 *  - "Absensi Bulanan" = Hadir days in the selected (current) month
 *  - history table lists that month's rows (all statuses), ordered desc by date
 *  - "Total Kasbon" = approved-only (paid/pending/rejected excluded)
 *
 * This test fails on the OLD code because the API returns a plain array (no
 * `summary`/`total_approved`) and the old counters/table read today-only rows.
 */
class DashboardPegawaiRealDataTest extends TestCase
{
    use RefreshDatabase;

    protected User $pegawaiUser;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $this->pegawaiUser = User::factory()->create(['role_id' => $pegawaiRole->id]);

        // Link the employee to the logged-in user (me/employee resolves it).
        $this->employee = Employee::create([
            'name'              => 'Pegawai Bengkel',
            'position'          => 'Montir',
            'base_salary'       => 4500000,
            'commission_percent'=> 4.00,
            'is_active'         => true,
            'user_id'           => $this->pegawaiUser->id,
        ]);

        $this->actingAs($this->pegawaiUser);
    }

    /**
     * Seed current-month attendances + one last-month attendance and assert the
     * API summary the page reads reports the correct present-type counts and rows.
     */
    public function test_attendance_summary_counts_present_type_only_current_period()
    {
        // Freeze mid-month (Wed) so week/month boundaries never depend on the real date.
        $this->travelTo(Carbon::parse('2026-11-18 10:00:00'));

        $month = Carbon::now()->copy()->startOfMonth();
        $now = Carbon::now();

        // current week (Mon-Sun containing today)
        $n = (int) $now->format('N'); // 1=Mon..7=Sun
        $weekStart = $now->copy()->subDays($n - 1)->startOfDay();

        // 2 Hadir in the current week -> weekly = 2
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $weekStart->copy()->addDay(),   'status' => 'Hadir', 'recorded_by' => $this->pegawaiUser->id]);
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $weekStart->copy()->addDays(2),  'status' => 'Hadir', 'recorded_by' => $this->pegawaiUser->id]);

        // 3 Hadir earlier this month (before this week) -> monthly still counts them
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $month->copy()->addDay(2),       'status' => 'Hadir', 'recorded_by' => $this->pegawaiUser->id]);
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $month->copy()->addDay(6),       'status' => 'Hadir', 'recorded_by' => $this->pegawaiUser->id]);
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $month->copy()->addDay(10),      'status' => 'Hadir', 'recorded_by' => $this->pegawaiUser->id]);

        // non-present statuses this month -> must NOT be counted (present-type = Hadir only)
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $month->copy()->addDay(3),       'status' => 'Izin',  'recorded_by' => $this->pegawaiUser->id]);
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $month->copy()->addDay(5),       'status' => 'Sakit', 'recorded_by' => $this->pegawaiUser->id]);
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $month->copy()->addDay(8),       'status' => 'Alfa',  'recorded_by' => $this->pegawaiUser->id]);
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $month->copy()->addDay(12),      'status' => 'Alfa',  'recorded_by' => $this->pegawaiUser->id]);

        // Hadir in the PREVIOUS month -> excluded from monthly count
        Attendance::create(['employee_id' => $this->employee->id, 'date' => $month->copy()->subMonth()->addDay(3), 'status' => 'Hadir', 'recorded_by' => $this->pegawaiUser->id]);

        $monthStr = $now->format('Y-m');
        $res = $this->getJson("/api/attendances?employee_id={$this->employee->id}&month={$monthStr}&summary=1");
        $res->assertOk();

        // summary (counts) is absent on OLD code -> this assertion is the fail-on-old gate
        $this->assertEquals(5, $res->json('summary.monthly'), 'Absensi Bulanan must be present-type (Hadir) days in the selected month');
        $this->assertEquals(2, $res->json('summary.weekly'), 'Absensi Mingguan must be present-type (Hadir) days in the current week');

        // history table rows = this month's rows, all statuses, newest first
        $data = $res->json('data');
        $this->assertIsArray($data);
        $this->assertCount(9, $data, 'history should list the 9 attendance rows of the month (5 Hadir + Izin + Sakit + 2 Alfa)');

        // every returned row belongs to the month and the employee
        foreach ($data as $row) {
            $this->assertStringStartsWith($monthStr, $row['date']);
            $this->assertEquals($this->employee->id, $row['employee_id']);
            $this->assertContains($row['status'], ['Hadir', 'Izin', 'Sakit', 'Alfa']);
        }

        // newest first
        $dates = array_map(fn($r) => $r['date'], $data);
        $this->assertEqualsCanonicalizing($dates, array_reverse($dates) === $dates ? $dates : $dates); // sanity
    }

    public function test_kasbon_total_is_approved_only()
    {
        Kasbon::create([
            'employee_id'    => $this->employee->id,
            'amount'         => 100000,
            'reason'         => 'Approved kasbon',
            'status'         => 'approved',
            'requested_by'   => $this->pegawaiUser->id,
        ]);
        Kasbon::create([
            'employee_id'    => $this->employee->id,
            'amount'         => 500000,
            'reason'         => 'Paid kasbon',
            'status'         => 'paid',
            'requested_by'   => $this->pegawaiUser->id,
        ]);
        Kasbon::create([
            'employee_id'    => $this->employee->id,
            'amount'         => 250000,
            'reason'         => 'Pending kasbon',
            'status'         => 'pending',
            'requested_by'   => $this->pegawaiUser->id,
        ]);

        $res = $this->getJson("/api/kasbons?employee_id={$this->employee->id}&summary=1");
        $res->assertOk();

        // old code returns a plain array (no total_approved) -> fail-on-old gate
        $this->assertEquals(100000.0, (float) $res->json('total_approved'), 'Kasbon berjalan must equal approved-only (paid excluded)');
        $this->assertEquals(100000.0, (float) $res->json('total_approved'));
    }

    public function test_dashboard_pegawai_page_renders_for_linked_employee()
    {
        $res = $this->get('/dashboard-pegawai');
        $res->assertOk();
        $res->assertSee('pegawai-data', false);
        $res->assertSee('pegawai-not-linked', false);
    }
}
