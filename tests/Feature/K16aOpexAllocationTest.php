<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Expense;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class K16aOpexAllocationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
            'password' => Hash::make('secret'),
        ]);
    }

    public function test_dibagi_rata_splits_only_entities_existing_on_expense_date()
    {
        Auth::login($this->admin);

        Entity::create(['name' => 'A', 'created_at' => '2024-01-01']);
        Entity::create(['name' => 'B', 'created_at' => '2024-01-01']);
        Entity::create(['name' => 'C', 'created_at' => '2024-06-15']);

        Expense::create([
            'description' => 'Test OPEX',
            'amount' => 19000000,
            'category' => 'Lain-lain',
            'status' => 'approved',
            'allocation_type' => 'Dibagi Rata',
            'expense_date' => '2024-05-01',
            'entity_id' => null,
            'created_by' => $this->admin->id,
        ]);

        $response = $this->getJson('/api/expenses/stats?month=5&year=2024');
        $response->assertOk();
        $data = $response->json();

        $allocs = collect($data['allocations']);
        $aC = $allocs->firstWhere('name', 'C');

        $this->assertEquals(0, $aC['total'], 'Entity C (created after expense) should not receive a share');
        $this->assertEquals(3, $data['entity_count']);
    }
}
