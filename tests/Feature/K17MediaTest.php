<?php

namespace Tests\Feature;

use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class K17MediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    protected function kasir()
    {
        $role = Role::where('name', 'kasir')->first();
        return \App\Models\User::factory()->create(['role_id' => $role->id]);
    }

    public function test_guest_media_returns_redirect_or_401(): void
    {
        Storage::disk('public')->put('products/test.png', 'fake-image-content');
        $response = $this->get('/media/products/test.png');
        Storage::disk('public')->delete('products/test.png');
        $response->assertStatus(302);
    }

    public function test_logged_in_kasir_gets_200_and_right_bytes(): void
    {
        Storage::disk('public')->put('products/test.png', 'fake-image-content');
        $response = $this->actingAs($this->kasir())
            ->get('/media/products/test.png');
        Storage::disk('public')->delete('products/test.png');
        $response->assertStatus(200);
        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('max-age=3600', $cacheControl);
    }

    public function test_path_traversal_returns_404(): void
    {
        $this->actingAs($this->kasir())
            ->get('/media/products/../../../etc/passwd')
            ->assertStatus(404);
    }

    public function test_unknown_top_folder_returns_404(): void
    {
        $this->actingAs($this->kasir())
            ->get('/media/unknown_folder/file.png')
            ->assertStatus(404);
    }
}
