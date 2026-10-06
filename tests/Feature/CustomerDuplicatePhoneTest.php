<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for F-14: Customer duplicate phone validation.
 * tests/Feature/CustomerDuplicatePhoneTest.php
 */
class CustomerDuplicatePhoneTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasir = User::create([
            'name' => 'Kasir Test',
            'username' => 'kasir_test',
            'email' => 'kasir@test.local',
            'password' => bcrypt('password'),
            'role_id' => $kasirRole->id,
            'is_active' => true,
        ]);
    }

    public function test_creating_customer_with_duplicate_phone_fails(): void
    {
        // Create first customer with a phone number
        $existingCustomer = Customer::create([
            'name' => 'Customer A',
            'phone' => '081234567890',
            'address' => 'Jl. A',
            'business_type' => 'retail',
            'price_tier' => 1,
        ]);

        // Try to create another customer with same phone - should fail
        $response = $this->actingAs($this->kasir)
            ->postJson('/api/customers', [
                'name' => 'Customer B',
                'phone' => '081234567890', // Same phone
                'address' => 'Jl. B',
                'business_type' => 'bengkel',
                'price_tier' => 2,
            ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Nomor telepon sudah dipakai pelanggan lain.', $response->json('message'));
        $this->assertEquals(1, Customer::count(), 'Customer should not be created');
    }

    public function test_updating_customer_without_changing_phone_succeeds_even_with_duplicates(): void
    {
        // Create two customers with the same phone (pre-existing duplicate)
        $customerA = Customer::create([
            'name' => 'Customer A',
            'phone' => '081234567899',
            'address' => 'Jl. A',
            'business_type' => 'retail',
            'price_tier' => 1,
        ]);

        $customerB = Customer::create([
            'name' => 'Customer B',
            'phone' => '081234567899', // Duplicate phone
            'address' => 'Jl. B',
            'business_type' => 'bengkel',
            'price_tier' => 2,
        ]);

        // Update customer B WITHOUT changing phone (just update name)
        $response = $this->actingAs($this->kasir)
            ->putJson("/api/customers/{$customerB->id}", [
                'name' => 'Customer B Updated', // Only name changed
                'phone' => '081234567899', // Same phone
                'address' => 'Jl. B Updated',
                'business_type' => 'bengkel',
                'price_tier' => 2,
            ]);

        $response->assertStatus(200);
        $customerB->refresh();
        $this->assertEquals('Customer B Updated', $customerB->name);
        // Duplicates still exist
        $this->assertEquals(2, Customer::count());
    }

    public function test_updating_customer_to_duplicate_phone_fails(): void
    {
        // Create customer with phone 08111111111
        $customerA = Customer::create([
            'name' => 'Customer A',
            'phone' => '081111111111',
            'address' => 'Jl. A',
            'business_type' => 'retail',
            'price_tier' => 1,
        ]);

        // Create another customer
        $customerB = Customer::create([
            'name' => 'Customer B',
            'phone' => '082222222222',
            'address' => 'Jl. B',
            'business_type' => 'bengkel',
            'price_tier' => 2,
        ]);

        // Try to update customer B's phone to customer A's phone - should fail
        $response = $this->actingAs($this->kasir)
            ->putJson("/api/customers/{$customerB->id}", [
                'name' => 'Customer B Updated',
                'phone' => '081111111111', // Trying to use customer A's phone
                'address' => 'Jl. B',
                'business_type' => 'bengkel',
                'price_tier' => 2,
            ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Nomor telepon sudah dipakai pelanggan lain.', $response->json('message'));
    }

    public function test_empty_phone_is_allowed_for_multiple_customers(): void
    {
        // Create multiple customers with empty/null phone
        $customerA = Customer::create([
            'name' => 'Customer A No Phone',
            'phone' => null,
            'address' => 'Jl. A',
            'business_type' => 'retail',
            'price_tier' => 1,
        ]);

        $customerB = Customer::create([
            'name' => 'Customer B No Phone',
            'phone' => '', // Empty string
            'address' => 'Jl. B',
            'business_type' => 'bengkel',
            'price_tier' => 2,
        ]);

        $customerC = Customer::create([
            'name' => 'Customer C No Phone',
            'phone' => '   ', // Whitespace only
            'address' => 'Jl. C',
            'business_type' => 'dealer',
            'price_tier' => 3,
        ]);

        $this->assertEquals(3, Customer::count());
    }

    public function test_soft_deleted_customer_phone_can_be_reused(): void
    {
        // Create a customer
        $customerA = Customer::create([
            'name' => 'Customer A',
            'phone' => '089999999999',
            'address' => 'Jl. A',
            'business_type' => 'retail',
            'price_tier' => 1,
        ]);

        // Soft delete it
        $customerA->delete();

        // Now create a new customer with the same phone - should succeed
        $response = $this->actingAs($this->kasir)
            ->postJson('/api/customers', [
                'name' => 'Customer B',
                'phone' => '089999999999', // Same phone as deleted customer
                'address' => 'Jl. B',
                'business_type' => 'bengkel',
                'price_tier' => 2,
            ]);

        $response->assertCreated();
        $this->assertEquals(1, Customer::count(), 'New customer should be created');
        $this->assertEquals('Customer B', Customer::first()->name);
    }
}