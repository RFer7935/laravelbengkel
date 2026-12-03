<?php

namespace App\Services;

use App\Exceptions\JournalException;
use App\Models\Entity;
use App\Models\IntercompanyEntry;
use App\Models\JournalEntry;
use App\Models\OwnerSettlement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * K95h: Setoran Tutup Toko. ENTITAS ABC hanya pos pengumpul uang; saat tutup toko uangnya diserahkan
 * ke pemilik barang (MSY/BLM/DNL) atau ke Modal Awal (SALDO-AWAL).
 *   ABC   : Dr 2-1400 / Cr kas      Pemilik : Dr kas / Cr 1-1260
 * Buku bantu: baris NEGATIF source_type OwnerSettlement (debitur ABC, kreditur penerima).
 */
class OwnerSettlementService
{
    public const SOURCE = 'OwnerSettlement';
    public const OWNER_REF = 'owner_settlement_to';
    public const CASH_ACCOUNTS = ['1-1110', '1-1120'];

    public function __construct(protected JournalService $journals, protected IntercompanyService $ic)
    {
    }

    /** Penerima setoran: pemilik (MSY, BLM, DNL) lalu SALDO-AWAL (Modal Awal). */
    public function creditors()
    {
        return Entity::active()->bookable()->whereIn('kind', [Entity::KIND_OWNER, Entity::KIND_OPENING])->get();
    }

    public static function label(Entity $e): string
    {
        return $e->modalLabel();
    }

    /**
     * Pilihan "Dibayar dari": semua entitas pembukuan, SALDO-AWAL berlabel Modal Awal, dengan saldo kasnya
     * (hanya peringatan di UI, tidak memblokir).
     *
     * @return array<int,array{id:int,code:string,name:string,kind:string,label:string,cash:float}>
     */
    public function payerOptions(): array
    {
        $pools = Entity::active()->pools()->get();
        $auto = $pools->count() ? [[ // K97a: kantong terlama dikuras dulu, kurang saldo = peringatan
            'id' => ModalAwalService::AUTO, 'code' => 'AUTO', 'name' => 'MODAL AWAL (otomatis)', 'kind' => 'auto',
            'label' => 'MODAL AWAL (otomatis, terlama dulu)', 'cash' => round($pools->sum(fn ($p) => $this->cash($p->id)), 2),
        ]] : [];

        return array_merge(Entity::active()->bookable()->get()->map(fn ($e) => [
            'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'kind' => $e->kind,
            'label' => self::label($e), 'cash' => $this->cash($e->id),
        ])->all(), $auto);
    }

    /** Sisa tagihan ABC ke $creditorId: posisi bersih dua arah (lihat IntercompanyService::position). */
    public function outstanding(int $creditorId): float
    {
        return $this->ic->position($creditorId)['net'];
    }

    /** Saldo kas/bank sebuah entitas (debit - kredit) dari seluruh jurnal. */
    public function cash(int $entityId, array $codes = self::CASH_ACCOUNTS, ?string $asOf = null): float
    {
        $q = DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.entity_id', $entityId)->whereIn('a.code', $codes)
            ->when($asOf, fn ($w) => $w->whereDate('j.entry_date', '<=', $asOf)); // K97f: saldo per tanggal (akhir tahun)

        return round((float) $q->sum('l.debit') - (float) $q->sum('l.credit'), 2);
    }

    /**
     * Data halaman: per penerima sisa tagihan + rincian tanggal $date (modal HPP, omzet, jasa), dan kas ABC.
     * Modal sudah termasuk di dalam omzet bila dasar tagihan = harga jual; bila dasar = HPP, omzet 0 dan modal = tagihan barang.
     */
    public function overview(string $date): array
    {
        $abc = Entity::abc();
        $rows = [];
        foreach ($this->creditors() as $e) {
            $day = IntercompanyEntry::where('debtor_entity_id', $abc->id)->where('creditor_entity_id', $e->id)
                ->whereDate('entry_date', $date)->whereIn('source_type', ['sale', 'sale_return'])
                ->selectRaw("basis, CASE WHEN memo = 'jasa' THEN 1 ELSE 0 END as is_jasa, SUM(amount) n")
                ->groupBy('basis', DB::raw("CASE WHEN memo = 'jasa' THEN 1 ELSE 0 END"))->get();
            $jasa = (float) $day->where('is_jasa', 1)->sum('n');
            $omzet = (float) $day->where('is_jasa', 0)->where('basis', IntercompanyService::BASIS_SALE_PRICE)->sum('n');
            $hppBill = (float) $day->where('is_jasa', 0)->where('basis', IntercompanyService::BASIS_HPP)->sum('n');
            $modal = $hppBill + $this->hppOnOwnerBooks($e->id, $date);
            $rows[] = [
                'entity_id'   => $e->id,
                'code'        => $e->code,
                'name'        => self::label($e),
                'kind'        => $e->kind,
                'outstanding' => $this->outstanding($e->id),
                'today'       => [
                    'modal' => round($modal, 2), 'omzet' => round($omzet, 2), 'jasa' => round($jasa, 2),
                    'total' => round($omzet + $hppBill + $jasa, 2),
                ],
                'cash'        => $this->cash($e->id),
            ];
        }

        return [
            'date'     => $date,
            'creditors' => $rows,
            'abc_cash' => ['cash' => $this->cash($abc->id, ['1-1110']), 'bank' => $this->cash($abc->id, ['1-1120'])],
            // K97a: total gabungan semua kantong Modal Awal (tiap kantong sudah tampil sebagai baris penerima)
            'modal_awal_total' => round(collect($rows)->where('kind', Entity::KIND_OPENING)->sum('cash'), 2),
        ];
    }

