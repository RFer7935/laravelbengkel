<?php

namespace Tests\Feature;

use App\Exceptions\PeriodClosedException;
use App\Models\ClosedPeriod;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\JournalService;
use App\Services\ModalAwalService;
use App\Services\OwnerSettlementService;
use App\Services\TutupBukuService;
use Carbon\Carbon;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * K97a: Tutup Buku akhir tahun, kunci periode, Modal Awal otomatis terlama dulu.
 * tests/ di-gitignore: git add -f.
 */
class K97aTutupBukuTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Entity $blm;
    private Entity $saldo;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2028-01-05 10:00:00');
        $this->user = User::factory()->create();
        Auth::login($this->user);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->blm = Entity::where('code', 'BLM')->firstOrFail();
        $this->saldo = Entity::opening();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function postJurnal(Entity $e, string $date, string $dr, string $cr, float $amount, ?string $ref = null)
    {
        return app(JournalService::class)->createEntry([
            'entity_id' => $e->id, 'reference_type' => $ref, 'reference_id' => $ref ? random_int(1, 999999) : null,
            'entry_date' => $date, 'posting_period' => substr($date, 0, 7), 'description' => 'uji', 'created_by' => $this->user->id,
        ], [
            ['account_code' => $dr, 'debit' => $amount, 'credit' => 0, 'sort_order' => 1],
            ['account_code' => $cr, 'debit' => 0, 'credit' => $amount, 'sort_order' => 2],
        ]);
    }

    /** Debit - kredit satu akun pada jurnal satu entitas (opsional rentang tanggal). */
    private function net(string $code, Entity $e, ?string $from = null, ?string $to = null): float
    {
        $q = JournalLine::join('chart_of_accounts as c', 'c.id', '=', 'journal_lines.account_id')
            ->join('journal_entries as j', 'j.id', '=', 'journal_lines.journal_entry_id')
            ->where('c.code', $code)->where('j.entity_id', $e->id)
            ->when($from, fn ($q) => $q->where('j.entry_date', '>=', $from))->when($to, fn ($q) => $q->where('j.entry_date', '<=', $to));

        return round((float) $q->sum('journal_lines.debit') - (float) $q->sum('journal_lines.credit'), 2);
    }

    private function cash(Entity $e): float
    {
        return app(OwnerSettlementService::class)->cash($e->id);
    }

    private function seed2027(): void
    {
        $this->postJurnal($this->blm, '2027-06-10', '1-1110', '4-1100', 100000);   // omzet
        $this->postJurnal($this->blm, '2027-06-10', '5-1300', '1-1110', 40000);    // HPP, kas jadi 60.000
    }

    public function test_close_year_moves_edited_amount_to_new_pool_and_zeroes_pnl(): void
    {
        $this->seed2027();

        $preview = app(TutupBukuService::class)->preview(2027);
        $row = collect($preview['rows'])->firstWhere('code', 'BLM');
        $this->assertSame(100000.0, $row['omzet']);
        $this->assertSame(40000.0, $row['hpp']);
        $this->assertSame(60000.0, $row['laba']);
        $this->assertSame(100000.0, $row['default_transfer']);

        app(TutupBukuService::class)->close(2027, [$this->blm->id => 50000], $this->user->id);

        $pool = Entity::where('code', 'MODAL-2028')->firstOrFail();
        $this->assertSame(Entity::KIND_OPENING, $pool->kind);
        $this->assertSame(2028, (int) $pool->vintage_year);
        $this->assertSame(50000.0, $this->cash($pool));
        $this->assertSame(10000.0, $this->cash($this->blm)); // 60.000 - 50.000
        $this->assertSame(50000.0, $this->net('1-1260', $this->blm));  // piutang ke pool
        $this->assertSame(-50000.0, $this->net('2-1400', $pool));      // utang pool ke pemilik

        // akun laba-rugi 2027 nol, laba masuk Laba Ditahan
        $this->assertSame(0.0, $this->net('4-1100', $this->blm, '2027-01-01', '2027-12-31'));
        $this->assertSame(0.0, $this->net('5-1300', $this->blm, '2027-01-01', '2027-12-31'));
        $this->assertSame(-60000.0, $this->net('3-2000', $this->blm));
        $this->assertTrue(ClosedPeriod::isClosed(2027));
    }

    public function test_posting_in_closed_year_is_refused_and_reopen_allows_it(): void
    {
        $this->seed2027();
        app(TutupBukuService::class)->close(2027, [], $this->user->id);

        try {
            $this->postJurnal($this->blm, '2027-08-01', '1-1110', '4-1100', 1000);
            $this->fail('Seharusnya ditolak');
        } catch (PeriodClosedException $e) {
            $this->assertStringContainsString('Periode 2027 sudah ditutup', $e->getMessage());
        }
        // tahun lain tidak terganggu
        $this->postJurnal($this->blm, '2028-01-06', '1-1110', '4-1100', 1000);

        // menutup dua kali ditolak
        try {
            app(TutupBukuService::class)->close(2027, [], $this->user->id);
            $this->fail('Seharusnya ditolak');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('sudah ditutup', $e->errors()['year'][0]);
        }

        app(TutupBukuService::class)->reopen(2027, $this->user->id);
        $this->assertFalse(ClosedPeriod::isClosed(2027));
        $this->postJurnal($this->blm, '2027-08-01', '1-1110', '4-1100', 1000);
        $this->assertNotNull(ClosedPeriod::where('year', 2027)->first()->reopened_by);
    }

    public function test_cannot_close_a_year_that_has_not_ended(): void
    {
        $this->expectException(ValidationException::class);
        app(TutupBukuService::class)->close(2028, [], $this->user->id);
    }

    public function test_auto_pool_payment_drains_oldest_pool_first_then_next(): void
    {
        $pool28 = Entity::create(['code' => 'MODAL-2028', 'name' => 'MODAL AWAL 2028', 'kind' => Entity::KIND_OPENING, 'vintage_year' => 2028, 'is_active' => true]);
        $this->postJurnal($this->saldo, '2028-01-02', '1-1110', '3-1000', 30000);
        $this->postJurnal($pool28, '2028-01-02', '1-1110', '3-1000', 50000);

        $svc = app(ModalAwalService::class);
        $svc->settle($this->blm, 60000, 'uji_bayar', 1, Carbon::parse('2028-01-05'), 'Bayar uji', '2-1101', '1-1110', $this->user->id);

        $this->assertSame(0.0, $this->cash($this->saldo));      // terlama habis dulu
        $this->assertSame(20000.0, $this->cash($pool28));       // sisa 30.000 diambil dari yang berikutnya
        $this->assertNull(ModalAwalService::takeWarning());
        $this->assertSame(60000.0, $this->net('2-1101', $this->blm));
        $this->assertSame(-60000.0, $this->net('2-1400', $this->blm));
        $this->assertSame(60000.0, JournalEntry::where('reference_type', 'like', 'ic_payer:uji_bayar@%')->get()->sum(fn ($j) => $j->lines->sum('debit')));
    }

    public function test_auto_pool_payment_warns_but_never_blocks_when_short(): void
    {
        $pool28 = Entity::create(['code' => 'MODAL-2028', 'name' => 'MODAL AWAL 2028', 'kind' => Entity::KIND_OPENING, 'vintage_year' => 2028, 'is_active' => true]);
        $this->postJurnal($this->saldo, '2028-01-02', '1-1110', '3-1000', 30000);

        app(ModalAwalService::class)->settle($this->blm, 100000, 'uji_bayar', 2, Carbon::parse('2028-01-05'), 'Bayar uji', '2-1101', '1-1110', $this->user->id);

        $this->assertSame(0.0, $this->cash($this->saldo));
        $this->assertSame(-70000.0, $this->cash($pool28)); // kurang ditaruh di kantong terbaru
        $this->assertStringContainsString('kurang', ModalAwalService::takeWarning());
    }

    /** K97f: kas pratinjau = saldo per 31 Des tahun dipilih; HPP hanya 5-1300, sisanya di kolom lain. */
    public function test_preview_cash_as_of_year_end_and_hpp_excludes_stock_adjustment(): void
    {
        $this->seed2027();
        $this->postJurnal($this->blm, '2027-07-01', '1-1110', '5-2201', 5000);   // koreksi stok (kredit 5-xxxx)
        $this->postJurnal($this->blm, '2028-01-03', '1-1110', '4-1100', 7000);   // setelah akhir tahun: tak boleh ikut

        $svc = app(TutupBukuService::class);
        $row = collect($svc->preview(2027)['rows'])->firstWhere('code', 'BLM');
        $this->assertSame(65000.0, $row['cash']);   // 60.000 + 5.000, tanpa 7.000 tahun 2028
        $this->assertSame(40000.0, $row['hpp']);
        $this->assertSame(5000.0, $row['lain']);
        $this->assertSame(65000.0, $row['laba']);

        $empty = collect($svc->preview(2025)['rows'])->firstWhere('code', 'BLM');
        $this->assertSame(0.0, $empty['cash']);
    }

    /** K97f: peringatan saldo Modal Awal dari API harus ditampilkan, bukan ditimpa toast sukses. */
    public function test_expense_approve_blade_renders_warning(): void
    {
        $src = file_get_contents(resource_path('views/admin/expense.blade.php'));
        $this->assertMatchesRegularExpression('/ok\.warning\)\s*Swal\.fire\(\{\s*icon:\s*\'warning\'/', $src);
    }
}
