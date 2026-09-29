<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for FIX D: Tax settings read access for POS/cashier roles.
 * The GET /api/tax-settings must be readable by kasir, gudang, pegawai, and super_admin,
 * while PUT remains super_admin-only.
 * tests/Feature/PosTaxAccessTest.php
 */
class PosTaxAccessTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected User $gudang;
    protected User $pegawai;
    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed roles and permissions (required for hasPermission checks)
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        // Create users for each role
        $this->superAdmin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
            'is_active' => true,
        ]);

        $this->kasir = User::factory()->create([
            'role_id' => Role::where('name', 'kasir')->first()->id,
            'is_active' => true,
        ]);

        $this->gudang = User::factory()->create([
            'role_id' => Role::where('name', 'gudang')->first()->id,
            'is_active' => true,
        ]);

        $this->pegawai = User::factory()->create([
            'role_id' => Role::where('name', 'pegawai')->first()->id,
            'is_active' => true,
        ]);

        // Set a known tax rate
        Setting::set('tax_rate', 11);
    }

    public function test_kasir_can_read_tax_settings(): void
    {
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/tax-settings');

        $response->assertStatus(200)
            ->assertJsonStructure(['tax_rate'])
            ->assertJson(['tax_rate' => 11.0]);
    }

    public function test_gudang_can_read_tax_settings(): void
    {
        $response = $this->actingAs($this->gudang)
            ->getJson('/api/tax-settings');

        $response->assertStatus(200)
            ->assertJsonStructure(['tax_rate'])
            ->assertJson(['tax_rate' => 11.0]);
    }

    public function test_pegawai_can_read_tax_settings(): void
    {
        $response = $this->actingAs($this->pegawai)
            ->getJson('/api/tax-settings');

        $response->assertStatus(200)
            ->assertJsonStructure(['tax_rate'])
            ->assertJson(['tax_rate' => 11.0]);
    }

    public function test_super_admin_can_read_tax_settings(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/tax-settings');

        $response->assertStatus(200)
            ->assertJsonStructure(['tax_rate'])
            ->assertJson(['tax_rate' => 11.0]);
    }

    public function test_kasir_cannot_update_tax_settings(): void
    {
        $response = $this->actingAs($this->kasir)
            ->putJson('/api/tax-settings', ['tax_rate' => 15]);

        $response->assertStatus(403);
    }

    public function test_gudang_cannot_update_tax_settings(): void
    {
        $response = $this->actingAs($this->gudang)
            ->putJson('/api/tax-settings', ['tax_rate' => 15]);

        $response->assertStatus(403);
    }

    public function test_pegawai_cannot_update_tax_settings(): void
    {
        $response = $this->actingAs($this->pegawai)
            ->putJson('/api/tax-settings', ['tax_rate' => 15]);

        $response->assertStatus(403);
    }

    public function test_super_admin_can_update_tax_settings(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->putJson('/api/tax-settings', ['tax_rate' => 15]);

        $response->assertStatus(200)
            ->assertJsonStructure(['success', 'message', 'tax_rate'])
            ->assertJson(['tax_rate' => 15.0]);
    }
}