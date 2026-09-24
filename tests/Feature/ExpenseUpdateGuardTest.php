<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guard for PUT /api/expenses/{expense}: before this, the UI locked non-pending
 * rows out of inline edit, but the controller itself had no status check at all,
 * so calling the endpoint directly (curl/devtools) could still edit an
 * approved/rejected expense. Verified first that no existing "modal edit biasa"
 * relies on editing approved expenses (grep found no other caller of this route
 * anywhere in resources/views besides the click-to-edit code itself), so adding
 * the guard doesn't break an existing workflow.
 *
 * No role middleware was added here -- the brief only asked for it on Sale and
 * Kasbon; this route remains as open as it was before (pre-existing, out of scope).
 */
class ExpenseUpdateGuardTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $role = Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $role->id]);
    }

    private function makeExpense(string $status): Expense
    {
        return Expense::create([
            'description' => 'Bensin genset',
            'category' => 'Utilitas',
            'amount' => 50000,
            'allocation_type' => 'Dibagi Rata',
            'status' => $status,
            'expense_date' => now()->toDateString(),
            'created_by' => $this->user->id,
        ]);
    }

    public function test_pending_expense_is_editable()
    {
        $expense = $this->makeExpense('pending');

        $res = $this->actingAs($this->user)->putJson("/api/expenses/{$expense->id}", [
            'amount' => 75000,
        ]);

        $res->assertOk();
        $this->assertEquals(75000, $expense->fresh()->amount);
    }

    public function test_approved_expense_is_not_editable()
    {
        $expense = $this->makeExpense('approved');

        $res = $this->actingAs($this->user)->putJson("/api/expenses/{$expense->id}", [
            'amount' => 999000,
        ]);

        $res->assertStatus(422);
        $this->assertEquals(50000, $expense->fresh()->amount);
    }

    public function test_rejected_expense_is_not_editable()
    {
        $expense = $this->makeExpense('rejected');

        $res = $this->actingAs($this->user)->putJson("/api/expenses/{$expense->id}", [
            'description' => 'Coba ubah',
        ]);

        $res->assertStatus(422);
        $this->assertEquals('Bensin genset', $expense->fresh()->description);
    }
}
