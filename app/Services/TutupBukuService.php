<?php

namespace App\Services;

use App\Exceptions\JournalException;
use App\Models\AuditLog;
use App\Models\ClosedPeriod;
use App\Models\Entity;
use App\Models\IntercompanyEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * K97a: Tutup Buku akhir tahun.
 *  1) tiap entitas (pemilik + ABC): akun pendapatan/beban (grup 4-8) tahun itu ditutup ke 3-2000 LABA DITAHAN (31 Des);
 *  2) tiap pemilik memindahkan kas sebesar jumlah (default omzet bersih) ke kantong "MODAL AWAL <tahun+1>" (1 Jan), pasangan 1-1260/2-1400;
 *  3) periode dikunci (closed_periods): JournalService::createEntry menolak tanggal di tahun itu. Buka kembali oleh Super Admin.
 * Penutupan ulang setelah dibuka kembali: closing dihitung dari SALDO akun tahun itu (selisih koreksi saja), jumlah pindah dikurangi yang sudah dipindah.
 */
class TutupBukuService
{
    public const REF_CLOSE = 'year_close:';        // jurnal closing: year_close:<entityId>, reference_id = id closed_periods
    public const SRC_TRANSFER = 'year_close_to_';  // sumber pindah ke kantong: year_close_to_<ownerId>

    public function __construct(
        protected JournalService $journals,
        protected IntercompanyService $ic,
        protected OwnerSettlementService $os,
    ) {
    }

    /** Entitas yang dibukukan: pemilik (MSY, BLM, DNL) lalu ABC. */
    public function entities()
    {
        return Entity::active()->bookable()->whereIn('kind', [Entity::KIND_OWNER, Entity::KIND_SHARED])->get();
    }

    /** Saldo akun laba-rugi (grup 4-8) tahun $year satu entitas, per akun. */
    private function balances(int $entityId, int $year, bool $includeClosing)
    {
        return DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.entity_id', $entityId)
            ->whereBetween('j.entry_date', ["$year-01-01", "$year-12-31"])
            ->whereBetween('a.group_code', [4, 8])
            ->when(! $includeClosing, fn ($q) => $q->where(fn ($w) => $w->whereNull('j.reference_type')->orWhere('j.reference_type', 'not like', self::REF_CLOSE . '%')))
            ->groupBy('a.id', 'a.code', 'a.group_code')
            ->selectRaw('a.id as account_id, a.code, a.group_code, SUM(l.debit) as d, SUM(l.credit) as c')
            ->get();
    }

    /** @return array{omzet: float, hpp: float, lain: float, laba: float} lain = sisa akun 5-xxxx (penyesuaian stok dll), 6, 7, 8 */
    public function figures(int $entityId, int $year): array
    {
        $rows = $this->balances($entityId, $year, false);
        $net = fn ($r) => (float) $r->c - (float) $r->d; // positif = saldo kredit
        $omzet = $rows->where('group_code', 4)->sum($net);
        $hpp = -$rows->where('code', DerivedBalanceService::CODE_HPP)->sum($net); // K97f: hanya HPP penjualan; 5-2201/5-2202 masuk 'lain'
        $laba = $rows->sum($net); // pendapatan (4,7) kredit, beban (5,6,8) debit

        return ['omzet' => round($omzet, 2), 'hpp' => round($hpp, 2), 'lain' => round($laba - $omzet + $hpp, 2), 'laba' => round($laba, 2)];
    }

    private function transferred(int $ownerId, int $year): float
    {
        $ids = ClosedPeriod::where('year', $year)->pluck('id');
        $n = IntercompanyEntry::where('source_type', self::SRC_TRANSFER . $ownerId)->whereIn('source_id', $ids)
            ->where('creditor_entity_id', $ownerId)->sum('amount');

        return round((float) $n, 2);
    }

    public function poolFor(int $year): ?Entity
    {
        return Entity::where('code', 'MODAL-' . $year)->first();
    }

