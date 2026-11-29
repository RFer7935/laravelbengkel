<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for the S1 security contract: auth required for all /api routes.
 * Tests dir .gitignored; git add -f required.
 */
class ApiAuthGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    protected function superAdmin(): User
    {
        $role = Role::where('name', 'super_admin')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    protected function kasir(): User
    {
        $role = Role::where('name', 'kasir')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    protected function gudang(): User
    {
        $role = Role::where('name', 'gudang')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    protected function pegawai(): User
    {
        $role = Role::where('name', 'pegawai')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    // (a) Guest GET /api/sales, /api/reports/profit-loss, /api/accounting/trial-balance, /api/employees → 401
    public function test_guest_get_sales_returns_401(): void
    {
        $this->getJson('/api/sales')->assertStatus(401);
    }

    public function test_guest_get_profit_loss_returns_401(): void
    {
        $this->getJson('/api/reports/profit-loss')->assertStatus(401);
    }

    public function test_guest_get_trial_balance_returns_401(): void
    {
        $this->getJson('/api/accounting/trial-balance')->assertStatus(401);
    }

    public function test_guest_get_employees_returns_401(): void
    {
        $this->getJson('/api/employees')->assertStatus(401);
    }

    // (b) Guest POST /api/sales/1/void → 401
    public function test_guest_post_void_returns_401(): void
    {
        $this->postJson('/api/sales/1/void')->assertStatus(401);
    }

    // (c) Kasir GET /api/payrolls → 403
    public function test_kasir_get_payrolls_returns_403(): void
    {
        $this->actingAs($this->kasir())
            ->getJson('/api/payrolls')
            ->assertStatus(403);
    }

    // (d) Kasir POST /api/sales works (201 with a valid payload)
    public function test_kasir_post_sales_returns_201(): void
    {
        $product = \App\Models\Product::create([
            'sku' => 'TEST-SALE-' . uniqid(),
            'name' => 'Test Product',
            'category_id' => \App\Models\Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => \App\Models\Unit::firstOrCreate(['name' => 'Pcs', 'abbreviation' => 'pcs'])->id,
            'price_tier_1' => 100000,
            'price_tier_2' => 100000,
            'price_tier_3' => 100000,
            'price_tier_4' => 100000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);

        \App\Models\StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => \App\Models\Entity::firstOrCreate(['name' => 'Toko Utama'])->id,
            'supplier_id' => \App\Models\Supplier::firstOrCreate(['name' => 'Supplier Test'])->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $product->base_unit_id,
            'received_at' => now(),
        ]);

        $res = $this->actingAs($this->kasir())
            ->postJson('/api/sales', [
                'mode' => 'purchase',
                'tax_mode' => 'exclude',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => 1,
                        'price_tier_used' => 1,
                        'discount_amount' => 0,
                        'discount_type' => 'fixed',
                        'custom_print_name' => 'Test Item',
                    ],
                ],
                'payment_method' => 'cash',
                'cash_received' => 111000, // 100000 + PPN 11% (K56: lunas wajib >= total)
                'bon_status' => 'lunas',
            ]);

        $res->assertCreated();
    }

    // (e) Gudang GET /api/products → 200
    public function test_gudang_get_products_returns_200(): void
    {
        $this->actingAs($this->gudang())
            ->getJson('/api/products')
            ->assertStatus(200);
    }

    // (f) Pegawai GET /api/me/employee → 200
    public function test_pegawai_get_me_employee_returns_200(): void
    {
        $this->actingAs($this->pegawai())
            ->getJson('/api/me/employee')
            ->assertStatus(200);
    }

    // (g) Super_admin GET /api/accounting/trial-balance → 200
    public function test_super_admin_get_trial_balance_returns_200(): void
    {
        $this->actingAs($this->superAdmin())
            ->getJson('/api/accounting/trial-balance')
            ->assertStatus(200);
    }
}