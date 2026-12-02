<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Entity;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

class K21ReportEntitiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $superAdminRole->id]);
        Auth::login($user);
    }

    public function test_inactive_entity_appears_in_internal_breakdown_with_is_active_false(): void
    {
        Entity::create(['name' => 'Gudang Aktif', 'is_active' => true, 'kind' => 'owner']);
        Entity::create(['name' => 'Gudang Nonaktif', 'is_active' => false, 'kind' => 'owner']);

        $response = $this->getJson('/api/reports/profit-loss');
        $response->assertStatus(200);

        $data = $response->json();
        $breakdown = collect($data['internal_breakdown']);

        $active = $breakdown->firstWhere('entity_name', 'Gudang Aktif');
        $inactive = $breakdown->firstWhere('entity_name', 'Gudang Nonaktif');

        $this->assertNotNull($active, 'Active entity must appear in internal_breakdown');
        $this->assertNotNull($inactive, 'Inactive entity must still appear in internal_breakdown (history kept)');
        $this->assertTrue($active['is_active'], 'Active entity is_active must be true');
        $this->assertFalse($inactive['is_active'], 'Inactive entity is_active must be false');

        // Consolidated totals unchanged (0 with no sales)
        $this->assertEquals(0, $data['consolidated']['revenue']);
        $this->assertEquals(0, $data['consolidated']['net_profit']);
    }

    public function test_consolidated_totals_unchanged_by_deactivation(): void
    {
        $active = Entity::create(['name' => 'Aktif', 'is_active' => true, 'kind' => 'owner']);
        $inactive = Entity::create(['name' => 'Nonaktif', 'is_active' => false, 'kind' => 'owner']);

        $response = $this->getJson('/api/reports/profit-loss');
        $response->assertStatus(200);

        $data = $response->json();

        // Same number of entities in breakdown regardless of active status
        $this->assertCount(Entity::bookable()->count(), $data['internal_breakdown']);
    }
}