    public function preview(int $year): array
    {
        $rows = [];
        foreach ($this->entities() as $e) {
            $f = $this->figures($e->id, $year);
            $done = $e->kind === Entity::KIND_OWNER ? $this->transferred($e->id, $year) : 0.0;
            $rows[] = [
                'entity_id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'is_owner' => $e->kind === Entity::KIND_OWNER,
                'omzet' => $f['omzet'], 'hpp' => $f['hpp'], 'lain' => $f['lain'], 'laba' => $f['laba'], 'cash' => $this->os->cash($e->id, OwnerSettlementService::CASH_ACCOUNTS, "$year-12-31"),
                'transferred' => $done, 'default_transfer' => $e->kind === Entity::KIND_OWNER ? max(round($f['omzet'] - $done, 2), 0.0) : 0.0,
            ];
        }
        $active = ClosedPeriod::active($year);

        return [
            'year' => $year, 'next_year' => $year + 1, 'closed' => (bool) $active,
            'pool_name' => 'MODAL AWAL ' . ($year + 1), 'pool_exists' => (bool) $this->poolFor($year + 1),
            'rows' => $rows,
            'history' => ClosedPeriod::orderByDesc('id')->limit(30)->get()->map(fn ($p) => [
                'id' => $p->id, 'year' => $p->year, 'closed_at' => $p->closed_at?->toDateTimeString(), 'closed_by' => $this->userName($p->closed_by),
                'reopened_at' => $p->reopened_at?->toDateTimeString(), 'reopened_by' => $this->userName($p->reopened_by),
            ])->all(),
        ];
    }

    private function userName(?int $id): ?string
    {
        return $id ? DB::table('users')->where('id', $id)->value('name') : null;
    }

