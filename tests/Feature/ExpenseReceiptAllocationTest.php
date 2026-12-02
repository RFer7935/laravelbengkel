<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseReceiptAllocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    protected function kasirUser()
    {
        $role = Role::where('name', 'kasir')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    protected function createEntity()
    {
        return Entity::create([
            'name' => 'Gudang Utama',
            'is_active' => true,
        ]);
    }

    public function test_store_with_uploaded_image_saves_receipt_image()
    {
        Storage::fake('public');

        $user = $this->kasirUser();
        $entity = $this->createEntity();

        $response = $this->actingAs($user)
            ->post('/api/expenses', [
                'description' => 'Test expense with receipt',
                'category' => 'Kebersihan',
                'amount' => 150000,
                'allocation_type' => 'entity',
                'entity_id' => $entity->id,
                'expense_date' => now()->toDateString(),
                'receipt' => UploadedFile::fake()->image('receipt.jpg', 800, 600),
            ]);

        $response->assertCreated();

        $expense = $response->json();
        $this->assertNotNull($expense['receipt_image']);

        // Check file exists in storage
        Storage::disk('public')->assertExists($expense['receipt_image']);
    }

    public function test_entity_id_stored_on_expense()
    {
        $user = $this->kasirUser();
        $entity = $this->createEntity();

        $response = $this->actingAs($user)
            ->post('/api/expenses', [
                'description' => 'Test entity allocation',
                'category' => 'Utilitas',
                'amount' => 200000,
                'allocation_type' => 'entity',
                'entity_id' => $entity->id,
                'expense_date' => now()->toDateString(),
            ]);

        $response->assertCreated();

        // Refresh entity and verify entity_id
        $stored = \App\Models\Expense::first();
        $this->assertEquals($entity->id, $stored->entity_id);
        $this->assertEquals('entity', $stored->allocation_type);
    }

    public function test_recap_groups_by_category_ignoring_pending_and_rejected()
    {
        $user = $this->kasirUser();
        $entity = $this->createEntity();

        // Create approved expenses across categories
        \App\Models\Expense::create([
            'description' => 'Listrik',
            'category' => 'Utilitas',
            'amount' => 100000,
            'allocation_type' => 'Dibagi Rata',
            'entity_id' => null,
            'expense_date' => now()->subDays(5)->toDateString(),
            'status' => 'approved',
            'created_by' => $user->id,
        ]);

        \App\Models\Expense::create([
            'description' => 'Air',
            'category' => 'Utilitas',
            'amount' => 50000,
            'allocation_type' => 'Dibagi Rata',
            'entity_id' => null,
            'expense_date' => now()->subDays(3)->toDateString(),
            'status' => 'approved',
            'created_by' => $user->id,
        ]);

        \App\Models\Expense::create([
            'description' => 'Sabun',
            'category' => 'Kebersihan',
            'amount' => 75000,
            'allocation_type' => 'entity',
            'entity_id' => $entity->id,
            'expense_date' => now()->subDays(2)->toDateString(),
            'status' => 'approved',
            'created_by' => $user->id,
        ]);

        // Pending expense (should be ignored)
        \App\Models\Expense::create([
            'description' => 'Pending expense',
            'category' => 'Utilitas',
            'amount' => 999999,
            'allocation_type' => 'Dibagi Rata',
            'entity_id' => null,
            'expense_date' => now()->toDateString(),
            'status' => 'pending',
            'created_by' => $user->id,
        ]);

        // Rejected expense (should be ignored)
        \App\Models\Expense::create([
            'description' => 'Rejected expense',
            'category' => 'Kebersihan',
            'amount' => 888888,
            'allocation_type' => 'Dibagi Rata',
            'entity_id' => null,
            'expense_date' => now()->toDateString(),
            'status' => 'rejected',
            'created_by' => $user->id,
        ]);

        $from = now()->subDays(30)->format('Y-m-d');
        $to = now()->addDays(5)->format('Y-m-d');

        $response = $this->actingAs($user)
            ->get("/api/expenses/recap?from={$from}&to={$to}");

        $response->assertOk();

        $data = $response->json();
        $this->assertArrayHasKey('Utilitas', $data['by_category']);
        $this->assertArrayHasKey('Kebersihan', $data['by_category']);
        $this->assertEquals(150000, $data['by_category']['Utilitas']);
        $this->assertEquals(75000, $data['by_category']['Kebersihan']);
        $this->assertEquals(225000, $data['total']);
        $this->assertArrayNotHasKey('UnknownCategory', $data['by_category']);
    }

    public function test_kasir_can_access_entities_endpoint()
    {
        $role = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        Entity::create(['name' => 'Pemilik Aktif', 'is_active' => true, 'kind' => 'owner']);
        Entity::create(['name' => 'Pemilik Nonaktif', 'is_active' => false, 'kind' => 'owner']);
        Entity::create(['name' => 'Gudang Lama', 'is_active' => true]); // legacy: tidak ditawarkan

        $response = $this->actingAs($user)->get('/api/expenses/entities');

        $response->assertOk();
        $names = collect($response->json())->pluck('name');
        $this->assertTrue($names->contains('Pemilik Aktif'));
        $this->assertFalse($names->contains('Pemilik Nonaktif'));
        $this->assertFalse($names->contains('Gudang Lama'));
        $this->assertFalse($names->contains('SALDO AWAL (<2027)'));
        $this->assertTrue($names->contains('ENTITAS ABC'));
    }
}