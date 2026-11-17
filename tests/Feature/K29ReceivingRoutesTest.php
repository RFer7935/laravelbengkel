<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K29ReceivingRoutesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true]);
    }

    public function test_gudang_can_open_list_and_create_pages_kasir_cannot(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $g = $this->user('gudang');
        $this->actingAs($g)->get('/warehouse/receiving')->assertStatus(200);
        $this->actingAs($g)->get('/warehouse/receiving/create')->assertStatus(200);

        $k = $this->user('kasir');
        foreach (['/warehouse/receiving', '/warehouse/receiving/create'] as $url) {
            $this->assertContains($this->actingAs($k)->get($url)->getStatusCode(), [302, 403], $url);
        }
    }
}
