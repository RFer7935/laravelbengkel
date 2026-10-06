<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tests for F-05: User edit without password re-typing.
 * tests/Feature/UserUpdateWithoutPasswordTest.php
 */
class UserUpdateWithoutPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $testUser;
    protected $originalPassword = 'testpassword123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $this->superAdmin = User::factory()->create([
            'role_id' => $superAdminRole->id,
            'password' => bcrypt('superadminpassword'),
            'is_active' => true,
        ]);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->testUser = User::factory()->create([
            'role_id' => $kasirRole->id,
            'password' => bcrypt($this->originalPassword),
            'is_active' => true,
        ]);
    }

    // Update name+role without password -> 200 and old password still works
    public function test_update_name_role_without_password_returns_200_and_keeps_old_password(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->putJson("/admin/users/{$this->testUser->id}", [
                'name' => 'New Name',
                'role' => 'gudang',
            ]);

        $response->assertOk();
        $response->assertJsonPath('name', 'New Name');

        // Verify the user's role was updated
        $this->testUser->refresh();
        $this->assertEquals('New Name', $this->testUser->name);
        $this->assertEquals('gudang', $this->testUser->role->name);

        // Verify the old password still works (Hash::check returns true)
        $this->assertTrue(
            Hash::check($this->originalPassword, $this->testUser->password),
            'Old password should still work after update without password field'
        );
    }
}