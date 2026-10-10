<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K17KasirReceivablesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    protected function kasir(): User
    {
        $role = Role::where('name', 'kasir')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    protected function superAdmin(): User
    {
        $role = Role::where('name', 'super_admin')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    protected function createSale(array $data): Sale
    {
        $defaults = [
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'mode' => 'purchase',
            'status' => 'completed',
            'bon_status' => 'dp',
            'cashier_id' => 1,
            'down_payment' => 50000,
            'service_taxable' => false,
            'service_tax_amount' => 0,
            'notes' => null,
        ];

        foreach ($data as $key => $value) {
            $defaults[$key] = $value;
        }

        return Sale::create($defaults);
    }

    // (a) hutang sale dated 7 days ago appears in kasir list
    public function test_hutang_sale_from_last_week_appears_in_kasir_list(): void
    {
        $kasir = $this->kasir();
        $customer = \App\Models\Customer::create(['name' => 'Test Customer', 'phone' => '08123456789']);

        $sale = $this->createSale([
            'bon_status' => 'hutang',
            'created_at' => now()->subDays(7),
            'customer_id' => $customer->id,
            'grand_total' => 500000,
            'down_payment' => 0,
            'cashier_id' => $kasir->id,
        ]);

        $response = $this->actingAs($kasir)
            ->getJson('/api/customer-payments');

        $response->assertStatus(200);

        $data = $response->json('data', []);
        $saleIds = array_column($data, 'sale_id');
        $this->assertContains($sale->id, $saleIds);
    }

    // (b) dp sale appears in kasir list
    public function test_dp_sale_appears_in_kasir_list(): void
    {
        $kasir = $this->kasir();
        $admin = $this->superAdmin();
        $customer = \App\Models\Customer::create(['name' => 'Test Customer', 'phone' => '08123456789']);

        $this->createSale([
            'bon_status' => 'hutang',
            'created_at' => now()->subDays(7),
            'customer_id' => $customer->id,
            'grand_total' => 500000,
            'down_payment' => 0,
            'cashier_id' => $kasir->id,
        ]);

        $dpSale = $this->createSale([
            'bon_status' => 'dp',
            'created_at' => now()->subDay(),
            'customer_id' => $customer->id,
            'grand_total' => 100000,
            'down_payment' => 50000,
            'cashier_id' => $kasir->id,
        ]);

        $kasirResponse = $this->actingAs($kasir)->getJson('/api/customer-payments');
        $adminResponse = $this->actingAs($admin)->getJson('/api/customer-payments');

        $kasirResponse->assertStatus(200);
        $adminResponse->assertStatus(200);

        $kasirData = $kasirResponse->json('data', []);
        $adminData = $adminResponse->json('data', []);

        $kasirSaleIds = array_column($kasirData, 'sale_id');
        $this->assertContains($dpSale->id, $kasirSaleIds);

        $kasirCount = count($kasirData);
        $adminCount = count($adminData);
        $this->assertEquals($adminCount, $kasirCount);
    }
}
