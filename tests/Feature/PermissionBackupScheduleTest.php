<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers Package G (Revisi #5): permission matrix binding/guard/seed,
 * backup schedule routes, and export file routes.
 *
 * Before this test was written, the permission API routes were wide open
 * (any authenticated user could read/overwrite the matrix) and role binding
 * by name never worked because Role had no getRouteKeyName().
 */
class PermissionBackupScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasir;
    protected User $gudang;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            PermissionSeeder::class,
        ]);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $gudangRole = Role::where('name', 'gudang')->first();

        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasir = User::factory()->create(['role_id' => $kasirRole->id]);
        $this->gudang = User::factory()->create(['role_id' => $gudangRole->id]);
    }

    // ── (a) super_admin GET /api/roles/kasir/permissions → 200 ──

    public function test_super_admin_can_get_role_permissions_by_name(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/roles/kasir/permissions');

        $response->assertOk();
        $response->assertJsonStructure([
            'role_id',
            'role_name',
            'role_label',
            'permission_ids',
        ]);
        $this->assertEquals('kasir', $response->json('role_name'));
    }

    // ── (b) kasir PUT → 403 ──

    public function test_kasir_cannot_update_permissions(): void
    {
        $permissionId = Permission::first()->id;

        $response = $this->actingAs($this->kasir)
            ->putJson('/api/roles/kasir/permissions', [
                'permission_ids' => [$permissionId],
            ]);

        $response->assertStatus(403);
    }

    public function test_gudang_cannot_get_permissions(): void
    {
        $response = $this->actingAs($this->gudang)
            ->getJson('/api/roles/kasir/permissions');

        $response->assertStatus(403);
    }

    public function test_guest_cannot_access_permissions(): void
    {
        $response = $this->getJson('/api/permissions');
        $response->assertStatus(401);
    }

    // ── (c) super_admin PUT then GET returns saved set ──

    public function test_super_admin_put_then_get_returns_saved_permissions(): void
    {
        $permission = Permission::first();
        $permissionId = $permission->id;

        // Save a specific set of permission IDs for kasir
        $response = $this->actingAs($this->superAdmin)
            ->putJson('/api/roles/kasir/permissions', [
                'permission_ids' => [$permissionId],
            ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        // Read back and verify the saved set
        $getResponse = $this->actingAs($this->superAdmin)
            ->getJson('/api/roles/kasir/permissions');

        $getResponse->assertOk();
        $this->assertEquals([$permissionId], $getResponse->json('permission_ids'));
    }

    public function test_super_admin_can_list_all_permissions(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/permissions');

        $response->assertOk();
        $permissions = $response->json();
        $this->assertIsArray($permissions);
        $this->assertGreaterThan(0, count($permissions));
    }

    public function test_role_route_binds_by_name_not_id(): void
    {
        // With getRouteKeyName() = 'name', this resolves kasir by its name column
        // and would 404 if still binding by id.
        $kasir = Role::where('name', 'kasir')->first();

        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/roles/kasir/permissions');

        $response->assertOk();
        $this->assertEquals($kasir->id, $response->json('role_id'));
    }

    // ── (d) GET/PUT /api/settings/schedule works for super_admin ──

    public function test_super_admin_can_get_schedule_settings(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/settings/schedule');

        $response->assertOk();
        $response->assertJsonStructure([
            'backup_enabled',
            'backup_interval_hours',
            'backup_daily_time',
            'backup_retention_days',
            'cleanup_enabled',
            'export_enabled',
            'export_time',
            'last_backup_at',
            'last_cleanup_at',
            'last_export_at',
        ]);
    }

    public function test_super_admin_can_update_schedule_settings(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->putJson('/api/settings/schedule', [
                'backup_enabled' => 'true',
                'backup_interval_hours' => 12,
                'backup_daily_time' => '02:00',
                'backup_retention_days' => 14,
                'cleanup_enabled' => 'false',
                'export_enabled' => 'true',
                'export_time' => '22:00',
            ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        // Verify values persisted
        $getResponse = $this->actingAs($this->superAdmin)
            ->getJson('/api/settings/schedule');

        $getResponse->assertOk();
        $this->assertEquals('12', $getResponse->json('backup_interval_hours'));
        $this->assertEquals('02:00', $getResponse->json('backup_daily_time'));
        $this->assertEquals('14', $getResponse->json('backup_retention_days'));
    }

    public function test_schedule_settings_reject_invalid_time(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->putJson('/api/settings/schedule', [
                'backup_daily_time' => '25:00',
            ]);

        $response->assertStatus(422);
    }

    public function test_kasir_cannot_access_schedule_settings(): void
    {
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/settings/schedule');

        $response->assertStatus(403);
    }

    // ── (e) DatabaseSeeder seeds permissions (count > 0) ──

    public function test_database_seeder_seeds_permissions(): void
    {
        // PermissionSeeder is now called from DatabaseSeeder (after RoleSeeder).
        // This test calls DatabaseSeeder directly to verify permissions exist.
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $count = Permission::count();
        $this->assertGreaterThan(0, $count, 'PermissionSeeder should seed permissions via DatabaseSeeder.');

        // Spot-check a known permission name
        $this->assertNotNull(
            Permission::where('name', 'module_dashboard_kasir')->first(),
            'Expected module_dashboard_kasir permission to exist.'
        );
    }

    public function test_permissions_assigned_to_roles_on_seed(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $superAdmin = Role::where('name', 'super_admin')->first();
        $kasir = Role::where('name', 'kasir')->first();

        // super_admin gets ALL permissions
        $allCount = Permission::count();
        $superAdminPermCount = $superAdmin->permissions()->count();
        $this->assertEquals($allCount, $superAdminPermCount, 'super_admin should have all permissions.');

        // kasir gets a subset
        $this->assertGreaterThan(0, $kasir->permissions()->count());
        $this->assertNotEquals($allCount, $kasir->permissions()->count(), 'kasir should have a subset of permissions.');
    }
}