    /** HPP barang terjual yang dibukukan di buku pemilik (dasar harga jual) pada tanggal tsb, bersih retur. */
    private function hppOnOwnerBooks(int $entityId, string $date): float
    {
        $q = DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.entity_id', $entityId)->where('a.code', '5-1300')->whereDate('j.entry_date', $date)
            ->where(fn ($w) => $w->where('j.reference_type', 'like', SaleJournalService::OWNER_REF_PREFIX . '%')
                ->orWhere('j.reference_type', 'like', SaleReturnService::OWNER_REF_PREFIX . '%'));

        return (float) $q->sum('l.debit') - (float) $q->sum('l.credit');
    }

    /**
     * Posting satu setoran. @throws ValidationException bila melebihi sisa tagihan atau kas ABC.
     */
    public function post(int $toEntityId, float $amount, string $date, string $cashAccount, ?string $note, ?int $userId): OwnerSettlement
    {
        $to = $this->creditors()->firstWhere('id', $toEntityId);
        if (! $to) {
            throw ValidationException::withMessages(['to_entity_id' => ['Penerima setoran tidak valid.']]);
        }
        if (! in_array($cashAccount, self::CASH_ACCOUNTS, true)) {
            throw ValidationException::withMessages(['cash_account_code' => ['Akun kas tidak valid.']]);
        }
        $amount = round($amount, 2);
        $abc = Entity::abc();

        return DB::transaction(function () use ($to, $amount, $date, $cashAccount, $note, $userId, $abc) {
            // kunci baris ABC supaya dua setoran bersamaan tidak sama-sama lolos cek sisa
            Entity::whereKey($abc->id)->lockForUpdate()->first();
            $outstanding = $this->outstanding($to->id);
            if ($amount <= 0 || $amount > $outstanding + 0.004) {
                throw ValidationException::withMessages(['amount' => [
                    'Setoran ' . self::label($to) . ' melebihi sisa tagihan (Rp ' . number_format($outstanding, 0, ',', '.') . ').',
                ]]);
            }
            $cash = $this->cash($abc->id, [$cashAccount]);
            if ($amount > $cash + 0.004) {
                throw ValidationException::withMessages(['amount' => [
                    'Saldo ' . $cashAccount . ' Entitas ABC hanya Rp ' . number_format($cash, 0, ',', '.') . '.',
                ]]);
            }

            $d = Carbon::parse($date);
            $s = OwnerSettlement::create([
                'settlement_date' => $d->toDateString(), 'from_entity_id' => $abc->id, 'to_entity_id' => $to->id,
                'amount' => $amount, 'cash_account_code' => $cashAccount, 'note' => $note, 'user_id' => $userId,
            ]);
            $memo = 'Setoran Tutup Toko ke ' . self::label($to);
            $head = fn (int $entityId, string $ref) => [
                'entity_id' => $entityId, 'reference_type' => $ref, 'reference_id' => $s->id,
                'entry_date' => $d->format('Y-m-d'), 'posting_period' => $d->format('Y-m'),
                'description' => $memo, 'created_by' => $userId,
            ];
            $abcEntry = $this->journals->createEntry($head($abc->id, OwnerSettlement::class), [
                ['account_code' => '2-1400', 'debit' => $amount, 'credit' => 0, 'memo' => $memo, 'sort_order' => 1],
                ['account_code' => $cashAccount, 'debit' => 0, 'credit' => $amount, 'memo' => $memo, 'sort_order' => 2],
            ]);
            $ownerEntry = $this->journals->createEntry($head($to->id, self::OWNER_REF), [
                ['account_code' => $cashAccount, 'debit' => $amount, 'credit' => 0, 'memo' => 'Setoran dari ' . $abc->name, 'sort_order' => 1],
                ['account_code' => '1-1260', 'debit' => 0, 'credit' => $amount, 'memo' => 'Setoran dari ' . $abc->name, 'sort_order' => 2],
            ]);
            $this->ic->record($abc->id, $to->id, -$amount, 'setoran', self::SOURCE, $s->id, $d, $memo, $ownerEntry->id);
            $s->update(['abc_journal_entry_id' => $abcEntry->id, 'owner_journal_entry_id' => $ownerEntry->id]);

            return $s;
        });
    }

    /** Batalkan setoran: jurnal dicerminkan, buku bantu dibalik; tagihan kembali. */
    public function void(OwnerSettlement $s, ?int $userId): OwnerSettlement
    {
        if ($s->voided_at) {
            throw ValidationException::withMessages(['id' => ['Setoran ini sudah dibatalkan.']]);
        }

        return DB::transaction(function () use ($s, $userId) {
            $now = now();
            foreach (array_filter([$s->abc_journal_entry_id, $s->owner_journal_entry_id]) as $id) {
                $orig = JournalEntry::with('lines')->findOrFail($id);
                $lines = [];
                foreach ($orig->lines as $i => $l) {
                    $lines[] = ['account_id' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit,
                        'memo' => 'Pembatalan setoran', 'sort_order' => $i + 1];
                }
                $this->journals->createEntry([
                    'entity_id' => $orig->entity_id, 'reference_type' => JournalEntry::class, 'reference_id' => $orig->id,
                    'entry_date' => $now->format('Y-m-d'), 'posting_period' => $now->format('Y-m'),
                    'description' => 'Pembatalan Setoran Tutup Toko #' . $s->id, 'created_by' => $userId,
                ], $lines);
            }
            $this->ic->reverseSource(self::SOURCE, $s->id, $now, 'Pembatalan Setoran Tutup Toko #' . $s->id);
            $s->update(['voided_at' => $now]);

            return $s;
        });
    }
}
