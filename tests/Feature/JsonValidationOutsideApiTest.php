<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JsonValidationOutsideApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $adminRole = Role::where('name', 'super_admin')->first();
        $this->admin = User::create([
            'name' => 'Admin',
            'username' => 'adminuser',
            'email' => 'admin@bengkelpro.local',
            'password' => bcrypt('password'),
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);
    }

    public function test_admin_users_post_json_with_accept_header_returns_422_on_duplicate_username(): void
    {
        $this->actingAs($this->admin);

        $response = $this->withHeaders(['Accept' => 'application/json'])
            ->post('/admin/users', [
                'name' => 'Test',
                'username' => 'adminuser', // duplicate — already exists from setUp
                'password' => 'password123',
                'role' => 'kasir',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('username');
    }

    public function test_admin_users_post_without_accept_header_still_redirects(): void
    {
        $this->actingAs($this->admin);

        $response = $this->post('/admin/users', [
            'name' => 'Test',
            'username' => 'adminuser',
            'password' => 'password123',
            'role' => 'kasir',
        ]);

        $response->assertStatus(302);
    }

    public function test_unauthenticated_json_request_outside_api_returns_401_json(): void
    {
        $response = $this->withHeaders(['Accept' => 'application/json'])
            ->post('/admin/users', [
                'name' => 'Test',
                'username' => 'testuser',
                'password' => 'password123',
                'role' => 'kasir',
            ]);

        $response->assertStatus(401);
        $response->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_unauthenticated_normal_request_redirects_to_login(): void
    {
        $response = $this->post('/admin/users', [
            'name' => 'Test',
            'username' => 'testuser',
            'password' => 'password123',
            'role' => 'kasir',
        ]);

        $response->assertStatus(302);
        $response->assertRedirect('/login');
    }
}
