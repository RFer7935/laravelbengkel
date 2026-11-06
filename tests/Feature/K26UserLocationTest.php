<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K26UserLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_set_and_clear_user_location(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $entity = Entity::firstOrCreate(['name' => 'Toko A']);
        $wh = Warehouse::create(['entity_id' => $entity->id, 'name' => 'Gudang A', 'code' => 'GA']);

        $res = $this->actingAs($admin)->postJson('/admin/users', [
            'name' => 'Kasir Satu', 'username' => 'kasir_satu', 'password' => 'secret123',
            'role' => 'kasir', 'warehouse_id' => $wh->id,
        ])->assertCreated()->assertJsonPath('warehouse_name', 'Gudang A');
        $id = $res->json('id');
        $this->assertSame($wh->id, User::find($id)->warehouse_id);

        $this->actingAs($admin)->getJson('/admin/users')->assertOk()
            ->assertJsonFragment(['id' => $id, 'warehouse_id' => $wh->id, 'warehouse_name' => 'Gudang A']);

        // update tanpa kunci warehouse_id (edit sebaris) tidak menghapus lokasi
        $this->actingAs($admin)->putJson("/admin/users/{$id}", ['name' => 'Kasir Satu B', 'role' => 'kasir'])->assertOk();
        $this->assertSame($wh->id, User::find($id)->warehouse_id);

        $this->actingAs($admin)->putJson("/admin/users/{$id}", ['name' => 'Kasir Satu B', 'role' => 'kasir', 'warehouse_id' => null])->assertOk();
        $this->assertNull(User::find($id)->warehouse_id);

        $this->actingAs($admin)->putJson("/admin/users/{$id}", ['name' => 'X', 'role' => 'kasir', 'warehouse_id' => 9999])->assertStatus(422);
    }
}
