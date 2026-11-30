<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BengkelRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $kasirUser;
    protected User $gudangUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $gudangRole = Role::where('name', 'gudang')->first();

        $this->adminUser = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);
        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);
    }

    /**
     * Test that all core ERP & POS pages return 200 OK.
     */
    public function test_pos_page_returns_successful_response(): void
    {
        $response = $this->actingAs($this->kasirUser)->get('/pos-transaction');
        $response->assertStatus(200);
    }

    public function test_pos_page_sales_history_table_is_wired_to_click_to_edit(): void
    {
        // Proves real content, not just HTTP 200 -- the sales-today-body table was
        // migrated from per-row manual wiring to the global data-editable mechanism.
        $response = $this->actingAs($this->kasirUser)->get('/pos-transaction');
        $response->assertStatus(200);
        $response->assertSee('sales-today-body', false);
        $response->assertSee('data-resource="/api/sales"', false);
        $response->assertSee('data-field="customer_name"', false);
    }

    public function test_master_data_page_returns_successful_response(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin/master-data');
        $response->assertStatus(200);
    }

    public function test_master_data_product_table_is_wired_to_click_to_edit(): void
    {
        // Proves real content, not just HTTP 200 -- name/price_tier_2/price_tier_3 are
        // the only three columns click-to-edit here (the rest are click-to-copy only),
        // migrated from per-row manual wiring to the global data-editable mechanism.
        $response = $this->actingAs($this->adminUser)->get('/admin/master-data');
        $response->assertStatus(200);
        $response->assertSee('product-table-body', false);
        $response->assertSee('data-resource="/api/products"', false);
        // K74: kolom HET/Harga Jual statis; sel tier 2-4 dirender template JS (hanya tier aktif).
        $response->assertSee('data-field="price_tier_1"', false);
        $response->assertSee('data-field="price_tier_3"', false);
        $response->assertSee('data-field="het_price"', false);
        $response->assertSee('const tierTd', false);
        $response->assertSee('data-field="price_tier_${n}"', false);
    }

    public function test_pelanggan_page_returns_successful_response(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin/customer');
        $response->assertStatus(200);
    }

    public function test_laporan_page_returns_successful_response(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin/report');
        $response->assertStatus(200);
    }

    public function test_void_log_table_is_wired_to_click_to_edit(): void
    {
        // Proves real content, not just HTTP 200 -- void_reason is now editable per
        // the user's final "semua data harus bisa diedit" decision (see
        // SaleController::update() and SaleUpdateGuardTest for the server side).
        $response = $this->actingAs($this->adminUser)->get('/admin/report');
        $response->assertStatus(200);
        $response->assertSee('void-table-body', false);
        $response->assertSee('data-resource="/api/sales"', false);
        $response->assertSee('data-field="void_reason"', false);
    }

    public function test_pengaturan_page_returns_successful_response(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin/settings');
        $response->assertStatus(200);
    }

    public function test_pengaturan_tables_are_all_accounted_for_by_the_editable_sweep(): void
    {
        // Proves real content, not just HTTP 200 -- the first 3 tables of the
        // editable-table sweep (users, entities, announcements) live in this page.
        $response = $this->actingAs($this->adminUser)->get('/admin/settings');
        $response->assertStatus(200);
        $response->assertSee('data-resource="/admin/users"', false);
        $response->assertSee('data-resource="/admin/entities"', false);
        $response->assertSee('data-resource="/api/announcements"', false);
    }

    // C14: audit log table moved to /audit-logs, immutable per decision
    public function test_audit_logs_page_is_readonly(): void
    {
        // Create a test audit log entry
        \App\Models\AuditLog::create([
            'user_id' => $this->adminUser->id,
            'action' => 'login',
            'module' => 'auth',
            'subject_type' => \App\Models\User::class,
            'subject_id' => $this->adminUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test Agent',
        ]);

        $response = $this->actingAs($this->adminUser)->get('/audit-logs');
        $response->assertStatus(200);
        // Prove real content: page lists audit log row with its action/description
        $response->assertSee('login', false);  // action label
        $response->assertSee('Berhasil masuk ke dalam sistem', false);  // details
        $response->assertSee('data-readonly-table', false);  // no edit/delete controls
    }
}
