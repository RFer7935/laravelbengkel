<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for Indonesian validation messages (F-10/F-16).
 * tests/Feature/IndonesianValidationMessagesTest.php
 */
class IndonesianValidationMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $this->superAdmin = User::create([
            'name' => 'Admin',
            'username' => 'adminuser',
            'email' => 'admin@bengkelpro.local',
            'password' => bcrypt('password'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
        ]);
    }

    public function test_duplicate_username_returns_422_with_indonesian_message(): void
    {
        $this->actingAs($this->superAdmin);

        // First, create a user with a known username
        $this->postJson('/admin/users', [
            'name' => 'Existing User',
            'username' => 'duplicate_test',
            'password' => 'password123',
            'role' => 'kasir',
        ])->assertCreated();

        // Now try to create another user with the same username - should fail
        $response = $this->actingAs($this->superAdmin)
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/admin/users', [
                'name' => 'Another User',
                'username' => 'duplicate_test',
                'password' => 'password123',
                'role' => 'kasir',
            ]);

        $response->assertStatus(422);

        // Check that the error message is Indonesian (not starting with "The ")
        $message = $response->json('errors.username.0');
        $this->assertNotNull($message, 'Username error message should exist');
        $this->assertStringNotContainsStringIgnoringCase('The ', $message);
        // Indonesian: "sudah" (already) or "digunakan" (taken)
        $this->assertMatchesRegularExpression('/sudah|digunakan|telah/i', $message);
    }

    public function test_duplicate_category_name_returns_422_with_indonesian_message(): void
    {
        $this->actingAs($this->superAdmin);

        // First, create a category with a known name
        $this->postJson('/api/categories', [
            'name' => 'Sparepart Test',
            'description' => 'Test category',
        ])->assertCreated();

        // Now try to create another category with the same name - should fail
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/categories', [
                'name' => 'Sparepart Test',
                'description' => 'Another test category',
            ]);

        $response->assertStatus(422);

        // Check that the error message is Indonesian
        $message = $response->json('errors.name.0');
        $this->assertNotNull($message, 'Category name error message should exist');
        $this->assertStringNotContainsStringIgnoringCase('The ', $message);
        // Indonesian: "sudah" (already) or "ada" (exists)
        $this->assertMatchesRegularExpression('/sudah|ada|telah/i', $message);
    }

    public function test_installment_count_zero_returns_422_with_indonesian_message(): void
    {
        $this->actingAs($this->superAdmin);

        // Get an employee ID for the debt
        $employee = \App\Models\Employee::firstOrCreate([
            'name' => 'Test Employee',
            'position' => 'Mechanic',
        ]);

        // Try to create a debt with installment_count = 0
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/debts', [
                'employee_id' => $employee->id,
                'total_amount' => 1000000,
                'installment_count' => 0,
                'description' => 'Test debt',
                'start_date' => now()->format('Y-m-d'),
            ]);

        $response->assertStatus(422);

        // Check that the error message is Indonesian
        $message = $response->json('errors.installment_count.0');
        $this->assertNotNull($message, 'Installment count error message should exist');
        $this->assertStringNotContainsStringIgnoringCase('The ', $message);
        // Indonesian: "minimal", "setidaknya", "harus" (must)
        $this->assertMatchesRegularExpression('/minimal|setidaknya|harus/i', $message);
    }

    public function test_invalid_entity_id_returns_422_with_indonesian_message(): void
    {
        $this->actingAs($this->superAdmin);

        // Try to create a warehouse with a non-existent entity_id
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/warehouses', [
                'name' => 'Test Warehouse',
                'code' => 'TEST-WH',
                'entity_id' => 999999, // Non-existent entity ID
                'address' => 'Test Address',
            ]);

        $response->assertStatus(422);

        // Check that the error message is Indonesian
        $message = $response->json('errors.entity_id.0');
        $this->assertNotNull($message, 'Entity ID error message should exist');
        $this->assertStringNotContainsStringIgnoringCase('The ', $message);
        // Indonesian: "tidak valid" (invalid) or "dipilih" or "ada" (exists)
        $this->assertMatchesRegularExpression('/tidak valid|dipilih|ada/i', $message);
    }
}