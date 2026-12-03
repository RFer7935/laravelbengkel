<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Kasbon;
use App\Models\Payroll;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K15aAccessTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasir;
    protected User $gudang;
    protected User $pegawai;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();
        $gudangRole = Role::where('name', 'gudang')->first();
        $pegawaiRole = Role::where('name', 'pegawai')->first();

        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasir = User::factory()->create(['role_id' => $kasirRole->id]);
        $this->gudang = User::factory()->create(['role_id' => $gudangRole->id]);
        $this->pegawai = User::factory()->create(['role_id' => $pegawaiRole->id]);

        $this->employee = Employee::create([
            'name' => 'Test Employee',
            'position' => 'Mekanik',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $pegawaiUser = User::factory()->create(['role_id' => $pegawaiRole->id]);
        $pegawaiUser->employee()->create([
            'name' => 'Pegawai Terhubung',
            'position' => 'Admin',
            'base_salary' => 2500000,
            'commission_percent' => 5,
            'is_active' => true,
        ]);
        $this->pegawai = $pegawaiUser;

        $this->otherEmployee = Employee::create([
            'name' => 'Other Employee',
            'position' => 'Assembler',
            'base_salary' => 2000000,
            'commission_percent' => 3,
            'is_active' => true,
        ]);

        $category = Category::create(['name' => 'Kategori Test']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $this->product = Product::create([
            'sku' => 'TEST-SKU-001',
            'name' => 'Product Test',
            'category_id' => $category->id,
            'base_unit_id' => $this->pcs->id,
            'price_tier_1' => 10000,
            'is_sellable' => true,
        ]);
    }

    public function test_kasir_gets_403_on_put_employees()
    {
        $employee = Employee::create([
            'name' => 'New Employee',
            'position' => 'Helper',
            'base_salary' => 2000000,
            'commission_percent' => 2,
            'is_active' => true,
        ]);

        $res = $this->actingAs($this->kasir)
            ->putJson("/api/employees/{$employee->id}", ['name' => 'Updated']);

        $res->assertStatus(403);
    }

    public function test_kasir_gets_403_on_post_kasbons_approve()
    {
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 500000,
            'reason' => 'Uang makan',
            'status' => 'pending',
            'requested_by' => $this->superAdmin->id,
        ]);

        $res = $this->actingAs($this->kasir)
            ->postJson("/api/kasbons/{$kasbon->id}/approve");

        $res->assertStatus(403);
    }

    public function test_kasir_can_put_kasbon_reason_only()
    {
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 500000,
            'reason' => 'Uang makan',
            'status' => 'pending',
            'requested_by' => $this->superAdmin->id,
        ]);

        $res = $this->actingAs($this->kasir)
            ->putJson("/api/kasbons/{$kasbon->id}", ['reason' => 'Updated reason']);

        $res->assertOk();
        $this->assertEquals('Updated reason', $kasbon->fresh()->reason);
    }

    public function test_kasir_cannot_put_kasbon_amount()
    {
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 500000,
            'reason' => 'Uang makan',
            'status' => 'pending',
            'requested_by' => $this->superAdmin->id,
        ]);

        $res = $this->actingAs($this->kasir)
            ->putJson("/api/kasbons/{$kasbon->id}", ['amount' => 999000]);

        $res->assertStatus(403);
        $this->assertEquals(500000, $kasbon->fresh()->amount);
    }

    public function test_pegawai_cannot_put_kasbon()
    {
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 500000,
            'reason' => 'Uang makan',
            'status' => 'pending',
            'requested_by' => $this->superAdmin->id,
        ]);

        $res = $this->actingAs($this->pegawai)
            ->putJson("/api/kasbons/{$kasbon->id}", ['reason' => 'Updated']);

        $res->assertStatus(403);
    }

    public function test_kasir_gets_403_on_put_products()
    {
        $res = $this->actingAs($this->kasir)
            ->putJson("/api/products/{$this->product->id}", ['name' => 'Updated']);

        $res->assertStatus(403);
    }

    public function test_pegawai_gets_403_on_post_warehouse_stock_adjust()
    {
        $res = $this->actingAs($this->pegawai)
            ->postJson('/api/warehouse/stock-adjust', [
                'product_id' => $this->product->id,
                'stock' => 100,
            ]);

        $res->assertStatus(403);
    }

    public function test_gudang_allowed_on_put_products()
    {
        $res = $this->actingAs($this->gudang)
            ->putJson("/api/products/{$this->product->id}", ['name' => 'Updated by Gudang']);

        $res->assertSuccessful();
    }

    public function test_super_admin_not_403_on_put_employees()
    {
        $employee = Employee::create([
            'name' => 'Admin Test',
            'position' => 'Supervisor',
            'base_salary' => 4000000,
            'commission_percent' => 15,
            'is_active' => true,
        ]);

        $res = $this->actingAs($this->superAdmin)
            ->putJson("/api/employees/{$employee->id}", ['name' => 'Updated']);

        $res->assertSuccessful();
    }

    public function test_pegawai_post_kasbon_uses_own_employee()
    {
        $res = $this->actingAs($this->pegawai)
            ->postJson('/api/kasbons', [
                'employee_id' => $this->otherEmployee->id,
                'amount' => 200000,
                'reason' => 'Uang belanja',
            ]);

        $res->assertCreated();
        $kasbon = Kasbon::latest()->first();
        $this->assertEquals($this->pegawai->employee->id, $kasbon->employee_id);
    }

    public function test_pegawai_post_kasbon_without_employee_returns_422()
    {
        $userWithoutEmployee = User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id]);

        $res = $this->actingAs($userWithoutEmployee)
            ->postJson('/api/kasbons', [
                'employee_id' => $this->employee->id,
                'amount' => 200000,
                'reason' => 'Uang belanja',
            ]);

        $res->assertStatus(422);
        $this->assertStringContainsString('Akun Anda belum tertaut ke data pegawai', $res->json('message'));
    }

    public function test_payroll_paid_prevents_destroy()
    {
        $payroll = Payroll::create([
            'employee_id' => $this->employee->id,
            'period_month' => now()->format('Y-m'),
            'base_salary' => 3000000,
            'net_salary' => 2800000,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $res = $this->actingAs($this->superAdmin)
            ->deleteJson("/api/payrolls/{$payroll->id}");

        $res->assertStatus(422);
        $this->assertStringContainsString('Gaji yang sudah dibayar tidak bisa dihapus', $res->json('message'));
    }

    public function test_kasbon_approved_can_be_destroyed_by_super_admin()
    {
        // K96c: approved (belum dipotong gaji) boleh dihapus Super Admin; jurnalnya dibalik (lihat K96cKepegawaianTest).
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 500000,
            'reason' => 'Uang makan',
            'status' => 'approved',
            'requested_by' => $this->superAdmin->id,
        ]);

        $res = $this->actingAs($this->superAdmin)
            ->deleteJson("/api/kasbons/{$kasbon->id}");

        $res->assertOk();
        $this->assertNull(Kasbon::find($kasbon->id));
    }

    public function test_kasbon_paid_prevents_destroy()
    {
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 500000,
            'reason' => 'Uang makan',
            'status' => 'paid',
            'requested_by' => $this->superAdmin->id,
        ]);

        $res = $this->actingAs($this->superAdmin)
            ->deleteJson("/api/kasbons/{$kasbon->id}");

        $res->assertStatus(422);
        $this->assertStringContainsString('Kasbon yang sudah disetujui tidak bisa dihapus', $res->json('message'));
    }

    public function test_expense_approved_prevents_destroy()
    {
        $expense = Expense::create([
            'description' => 'Test expense',
            'category' => 'Operasional',
            'amount' => 100000,
            'allocation_type' => 'Pisah',
            'expense_date' => now()->toDateString(),
            'status' => 'approved',
            'created_by' => $this->superAdmin->id,
            'approved_by' => $this->superAdmin->id,
            'approved_at' => now(),
        ]);

        $res = $this->actingAs($this->superAdmin)
            ->deleteJson("/api/expenses/{$expense->id}");

        $res->assertStatus(422);
        $this->assertStringContainsString('Pengeluaran yang sudah disetujui tidak bisa dihapus', $res->json('message'));
    }
}