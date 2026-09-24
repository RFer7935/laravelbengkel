<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /api/attendances used to sit entirely in the unauthenticated api-prefix group
 * (same gap as /api/sales and /api/kasbons before those were fixed) -- anyone,
 * without logging in, could edit any employee's attendance. Attendance feeds
 * payroll/commission, so this closes it: read stays open to any authenticated
 * role (a pegawai legitimately views their own history), but write
 * (create/edit/delete) is role:super_admin,kasir only -- a pegawai must never
 * be able to edit their own attendance record.
 */
class AttendanceRouteGuardTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasirUser;
    protected User $pegawaiUser;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);
        $this->pegawaiUser = User::factory()->create(['role_id' => $pegawaiRole->id]);

        $this->employee = Employee::create([
            'name' => 'Montir Test', 'position' => 'Mekanik',
            'base_salary' => 3000000, 'commission_percent' => 10, 'is_active' => true,
        ]);
    }

    public function test_read_is_open_to_any_authenticated_role()
    {
        $this->actingAs($this->pegawaiUser)->getJson('/api/attendances')->assertOk();
    }

    public function test_read_rejects_guest()
    {
        $this->getJson('/api/attendances')->assertStatus(401);
    }

    public function test_write_is_allowed_for_kasir()
    {
        $res = $this->actingAs($this->kasirUser)->postJson('/api/attendances/bulk', [
            'date' => now()->toDateString(),
            'records' => [
                ['employee_id' => $this->employee->id, 'status' => 'Hadir'],
            ],
        ]);
        $res->assertOk();
    }

    public function test_write_is_rejected_for_pegawai()
    {
        $res = $this->actingAs($this->pegawaiUser)->postJson('/api/attendances/bulk', [
            'date' => now()->toDateString(),
            'records' => [
                ['employee_id' => $this->employee->id, 'status' => 'Hadir'],
            ],
        ]);
        $res->assertStatus(403);
    }

    public function test_write_is_rejected_for_guest()
    {
        // Auth middleware catches unauthenticated guests first (401), before role middleware
        // returns 403 for authenticated users with wrong role.
        $res = $this->postJson('/api/attendances/bulk', [
            'date' => now()->toDateString(),
            'records' => [
                ['employee_id' => $this->employee->id, 'status' => 'Hadir'],
            ],
        ]);
        $res->assertStatus(401);
    }

    public function test_update_is_rejected_for_pegawai()
    {
        $attendance = \App\Models\Attendance::create([
            'employee_id' => $this->employee->id,
            'date' => now()->toDateString(),
            'status' => 'Hadir',
            'recorded_by' => $this->kasirUser->id,
        ]);

        $res = $this->actingAs($this->pegawaiUser)->putJson("/api/attendances/{$attendance->id}", [
            'status' => 'Alfa',
        ]);
        $res->assertStatus(403);
        $this->assertEquals('Hadir', $attendance->fresh()->status);
    }
}
