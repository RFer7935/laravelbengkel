<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class K17MiscTest extends TestCase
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
        return User::factory()->create([
            'role_id' => $role->id,
            'last_activity_at' => now(),
        ]);
    }

    // E-26: void PIN status endpoint reflects real state
    public function test_void_pin_status_no_pin_returns_false(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user)
            ->getJson('/api/me/void-pin')
            ->assertStatus(200)
            ->assertJson(['has_pin' => false]);
    }

    public function test_void_pin_status_with_pin_returns_true(): void
    {
        $user = $this->superAdmin();
        $user->void_pin = Hash::make('1234');
        $user->save();

        $this->actingAs($user)
            ->getJson('/api/me/void-pin')
            ->assertStatus(200)
            ->assertJson(['has_pin' => true]);
    }

        // E-30: logout clears last_activity_at so user leaves online list
    public function test_logout_clears_last_activity_at(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user);

        // Set a specific last_activity_at (simulate online user)
        $user->update(['last_activity_at' => now()->subMinutes(1)]);

        // Verify user appears online (within last 5 minutes)
        $beforeLogout = \App\Models\User::where('id', $user->id)
            ->where('last_activity_at', '>=', now()->subMinutes(5))
            ->exists();
        $this->assertTrue($beforeLogout);

        // Logout - this should clear last_activity_at
        $this->post('/logout');

        $user->refresh();
        $this->assertNull($user->last_activity_at);

        // After logout, user should NOT appear online (last_activity_at is NULL)
        $afterLogout = \App\Models\User::where('id', $user->id)
            ->where('last_activity_at', '>=', now()->subMinutes(5))
            ->exists();
        $this->assertFalse($afterLogout);
    }
}
