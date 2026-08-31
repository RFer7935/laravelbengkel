<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PUT /api/accounting/accounts/{id} now accepts every column (code, node_type,
 * account type, normal_balance, parent_id, currency, is_cash_bank, is_active), not
 * just name. These columns hold up the account hierarchy this data was transcribed
 * from an official PDF for -- a hierarchy break doesn't error, it just makes the
 * financial reports silently wrong. This test suite exists specifically to prove
 * DESTRUCTIVE edits are rejected, not just that normal edits work.
 */
class ChartOfAccountUpdateGuardTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasirUser;
    protected Entity $entityA;
    protected Entity $entityB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);

        $this->entityA = Entity::create(['name' => 'Gudang A', 'is_active' => true]);
        $this->entityB = Entity::create(['name' => 'Gudang B', 'is_active' => true]);
    }

    private function makeAccount(array $overrides = []): ChartOfAccount
    {
        return ChartOfAccount::create(array_merge([
            'code' => '1-1000',
            'name' => 'Kas',
            'type' => 'asset',
            'node_type' => 'detail',
            'normal_balance' => 'debit',
            'is_active' => true,
            'entity_id' => $this->entityA->id,
        ], $overrides));
    }

    // ── Normal path: proves the guard isn't so strict it blocks legitimate edits ──

    public function test_normal_field_edit_succeeds()
    {
        $account = $this->makeAccount();

        $res = $this->actingAs($this->superAdmin)->putJson("/api/accounting/accounts/{$account->id}", [
            'name' => 'Kas Kecil',
            'currency' => 'IDR',
            'is_cash_bank' => true,
        ]);

        $res->assertOk();
        $account->refresh();
        $this->assertEquals('Kas Kecil', $account->name);
        $this->assertEquals('IDR', $account->currency);
        $this->assertTrue((bool) $account->is_cash_bank);
    }

    public function test_header_without_children_can_become_detail()
    {
        $header = $this->makeAccount(['code' => '1-1100', 'node_type' => 'header']);

        $res = $this->actingAs($this->superAdmin)->putJson("/api/accounting/accounts/{$header->id}", [
            'node_type' => 'detail',
        ]);

        $res->assertOk();
        $this->assertEquals('detail', $header->fresh()->node_type);
    }

    // ── Destructive attempts: MUST be rejected ──

    public function test_header_with_children_cannot_become_detail()
    {
        $header = $this->makeAccount(['code' => '1-1000', 'node_type' => 'header']);
        $this->makeAccount(['code' => '1-1001', 'node_type' => 'detail', 'parent_id' => $header->id]);

        $res = $this->actingAs($this->superAdmin)->putJson("/api/accounting/accounts/{$header->id}", [
            'node_type' => 'detail',
        ]);

        $res->assertStatus(422);
        $res->assertJsonValidationErrors('node_type');
        $this->assertEquals('header', $header->fresh()->node_type);
    }

    public function test_parent_id_pointing_to_self_is_rejected()
    {
        $account = $this->makeAccount();

        $res = $this->actingAs($this->superAdmin)->putJson("/api/accounting/accounts/{$account->id}", [
            'parent_id' => $account->id,
        ]);

        $res->assertStatus(422);
        $res->assertJsonValidationErrors('parent_id');
        $this->assertNull($account->fresh()->parent_id);
    }

    public function test_parent_id_pointing_to_own_child_creates_indirect_cycle_and_is_rejected()
    {
        $a = $this->makeAccount(['code' => '1-1000', 'node_type' => 'header']);
        $b = $this->makeAccount(['code' => '1-1001', 'node_type' => 'header', 'parent_id' => $a->id]);
        $c = $this->makeAccount(['code' => '1-1002', 'node_type' => 'detail', 'parent_id' => $b->id]);

        // A -> parent C would close the loop A -> B -> C -> A.
        $res = $this->actingAs($this->superAdmin)->putJson("/api/accounting/accounts/{$a->id}", [
            'parent_id' => $c->id,
        ]);

        $res->assertStatus(422);
        $res->assertJsonValidationErrors('parent_id');
        $this->assertNull($a->fresh()->parent_id);
    }

    public function test_duplicate_code_within_same_entity_is_rejected()
    {
        $this->makeAccount(['code' => '1-1000']);
        $other = $this->makeAccount(['code' => '1-2000']);

        $res = $this->actingAs($this->superAdmin)->putJson("/api/accounting/accounts/{$other->id}", [
            'code' => '1-1000',
        ]);

        $res->assertStatus(422);
        $res->assertJsonValidationErrors('code');
        $this->assertEquals('1-2000', $other->fresh()->code);
    }

    public function test_same_code_in_a_different_entity_is_allowed()
    {
        $this->makeAccount(['code' => '1-1000', 'entity_id' => $this->entityA->id]);
        $otherEntityAccount = $this->makeAccount(['code' => '1-2000', 'entity_id' => $this->entityB->id]);

        $res = $this->actingAs($this->superAdmin)->putJson("/api/accounting/accounts/{$otherEntityAccount->id}", [
            'code' => '1-1000',
        ]);

        $res->assertOk();
        $this->assertEquals('1-1000', $otherEntityAccount->fresh()->code);
    }

    public function test_parent_must_be_a_header_account()
    {
        $detailParent = $this->makeAccount(['code' => '1-1000', 'node_type' => 'detail']);
        $child = $this->makeAccount(['code' => '1-2000']);

        $res = $this->actingAs($this->superAdmin)->putJson("/api/accounting/accounts/{$child->id}", [
            'parent_id' => $detailParent->id,
        ]);

        $res->assertStatus(422);
        $res->assertJsonValidationErrors('parent_id');
    }

    // ── Role guard ──

    public function test_role_without_access_is_rejected()
    {
        $account = $this->makeAccount();

        $res = $this->actingAs($this->kasirUser)->putJson("/api/accounting/accounts/{$account->id}", [
            'name' => 'Percobaan Tanpa Akses',
        ]);

        $res->assertStatus(403);
        $this->assertNotEquals('Percobaan Tanpa Akses', $account->fresh()->name);
    }

    public function test_guest_is_rejected()
    {
        $account = $this->makeAccount();

        // This route has 'role' middleware but no outer 'auth' middleware (same shape as
        // /api/sales and /api/kasbons) -- EnsureRole itself aborts 403 for a null user.
        $res = $this->putJson("/api/accounting/accounts/{$account->id}", [
            'name' => 'Tanpa Login',
        ]);

        $res->assertStatus(403);
    }
}
