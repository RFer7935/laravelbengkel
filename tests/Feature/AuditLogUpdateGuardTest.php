<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PUT /audit-logs/{auditLog} is new, added per the user's final "semua data harus
 * bisa diedit" decision applied explicitly to the Log Audit table too. This is a
 * real audit-trail tradeoff (an editable audit log is no longer proof of what
 * happened, only a record of what it currently says happened) -- see the comment on
 * AuditLogController::update() -- so this test suite exists to prove the guard
 * (super_admin only, same as the rest of /admin/settings) actually holds, not just
 * that a normal edit works.
 */
class AuditLogUpdateGuardTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasirUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);
    }

    private function makeLog(array $overrides = []): AuditLog
    {
        return AuditLog::create(array_merge([
            'user_id' => $this->superAdmin->id,
            'action' => 'update',
            'module' => 'product',
        ], $overrides));
    }

    public function test_super_admin_can_edit_action_field()
    {
        $log = $this->makeLog();

        $res = $this->actingAs($this->superAdmin)->putJson("/audit-logs/{$log->id}", [
            'action' => 'delete',
        ]);

        $res->assertOk();
        $this->assertEquals('delete', $log->fresh()->action);
    }

    public function test_super_admin_can_edit_module_field()
    {
        $log = $this->makeLog();

        $res = $this->actingAs($this->superAdmin)->putJson("/audit-logs/{$log->id}", [
            'module' => 'kasbon',
        ]);

        $res->assertOk();
        $this->assertEquals('kasbon', $log->fresh()->module);
    }

    public function test_role_without_access_is_rejected()
    {
        $log = $this->makeLog();

        $res = $this->actingAs($this->kasirUser)->putJson("/audit-logs/{$log->id}", [
            'action' => 'delete',
        ]);

        $res->assertStatus(403);
        $this->assertEquals('update', $log->fresh()->action);
    }

    public function test_guest_is_redirected_to_login()
    {
        // This route sits behind the outer 'auth' middleware group (unlike
        // sales/kasbons/attendance-write/COA), so a guest gets redirected, not 403.
        $log = $this->makeLog();

        $res = $this->put("/audit-logs/{$log->id}", ['action' => 'delete']);

        $res->assertRedirect(route('login'));
    }
}
