<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Kasbon;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K96c: kasbon ubah/hapus/lunas, hapus/ubah utang pegawai, kalender kasbon + tanggal gajian. tests/ digitignore: git add -f. */
class K96cKepegawaianTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kasir;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);
        $this->employee = Employee::create([
            'name' => 'Montir K96c', 'position' => 'Mekanik',
            'base_salary' => 3000000, 'commission_percent' => 0, 'is_active' => true,
        ]);
    }

    private function net(string $code): float
    {
        $id = ChartOfAccount::where('code', $code)->whereNull('entity_id')->value('id');

        return (float) JournalLine::where('account_id', $id)->sum('debit') - (float) JournalLine::where('account_id', $id)->sum('credit');
    }

    private function approvedKasbon(float $amount = 500000): Kasbon
    {
        $k = Kasbon::create(['employee_id' => $this->employee->id, 'amount' => $amount, 'reason' => 'Uang makan', 'status' => 'pending', 'requested_by' => $this->kasir->id]);
        $this->actingAs($this->admin)->postJson("/api/kasbons/{$k->id}/approve")->assertOk();

        return $k->fresh();
    }

    private function assertAllEntriesBalanced(): void
    {
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEquals(round($e->lines->sum('debit'), 2), round($e->lines->sum('credit'), 2), "Jurnal {$e->id} tidak seimbang");
        }
    }

    public function test_edit_approved_kasbon_amount_reverses_and_reposts_journal(): void
    {
        $k = $this->approvedKasbon(500000);
        $this->assertEquals(500000, $this->net('1-1230'));

        $this->actingAs($this->admin)->putJson("/api/kasbons/{$k->id}", ['amount' => 300000, 'reason' => 'Dikoreksi'])->assertOk();

        $this->assertEquals(300000, $k->fresh()->amount);
        $this->assertEquals(300000, $this->net('1-1230'));
        $this->assertEquals(-300000, $this->net('1-1110'));
        $this->assertEquals(1, JournalEntry::where('reference_type', Kasbon::class)->where('reference_id', $k->id)->count());
        $this->assertAllEntriesBalanced();
    }

    public function test_edit_amount_blocked_after_paid_or_lunas(): void
    {
        foreach (['paid', 'lunas'] as $status) {
            $k = Kasbon::create(['employee_id' => $this->employee->id, 'amount' => 100000, 'status' => $status]);
            $this->actingAs($this->admin)->putJson("/api/kasbons/{$k->id}", ['amount' => 200000])->assertStatus(400);
            $this->assertEquals(100000, $k->fresh()->amount);
        }
    }

    public function test_delete_approved_kasbon_reverses_journal_with_no_orphan(): void
    {
        $k = $this->approvedKasbon(500000);

        $this->actingAs($this->admin)->deleteJson("/api/kasbons/{$k->id}")->assertOk();

        $this->assertNull(Kasbon::find($k->id));
        $this->assertEquals(0, $this->net('1-1230'));
        $this->assertEquals(0, $this->net('1-1110'));
        $this->assertEquals(0, JournalEntry::where('reference_type', Kasbon::class)->where('reference_id', $k->id)->count());
        $this->assertAllEntriesBalanced();
    }

    public function test_delete_blocked_after_payroll_deduction_and_after_lunas(): void
    {
        $k = $this->approvedKasbon(500000);
        $this->actingAs($this->admin)->postJson('/api/payrolls', ['employee_id' => $this->employee->id, 'month' => '2026-09'])->assertCreated();
        $this->assertEquals('paid', $k->fresh()->status);
        $this->actingAs($this->admin)->deleteJson("/api/kasbons/{$k->id}")->assertStatus(422);
        $this->assertNotNull(Kasbon::find($k->id));

        $l = Kasbon::create(['employee_id' => $this->employee->id, 'amount' => 100000, 'status' => 'lunas']);
        $this->actingAs($this->admin)->deleteJson("/api/kasbons/{$l->id}")->assertStatus(422);
    }

    public function test_kasir_may_delete_pending_but_not_approved(): void
    {
        $pending = Kasbon::create(['employee_id' => $this->employee->id, 'amount' => 100000, 'status' => 'pending']);
        $this->actingAs($this->kasir)->deleteJson("/api/kasbons/{$pending->id}")->assertOk();

        $k = $this->approvedKasbon();
        $this->actingAs($this->kasir)->deleteJson("/api/kasbons/{$k->id}")->assertStatus(403);
        $this->assertNotNull(Kasbon::find($k->id));
    }

    public function test_lunas_posts_dr_cash_cr_piutang_and_skips_next_payroll(): void
    {
        $k = $this->approvedKasbon(500000);

        $this->actingAs($this->admin)->postJson("/api/kasbons/{$k->id}/lunas", ['paid_date' => '2026-09-10', 'account_code' => '1-1120'])->assertOk();

        $k = $k->fresh();
        $this->assertEquals('lunas', $k->status);
        $this->assertEquals('2026-09-10', $k->repaid_at->format('Y-m-d'));
        $this->assertEquals(0, $this->net('1-1230'));
        $this->assertEquals(500000, $this->net('1-1120'));
        $lunasEntry = JournalEntry::where('reference_type', 'kasbon_lunas')->where('reference_id', $k->id)->first();
        $this->assertEquals(JournalEntry::where('reference_type', Kasbon::class)->where('reference_id', $k->id)->value('entity_id'), $lunasEntry->entity_id);

        $res = $this->actingAs($this->admin)->postJson('/api/payrolls', ['employee_id' => $this->employee->id, 'month' => '2026-09'])->assertCreated();
        $this->assertEquals(0, $res->json('data.kasbon_deduction'));
        $this->assertEquals(3000000, $res->json('data.net_salary'));
        $this->assertEquals('lunas', $k->fresh()->status);
        $this->assertAllEntriesBalanced();
    }

    public function test_lunas_rejects_non_approved_non_cash_account_and_kasir(): void
    {
        $pending = Kasbon::create(['employee_id' => $this->employee->id, 'amount' => 100000, 'status' => 'pending']);
        $this->actingAs($this->admin)->postJson("/api/kasbons/{$pending->id}/lunas", ['paid_date' => '2026-09-10', 'account_code' => '1-1110'])->assertStatus(422);

        $k = $this->approvedKasbon();
        $this->actingAs($this->admin)->postJson("/api/kasbons/{$k->id}/lunas", ['paid_date' => '2026-09-10', 'account_code' => '6-3001'])->assertStatus(422);
        $this->actingAs($this->kasir)->postJson("/api/kasbons/{$k->id}/lunas", ['paid_date' => '2026-09-10', 'account_code' => '1-1110'])->assertStatus(403);
        $this->assertEquals('approved', $k->fresh()->status);
    }

    private function makeDebt(): Debt
    {
        $id = $this->actingAs($this->admin)->postJson('/api/debts', [
            'employee_id' => $this->employee->id, 'total_amount' => 1200000, 'installment_count' => 12, 'start_date' => '2026-12-01',
        ])->assertCreated()->json('id');

        return Debt::find($id);
    }

    public function test_delete_debt_without_paid_installment_reverses_journal(): void
    {
        $d = $this->makeDebt();
        $this->assertEquals(1200000, $this->net('1-1230'));

        $this->actingAs($this->admin)->deleteJson("/api/debts/{$d->id}")->assertOk();

        $this->assertNull(Debt::find($d->id));
        $this->assertEquals(0, DebtInstallment::where('debt_id', $d->id)->count());
        $this->assertEquals(0, $this->net('1-1230'));
        $this->assertEquals(0, JournalEntry::where('reference_type', Debt::class)->where('reference_id', $d->id)->count());
        $this->assertAllEntriesBalanced();
    }

    public function test_delete_debt_blocked_after_installment_paid(): void
    {
        $d = $this->makeDebt();
        $this->actingAs($this->admin)->postJson('/api/payrolls', ['employee_id' => $this->employee->id, 'month' => '2026-12'])->assertCreated();
        $this->assertEquals(1, $d->installments()->where('status', 'paid')->count());

        $res = $this->actingAs($this->admin)->deleteJson("/api/debts/{$d->id}");

        $res->assertStatus(422);
        $this->assertStringContainsString('cicilan ke-1', $res->json('message'));
        $this->assertNotNull(Debt::find($d->id));
    }

    public function test_edit_debt_regenerates_installments_and_journal(): void
    {
        $d = $this->makeDebt();

        $this->actingAs($this->admin)->putJson("/api/debts/{$d->id}", ['total_amount' => 600000, 'installment_count' => 3, 'start_date' => '2026-12-01'])->assertOk();

        $d = $d->fresh();
        $this->assertEquals(600000, $d->total_amount);
        $this->assertEquals(3, $d->installments()->count());
        $this->assertEquals(600000, $this->net('1-1230'));
        $this->assertAllEntriesBalanced();

        $this->actingAs($this->admin)->postJson('/api/payrolls', ['employee_id' => $this->employee->id, 'month' => '2026-12'])->assertCreated();
        $this->actingAs($this->admin)->putJson("/api/debts/{$d->id}", ['total_amount' => 300000])->assertStatus(422);
    }

    public function test_calendar_returns_kasbon_days_and_payday(): void
    {
        $k = $this->approvedKasbon(250000);
        $k->update(['approved_at' => '2026-12-05 10:00:00']);
        Kasbon::create(['employee_id' => $this->employee->id, 'amount' => 70000, 'status' => 'rejected']);

        $res = $this->actingAs($this->admin)->getJson('/api/kasbons/calendar?month=2026-12&employee_id=' . $this->employee->id)->assertOk();

        $this->assertCount(1, $res->json('kasbons'));
        $this->assertEquals('2026-12-05', $res->json('kasbons.0.date'));
        $this->assertEquals(250000, $res->json('kasbons.0.amount'));
        $this->assertEquals('2026-12-31', $res->json('payday')); // belum diatur: akhir bulan

        $this->actingAs($this->admin)->putJson('/api/payroll-payday', ['payroll_day' => 25])->assertOk();
        Setting::flushCache();
        $this->assertEquals('2026-12-25', $this->actingAs($this->admin)->getJson('/api/kasbons/calendar?month=2026-12')->json('payday'));
        $this->assertEquals('2026-02-25', $this->getJson('/api/kasbons/calendar?month=2026-02')->json('payday'));

        $this->actingAs($this->admin)->putJson('/api/payroll-payday', ['payroll_day' => 31]);
        Setting::flushCache();
        $this->assertEquals('2026-02-28', $this->getJson('/api/kasbons/calendar?month=2026-02')->json('payday'));
    }

    public function test_calendar_bulan_pendek_benar_saat_dibuka_tanggal_30(): void
    {
        $k = $this->approvedKasbon(250000);
        $k->update(['approved_at' => '2026-02-10 10:00:00']);
        $this->travelTo('2026-12-30 10:00:00');

        $res = $this->actingAs($this->admin)->getJson('/api/kasbons/calendar?month=2026-02')->assertOk();

        $this->assertEquals('2026-02-28', $res->json('payday'));
        $this->assertSame(['2026-02-10'], array_column($res->json('kasbons'), 'date'));
    }

    /** Panah kalender memakai setMonth(); dari tanggal 29-31 bulan pendek terlewati bila tanggal awalnya bukan 1. */
    public function test_kalender_absensi_berpindah_bulan_dari_tanggal_1_dan_panahnya_tergambar(): void
    {
        foreach (['dashboard-pegawai' => 'pegawaiCurrentMonth', 'admin/employee' => 'attendanceCurrentMonth'] as $view => $var) {
            $isi = file_get_contents(resource_path("views/$view.blade.php"));
            $this->assertStringContainsString("let $var = new Date(new Date().setDate(1));", $isi);
            $this->assertSame(1, preg_match_all("/\\b$var = /", $isi), "$var hanya diisi sekali di $view");
        }

        foreach (['admin/employee' => 'calendar', 'dashboard-pegawai' => 'pegawai-cal'] as $view => $id) {
            $isi = file_get_contents(resource_path("views/$view.blade.php"));
            foreach (['prev', 'next'] as $arah) {
                $this->assertMatchesRegularExpression('/id="' . $id . '-' . $arah . '"[^>]*>\s*<svg[^>]*stroke="currentColor"[^>]*>\s*<path /', $isi, "$view $arah");
            }
        }
    }

    public function test_pegawai_calendar_only_sees_own_kasbon(): void
    {
        $other = Employee::create(['name' => 'Lain', 'position' => 'Kasir', 'base_salary' => 2000000, 'commission_percent' => 0, 'is_active' => true]);
        $pegawai = User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id]);
        $this->employee->update(['user_id' => $pegawai->id]);
        Kasbon::create(['employee_id' => $this->employee->id, 'amount' => 100000, 'status' => 'pending']);
        Kasbon::create(['employee_id' => $other->id, 'amount' => 900000, 'status' => 'pending']);

        $res = $this->actingAs($pegawai)->getJson('/api/kasbons/calendar?month=' . now()->format('Y-m') . '&employee_id=' . $other->id)->assertOk();

        $this->assertCount(1, $res->json('kasbons'));
        $this->assertEquals(100000, $res->json('kasbons.0.amount'));
    }
}
