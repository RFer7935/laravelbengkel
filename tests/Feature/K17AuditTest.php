<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K17AuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    protected function superAdmin(): User
    {
        $role = Role::where('name', 'super_admin')->first();
        return User::factory()->create(['role_id' => $role->id, 'last_activity_at' => now()]);
    }

    public function test_heartbeat_does_not_create_audit_rows(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $user = $this->superAdmin();
        $this->actingAs($user);

        $before = \App\Models\AuditLog::count();

        $this->postJson('/api/server/heartbeat');

        $after = \App\Models\AuditLog::count();
        $this->assertEquals($before, $after);
    }

    public function test_announcement_create_creates_one_audit_row(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user);

        $before = \App\Models\AuditLog::count();

        $this->postJson('/api/announcements', [
            'title' => 'Test Announcement',
            'content' => 'Test content',
            'is_active' => true,
            'is_pinned' => false,
        ]);

        $after = \App\Models\AuditLog::count();
        $this->assertEquals($before + 1, $after);

        $audit = \App\Models\AuditLog::where('module', 'announcement')
            ->where('action', 'create')
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
    }

    public function test_announcement_update_creates_audit_row(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user);

        $announcement = Announcement::create([
            'title' => 'Original',
            'content' => 'Content',
            'is_active' => true,
            'is_pinned' => false,
            'user_id' => $user->id,
        ]);

        $before = \App\Models\AuditLog::count();

        $this->putJson("/api/announcements/{$announcement->id}", [
            'title' => 'Updated',
            'content' => 'Updated content',
            'is_active' => true,
            'is_pinned' => false,
        ]);

        $after = \App\Models\AuditLog::count();
        $this->assertEquals($before + 1, $after);
    }

    public function test_announcement_delete_creates_audit_row(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user);

        $announcement = Announcement::create([
            'title' => 'To Delete',
            'content' => 'Content',
            'is_active' => true,
            'is_pinned' => false,
            'user_id' => $user->id,
        ]);

        $before = \App\Models\AuditLog::count();

        $this->deleteJson("/api/announcements/{$announcement->id}");

        $after = \App\Models\AuditLog::count();
        $this->assertEquals($before + 1, $after);
    }
}
