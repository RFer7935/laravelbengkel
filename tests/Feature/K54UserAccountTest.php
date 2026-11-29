<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class K54UserAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = $this->makeUser('super_admin', 'admin_bengkel');
    }

    private function makeUser(string $role, string $username): User
    {
        return User::factory()->create([
            'role_id' => Role::where('name', $role)->first()->id,
            'username' => $username,
            'password' => Hash::make('rahasia1'),
            'is_active' => true,
        ]);
    }

    public function test_admin_edits_name_username_password_of_admin_sistem(): void
    {
        $other = $this->makeUser('super_admin', 'owner2');
        $res = $this->actingAs($other)->putJson("/admin/users/{$this->admin->id}", [
            'name' => 'Budi Baru', 'username' => 'budi_baru', 'password' => 'sandibaru', 'role' => 'super_admin', 'current_password' => 'rahasia1',
        ]);
        $res->assertOk();
        $this->admin->refresh();
        $this->assertSame('Budi Baru', $this->admin->name);
        $this->assertSame('budi_baru', $this->admin->username);
        $this->assertTrue(Hash::check('sandibaru', $this->admin->password));
    }

    public function test_username_must_be_unique(): void
    {
        $k = $this->makeUser('kasir', 'kasir1');
        $this->actingAs($this->admin)->putJson("/admin/users/{$k->id}", [
            'name' => 'K', 'username' => 'admin_bengkel', 'role' => 'kasir',
        ])->assertStatus(422);
    }

    public function test_hard_delete(): void
    {
        $k = $this->makeUser('kasir', 'kasir1');
        $this->actingAs($this->admin)->deleteJson("/admin/users/{$k->id}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $k->id]);
    }

    public function test_cannot_delete_self(): void
    {
        $this->makeUser('super_admin', 'owner2');
        $this->actingAs($this->admin)->deleteJson("/admin/users/{$this->admin->id}")->assertStatus(422);
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    public function test_cannot_delete_last_admin(): void
    {
        $other = $this->makeUser('super_admin', 'owner2');
        $this->actingAs($this->admin)->deleteJson("/admin/users/{$other->id}")->assertOk();
        // sekarang tinggal satu admin; tak ada admin lain yang bisa menghapusnya selain dirinya (diblokir)
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    public function test_non_admin_forbidden(): void
    {
        $k = $this->makeUser('kasir', 'kasir1');
        $this->actingAs($k)->deleteJson("/admin/users/{$this->admin->id}")->assertForbidden();
        $this->actingAs($k)->putJson("/admin/users/{$this->admin->id}", ['name' => 'x', 'role' => 'kasir'])->assertForbidden();
    }

    public function test_user_with_sales_history_is_blocked_not_broken(): void
    {
        $k = $this->makeUser('kasir', 'kasir1');
        Sale::create([
            'invoice_number' => 'INV-K54', 'subtotal' => 1000, 'discount_amount' => 0, 'tax_amount' => 0,
            'grand_total' => 1000, 'payment_method' => 'cash', 'cash_received' => 1000, 'change_amount' => 0,
            'status' => Sale::STATUS_COMPLETED, 'cashier_id' => $k->id,
        ]);
        $res = $this->actingAs($this->admin)->deleteJson("/admin/users/{$k->id}");
        $res->assertStatus(422);
        $this->assertStringContainsString('riwayat', $res->json('message'));
        $this->assertDatabaseHas('users', ['id' => $k->id]);
    }
}
