<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Announcement;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for B2: Settings & audit log (roles, void PIN, announcements, audit page).
 * tests/Feature/SettingsAuditTest.php
 */
class SettingsAuditTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $this->superAdmin = User::factory()->create([
            'role_id' => $superAdminRole->id,
            'password' => 'password123',
            'is_active' => true,
        ]);
    }

    // ── Item 2: pegawai role option in rendered settings page ──

    public function test_settings_page_shows_pegawai_role_option_in_user_form(): void
    {
        // GET /admin/settings as super_admin and check for pegawai option
        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.settings'));

        $response->assertStatus(200);
        // The user form modal has role select with id="usr-role"
        // Check that pegwai option exists as <option value="pegawai">
        $response->assertSee('<option value="pegawai"', false);
        $response->assertSee('Pegawai</option>', false);
    }

    // ── Item 2: UserController accepts pegawai role ──

    public function test_user_controller_accepts_pegawai_role(): void
    {
        $pegawaiRole = Role::where('name', 'pegawai')->first();

        // Store a new user with pegawai role
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/admin/users', [
                'name' => 'Test Pegawai User',
                'username' => 'test_pegawai_user',
                'password' => 'password123',
                'role' => 'pegawai',
            ]);

        $response->assertCreated();
        $userId = $response->json('id');

        // Verify the user was created with correct role
        $user = User::find($userId);
        $this->assertNotNull($user, 'User should be created');
        $this->assertEquals('pegawai', $user->role->name, 'Role should be pegawai');
    }

    public function test_user_controller_update_accepts_pegawai_role(): void
    {
        $user = User::factory()->create([
            'role_id' => Role::where('name', 'kasir')->first()->id,
        ]);

        // Update user to pegawai role
        $response = $this->actingAs($this->superAdmin)
            ->putJson("/admin/users/{$user->id}", [
                'name' => $user->name,
                'role' => 'pegawai',
                'is_active' => true,
            ]);

        $response->assertOk();
        $user->refresh();
        $this->assertEquals('pegawai', $user->role->name, 'Role should be updated to pegawai');
    }

    // ── Item 2: GET /audit-logs returns HTML with Accept: text/html ──

    public function test_audit_logs_returns_html_for_accept_text_html(): void
    {
        // Create an audit log entry
        AuditLog::create([
            'user_id' => $this->superAdmin->id,
            'action' => 'login',
            'module' => 'auth',
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get('/audit-logs', ['Accept' => 'text/html']);

        $response->assertStatus(200);
        // Check that it renders a Blade view (HTML content)
        $response->assertHeader('Content-Type', 'text/html; charset=utf-8');
        // Check for view-specific content
        $response->assertSee('Log Audit', false);
    }

    // ── Item 2: GET /audit-logs returns JSON with Accept: application/json ──

    public function test_audit_logs_returns_json_for_accept_application_json(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->get('/audit-logs', ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/json');
    }

    // ── Item 2: GET /api/announcements/{id} returns 200 ──

    public function test_announcement_api_show_returns_200(): void
    {
        $announcement = Announcement::create([
            'title' => 'Test Announcement',
            'content' => 'Test content',
            'user_id' => $this->superAdmin->id,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/announcements/' . $announcement->id);

        $response->assertStatus(200);
        $response->assertJsonPath('id', $announcement->id);
    }

    // ── Item 6: D10 void PIN card in settings ──

    public function test_settings_page_shows_void_pin_card(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.settings'));

        $response->assertStatus(200);
        $response->assertSee('PIN Otorisasi Void', false);
        $response->assertSee('pin-current', false); // Current PIN display element
        $response->assertSee('pin-new', false);     // New PIN input
        $response->assertSee('pin-confirm', false); // Confirm PIN input
    }

    public function test_super_admin_can_set_void_pin(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->putJson('/api/me/void-pin', ['pin' => '123456']);

        $response->assertOk();
        $response->assertJson(['message' => 'PIN otorisasi berhasil diatur.']);
        $this->assertNotNull($this->superAdmin->refresh()->void_pin);
    }

    public function test_void_pin_not_returned_in_user_api(): void
    {
        // Set void pin
        $this->superAdmin->update(['void_pin' => \Illuminate\Support\Facades\Hash::make('123456')]);

        // GET user (as super_admin viewing their own or others)
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/admin/users');

        $response->assertOk();
        $users = $response->json();
        // void_pin should NOT be in the response (it's in the $hidden array)
        $firstUser = $users[0] ?? null;
        $this->assertNull($firstUser['void_pin'] ?? null, 'void_pin should be hidden from API responses');
    }
}