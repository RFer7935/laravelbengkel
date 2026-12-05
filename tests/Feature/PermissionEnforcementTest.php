<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for B1: Permission matrix enforcement.
 * tests dir .gitignored; git add -f required.
 */
class PermissionEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasir;
    protected User $gudang;
    protected User $pegawai;
    protected AuditLog $auditLog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->superAdmin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id]);
        $this->pegawai = User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id]);

        $this->auditLog = AuditLog::create([
            'user_id' => $this->superAdmin->id,
            'action' => 'login',
            'module' => 'auth',
            'subject_type' => User::class,
            'subject_id' => $this->superAdmin->id,
        ]);
    }

    // (a) With default matrix, every role opens pages it opens today → 200
    public function test_default_matrix_role_access_to_pages(): void
    {
        // super_admin accesses all pages
        $this->actingAs($this->superAdmin)
            ->get('/dashboard-admin')->assertStatus(200);
        $this->actingAs($this->superAdmin)
            ->get('/pos-transaction')->assertStatus(200);
        $this->actingAs($this->superAdmin)
            ->get('/admin/employee')->assertStatus(200);
        $this->actingAs($this->superAdmin)
            ->get('/cashier/attendance')->assertStatus(200);
        $this->actingAs($this->superAdmin)
            ->get('/admin/expense')->assertStatus(200);
        $this->actingAs($this->superAdmin)
            ->get('/admin/customer')->assertStatus(200);
        $this->actingAs($this->superAdmin)
            ->get('/admin/report')->assertStatus(200);
        $this->actingAs($this->superAdmin)
            ->get('/admin/settings')->assertStatus(200);
        $this->actingAs($this->superAdmin)
            ->get('/audit-logs')->assertStatus(200);

        // kasir accesses dashboard, pos, expense, attendance, customer
        $this->actingAs($this->kasir)
            ->get('/dashboard-cashier')->assertStatus(200);
        $this->actingAs($this->kasir)
            ->get('/pos-transaction')->assertStatus(200);
        $this->actingAs($this->kasir)
            ->get('/cashier/expense')->assertStatus(200);
        $this->actingAs($this->kasir)
            ->get('/cashier/attendance')->assertStatus(200);
        $this->actingAs($this->kasir)
            ->get('/admin/customer')->assertStatus(200);

        // gudang accesses warehouse pages and master-data (but NOT audit-logs - admin only)
        $this->actingAs($this->gudang)
            ->get('/dashboard-warehouse')->assertStatus(200);
        $this->actingAs($this->gudang)
            ->get('/warehouse/receiving')->assertStatus(200);
        $this->actingAs($this->gudang)
            ->get('/warehouse/transfer')->assertStatus(200);
        $this->actingAs($this->gudang)
            ->get('/warehouse/stock-opname')->assertStatus(200);
        $this->actingAs($this->gudang)
            ->get('/warehouse/stock-report')->assertStatus(200);
        $this->actingAs($this->gudang)
            ->get('/admin/master-data')->assertStatus(200);
        // Audit logs is admin-only now
        $this->actingAs($this->gudang)
            ->get('/audit-logs')->assertStatus(403);

        // pegawai accesses dashboard, antrean, riwayat, stok
        $this->actingAs($this->pegawai)
            ->get('/dashboard-pegawai')->assertStatus(200);
        $this->actingAs($this->pegawai)
            ->get('/pegawai/antrean')->assertStatus(200);
        $this->actingAs($this->pegawai)
            ->get('/pegawai/riwayat')->assertStatus(200);
        $this->actingAs($this->pegawai)
            ->get('/pegawai/stok')->assertStatus(200);
    }

    // (b) Removing module_pos from kasir → /pos-transaction 403 and POST /api/sales 403
    public function test_removing_module_pos_from_kasir_blocks_pos_access(): void
    {
        // Remove module_pos from kasir
        $posPermission = \App\Models\Permission::where('name', 'module_pos')->first();
        $this->kasir->role->permissions()->detach($posPermission->id);

        // Page should now return 403
        $this->actingAs($this->kasir)
            ->get('/pos-transaction')->assertStatus(403);

        // POST /api/sales should return 403
        $this->actingAs($this->kasir)
            ->postJson('/api/sales', [])
            ->assertStatus(403);
    }

    // (c) super_admin keeps access even if the matrix row is emptied
    public function test_super_admin_has_universal_access(): void
    {
        // Remove all permissions from super_admin
        $this->superAdmin->role->permissions()->detach([]);

        // super_admin should still access all pages
        $this->actingAs($this->superAdmin)
            ->get('/dashboard-admin')->assertStatus(200);
        $this->actingAs($this->superAdmin)
            ->get('/pos-transaction')->assertStatus(200);
        // Test API access by checking role-based route still works
        $this->actingAs($this->superAdmin)
            ->getJson('/api/sales')->assertStatus(200);
    }

    // (d) users/entities create/show/edit no longer 500 (404/405 fine)
    public function test_users_entities_routes_not_500(): void
    {
        // With only(['index','store','update','destroy']): create/show routes don't exist
        // They should return 404 or 405, NOT 500
        $createStatus = $this->actingAs($this->superAdmin)->get('/admin/users/create')->status();
        $this->assertNotEquals(500, $createStatus, 'create route returned 500');
        $this->assertTrue(in_array($createStatus, [404, 405]), "create route returned {$createStatus}, expected 404/405");

        $showStatus = $this->actingAs($this->superAdmin)->get('/admin/users/999')->status();
        $this->assertNotEquals(500, $showStatus, 'show route returned 500');
        $this->assertTrue(in_array($showStatus, [404, 405]), "show route returned {$showStatus}, expected 404/405");

        // POST/PUT routes exist but should not return 500
        $postStatus = $this->actingAs($this->superAdmin)->post('/admin/users', ['name' => 'Test'])->status();
        $this->assertNotEquals(500, $postStatus, 'POST users returned 500');

        $putStatus = $this->actingAs($this->superAdmin)->put('/admin/users/999', ['name' => 'Test'])->status();
        $this->assertNotEquals(500, $putStatus, 'PUT users returned 500');

        // Entity resource routes
        $entCreateStatus = $this->actingAs($this->superAdmin)->get('/admin/entities/create')->status();
        $this->assertNotEquals(500, $entCreateStatus, 'entity create returned 500');
        $this->assertTrue(in_array($entCreateStatus, [404, 405]), "entity create returned {$entCreateStatus}, expected 404/405");

        $entPostStatus = $this->actingAs($this->superAdmin)->post('/admin/entities', ['name' => 'Test', 'is_active' => true])->status();
        $this->assertNotEquals(500, $entPostStatus, 'POST entities returned 500');
    }

    // (e) PUT /audit-logs/{id} → 404/405 and the row is unchanged
    public function test_audit_log_update_route_removed(): void
    {
        $originalAction = $this->auditLog->action;
        $originalModule = $this->auditLog->module;

        // PUT /audit-logs/{id} should return 404/405, not update
        $this->actingAs($this->superAdmin)
            ->put("/audit-logs/{$this->auditLog->id}", ['action' => 'logout'])
            ->assertStatus(404);

        // Verify audit log was NOT changed
        $this->auditLog->refresh();
        $this->assertEquals($originalAction, $this->auditLog->action);
        $this->assertEquals($originalModule, $this->auditLog->module);
    }

    // (f) Sidebar: kasir no longer has module_master_data → Inventaris link hidden; product API via module_produk
    public function test_sidebar_kasir_inventaris_lock_state(): void
    {
        // Kasir no longer has module_master_data (removed to fix privilege escalation)
        // Inventaris link should NOT be visible
        $response = $this->actingAs($this->kasir)
            ->get('/dashboard-cashier');
        $response->assertStatus(200);
        $response->assertDontSee(route('admin.master-data'), false);
        $response->assertDontSee('Inventaris', false); // K99a: menu tanpa hak akses tidak ditampilkan (bukan lagi gembok)

        // Kasir has module_produk → product API accessible
        $permProduk = \App\Models\Permission::where('name', 'module_produk')->first();
        $this->assertTrue($this->kasir->hasPermission('module_produk'));
        $this->kasir->role->permissions()->detach($permProduk->id);

        // After removing module_produk, product API should be blocked
        $this->actingAs($this->kasir)
            ->getJson('/api/products')
            ->assertStatus(403);
    }

    // (f2) Warehouse sidebar: remove module_laporan_stok from gudang → data master link hidden
    public function test_sidebar_warehouse_module_lock(): void
    {
        // Gudang has all warehouse modules - data master link visible
        $response = $this->actingAs($this->gudang)
            ->get('/dashboard-warehouse');
        $response->assertStatus(200);
        $response->assertSee(route('admin.master-data'), false);

        // Remove master_data from gudang
        $perm = \App\Models\Permission::where('name', 'module_master_data')->first();
        $this->gudang->role->permissions()->detach($perm->id);

        // Data master link should be hidden/locked
        $response = $this->actingAs($this->gudang)
            ->get('/dashboard-warehouse');
        $response->assertStatus(200);
        $response->assertDontSee(route('admin.master-data'), false);
    }

        // (f3) Pegawai sidebar: remove module_antrean from pegawai → antrean link hidden
    public function test_sidebar_pegawai_module_lock(): void
    {
        // Pegawai has module_antrean - antrean link visible
        $response = $this->actingAs($this->pegawai)
            ->get('/dashboard-pegawai');
        $response->assertStatus(200);
        $response->assertSee(route('pegawai.antrean'), false);

        // Remove module_antrean from pegawai
        $perm = \App\Models\Permission::where('name', 'module_antrean')->first();
        $this->pegawai->role->permissions()->detach($perm->id);

        // Antrean link should be hidden/locked
        $response = $this->actingAs($this->pegawai)
            ->get('/dashboard-pegawai');
        $response->assertStatus(200);
        $response->assertDontSee(route('pegawai.antrean'), false);
    }
}