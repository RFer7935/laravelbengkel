<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

class SidebarMobileToggleTest extends TestCase
{
    protected User $superAdmin;
    protected User $kasir;
    protected User $gudang;
    protected User $pegawai;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id]);
        $this->pegawai = User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id]);
    }

    public function test_admin_sidebar_has_mobile_toggle_and_backdrop(): void
    {
        $response = $this->actingAs($this->superAdmin)->get('/dashboard-admin');
        $response->assertStatus(200);

        $response->assertSee('data-sidebar-toggle', false);
        $response->assertSee('data-sidebar-backdrop', false);
        $response->assertSee('data-sidebar', false);
    }

    public function test_cashier_sidebar_has_mobile_toggle_and_backdrop(): void
    {
        $response = $this->actingAs($this->kasir)->get('/dashboard-cashier');
        $response->assertStatus(200);

        $response->assertSee('data-sidebar-toggle', false);
        $response->assertSee('data-sidebar-backdrop', false);
        $response->assertSee('data-sidebar', false);
    }

    public function test_warehouse_sidebar_has_mobile_toggle_and_backdrop(): void
    {
        $response = $this->actingAs($this->gudang)->get('/dashboard-warehouse');
        $response->assertStatus(200);

        $response->assertSee('data-sidebar-toggle', false);
        $response->assertSee('data-sidebar-backdrop', false);
        $response->assertSee('data-sidebar', false);
    }

    public function test_pegawai_sidebar_has_mobile_toggle_and_backdrop(): void
    {
        $response = $this->actingAs($this->pegawai)->get('/dashboard-pegawai');
        $response->assertStatus(200);

        $response->assertSee('data-sidebar-toggle', false);
        $response->assertSee('data-sidebar-backdrop', false);
        $response->assertSee('data-sidebar', false);
    }
}