    /**
     * @param  array<int,float>  $amounts  ownerEntityId => jumlah dipindah ke Modal Awal tahun depan (kosong = default omzet)
     * @throws ValidationException bila tahun belum berakhir atau sudah ditutup
     */
    public function close(int $year, array $amounts, ?int $userId, ?string $ip = null): ClosedPeriod
    {
        if ($year >= (int) now()->format('Y')) {
            throw ValidationException::withMessages(['year' => ["Tahun {$year} belum berakhir, belum bisa ditutup."]]);
        }
        if (! $this->journals->findAccount('3-2000')) {
            throw new JournalException("Akun 3-2000 LABA DITAHAN tidak ditemukan.");
        }

        return DB::transaction(function () use ($year, $amounts, $userId, $ip) {
            // serialisasi dua penutupan bersamaan
            DB::table('entities')->where('code', 'ABC')->lockForUpdate()->first();
            if (ClosedPeriod::active($year)) {
                throw ValidationException::withMessages(['year' => ["Periode {$year} sudah ditutup."]]);
            }
            // baris dibuat 'terbuka' dulu (reopened_at terisi) supaya posting di bawah tidak tertolak kunci; diaktifkan di akhir
            $closing = ClosedPeriod::create(['year' => $year, 'closed_at' => now(), 'closed_by' => $userId, 'reopened_at' => now()]);
            $details = ['closing' => [], 'transfer' => []];

            // 1) closing entries (31 Des)
            foreach ($this->entities() as $e) {
                $rows = $this->balances($e->id, $year, true)->filter(fn ($r) => abs((float) $r->c - (float) $r->d) >= 0.005);
                if ($rows->isEmpty()) {
                    continue;
                }
                $lines = [];
                $profit = 0.0;
                foreach ($rows as $r) {
                    $n = round((float) $r->c - (float) $r->d, 2); // saldo kredit: tutup dengan debit, sebaliknya
                    $profit += $n;
                    $lines[] = ['account_id' => $r->account_id, 'debit' => $n > 0 ? $n : 0, 'credit' => $n < 0 ? -$n : 0, 'memo' => "Tutup buku {$year}", 'sort_order' => count($lines) + 1];
                }
                $profit = round($profit, 2);
                if (abs($profit) >= 0.005) {
                    $lines[] = ['account_code' => '3-2000', 'debit' => $profit < 0 ? -$profit : 0, 'credit' => $profit > 0 ? $profit : 0, 'memo' => "Laba/rugi {$year} ke Laba Ditahan", 'sort_order' => count($lines) + 1];
                }
                $this->journals->createEntry([
                    'entity_id' => $e->id, 'reference_type' => self::REF_CLOSE . $e->id, 'reference_id' => $closing->id,
                    'entry_date' => "$year-12-31", 'posting_period' => "$year-12", 'description' => "Tutup buku {$year}", 'created_by' => $userId,
                ], $lines);
                $details['closing'][$e->code] = $profit;
            }

            // 2) pindah ke kantong Modal Awal tahun depan (1 Jan)
            $next = $year + 1;
            $date = Carbon::create($next, 1, 1);
            foreach ($this->entities()->where('kind', Entity::KIND_OWNER) as $o) {
                $default = max(round($this->figures($o->id, $year)['omzet'] - $this->transferred($o->id, $year), 2), 0.0);
                $amount = round((float) ($amounts[$o->id] ?? $default), 2);
                if ($amount <= 0) {
                    continue;
                }
                $pool = $this->poolFor($next) ?? Entity::create([
                    'code' => 'MODAL-' . $next, 'name' => 'MODAL AWAL ' . $next, 'kind' => Entity::KIND_OPENING,
                    'vintage_year' => $next, 'is_active' => true,
                ]);
                $this->ic->settleMany(
                    $this->ownerSlices($o, $amount, $year), $pool, self::SRC_TRANSFER . $o->id, $closing->id, $date,
                    "Tutup buku {$year}: omzet {$o->code} jadi Modal Awal {$next}", '1-1110', $userId
                );
                $details['transfer'][$o->code] = $amount;
            }

            // 3) kunci periode dipasang paling akhir supaya posting di atas tidak tertolak
            $closing->update(['details' => $details, 'reopened_at' => null]);
            AuditLog::create([
                'user_id' => $userId, 'action' => 'tutup_buku', 'module' => 'accounting', 'subject_type' => 'ClosedPeriod',
                'subject_id' => $closing->id, 'new_values' => ['year' => $year] + $details, 'ip_address' => $ip,
            ]);

            return $closing;
        });
    }

    /** Kas pemilik diambil dari 1-1110 dulu lalu 1-1120 sebatas saldo; kurang = 1-1110 minus (peringatan di layar, tidak memblokir). */
    private function ownerSlices(Entity $owner, float $amount, int $year): array
    {
        $take = [];
        $left = $amount;
        foreach (OwnerSettlementService::CASH_ACCOUNTS as $code) {
            $x = round(min($left, max($this->os->cash($owner->id, [$code], "$year-12-31"), 0)), 2);
            if ($x > 0) {
                $take[$code] = $x;
                $left = round($left - $x, 2);
            }
        }
        if ($left > 0) {
            $take['1-1110'] = round(($take['1-1110'] ?? 0) + $left, 2);
        }

        return [[$owner, $take]];
    }

    public function reopen(int $year, ?int $userId, ?string $ip = null): ClosedPeriod
    {
        $p = ClosedPeriod::active($year);
        if (! $p) {
            throw ValidationException::withMessages(['year' => ["Periode {$year} tidak dalam keadaan ditutup."]]);
        }
        $p->update(['reopened_at' => now(), 'reopened_by' => $userId]);
        AuditLog::create([
            'user_id' => $userId, 'action' => 'buka_periode', 'module' => 'accounting', 'subject_type' => 'ClosedPeriod',
            'subject_id' => $p->id, 'new_values' => ['year' => $year], 'ip_address' => $ip,
        ]);

        return $p;
    }
}
