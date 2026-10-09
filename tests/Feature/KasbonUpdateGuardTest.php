<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guards for PUT /api/kasbons/{kasbon} (KasbonController::update), added for the
 * click-to-edit rollout on cashier/attendance.blade.php's kasbon-table-body table.
 *
 * This also exercises the fix for a pre-existing bug: apiResource('kasbons', ...)
 * registered this route to KasbonController::update() before that method existed,
 * so calling it used to throw a fatal BadMethodCallException.
 */
class KasbonUpdateGuardTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasirUser;
    protected User $gudangUser;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $gudangRole = Role::where('name', 'gudang')->first();

        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);
        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);

        $this->employee = Employee::create([
            'name' => 'Montir Test', 'position' => 'Mekanik',
            'base_salary' => 3000000, 'commission_percent' => 10, 'is_active' => true,
        ]);
    }

    private function makeKasbon(string $status): Kasbon
    {
        return Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 100000,
            'reason' => 'Alasan awal',
            'status' => $status,
            'requested_by' => $this->kasirUser->id,
        ]);
    }

    public function test_route_now_resolves_instead_of_fatal_erroring()
    {
        // Previously: apiResource registered this route to a method that didn't exist
        // on KasbonController, so this call would have thrown BadMethodCallException.
        // Now PUT kasbon is super_admin only; kasir gets 403 (proving route resolves, not 500).
        $kasbon = $this->makeKasbon('pending');

        $res = $this->actingAs($this->kasirUser)->putJson("/api/kasbons/{$kasbon->id}", [
            'reason' => 'Alasan diperbarui',
        ]);

        $res->assertStatus(403);
    }

    public function test_reason_editable_by_kasir_at_any_status()
    {
        // K15a: PUT kasbon is now super_admin only — kasir can no longer edit
        // kasbon fields (including reason). Assert 403.
        $kasbon = $this->makeKasbon('approved');

        $res = $this->actingAs($this->kasirUser)->putJson("/api/kasbons/{$kasbon->id}", [
            'reason' => 'Direvisi kasir',
        ]);

        $res->assertStatus(403);
        $this->assertEquals('Alasan awal', $kasbon->fresh()->reason);
    }

    public function test_amount_editable_by_super_admin_while_pending()
    {
        $kasbon = $this->makeKasbon('pending');

        $res = $this->actingAs($this->superAdmin)->putJson("/api/kasbons/{$kasbon->id}", [
            'amount' => 150000,
        ]);

        $res->assertOk();
        $this->assertEquals(150000, $kasbon->fresh()->amount);
    }

    public function test_amount_blocked_when_already_approved()
    {
        $kasbon = $this->makeKasbon('approved');

        $res = $this->actingAs($this->superAdmin)->putJson("/api/kasbons/{$kasbon->id}", [
            'amount' => 999000,
        ]);

        $res->assertStatus(400);
        $this->assertEquals(100000, $kasbon->fresh()->amount);
    }

    public function test_amount_blocked_for_kasir_even_while_pending()
    {
        $kasbon = $this->makeKasbon('pending');

        $res = $this->actingAs($this->kasirUser)->putJson("/api/kasbons/{$kasbon->id}", [
            'amount' => 999000,
        ]);

        $res->assertStatus(403);
        $this->assertEquals(100000, $kasbon->fresh()->amount);
    }

    public function test_employee_id_is_never_accepted()
    {
        $otherEmployee = Employee::create([
            'name' => 'Pegawai Lain', 'position' => 'Kasir',
            'base_salary' => 2500000, 'commission_percent' => 5, 'is_active' => true,
        ]);
        $kasbon = $this->makeKasbon('pending');

        $res = $this->actingAs($this->superAdmin)->putJson("/api/kasbons/{$kasbon->id}", [
            'employee_id' => $otherEmployee->id,
            'reason' => 'Coba pindah pegawai',
        ]);

        $res->assertOk();
        $this->assertEquals($this->employee->id, $kasbon->fresh()->employee_id);
    }

    public function test_role_without_access_is_rejected()
    {
        $kasbon = $this->makeKasbon('pending');

        $res = $this->actingAs($this->gudangUser)->putJson("/api/kasbons/{$kasbon->id}", [
            'reason' => 'Tidak berhak',
        ]);

        $res->assertStatus(403);
        $this->assertEquals('Alasan awal', $kasbon->fresh()->reason);
    }

    public function test_guest_is_rejected()
    {
        $kasbon = $this->makeKasbon('pending');

        $res = $this->putJson("/api/kasbons/{$kasbon->id}", [
            'reason' => 'Tanpa login',
        ]);

        // Auth middleware catches unauthenticated guests first (401), before
        // role middleware returns 403 for authenticated users with wrong role.
        $res->assertStatus(401);
    }
}
