<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payroll;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K105d: skema gaji harian. Nov 2026: 1 dan 8 = Minggu; 2, 3, 4 = Senin, Selasa, Rabu.
 */
class K105dDailyPayrollTest extends TestCase
{
    use RefreshDatabase;

    protected Employee $harian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]));
        $this->harian = Employee::create([
            'name' => 'Harian Satu', 'position' => 'Mekanik', 'base_salary' => 0, 'commission_percent' => 0, 'is_active' => true,
            'salary_scheme' => 'harian', 'daily_rate' => 100000, 'sunday_rate' => 130000, 'meal_allowance' => 15000,
        ]);
    }

    private function absen(Employee $e, string $date, string $status = 'Hadir', array $extra = [])
    {
        return $this->postJson('/api/attendances/bulk', [
            'date' => $date,
            'records' => [['employee_id' => $e->id, 'status' => $status] + $extra],
        ]);
    }

    /** Saldo bersih debit - kredit satu akun dari semua jurnal (pembalik ikut dihitung). */
    private function net(string $code): float
    {
        $id = \App\Models\ChartOfAccount::where('code', $code)->whereNull('entity_id')->value('id');

        return (float) JournalLine::where('account_id', $id)->sum('debit') - (float) JournalLine::where('account_id', $id)->sum('credit');
    }

    private function live(string $ref, int $id): ?JournalEntry
    {
        return JournalEntry::with('lines')->where('reference_type', $ref)->where('reference_id', $id)->first();
    }

    public function test_hadir_snapshots_rate_and_keeps_it_when_rate_changes(): void
    {
        $this->absen($this->harian, '2026-11-02')->assertOk();
        $this->absen($this->harian, '2026-11-01')->assertOk();
        $this->assertEquals(100000, Attendance::whereDate('date', '2026-11-02')->first()->day_rate);
        $this->assertEquals(130000, Attendance::whereDate('date', '2026-11-01')->first()->day_rate);

        $this->harian->update(['daily_rate' => 120000]);
        $this->absen($this->harian, '2026-11-02')->assertOk(); // simpan ulang: snapshot lama tetap
        $this->assertEquals(100000, Attendance::whereDate('date', '2026-11-02')->first()->day_rate);
        $this->absen($this->harian, '2026-11-03')->assertOk(); // hari baru memakai tarif baru
        $this->assertEquals(120000, Attendance::whereDate('date', '2026-11-03')->first()->day_rate);
    }

    public function test_sunday_tunai_posts_cash_journal_and_is_excluded_from_payroll(): void
    {
        $this->absen($this->harian, '2026-11-02')->assertOk();
        $this->absen($this->harian, '2026-11-01', 'Hadir', ['sunday_pay_mode' => 'tunai'])->assertOk();

        $att = Attendance::whereDate('date', '2026-11-01')->first();
        $j = $this->live(\App\Services\AttendancePayService::REF_SUNDAY, $att->id);
        $this->assertNotNull($j);
        $this->assertEquals(130000, $j->lines->sum('debit'));
        $this->assertEquals(130000, $j->lines->sum('credit'));
        $this->assertEquals(130000, $this->net('6-3001'));

        $p = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&month=2026-11")->assertOk();
        $this->assertEquals(100000, $p->json('base_salary'));
        $this->assertEquals(100000, $p->json('net_salary'));
        $this->assertEquals(1, $p->json('daily_breakdown.sunday_tunai_days'));
        $this->assertEquals(130000, $p->json('daily_breakdown.sunday_tunai_amount'));
    }

    public function test_sunday_rekap_is_included_and_default_without_journal(): void
    {
        $this->absen($this->harian, '2026-11-01')->assertOk(); // default rekap
        $this->absen($this->harian, '2026-11-08', 'Hadir', ['sunday_pay_mode' => 'rekap'])->assertOk();
        $this->absen($this->harian, '2026-11-02')->assertOk();
        $this->assertEquals(0, JournalEntry::where('reference_type', \App\Services\AttendancePayService::REF_SUNDAY)->count());

        $p = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&month=2026-11")->assertOk();
        $this->assertEquals(360000, $p->json('base_salary')); // 100.000 + 2 x 130.000
        $this->assertEquals(2, $p->json('daily_breakdown.sunday_rekap_days'));
        $this->assertEquals(1, $p->json('daily_breakdown.weekday_days'));
    }

    public function test_meal_becomes_receivable_then_is_deducted_and_cleared_at_payroll(): void
    {
        $this->absen($this->harian, '2026-11-02', 'Hadir', ['meal_taken' => true])->assertOk();
        $this->absen($this->harian, '2026-11-03', 'Hadir', ['meal_taken' => false])->assertOk();
        $this->absen($this->harian, '2026-11-04', 'Hadir', ['meal_taken' => true])->assertOk();

        $att = Attendance::whereDate('date', '2026-11-02')->first();
        $this->assertEquals(15000, $att->meal_amount);
        $j = $this->live(\App\Services\AttendancePayService::REF_MEAL, $att->id);
        $this->assertEquals(15000, $j->lines->sum('debit'));
        $this->assertEquals(30000, $this->net('1-1230')); // piutang karyawan dari 2 hari makan

        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'month' => '2026-11'])->assertCreated();
        $pay = Payroll::first();
        $this->assertEquals(300000, $pay->base_salary);
        $this->assertEquals(30000, $pay->meal_deduction);
        $this->assertEquals(270000, $pay->net_salary);
        $this->assertEquals(3, $pay->daily_breakdown['weekday_days']);

        $pj = $this->live(Payroll::class, $pay->id);
        $this->assertEquals($pj->lines->sum('debit'), $pj->lines->sum('credit'));
        $this->assertEquals(0, $this->net('1-1230')); // piutang uang makan lunas lewat potongan gaji
    }

    public function test_no_meal_taken_means_zero_deduction(): void
    {
        $this->absen($this->harian, '2026-11-02')->assertOk();
        $p = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&month=2026-11")->assertOk();
        $this->assertEquals(0, $p->json('meal_deduction'));
        $this->assertEquals(100000, $p->json('net_salary'));
    }

    public function test_editing_attendance_reverses_and_reposts_exactly(): void
    {
        $this->absen($this->harian, '2026-11-01', 'Hadir', ['sunday_pay_mode' => 'tunai', 'meal_taken' => true])->assertOk();
        $this->assertEquals(130000, $this->net('6-3001'));
        $this->assertEquals(15000, $this->net('1-1230'));

        // tunai -> rekap dan lepas centang makan: kedua jurnal terbalik, buku kembali nol
        $this->absen($this->harian, '2026-11-01', 'Hadir', ['sunday_pay_mode' => 'rekap', 'meal_taken' => false])->assertOk();
        $this->assertEquals(0, $this->net('6-3001'));
        $this->assertEquals(0, $this->net('1-1230'));
        $att = Attendance::first();
        $this->assertNull($this->live(\App\Services\AttendancePayService::REF_SUNDAY, $att->id));

        // rekap -> tunai lagi: terposting ulang dengan referensi yang sama
        $this->absen($this->harian, '2026-11-01', 'Hadir', ['sunday_pay_mode' => 'tunai'])->assertOk();
        $this->assertEquals(130000, $this->net('6-3001'));

        // status berubah jadi Sakit: semua jurnal dibalik
        $this->putJson("/api/attendances/{$att->id}", ['status' => 'Sakit'])->assertOk();
        $this->assertEquals(0, $this->net('6-3001'));
        $this->assertNull($att->fresh()->day_rate);
    }

    public function test_deleting_attendance_reverses_journals(): void
    {
        $this->absen($this->harian, '2026-11-02', 'Hadir', ['meal_taken' => true])->assertOk();
        $att = Attendance::first();
        $this->deleteJson("/api/attendances/{$att->id}")->assertOk();
        $this->assertEquals(0, $this->net('1-1230'));
        $this->assertEquals(0, Attendance::count());
    }

    public function test_attendance_in_paid_payroll_cannot_be_changed(): void
    {
        $this->absen($this->harian, '2026-11-02', 'Hadir', ['meal_taken' => true])->assertOk();
        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'month' => '2026-11'])->assertCreated();
        $att = Attendance::first();

        $r = $this->putJson("/api/attendances/{$att->id}", ['status' => 'Alfa'])->assertStatus(422);
        $this->assertStringContainsString('sudah dibayar', $r->json('message'));
        $this->deleteJson("/api/attendances/{$att->id}")->assertStatus(422);
        $this->absen($this->harian, '2026-11-02', 'Hadir', ['meal_taken' => false])->assertStatus(422);
        $this->absen($this->harian, '2026-11-04')->assertStatus(422); // hari baru di bulan yang sudah dibayar
        $this->assertEquals('Hadir', $att->fresh()->status);

        // simpan ulang tanpa perubahan (kasir menyimpan seluruh daftar) tidak ditolak
        $this->absen($this->harian, '2026-11-02', 'Hadir', ['meal_taken' => true])->assertOk();
    }

    public function test_bulanan_employee_is_unchanged(): void
    {
        $e = Employee::create(['name' => 'Bulanan', 'position' => 'Kasir', 'base_salary' => 3000000, 'commission_percent' => 0, 'is_active' => true]);
        $this->assertEquals('bulanan', $e->fresh()->salary_scheme);

        $this->absen($e, '2026-11-01', 'Hadir', ['meal_taken' => true, 'sunday_pay_mode' => 'tunai'])->assertOk();
        $att = Attendance::first();
        $this->assertNull($att->day_rate);
        $this->assertEquals(0, JournalEntry::whereIn('reference_type', [\App\Services\AttendancePayService::REF_SUNDAY, \App\Services\AttendancePayService::REF_MEAL])->count());

        $p = $this->getJson("/api/payrolls/preview?employee_id={$e->id}&month=2026-11")->assertOk();
        $this->assertEquals(3000000, $p->json('base_salary'));
        $this->assertNull($p->json('daily_breakdown'));
        $this->assertEquals(0, $p->json('meal_deduction'));
        $this->assertEquals(3000000, $p->json('net_salary'));
    }

    public function test_employee_form_validates_harian_rates(): void
    {
        $this->postJson('/api/employees', ['name' => 'X', 'position' => 'Kasir', 'commission_percent' => 0, 'salary_scheme' => 'harian'])
            ->assertStatus(422);
        $this->postJson('/api/employees', ['name' => 'Y', 'position' => 'Kasir', 'commission_percent' => 0,
            'salary_scheme' => 'harian', 'daily_rate' => 90000, 'sunday_rate' => 120000, 'meal_allowance' => 10000])->assertCreated();
        $this->assertEquals('harian', Employee::where('name', 'Y')->first()->salary_scheme);
    }
}
