<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K105d: pegawai keluar dinonaktifkan, bukan dihapus; riwayat utuh, akun login ikut nonaktif. */
class K105dInactiveEmployeeTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $montirUser;
    protected Employee $montir;
    protected Employee $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->montirUser = User::factory()->create([
            'role_id' => Role::where('name', 'pegawai')->first()->id, 'is_active' => true,
            'username' => 'montir1', 'password' => bcrypt('rahasia123'),
        ]);
        $this->montir = Employee::create(['name' => 'Montir Keluar', 'position' => 'Montir', 'base_salary' => 2000000,
            'commission_percent' => 10, 'is_active' => true, 'user_id' => $this->montirUser->id]);
        $this->other = Employee::create(['name' => 'Montir Tetap', 'position' => 'Montir', 'base_salary' => 2000000,
            'commission_percent' => 10, 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    private function setActive(Employee $e, bool $active)
    {
        return $this->putJson("/api/employees/{$e->id}", ['is_active' => $active]);
    }

    public function test_deactivate_hides_from_attendance_and_montir_picker_but_keeps_history(): void
    {
        $today = now()->toDateString();
        Attendance::create(['employee_id' => $this->montir->id, 'date' => $today, 'status' => 'Hadir']);
        Attendance::create(['employee_id' => $this->other->id, 'date' => $today, 'status' => 'Hadir']);
        Payroll::create(['employee_id' => $this->montir->id, 'period_month' => '2026-10', 'status' => 'paid', 'net_salary' => 1, 'paid_at' => now()]);

        $this->setActive($this->montir, false)->assertOk();

        $this->assertFalse((bool) $this->montir->fresh()->is_active);
        $this->assertNotNull(Employee::find($this->montir->id)); // tidak terhapus
        $this->assertFalse((bool) $this->montirUser->fresh()->is_active);

        // daftar absensi kasir/admin, hitungan pegawai, dan picker montir
        $ids = collect($this->getJson('/api/employees?is_active=1')->assertOk()->json())->pluck('id')->all();
        $this->assertSame([$this->other->id], $ids);
        $att = collect($this->getJson("/api/attendances?date={$today}")->assertOk()->json())->pluck('employee_id')->all();
        $this->assertSame([$this->other->id], $att);
        $this->assertSame(1, $this->getJson('/api/attendances/employee-count')->json('count'));
        $mech = collect($this->getJson('/api/pos/context')->assertOk()->json('mechanics'))->pluck('id')->all();
        $this->assertSame([$this->other->id], $mech);

        // pegawai baru tidak bisa diabsen / dipilih sebagai montir transaksi baru
        $this->postJson('/api/attendances/bulk', ['date' => $today, 'records' => [['employee_id' => $this->montir->id, 'status' => 'Hadir']]])->assertStatus(422);
        $this->postJson('/api/sales', ['mechanic_id' => $this->montir->id, 'items' => [['product_id' => 1, 'quantity' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors('mechanic_id');

        // riwayat tetap: absensi lama dibuka per pegawai, gaji lama, filter Nonaktif/Semua di daftar admin
        $this->assertCount(1, $this->getJson("/api/attendances?employee_id={$this->montir->id}&date={$today}")->json());
        $this->assertCount(1, $this->getJson("/api/payrolls?employee_id={$this->montir->id}")->json());
        $names = fn ($s) => collect($this->getJson("/api/employees/summary?status={$s}")->assertOk()->json('employees'))->pluck('name')->all();
        $this->assertSame(['Montir Tetap'], $names('aktif'));
        $this->assertSame(['Montir Keluar'], $names('nonaktif'));
        $this->assertCount(2, $names('semua'));
    }

    public function test_deactivated_account_cannot_login_with_clear_message(): void
    {
        $this->setActive($this->montir, false)->assertOk();
        auth()->logout();

        $r = $this->post('/login', ['username' => 'montir1', 'password' => 'rahasia123']);
        $r->assertSessionHasErrors('username');
        $this->assertStringContainsString('dinonaktifkan', session('errors')->first('username'));
        $this->assertGuest();
    }

    public function test_reactivate_restores_employee_and_login(): void
    {
        $this->setActive($this->montir, false)->assertOk();
        $this->setActive($this->montir, true)->assertOk();

        $this->assertTrue((bool) $this->montir->fresh()->is_active);
        $this->assertTrue((bool) $this->montirUser->fresh()->is_active);
        $ids = collect($this->getJson('/api/employees?is_active=1')->json())->pluck('id')->all();
        $this->assertContains($this->montir->id, $ids);

        auth()->logout();
        $this->post('/login', ['username' => 'montir1', 'password' => 'rahasia123']);
        $this->assertAuthenticatedAs($this->montirUser->fresh());
    }

    public function test_cannot_deactivate_own_linked_employee_and_future_payroll_is_refused(): void
    {
        $self = Employee::create(['name' => 'Admin Pegawai', 'position' => 'Kasir', 'base_salary' => 1, 'commission_percent' => 0,
            'is_active' => true, 'user_id' => $this->admin->id]);
        $this->setActive($self, false)->assertStatus(422);
        $this->assertTrue((bool) $self->fresh()->is_active);

        $this->setActive($this->montir, false)->assertOk();
        $future = now()->addMonths(2)->format('Y-m');
        $this->postJson('/api/payrolls', ['employee_id' => $this->montir->id, 'month' => $future])->assertStatus(422);
    }
}
