<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K95aEntityFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id]);
    }

    public function test_migration_inserts_five_coded_entities_with_kinds(): void
    {
        $kinds = Entity::whereNotNull('code')->pluck('kind', 'code')->all();

        // K95: urutan hasil pluck tanpa orderBy tidak dijamin (MySQL mengurut menurut indeks kode), jadi bandingkan tanpa urutan
        $this->assertEquals([
            'MSY' => 'owner', 'BLM' => 'owner', 'DNL' => 'owner',
            'ABC' => 'shared', 'SALDO-AWAL' => 'opening',
        ], $kinds);
        $this->assertSame('MISYANTO', Entity::where('code', 'MSY')->value('owner_name'));
    }

    public function test_abc_and_opening_helpers(): void
    {
        $this->assertSame('ABC', Entity::abc()->code);
        $this->assertSame('SALDO-AWAL', Entity::opening()->code);
        $this->assertTrue(Entity::opening()->isOpening());
        $this->assertFalse(Entity::abc()->isOpening());
    }

    public function test_helper_throws_when_entity_missing(): void
    {
        Entity::abc()->delete(); // helper tidak menyimpan cache, jadi baris hilang langsung terdeteksi

        $this->expectException(\RuntimeException::class);
        Entity::abc();
    }

    public function test_bookable_order_and_excludes_legacy(): void
    {
        Entity::create(['name' => 'Gudang A']); // default kind = legacy

        $this->assertSame(
            ['MSY', 'BLM', 'DNL', 'ABC', 'SALDO-AWAL'],
            Entity::bookable()->pluck('code')->all()
        );
    }

    public function test_admin_creating_entity_does_not_create_warehouse(): void
    {
        $admin = $this->user('super_admin');
        $before = Warehouse::count();

        $this->actingAs($admin)->postJson('/admin/entities', ['name' => 'PT Baru', 'npwp' => '01.234'])
            ->assertCreated()
            ->assertJsonPath('kind', 'owner')
            ->assertJsonPath('npwp', '01.234');

        $this->assertSame($before, Warehouse::count());
    }

    public function test_update_cannot_change_kind_or_code_and_abc_cannot_be_deactivated(): void
    {
        $admin = $this->user('super_admin');
        $abc = Entity::abc();

        $this->actingAs($admin)->patchJson("/admin/entities/{$abc->id}", [
            'name' => 'ENTITAS ABC', 'npwp' => '99', 'kind' => 'owner', 'code' => 'XXX',
        ])->assertOk();

        $abc->refresh();
        $this->assertSame('99', $abc->npwp);
        $this->assertSame('shared', $abc->kind);
        $this->assertSame('ABC', $abc->code);

        $this->actingAs($admin)->deleteJson("/admin/entities/{$abc->id}")->assertStatus(422);
        $this->actingAs($admin)->deleteJson('/admin/entities/' . Entity::opening()->id)->assertStatus(422);
        $this->assertTrue($abc->fresh()->is_active);
    }

    public function test_bookable_api_excludes_legacy_and_requires_auth(): void
    {
        Entity::create(['name' => 'Gudang A']);

        $this->getJson('/api/entities/bookable')->assertUnauthorized();

        $kasir = $this->user('kasir');
        $rows = $this->actingAs($kasir)->getJson('/api/entities/bookable')->assertOk()->json();

        $this->assertSame(['MSY', 'BLM', 'DNL', 'ABC', 'SALDO-AWAL'], array_column($rows, 'code'));
        $this->assertSame(['id', 'code', 'name', 'kind'], array_keys($rows[0]));
    }
}
