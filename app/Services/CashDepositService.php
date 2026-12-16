<?php

namespace App\Services;

use App\Models\CashDeposit;
use App\Models\ClosedPeriod;
use App\Models\Entity;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * K161: Saldo Kas Awal / Tambah Saldo Kas. Satu jurnal pada entitas terpilih: Dr kas/bank, Cr 3-1000 MODAL.
 * Batal = jurnal pembalik (baris jurnal tidak pernah dihapus). Kunci tahun Tutup Buku dijaga JournalService::createEntry.
 */
class CashDepositService
{
    public const EQUITY = '3-1000';

    public function __construct(protected JournalService $journals, protected OwnerSettlementService $os)
    {
    }

    /** Kas, bank, total tiap entitas pembukuan (sama dengan daftar "Dibayar dari" Setoran, tanpa pilihan otomatis) + total Saldo Kas Awal aktif. */
    public function overview(): array
    {
        $opening = CashDeposit::whereNull('voided_at')->where('type', CashDeposit::OPENING)
            ->selectRaw('entity_id, SUM(amount) as total')->groupBy('entity_id')->pluck('total', 'entity_id');

        return Entity::active()->bookable()->get()->map(function ($e) use ($opening) {
            $cash = $this->os->cash($e->id, ['1-1110']);
            $bank = $this->os->cash($e->id, ['1-1120']);

            return [
                'entity_id' => $e->id, 'code' => $e->code, 'label' => OwnerSettlementService::label($e),
                'cash' => $cash, 'bank' => $bank, 'total' => round($cash + $bank, 2),
                'opening' => round((float) ($opening[$e->id] ?? 0), 2),
            ];
        })->all();
    }

    /** @throws ValidationException entitas/akun/nominal tidak valid; PeriodClosedException tanggal di tahun terkunci */
    public function post(int $entityId, string $account, string $type, float $amount, string $date, ?string $note, ?int $userId): CashDeposit
    {
        $entity = Entity::active()->bookable()->whereKey($entityId)->first();
        if (! $entity) {
            throw ValidationException::withMessages(['entity_id' => ['Entitas tidak valid.']]);
        }
        if (! in_array($account, OwnerSettlementService::CASH_ACCOUNTS, true)) {
            throw ValidationException::withMessages(['cash_account_code' => ['Akun kas tidak valid.']]);
        }
        if (! in_array($type, [CashDeposit::OPENING, CashDeposit::TOPUP], true)) {
            throw ValidationException::withMessages(['type' => ['Jenis tidak valid.']]);
        }
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => ['Nominal harus lebih dari 0.']]);
        }

        return DB::transaction(function () use ($entity, $account, $type, $amount, $date, $note, $userId) {
            $d = Carbon::parse($date);
            ClosedPeriod::assertOpen($d);
            $dep = CashDeposit::create([
                'entity_id' => $entity->id, 'cash_account_code' => $account, 'type' => $type, 'amount' => $amount,
                'deposit_date' => $d->toDateString(), 'note' => $note, 'user_id' => $userId,
            ]);
            $memo = ($type === CashDeposit::OPENING ? 'Saldo Kas Awal ' : 'Tambah Saldo Kas ') . OwnerSettlementService::label($entity);
            $entry = $this->journals->createEntry([
                'entity_id' => $entity->id, 'reference_type' => CashDeposit::class, 'reference_id' => $dep->id,
                'entry_date' => $d->format('Y-m-d'), 'posting_period' => $d->format('Y-m'),
                'description' => $memo, 'created_by' => $userId,
            ], [
                ['account_code' => $account, 'debit' => $amount, 'credit' => 0, 'memo' => $memo, 'sort_order' => 1],
                ['account_code' => self::EQUITY, 'debit' => 0, 'credit' => $amount, 'memo' => $memo, 'sort_order' => 2],
            ]);
            $dep->update(['journal_entry_id' => $entry->id]);

            return $dep;
        });
    }

    /** @throws ValidationException bila sudah dibatalkan; PeriodClosedException bila tanggal asal di tahun terkunci */
    public function void(CashDeposit $dep, ?int $userId): CashDeposit
    {
        return DB::transaction(function () use ($dep, $userId) {
            $dep = CashDeposit::whereKey($dep->id)->lockForUpdate()->firstOrFail();
            if ($dep->voided_at) {
                throw ValidationException::withMessages(['id' => ['Catatan ini sudah dibatalkan.']]);
            }
            ClosedPeriod::assertOpen($dep->deposit_date);
            $now = now();
            $orig = JournalEntry::with('lines')->findOrFail($dep->journal_entry_id);
            $lines = $orig->lines->map(fn ($l, $i) => [
                'account_id' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit, 'memo' => 'Pembatalan saldo kas', 'sort_order' => $i + 1,
            ])->all();
            $this->journals->createEntry([
                'entity_id' => $orig->entity_id, 'reference_type' => JournalEntry::class, 'reference_id' => $orig->id,
                'entry_date' => $now->format('Y-m-d'), 'posting_period' => $now->format('Y-m'),
                'description' => 'Pembatalan saldo kas #' . $dep->id, 'created_by' => $userId,
            ], $lines);
            $dep->update(['voided_at' => $now, 'voided_by' => $userId]);

            return $dep;
        });
    }
}
