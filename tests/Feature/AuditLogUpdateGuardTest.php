<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit logs are immutable per C14. The settings page table is now read-only
 * (data-readonly-table). B1 removed the PUT /audit-logs route from routes/web.php.
 * Update endpoint is disabled/removed, returning 404, 405, or 410.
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

    public function test_audit_log_update_is_immutable()
    {
        $log = $this->makeLog();

        // Route was removed by B1, so super_admin gets 404/405 (or 410 if controller called)
        $res = $this->actingAs($this->superAdmin)->putJson("/audit-logs/{$log->id}", [
            'action' => 'delete',
        ]);

        // Status should be one of: 404 (route removed), 405 (method not allowed), 410 (gone)
        $this->assertContains($res->status(), [404, 405, 410],
            'PUT /audit-logs/{id} should be disabled (404/405/410), log edit should fail');
        // Log should remain unchanged
        $this->assertEquals('update', $log->fresh()->action, 'Log should remain unchanged');
    }

    public function test_audit_log_update_for_kasir_is_rejected()
    {
        $log = $this->makeLog();

        $res = $this->actingAs($this->kasirUser)->putJson("/audit-logs/{$log->id}", [
            'action' => 'delete',
        ]);

        // Route was removed by B1, so either 404 (route gone) or 403 (role guard)
        $this->assertContains($res->status(), [404, 403],
            'PUT /audit-logs/{id} should be blocked for kasir (404 route removed or 403 forbidden)');
        $this->assertEquals('update', $log->fresh()->action, 'Log should remain unchanged');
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
