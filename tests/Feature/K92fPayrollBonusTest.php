<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\Payroll;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K92f: bonus manual di slip gaji. */
class K92fPayrollBonusTest extends TestCase
{
    use RefreshDatabase;

    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]));
        $this->employee = Employee::create([
            'name' => 'Pegawai Bonus', 'position' => 'Mekanik',
            'base_salary' => 3000000, 'commission_percent' => 0, 'is_active' => true,
        ]);
    }

    public function test_preview_adds_bonus_to_net(): void
    {
        $r = $this->getJson("/api/payrolls/preview?employee_id={$this->employee->id}&month=2026-11&bonus=250000")->assertOk();
        $this->assertEquals(250000, $r->json('bonus'));
        $this->assertEquals(3250000, $r->json('net_salary'));
    }

    public function test_bonus_is_stored_journaled_balanced_and_on_saved_slip(): void
    {
        $this->postJson('/api/payrolls', [
            'employee_id' => $this->employee->id, 'month' => '2026-11', 'bonus' => 400000, 'pph21_amount' => 50000,
        ])->assertCreated();

        $p = Payroll::first();
        $this->assertEquals(400000, $p->bonus);
        $this->assertEquals(3350000, $p->net_salary); // 3.000.000 + 400.000 - 50.000

        $j = JournalEntry::where('reference_type', Payroll::class)->where('reference_id', $p->id)->first();
        $this->assertNotNull($j);
        $j->load('lines');
        $this->assertEquals($j->lines->sum('debit'), $j->lines->sum('credit'));
        $this->assertEquals(3400000, $j->lines->sum('debit')); // gaji + bonus

        // Slip (data tersimpan) memuat bonus, dan preview periode lunas mengembalikan bonus tersimpan.
        $this->assertEquals(400000, $this->getJson("/api/payrolls?employee_id={$this->employee->id}&month=2026-11")->json('0.bonus'));
        $this->assertEquals(400000, $this->getJson("/api/payrolls/preview?employee_id={$this->employee->id}&month=2026-11")->json('bonus'));
    }

    public function test_default_bonus_zero_and_negative_rejected(): void
    {
        $this->postJson('/api/payrolls', ['employee_id' => $this->employee->id, 'month' => '2026-11', 'bonus' => -1])->assertStatus(422);
        $this->postJson('/api/payrolls', ['employee_id' => $this->employee->id, 'month' => '2026-11'])->assertCreated();
        $this->assertEquals(0, Payroll::first()->bonus);
    }

    public function test_slip_markup_has_bonus_row_and_input(): void
    {
        $html = file_get_contents(resource_path('views/admin/employee.blade.php'));
        $this->assertStringContainsString('id="payroll-bonus"', $html);
        $this->assertStringContainsString('id="modal-bonus-row"', $html);
        $this->assertStringNotContainsString('Budi', file_get_contents(resource_path('views/choose-role.blade.php')));
    }
}
