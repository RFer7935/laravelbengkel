<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K17EmployeeDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    protected function superAdmin(): User
    {
        $role = Role::where('name', 'super_admin')->first();
        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_employee_with_paid_payroll_cannot_be_deleted(): void
    {
        $admin = $this->superAdmin();

        $employee = Employee::create([
            'name' => 'Test Employee',
            'position' => 'Kasir',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        Payroll::create([
            'employee_id' => $employee->id,
            'period_month' => '2026-10',
            'net_salary' => 2500000,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->actingAs($admin)
            ->deleteJson("/api/employees/{$employee->id}")
            ->assertStatus(422)
            ->assertJson(['message' => 'Pegawai ini sudah punya slip gaji. Nonaktifkan saja, jangan dihapus.']);

        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'deleted_at' => null]);
    }

    public function test_employee_without_paid_payroll_can_be_deleted(): void
    {
        $admin = $this->superAdmin();

        $employee = Employee::create([
            'name' => 'Test Employee 2',
            'position' => 'Kasir',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->deleteJson("/api/employees/{$employee->id}")
            ->assertStatus(200)
            ->assertJson(['message' => 'Pegawai berhasil dihapus.']);

        $this->assertSoftDeleted('employees', ['id' => $employee->id]);
    }
}
