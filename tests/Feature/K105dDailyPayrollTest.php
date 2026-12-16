<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Kasbon;
use App\Models\Payroll;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\AttendancePayService;
use Carbon\Carbon;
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
        // Hari baru setelah tanggal gajian kini diizinkan (masuk ke siklus gaji berikutnya)
        $this->absen($this->harian, '2026-11-04')->assertOk();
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

    public function test_badeng_mid_month_payday_unlocks_next_day_bulk_attendance_and_second_pay_counts_only_new_days(): void
    {
        $farid = Employee::create([
            'name' => 'Farid', 'position' => 'Mekanik Biasa', 'base_salary' => 0, 'commission_percent' => 0, 'is_active' => true,
            'salary_scheme' => 'harian', 'daily_rate' => 100000, 'sunday_rate' => 130000, 'meal_allowance' => 15000,
        ]);

        // 2026-12-01 (Selasa) & 2026-12-15 (Selasa): hadir, 1 hari ambil makan
        $this->postJson('/api/attendances/bulk', [
            'date' => '2026-12-01',
            'records' => [
                ['employee_id' => $this->harian->id, 'status' => 'Hadir', 'meal_taken' => true],
                ['employee_id' => $farid->id, 'status' => 'Hadir', 'meal_taken' => false],
            ],
        ])->assertOk();
        $this->postJson('/api/attendances/bulk', [
            'date' => '2026-12-15',
            'records' => [
                ['employee_id' => $this->harian->id, 'status' => 'Hadir', 'meal_taken' => false],
                ['employee_id' => $farid->id, 'status' => 'Hadir', 'meal_taken' => false],
            ],
        ])->assertOk();

        // Bayar gaji pertama Badeng s.d. 15 Des 2026
        $pay1Res = $this->postJson('/api/payrolls', [
            'employee_id' => $this->harian->id,
            'cutoff_date' => '2026-12-15',
        ])->assertCreated();
        $pay1 = Payroll::findOrFail($pay1Res->json('data.id'));
        $this->assertEquals(200000, (float) $pay1->base_salary);
        $this->assertEquals(15000, (float) $pay1->meal_deduction);
        $this->assertEquals(185000, (float) $pay1->net_salary);
        $this->assertEquals('2026-12-01', $pay1->period_start->format('Y-m-d'));
        $this->assertEquals('2026-12-15', $pay1->period_end->format('Y-m-d'));

        // Keesokan harinya (16 Des): absen seluruh staf termasuk Badeng harus berhasil (tidak lagi diblokir!)
        $this->postJson('/api/attendances/bulk', [
            'date' => '2026-12-16',
            'records' => [
                ['employee_id' => $this->harian->id, 'status' => 'Hadir', 'meal_taken' => true],
                ['employee_id' => $farid->id, 'status' => 'Hadir', 'meal_taken' => false],
            ],
        ])->assertOk();

        // Edit/hapus absensi 1 Des milik Badeng (yang sudah masuk slip #1) tetap ditolak 422
        $dec1 = Attendance::where('employee_id', $this->harian->id)->whereDate('date', '2026-12-01')->first();
        $this->putJson("/api/attendances/{$dec1->id}", ['status' => 'Izin'])->assertStatus(422);
        $this->deleteJson("/api/attendances/{$dec1->id}")->assertStatus(422);

        // Simpan ulang bulk tanggal 15 Des tanpa mengubah Badeng, hanya mengubah Farid -> tetap OK
        $this->postJson('/api/attendances/bulk', [
            'date' => '2026-12-15',
            'records' => [
                ['employee_id' => $this->harian->id, 'status' => 'Hadir', 'meal_taken' => false],
                ['employee_id' => $farid->id, 'status' => 'Sakit'],
            ],
        ])->assertOk();

        // Tambah hadir Badeng 2026-12-30 (Rabu)
        $this->absen($this->harian, '2026-12-30', 'Hadir', ['meal_taken' => false])->assertOk();

        // Preview & bayar gaji kedua di bulan yang sama (30 Des): hanya hitung 16 & 30 Des
        $preview2 = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&cutoff_date=2026-12-30")->assertOk();
        $this->assertEquals(200000, $preview2->json('base_salary'));
        $this->assertEquals(15000, $preview2->json('meal_deduction'));
        $this->assertEquals(185000, $preview2->json('net_salary'));
        $this->assertEquals('2026-12-16', $preview2->json('period_start'));
        $this->assertEquals('2026-12-30', $preview2->json('period_end'));
        $this->assertEquals(2, $preview2->json('daily_breakdown.unpaid_hadir_days'));

        $this->postJson('/api/payrolls', [
            'employee_id' => $this->harian->id,
            'cutoff_date' => '2026-12-30',
        ])->assertCreated();

        $this->assertEquals(2, Payroll::where('employee_id', $this->harian->id)->where('period_month', '2026-12')->count());
        $this->assertEquals(0, $this->net('1-1230')); // seluruh piutang uang makan lunas tepat nol
    }

    public function test_cross_month_rolling_cycle_sums_december_and_january_unpaid_days(): void
    {
        $this->absen($this->harian, '2026-12-10')->assertOk();
        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])->assertCreated();

        // Hari kerja lintas bulan: 16, 17, 30 Des + 2, 15 Jan (semua Sen-Sab, 5 hari x 100.000)
        foreach (['2026-12-16', '2026-12-17', '2026-12-30', '2027-01-02', '2027-01-15'] as $d) {
            $this->absen($this->harian, $d)->assertOk();
        }

        $preview = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&cutoff_date=2027-01-15")->assertOk();
        $this->assertEquals(500000, $preview->json('base_salary'));
        $this->assertEquals('2026-12-16', $preview->json('period_start'));
        $this->assertEquals('2027-01-15', $preview->json('period_end'));
        $this->assertEquals(5, $preview->json('daily_breakdown.weekday_days'));

        $pay = $this->postJson('/api/payrolls', [
            'employee_id' => $this->harian->id,
            'cutoff_date' => '2027-01-15',
        ])->assertCreated();

        $this->assertEquals('2027-01', $pay->json('data.period_month'));
        $this->assertEquals('2026-12-16', $pay->json('data.period_start'));
        $this->assertEquals('2027-01-15', $pay->json('data.period_end'));
        $this->assertEquals(0, Attendance::where('employee_id', $this->harian->id)->whereNull('payroll_id')->count());
    }

    public function test_non_synchronized_paydays_between_mechanics_do_not_interfere(): void
    {
        $farid = Employee::create([
            'name' => 'Farid', 'position' => 'Mekanik', 'base_salary' => 0, 'commission_percent' => 0, 'is_active' => true,
            'salary_scheme' => 'harian', 'daily_rate' => 100000, 'sunday_rate' => 130000, 'meal_allowance' => 15000,
        ]);

        foreach (['2026-12-05', '2026-12-10'] as $d) {
            $this->absen($this->harian, $d)->assertOk();
            $this->absen($farid, $d)->assertOk();
        }

        // Hanya Badeng yang gajian tgl 15 Des
        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])->assertCreated();

        $this->absen($this->harian, '2026-12-18')->assertOk();
        $this->absen($farid, '2026-12-18')->assertOk();

        $pBadeng = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&cutoff_date=2026-12-20")->assertOk();
        $pFarid = $this->getJson("/api/payrolls/preview?employee_id={$farid->id}&cutoff_date=2026-12-20")->assertOk();

        $this->assertEquals(100000, $pBadeng->json('base_salary'));
        $this->assertEquals(300000, $pFarid->json('base_salary'));
    }

    public function test_morning_payday_before_same_day_attendance_allows_recording_later_same_day(): void
    {
        $this->absen($this->harian, '2026-12-14')->assertOk();
        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])->assertCreated();

        // Gajian dibayar tanggal 15 pagi sebelum kasir mengabsen tanggal 15 -> siang tetap bisa diabsen dan masuk siklus berikutnya
        $this->absen($this->harian, '2026-12-15')->assertOk();

        $preview = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&cutoff_date=2026-12-20")->assertOk();
        $this->assertEquals(100000, $preview->json('base_salary'));
        $this->assertEquals('2026-12-15', $preview->json('period_start'));
    }

    public function test_past_cutoff_date_leaves_newer_attendance_unpaid_and_editable(): void
    {
        $this->absen($this->harian, '2026-12-14')->assertOk();
        $this->absen($this->harian, '2026-12-15')->assertOk();
        $this->absen($this->harian, '2026-12-16')->assertOk();

        $pay = $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])->assertCreated();
        $this->assertEquals(200000, $pay->json('data.base_salary'));

        // 15 Des terkunci, 16 Des tetap bisa diubah dan dihitung pada gaji berikutnya
        $att15 = Attendance::where('employee_id', $this->harian->id)->whereDate('date', '2026-12-15')->first();
        $att16 = Attendance::where('employee_id', $this->harian->id)->whereDate('date', '2026-12-16')->first();
        $this->assertNotNull($att15->payroll_id);
        $this->assertNull($att16->payroll_id);

        $this->putJson("/api/attendances/{$att15->id}", ['status' => 'Alfa'])->assertStatus(422);
        $this->putJson("/api/attendances/{$att16->id}", ['status' => 'Hadir', 'meal_taken' => true])->assertOk();

        $next = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&cutoff_date=2026-12-20")->assertOk();
        $this->assertEquals(100000, $next->json('base_salary'));
        $this->assertEquals(15000, $next->json('meal_deduction'));
    }

    public function test_sunday_tunai_settled_in_first_cycle_is_locked_and_not_repeated_in_second_cycle(): void
    {
        // 2026-12-06 adalah Minggu
        $this->absen($this->harian, '2026-12-06', 'Hadir', ['sunday_pay_mode' => 'tunai'])->assertOk();
        $this->absen($this->harian, '2026-12-07')->assertOk();

        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])->assertCreated();

        $sunAtt = Attendance::where('employee_id', $this->harian->id)->whereDate('date', '2026-12-06')->first();
        $this->assertNotNull($sunAtt->payroll_id);
        $this->putJson("/api/attendances/{$sunAtt->id}", ['sunday_pay_mode' => 'rekap'])->assertStatus(422);

        $this->absen($this->harian, '2026-12-16')->assertOk();
        $preview2 = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&cutoff_date=2026-12-30")->assertOk();
        $this->assertEquals(0, $preview2->json('daily_breakdown.sunday_tunai_days'));
        $this->assertEquals(100000, $preview2->json('base_salary'));
    }

    public function test_harian_commission_uses_rolling_window_without_double_pay_or_loss(): void
    {
        $this->harian->update(['commission_percent' => 10]);
        $customer = Customer::create(['name' => 'Pelanggan Test']);

        $makeSale = function (string $inv, float $fee, string $at) use ($customer) {
            $s = Sale::create([
                'invoice_number' => $inv,
                'customer_id'    => $customer->id,
                'cashier_id'     => auth()->id(),
                'mechanic_id'    => $this->harian->id,
                'mode'           => 'install',
                'subtotal'       => 100000,
                'service_fee'    => $fee,
                'status'         => 'completed',
                'payment_method' => 'cash',
                'cash_received'  => 100000 + $fee,
                'change_amount'  => 0,
                'tax_mode'       => 'exclude',
                'tax_amount'     => 0,
                'grand_total'    => 100000 + $fee,
            ]);
            $s->created_at = Carbon::parse($at);
            $s->save();
        };

        $this->absen($this->harian, '2026-12-10')->assertOk();
        $makeSale('INV-DEC-10', 100000, '2026-12-10 11:00:00'); // komisi 10.000

        $pay1 = $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])->assertCreated();
        $this->assertEquals(10000, (float) $pay1->json('data.commission_amount'));

        // Lintas bulan: servis 18 Des + 5 Jan
        $this->absen($this->harian, '2026-12-18')->assertOk();
        $this->absen($this->harian, '2027-01-05')->assertOk();
        $makeSale('INV-DEC-18', 200000, '2026-12-18 14:00:00'); // komisi 20.000
        $makeSale('INV-JAN-05', 300000, '2027-01-05 15:00:00'); // komisi 30.000

        $pay2 = $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2027-01-15'])->assertCreated();
        $this->assertEquals(50000, (float) $pay2->json('data.commission_amount')); // 20.000 + 30.000, bukan INV-DEC-10
    }

    public function test_kasbon_and_debt_installment_not_double_deducted_across_two_payrolls_in_same_month(): void
    {
        $this->absen($this->harian, '2026-12-10')->assertOk();
        Kasbon::create(['employee_id' => $this->harian->id, 'amount' => 30000, 'status' => 'approved', 'reason' => 'Kasbon 1']);
        $debt = Debt::create([
            'employee_id' => $this->harian->id, 'total_amount' => 100000, 'remaining_amount' => 100000,
            'installment_count' => 2, 'installment_amount' => 50000, 'start_date' => '2026-12-01', 'status' => 'active',
        ]);
        DebtInstallment::create(['debt_id' => $debt->id, 'installment_number' => 1, 'amount' => 50000, 'due_date' => '2026-12-01', 'status' => 'pending']);
        DebtInstallment::create(['debt_id' => $debt->id, 'installment_number' => 2, 'amount' => 50000, 'due_date' => '2027-01-01', 'status' => 'pending']);

        $pay1 = $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])->assertCreated();
        $this->assertEquals(30000, (float) $pay1->json('data.kasbon_deduction'));
        $this->assertEquals(50000, (float) $pay1->json('data.debt_deduction'));
        $this->assertEquals(20000, (float) $pay1->json('data.net_salary'));

        // Siklus kedua di bulan Desember (2026-12-21 Senin) + kasbon baru
        $this->absen($this->harian, '2026-12-21')->assertOk();
        Kasbon::create(['employee_id' => $this->harian->id, 'amount' => 25000, 'status' => 'approved', 'reason' => 'Kasbon 2']);

        $pay2 = $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-30'])->assertCreated();
        $this->assertEquals(25000, (float) $pay2->json('data.kasbon_deduction'));
        $this->assertEquals(0, (float) $pay2->json('data.debt_deduction')); // cicilan Des tidak dipotong dua kali
        $this->assertEquals(75000, (float) $pay2->json('data.net_salary'));
    }

    public function test_paying_harian_with_zero_unpaid_work_is_rejected_422_unless_bonus_given(): void
    {
        $this->absen($this->harian, '2026-12-10')->assertOk();
        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])->assertCreated();

        // Tanpa hari masuk baru / komisi / bonus -> harus ditolak 422 (cegah double-pay Rp 0)
        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-20'])
            ->assertStatus(422);

        // Dengan bonus eksplisit -> diizinkan
        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-20', 'bonus' => 50000])
            ->assertCreated();
    }

    public function test_deductions_exceeding_gross_returns_422_and_rolls_back_locks(): void
    {
        $this->absen($this->harian, '2026-12-10')->assertOk();
        $kasbon = Kasbon::create(['employee_id' => $this->harian->id, 'amount' => 500000, 'status' => 'approved', 'reason' => 'Besar']);

        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])
            ->assertStatus(422);

        $this->assertEquals(0, Payroll::where('employee_id', $this->harian->id)->count());
        $this->assertNull(Attendance::where('employee_id', $this->harian->id)->first()->payroll_id);
        $this->assertEquals('approved', $kasbon->fresh()->status);
    }

    public function test_inactive_harian_employee_cannot_be_paid_for_future_cutoff_date(): void
    {
        $past = now()->subDays(2)->toDateString();
        $this->absen($this->harian, $past)->assertOk();
        $this->putJson("/api/employees/{$this->harian->id}", ['is_active' => false])->assertOk();

        // Tanggal depan ditolak
        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => now()->addDays(5)->toDateString()])
            ->assertStatus(422);

        // Gaji terakhir s.d. hari ini tetap diizinkan
        $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => now()->toDateString()])
            ->assertCreated();
    }

    public function test_bulanan_employee_still_blocked_from_duplicate_month_payroll_409(): void
    {
        $bulanan = Employee::create([
            'name' => 'Bulanan Tetap', 'position' => 'Kasir', 'base_salary' => 3000000, 'commission_percent' => 0, 'is_active' => true,
        ]);

        $this->postJson('/api/payrolls', ['employee_id' => $bulanan->id, 'month' => '2026-12'])->assertCreated();
        $this->postJson('/api/payrolls', ['employee_id' => $bulanan->id, 'month' => '2026-12'])->assertStatus(409);
        $this->getJson("/api/payrolls/preview?employee_id={$bulanan->id}&month=2026-12")
            ->assertOk()
            ->assertJsonPath('already_paid', true);
    }

    public function test_backfill_legacy_payrolls_links_existing_attendances_and_unlocks_next_day(): void
    {
        $a1 = Attendance::create(['employee_id' => $this->harian->id, 'date' => '2026-12-01', 'status' => 'Hadir', 'day_rate' => 100000]);
        $a15 = Attendance::create(['employee_id' => $this->harian->id, 'date' => '2026-12-15', 'status' => 'Hadir', 'day_rate' => 100000]);

        $legacy = Payroll::create([
            'employee_id'       => $this->harian->id,
            'period_month'      => '2026-12',
            'base_salary'       => 200000,
            'commission_amount' => 0,
            'kasbon_deduction'  => 0,
            'debt_deduction'    => 0,
            'meal_deduction'    => 0,
            'net_salary'        => 200000,
            'status'            => 'paid',
            'paid_at'           => '2026-12-15 10:00:00',
        ]);

        AttendancePayService::backfillLegacyPayrolls();

        $this->assertEquals($legacy->id, $a1->fresh()->payroll_id);
        $this->assertEquals($legacy->id, $a15->fresh()->payroll_id);
        $this->assertEquals('2026-12-01', $legacy->fresh()->period_start->format('Y-m-d'));
        $this->assertEquals('2026-12-15', $legacy->fresh()->period_end->format('Y-m-d'));

        // Setelah backfill, absensi tanggal 16 Des langsung berhasil dan tidak menghitung ulang tgl 1 & 15
        $this->absen($this->harian, '2026-12-16')->assertOk();
        $preview = $this->getJson("/api/payrolls/preview?employee_id={$this->harian->id}&cutoff_date=2026-12-20")->assertOk();
        $this->assertEquals(100000, $preview->json('base_salary'));
        $this->assertEquals(1, $preview->json('daily_breakdown.unpaid_hadir_days'));
    }

    public function test_timeline_returns_multiple_payrolls_in_same_month_with_distinct_ids_and_periods(): void
    {
        $this->absen($this->harian, '2026-12-10')->assertOk();
        $p1 = $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-15'])->assertCreated()->json('data');

        $this->absen($this->harian, '2026-12-20')->assertOk();
        $p2 = $this->postJson('/api/payrolls', ['employee_id' => $this->harian->id, 'cutoff_date' => '2026-12-30'])->assertCreated()->json('data');

        $timeline = $this->getJson("/api/employees/{$this->harian->id}/timeline")->assertOk()->json('timeline');
        $payrolls = array_values(array_filter($timeline, fn ($i) => $i['type'] === 'payroll'));

        $this->assertCount(2, $payrolls);
        $this->assertEquals([$p2['id'], $p1['id']], array_column($payrolls, 'id'));
        $this->assertEquals('2026-12-20', $payrolls[0]['period_start']);
        $this->assertEquals('2026-12-10', $payrolls[1]['period_start']);

        // Masing-masing slip dapat diambil tepat lewat /api/payrolls/{id}
        $this->getJson("/api/payrolls/{$p1['id']}")->assertOk()->assertJsonPath('period_end', '2026-12-10');
        $this->getJson("/api/payrolls/{$p2['id']}")->assertOk()->assertJsonPath('period_end', '2026-12-20');
    }
}
