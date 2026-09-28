<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit logs are immutable per C14 - PUT /audit-logs/{auditLog} returns 410 Gone.
 * The settings page table is now read-only (data-readonly-table).
 * B1 will remove the PUT /audit-logs route from routes/web.php.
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

    public function test_audit_log_update_returns_410_immutable()
    {
        $log = $this->makeLog();

        $res = $this->actingAs($this->superAdmin)->putJson("/audit-logs/{$log->id}", [
            'action' => 'delete',
        ]);

        $res->assertStatus(410);
        $res->assertJson(['message' => 'Log audit tidak dapat diedit (immutable).']);
        // Log should remain unchanged
        $this->assertEquals('update', $log->fresh()->action);
    }

    public function test_audit_log_update_returns_410_for_kasir()
    {
        $log = $this->makeLog();

        $res = $this->actingAs($this->kasirUser)->putJson("/audit-logs/{$log->id}", [
            'action' => 'delete',
        ]);

        // Route still requires super_admin role, so 403 before reaching controller
        $res->assertStatus(403);
        $this->assertEquals('update', $log->fresh()->action);
    }

    public function test_audit_log_index_returns_html_for_html_request()
    {
        $log = $this->makeLog();

        $res = $this->actingAs($this->superAdmin)->get('/audit-logs', ['Accept' => 'text/html']);

        $res->assertStatus(200);
        $res->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $res->assertSee('Log Audit', false);
    }
}
