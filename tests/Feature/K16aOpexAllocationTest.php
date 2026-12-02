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

    /** K95c: statistik per entitas dibaca dari expense_allocations (bukan dibagi rata gudang). */
    public function test_stats_read_allocation_amounts_per_entity()
    {
        Auth::login($this->admin);

        $msy = Entity::where('code', 'MSY')->first();
        $blm = Entity::where('code', 'BLM')->first();

        $expense = Expense::create([
            'description' => 'Test OPEX',
            'amount' => 1000000,
            'category' => 'Lainnya',
            'status' => 'approved',
            'allocation_type' => 'percent',
            'expense_date' => '2024-05-01',
            'created_by' => $this->admin->id,
        ]);
        app(\App\Services\ExpenseAllocationService::class)->sync($expense, [
            ['entity_id' => $msy->id, 'percent' => 60],
            ['entity_id' => $blm->id, 'percent' => 40],
        ]);

        $data = $this->getJson('/api/expenses/stats?month=5&year=2024')->assertOk()->json();
        $allocs = collect($data['allocations']);

        $this->assertEquals(600000, $allocs->firstWhere('id', $msy->id)['total']);
        $this->assertEquals(400000, $allocs->firstWhere('id', $blm->id)['total']);
        $this->assertEquals(0, $allocs->firstWhere('id', Entity::where('code', 'DNL')->first()->id)['total']);
        $this->assertEquals(1000000, $data['shared']);
        $this->assertEquals(4, $data['entity_count']); // 3 pemilik + ABC
    }
}
