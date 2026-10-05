<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for role permission boundaries after K2 fixes.
 * Verifies that HR endpoints are properly gated:
 * - module_karyawan is NOT required for "my own record" (/api/me/employee)
 * - module_karyawan IS required for /api/kasbons (all advances)
 * - pegawai role has limited read access to /api/attendances (scopes to own rows)
 * - warehouse role cannot read attendances
 * - cashier role can access /cashier/receivables page
 */
class RolePermissionBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdminUser;
    protected User $kasirUser;
    protected User $gudangUser;
    protected User $pegawaiUser;
    protected User $pegawaiWithoutModuleUser;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $gudangRole = Role::where('name', 'gudang')->first();
        $pegawaiRole = Role::where('name', 'pegawai')->first();

        $this->superAdminUser = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);
        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);
        $this->pegawaiUser = User::factory()->create(['role_id' => $pegawaiRole->id]);

        // Employee user without module_karyawan permission
        // (pegawai role does not include module_karyawan anyway)
        $this->pegawaiWithoutModuleUser = User::factory()->create(['role_id' => $pegawaiRole->id]);

        $this->employee = Employee::create([
            'name' => 'Test Employee',
            'position' => 'Test Position',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
            'user_id' => $this->pegawaiUser->id,
        ]);
    }

    /**
     * Employee WITHOUT module_karyawan: can access their own employee record.
     */
    public function test_pegawai_can_access_own_employee_record(): void
    {
        $res = $this->actingAs($this->pegawaiUser)
            ->getJson('/api/me/employee');
        $res->assertStatus(200);
    }

    /**
     * Employee WITHOUT module_karyawan: cannot access all kasbons.
     * Simulates the scenario where pegawai role does NOT have this permission.
     */
    public function test_pegawai_cannot_access_all_kasbons(): void
    {
        // Remove module_karyawan from pegawai role to simulate "without module_karyawan"
        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $moduleKaryawan = \App\Models\Permission::where('name', 'module_karyawan')->first();
        $pegawaiRole->permissions()->detach($moduleKaryawan->id);

        $res = $this->actingAs($this->pegawaiUser)
            ->getJson('/api/kasbons');
        $res->assertStatus(403);
    }

    /**
     * Employee (pegawai role) can read attendances but only their own rows
     * due to server-side scoping in AttendanceController.
     */
    public function test_pegawai_can_read_own_attendances_only(): void
    {
        // pegawai can read attendances (but only their own rows in index)
        $res = $this->actingAs($this->pegawaiUser)
            ->getJson('/api/attendances?date=' . now()->toDateString());
        $res->assertStatus(200);

        // Verify all returned rows belong to the pegawai user's employee
        $data = $res->json();
        if (is_array($data)) {
            foreach ($data as $row) {
                if (isset($row['employee_id'])) {
                    $this->assertEquals(
                        $this->employee->id,
                        $row['employee_id'],
                        'All returned attendance rows must belong to the pegawai user'
                    );
                }
            }
        }
    }

    /**
     * Employee trying to read another employee's attendance via show().
     */
    public function test_pegawai_cannot_read_other_employee_attendance(): void
    {
        // Create an attendance for a different employee
        $otherEmployee = Employee::create([
            'name' => 'Other Employee',
            'position' => 'Other Position',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $otherAttendance = \App\Models\Attendance::create([
            'employee_id' => $otherEmployee->id,
            'date' => now()->toDateString(),
            'status' => 'Hadir',
            'recorded_by' => $this->superAdminUser->id,
        ]);

        $res = $this->actingAs($this->pegawaiUser)
            ->getJson("/api/attendances/{$otherAttendance->id}");
        $res->assertStatus(403);
    }

    /**
     * Warehouse user cannot read any attendances.
     */
    public function test_warehouse_cannot_read_attendances(): void
    {
        $res = $this->actingAs($this->gudangUser)
            ->getJson('/api/attendances?date=' . now()->toDateString());
        $res->assertStatus(403);
    }

    /**
     * Warehouse user cannot access cashier/receivables page.
     */
    public function test_warehouse_cannot_access_cashier_receivables(): void
    {
        $res = $this->actingAs($this->gudangUser)
            ->get('/cashier/receivables');
        $res->assertStatus(403);
    }

    /**
     * Kasir can access cashier/receivables page.
     */
    public function test_kasir_can_access_cashier_receivables(): void
    {
        $res = $this->actingAs($this->kasirUser)
            ->get('/cashier/receivables');
        $res->assertStatus(200);
    }

    /**
     * Super admin can access cashier/receivables page.
     */
    public function test_super_admin_can_access_cashier_receivables(): void
    {
        $res = $this->actingAs($this->superAdminUser)
            ->get('/cashier/receivables');
        $res->assertStatus(200);
    }

    /**
     * R2: pegawai with no employees row → GET /api/attendances returns 200
     * with an empty array (not all rows).
     */
    public function test_pegawai_without_employee_row_gets_empty_attendances(): void
    {
        // Create an attendance that belongs to someone else
        $otherEmployee = Employee::create([
            'name' => 'Other Employee',
            'position' => 'Other Position',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        \App\Models\Attendance::create([
            'employee_id' => $otherEmployee->id,
            'date' => now()->toDateString(),
            'status' => 'Hadir',
            'recorded_by' => $this->superAdminUser->id,
        ]);

        // pegawaiWithoutModuleUser has pegawai role but NO employees row
        $this->assertNull($this->pegawaiWithoutModuleUser->employee);

        $res = $this->actingAs($this->pegawaiWithoutModuleUser)
            ->getJson('/api/attendances?date=' . now()->toDateString());
        $res->assertStatus(200);
        $res->assertJson([]);
    }
}