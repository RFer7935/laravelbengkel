<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrowserNavigationRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $adminRole = Role::where('name', 'super_admin')->first();
        $this->admin = User::factory()->create(['role_id' => $adminRole->id]);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasir = User::factory()->create(['role_id' => $kasirRole->id]);

        Entity::create(['name' => 'Test Entity', 'description' => 'unit test']);
    }

    public function test_admin_get_users_with_html_accept_redirects(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/admin/users', ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml']);

        $response->assertRedirect('/admin/settings#akun');
    }

    public function test_admin_get_entities_with_html_accept_redirects(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/admin/entities', ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml']);

        $response->assertRedirect('/admin/settings#entitas');
    }

    public function test_admin_get_products_with_html_accept_redirects(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/products', ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml']);

        $response->assertRedirect('/admin/master-data');
    }

    public function test_fetch_users_returns_json_not_redirect(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/admin/users', ['Accept' => '*/*']);

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_fetch_entities_returns_json_not_redirect(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/admin/entities', ['Accept' => '*/*']);

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_fetch_products_returns_json_not_redirect(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/products', ['Accept' => '*/*']);

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_json_accept_returns_json(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/admin/users', ['HTTP_ACCEPT' => 'application/json']);

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_kasir_get_users_with_html_accept_gets_403(): void
    {
        $response = $this->actingAs($this->kasir)
            ->get('/admin/users', ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml']);

        $response->assertStatus(403);
    }

    public function test_post_entities_still_returns_json(): void
    {
        $response = $this->actingAs($this->admin)
            ->postJson('/admin/entities', ['name' => 'New Entity', 'description' => 'json post']);

        $response->assertStatus(201)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['id', 'name', 'description', 'is_active']);
    }
}
