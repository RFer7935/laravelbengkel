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

    public function test_kasir_and_admin_sees_same_open_receivables(): void
    {
        $kasir = $this->kasir();
        $admin = $this->superAdmin();

        $customer = \App\Models\Customer::create(['name' => 'Test Customer', 'phone' => '08123456789']);

        $this->createSale([
            'bon_status' => 'hutang',
            'created_at' => now()->subDays(5),
            'customer_id' => $customer->id,
            'grand_total' => 500000,
            'down_payment' => 0,
        ]);

        $this->createSale([
            'bon_status' => 'dp',
            'created_at' => now()->subDay(),
            'customer_id' => $customer->id,
            'grand_total' => 100000,
            'down_payment' => 50000,
        ]);

        $adminResponse = $this->actingAs($admin)->getJson('/api/customer-payments');
        $kasirResponse = $this->actingAs($kasir)->getJson('/api/customer-payments');

        $adminResponse->assertStatus(200);
        $kasirResponse->assertStatus(200);

        $adminCount = count($adminResponse->json('data', []));
        $kasirCount = count($kasirResponse->json('data', []));

        $this->assertEquals($adminCount, $kasirCount);
        $this->assertEquals(2, $adminCount);
    }
}