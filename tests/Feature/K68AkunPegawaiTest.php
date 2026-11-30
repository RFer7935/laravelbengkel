<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K68AkunPegawaiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->admin = $this->makeUser('super_admin', 'owner');
    }

    private function makeUser(string $role, string $username): User
    {
        return User::factory()->create([
            'role_id' => Role::where('name', $role)->first()->id,
            'username' => $username,
            'is_active' => true,
        ]);
    }

    private function makeEmployee(string $name, ?int $userId = null): Employee
    {
        return Employee::create([
            'name' => $name, 'position' => 'Kasir', 'base_salary' => 3000000,
            'commission_percent' => 10, 'is_active' => true, 'user_id' => $userId,
        ]);
    }

    public function test_link_via_employee_update_and_store(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $emp = $this->makeEmployee('Anen');

        $this->actingAs($this->admin)->putJson("/api/employees/{$emp->id}", ['user_id' => (string) $entong->id])->assertOk();
        $this->assertSame($entong->id, $emp->fresh()->user_id);

        $this->actingAs($this->admin)->putJson("/api/employees/{$emp->id}", ['user_id' => ''])->assertOk();
        $this->assertNull($emp->fresh()->user_id);

        $this->actingAs($this->admin)->postJson('/api/employees', [
            'name' => 'Jay', 'position' => 'Kasir', 'base_salary' => 1000000,
            'commission_percent' => 5, 'user_id' => $entong->id,
        ])->assertCreated();
        $this->assertSame('Jay', $entong->employee()->first()->name);
    }

    public function test_link_via_user_update_moves_link_and_unlinks_old(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $anen = $this->makeEmployee('Anen', $entong->id);
        $jay = $this->makeEmployee('Jay');

        $this->actingAs($this->admin)->putJson("/admin/users/{$entong->id}", [
            'name' => 'Entong', 'role' => 'pegawai', 'employee_id' => $jay->id,
        ])->assertOk()->assertJsonPath('employee_name', 'Jay');

        $this->assertNull($anen->fresh()->user_id);
        $this->assertSame($entong->id, $jay->fresh()->user_id);

        // Edit sebaris (tanpa employee_id) tidak menghapus tautan.
        $this->actingAs($this->admin)->putJson("/admin/users/{$entong->id}", ['name' => 'Entong B', 'role' => 'pegawai'])->assertOk();
        $this->assertSame($entong->id, $jay->fresh()->user_id);

        // Kosongkan.
        $this->actingAs($this->admin)->putJson("/admin/users/{$entong->id}", [
            'name' => 'Entong B', 'role' => 'pegawai', 'employee_id' => null,
        ])->assertOk();
        $this->assertNull($jay->fresh()->user_id);

        // Buat akun baru langsung terhubung.
        $this->actingAs($this->admin)->postJson('/admin/users', [
            'name' => 'Baru', 'username' => 'baru', 'password' => 'rahasia1', 'role' => 'pegawai', 'employee_id' => $anen->id,
        ])->assertCreated();
        $this->assertNotNull($anen->fresh()->user_id);
    }

    public function test_unique_violation_returns_422(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $other = $this->makeUser('pegawai', 'tia');
        $this->makeEmployee('Anen', $entong->id);
        $jay = $this->makeEmployee('Jay');

        $this->actingAs($this->admin)->putJson("/api/employees/{$jay->id}", ['user_id' => $entong->id])
            ->assertStatus(422)->assertJsonValidationErrors('user_id');

        // Dari sisi akun: pegawai yang sudah dipakai akun lain ditolak, tautan lama tak berubah.
        $this->actingAs($this->admin)->putJson("/admin/users/{$other->id}", [
            'name' => 'Tia', 'role' => 'pegawai', 'employee_id' => Employee::where('name', 'Anen')->first()->id,
        ])->assertStatus(422);
        $this->assertSame($entong->id, Employee::where('name', 'Anen')->first()->user_id);
    }

    public function test_deleting_employee_frees_the_account(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $anen = $this->makeEmployee('Anen', $entong->id);
        $this->actingAs($this->admin)->deleteJson("/api/employees/{$anen->id}")->assertOk();

        $jay = $this->makeEmployee('Jay');
        $this->actingAs($this->admin)->putJson("/api/employees/{$jay->id}", ['user_id' => $entong->id])->assertOk();
    }

    public function test_unlinked_pegawai_gets_non_500_responses(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');

        $me = $this->actingAs($entong)->getJson('/api/me/employee');
        $me->assertOk();
        $this->assertNull($me->json('id'));

        $this->actingAs($entong)->getJson('/api/attendances')->assertOk()->assertJsonCount(0);
    }

    public function test_kasir_and_gudang_cannot_change_links(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $emp = $this->makeEmployee('Anen');
        foreach (['kasir', 'gudang'] as $role) {
            $u = $this->makeUser($role, "u_$role");
            $this->actingAs($u)->putJson("/api/employees/{$emp->id}", ['user_id' => $entong->id])->assertForbidden();
            $this->actingAs($u)->putJson("/admin/users/{$entong->id}", ['name' => 'X', 'role' => 'pegawai', 'employee_id' => $emp->id])->assertForbidden();
        }
        $this->assertNull($emp->fresh()->user_id);
    }

    public function test_pages_render_link_fields(): void
    {
        $this->actingAs($this->admin)->get('/admin/employee')->assertOk()->assertSee('employeeUserOptions', false);
        $this->actingAs($this->admin)->get('/admin/settings')->assertOk()->assertSee('usr-employee', false);
    }

    private function trashedHolder(User $user): Employee
    {
        $old = $this->makeEmployee('Lama', $user->id);
        $old->delete();

        return $old;
    }

    public function test_trashed_employee_releases_account_on_store(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $old = $this->trashedHolder($entong);

        $this->actingAs($this->admin)->postJson('/api/employees', [
            'name' => 'Baru', 'position' => 'Kasir', 'base_salary' => 1000000,
            'commission_percent' => 5, 'user_id' => $entong->id,
        ])->assertCreated();
        $this->assertNull(Employee::withTrashed()->find($old->id)->user_id);
        $this->assertSame('Baru', $entong->employee()->first()->name);
    }

    public function test_trashed_employee_releases_account_on_update(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $old = $this->trashedHolder($entong);
        $jay = $this->makeEmployee('Jay');

        $this->actingAs($this->admin)->putJson("/api/employees/{$jay->id}", ['user_id' => $entong->id])->assertOk();
        $this->assertNull(Employee::withTrashed()->find($old->id)->user_id);
        $this->assertSame($entong->id, $jay->fresh()->user_id);
    }

    public function test_trashed_employee_releases_account_on_user_update(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $old = $this->trashedHolder($entong);
        $jay = $this->makeEmployee('Jay');

        $this->actingAs($this->admin)->putJson("/admin/users/{$entong->id}", [
            'name' => 'Entong', 'role' => 'pegawai', 'employee_id' => $jay->id,
        ])->assertOk();
        $this->assertNull(Employee::withTrashed()->find($old->id)->user_id);
        $this->assertSame($entong->id, $jay->fresh()->user_id);
    }

    public function test_active_holder_still_rejected_with_indonesian_message(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $this->makeEmployee('Anen', $entong->id);

        $this->actingAs($this->admin)->postJson('/api/employees', [
            'name' => 'Jay', 'position' => 'Kasir', 'base_salary' => 1000000,
            'commission_percent' => 5, 'user_id' => $entong->id,
        ])->assertStatus(422)->assertJsonPath('errors.user_id.0', 'Akun login ini sudah terhubung ke pegawai lain.');
    }

    public function test_migration_releases_user_from_trashed_employees(): void
    {
        $entong = $this->makeUser('pegawai', 'entong');
        $old = $this->trashedHolder($entong);
        \Illuminate\Support\Facades\DB::table('employees')->where('id', $old->id)->update(['user_id' => $entong->id]);
        $active = $this->makeEmployee('Aktif', $this->makeUser('pegawai', 'tia')->id);

        (require database_path('migrations/2026_11_30_000000_release_user_from_deleted_employees.php'))->up();

        $this->assertNull(Employee::withTrashed()->find($old->id)->user_id);
        $this->assertNotNull($active->fresh()->user_id);
    }
}
