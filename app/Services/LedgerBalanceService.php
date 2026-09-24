<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use Illuminate\Support\Facades\DB;

/**
 * LedgerBalanceService — sumber kebenaran tunggal untuk trial balance,
 * general ledger, dan saldo awal.
 *
 * Semua perhitungan berasal dari journal_entries + journal_lines
 * (posting jurnal yang sudah lengkap sejak 24 Sep).
 *
 * Aturan entitas:
 *  - Dashed-code accounts only: chart_of_accounts.code LIKE '%-%' AND entity_id IS NULL
 *    (akun perusahaan/shared, bukan akun per-entitas UI).
 *  - Entity filter diterapkan pada journal_entries.entity_id HANYA ketika
 *    $entityId diberikan (filter per gudang/warehouse).
 *
 * Rentang tanggal: [from, to) — from inklusif, to eksklusif (hari pertama
 * periode berikutnya).
 */
class LedgerBalanceService
{
    /**
     * Saldo per akun dalam rentang tanggal tertentu.
     *
     * @param  string|null  $from     Tanggal mulai (inklusif) Y-m-d, atau null = sejak awal.
     * @param  string|null  $to       Tanggal akhir (eksklusif) Y-m-d, atau null = sampai akhir.
     * @param  int|null     $entityId Filter per gudang (journal_entries.entity_id), atau null = semua.
     * @return array{
     *     accounts: list<array{id:int, code:string, name:string, type:string, normal_balance:string, debit:float, credit:float, balance:float}>,
     *     total_debit: float,
     *     total_credit: float
     * }
     */
    public function balances(?string $from, ?string $to, ?int $entityId = null): array
    {
        $accounts = ChartOfAccount::whereNull('entity_id')
            ->where('code', 'LIKE', '%-%')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $result = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($accounts as $account) {
            $totals = $this->sumLinesForAccount($account->id, $from, $to, $entityId);

            $isDebit = $account->normal_balance === 'debit';
            $balance = $isDebit
                ? ($totals['debit'] - $totals['credit'])
                : ($totals['credit'] - $totals['debit']);

            // Balance selalu magnitude positif dalam arah normal_balance
            $displayBalance = max(0, $balance);

            if ($isDebit) {
                $totalDebit += $displayBalance;
            } else {
                $totalCredit += $displayBalance;
            }

            $result[] = [
                'id'              => $account->id,
                'code'            => $account->code,
                'name'            => $account->name,
                'type'            => $account->type,
                'normal_balance'  => $account->normal_balance,
                'debit'           => (float) $totals['debit'],
                'credit'          => (float) $totals['credit'],
                'balance'         => (float) $displayBalance,
            ];
        }

        return [
            'accounts'     => $result,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    /**
     * Ledger (Buku Besar) untuk satu akun: baris dengan running balance,
     * plus saldo awal sebelum $from.
     *
     * @param  string      $code      Kode akun (mis. '4-1100').
     * @param  string|null $from      Tanggal mulai (inklusif) Y-m-d, atau null.
     * @param  string|null $to        Tanggal akhir (eksklusif) Y-m-d, atau null.
     * @param  int|null    $entityId  Filter per gudang, atau null = semua.
     * @return array{
     *     account: array{id:int, code:string, name:string, type:string, normal_balance:string},
     *     opening_balance: float,
     *     entries: list<array{date:string, reference:string, description:float|string, debit:float, credit:float, source:string, running_balance:float}>,
     *     total_debit: float,
     *     total_credit: float,
     *     balance: float
     * }
     */
    public function ledger(string $code, ?string $from, ?string $to, ?int $entityId = null): array
    {
        $account = ChartOfAccount::where('code', $code)
            ->whereNull('entity_id')
            ->first();

        if (! $account) {
            return [
                'account'           => [
                    'id'             => null,
                    'code'           => $code,
                    'name'           => null,
                    'type'           => null,
                    'normal_balance' => 'debit',
                ],
                'opening_balance'  => 0.0,
                'entries'          => [],
                'total_debit'      => 0.0,
                'total_credit'     => 0.0,
                'balance'          => 0.0,
            ];
        }

        $isDebit = $account->normal_balance === 'debit';

        // Saldo awal = kumulatif SEMUA journal lines sebelum $from
        $openingBalance = $this->computeRunningBalance(
            $account->id, $isDebit, $from, null, $entityId
        );

        // Baris periode [from, to)
        $lines = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->id)
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<', $to))
            ->when($entityId, fn ($q) => $q->where('journal_entries.entity_id', $entityId))
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_lines.sort_order')
            ->thenBy('journal_lines.id')
            ->get();

        $entries = [];
        $runningBalance = $openingBalance;
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($lines as $line) {
            $debit = (float) $line->debit;
            $credit = (float) $line->credit;
            $totalDebit += $debit;
            $totalCredit += $credit;

            $runningBalance += $isDebit ? ($debit - $credit) : ($credit - $debit);

            $entries[] = [
                'date'            => $line->entry_date,
                'reference'       => $this->reference($line),
                'description'     => $line->memo ?? $line->description,
                'debit'           => $debit,
                'credit'          => $credit,
                'source'          => $this->source($line),
                'running_balance' => (float) $runningBalance,
            ];
        }

        return [
            'account'           => [
                'id'             => $account->id,
                'code'           => $account->code,
                'name'           => $account->name,
                'type'           => $account->type,
                'normal_balance' => $account->normal_balance,
            ],
            'opening_balance'   => (float) $openingBalance,
            'entries'           => $entries,
            'total_debit'       => (float) $totalDebit,
            'total_credit'      => (float) $totalCredit,
            'balance'           => (float) $runningBalance,
        ];
    }

    /**
     * Hitung running balance (signed) untuk satu akun dalam rentang tanggal.
     *
     * @param  int          $accountId
     * @param  bool         $isDebitNormal  true = normal balance debit
     * @param  string|null  $from   Tanggal mulai (inklusif), atau null.
     * @param  string|null  $to     Tanggal akhir (eksklusif), atau null.
     * @param  int|null     $entityId  Filter per gudang, atau null = semua.
     * @return float  Signed balance (positif = normal direction)
     */
    protected function computeRunningBalance(int $accountId, bool $isDebitNormal, ?string $from, ?string $to, ?int $entityId): float
    {
        $lines = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $accountId)
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<', $to))
            ->when($entityId, fn ($q) => $q->where('journal_entries.entity_id', $entityId))
            ->select(
                DB::raw('COALESCE(SUM(journal_lines.debit), 0) as sum_debit'),
                DB::raw('COALESCE(SUM(journal_lines.credit), 0) as sum_credit')
            )
            ->first();

        return $isDebitNormal
            ? ((float)$lines->sum_debit - (float)$lines->sum_credit)
            : ((float)$lines->sum_credit - (float)$lines->sum_debit);
    }

    /**
     * Jumlah debit & credit per akun dalam rentang tanggal.
     */
    protected function sumLinesForAccount(int $accountId, ?string $from, ?string $to, ?int $entityId): array
    {
        $result = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $accountId)
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<', $to))
            ->when($entityId, fn ($q) => $q->where('journal_entries.entity_id', $entityId))
            ->select(
                DB::raw('COALESCE(SUM(journal_lines.debit), 0) as debit'),
                DB::raw('COALESCE(SUM(journal_lines.credit), 0) as credit')
            )
            ->first();

        return [
            'debit'  => (float) $result->debit,
            'credit' => (float) $result->credit,
        ];
    }

    /**
     * Build a human-readable reference string from journal entry.
     */
    protected function reference($line): string
    {
        if ($line->reference_type && $line->reference_id) {
            $model = class_basename($line->reference_type);
            return $model . '#' . $line->reference_id;
        }
        return $line->entry_number ?? '';
    }

    /**
     * Build a source string from journal entry.
     */
    protected function source($line): string
    {
        if ($line->reference_type) {
            $parts = explode('\\', $line->reference_type);
            return strtolower(end($parts));
        }
        return 'journal';
    }
}
