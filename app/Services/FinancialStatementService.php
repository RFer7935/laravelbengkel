<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PSAK 201 Financial Statements service.
 * Builds from journal_entries + journal_lines (entity_id NULL accounts only, dashed codes only).
 *
 * Account code prefix mapping from ChartOfAccountsPdfSeeder.php:
 * - 1-1xxx/1-2xxx: current assets (Kas=1110-114x, Bank=112x, Piutang=12x, PPN=1410, Persediaan=2010)
 * - other 1-xxxx: non-current assets (1-3xxx Peralitan, 1-4xxx Konsinyasi Keluar, 1-5xxx Aset Tetap)
 * - 2-1xxx..2-4xxx: current liabilities (2-11x Hutang, 2-12x Gaji, 2-13x Sales, 2-14x Biaya, 2-15x Proses, 2-3x Uang Muka, 2-4xxx Pajak)
 * - other 2-xxxx: non-current liabilities (2-6xxx Konsinyasi Masuk)
 * - 3-xxxx: equity (3-1xxx Modal, 3-2xxx Laba Ditahan, 3-3xxx Laba Tahun Berjalan, 3-8xxx Private)
 * - 4-xxxx: revenue (4-11x Pendapatan Jual, 4-20x Pendapatan Jasa)
 * - 5-xxxx: cost (5-1300 HPP, 5-2201 Item Masuk, 5-199x Potongan)
 * - 6-xxxx: opex (Beban Usaha)
 * - 7-/8-: other income/expense
 */
class FinancialStatementService
{
    /** 1-1260 Piutang Antar Entitas, 2-1400 Utang Antar Entitas (K95d). */
    public const INTERCOMPANY_CODES = ['1-1260', '2-1400'];

    protected LedgerBalanceService $ledgerService;

    /** K97a: jurnal Tutup Buku (year_close:*) menolkan akun laba-rugi; laporan laba rugi periode mengabaikannya, neraca memasukkannya. */
    protected bool $includeClosing = false;

    public function __construct(LedgerBalanceService $ledgerService)
    {
        $this->ledgerService = $ledgerService;
    }

    /**
     * Balance Sheet (Neraca): assets = liabilities + equity.
     * Returns balance sheet structure with current/non-current classification.
     * Reports balanced = true if total assets == total liabilities + equity.
     */
    public function balanceSheet(string $asOf, ?int $entityId = null): array
    {
        // LedgerBalanceService uses [from, to) exclusive; FinancialStatementService
        // convention is inclusive `to`. Convert: inclusive $asOf → exclusive $asOf+1.
        $balances = $this->ledgerService->balances('1970-01-01', now()->parse($asOf)->addDay()->format('Y-m-d'), $entityId);

        $assetsCurrent = 0.0;
        $assetsNonCurrent = 0.0;
        $liabilitiesCurrent = 0.0;
        $liabilitiesNonCurrent = 0.0;
        $equityTotal = 0.0;
        $assetsDetailed = [];
        $liabilitiesDetailed = [];
        $equityDetailed = [];

        foreach ($balances['accounts'] as $account) {
            $code = $account['code'];
            $balance = (float) $account['balance'];
            $type = $account['type'];

            // K95c: piutang/utang antar-entitas saling hapus di konsolidasi; hanya tampil per entitas.
            if ($entityId === null && in_array($code, self::INTERCOMPANY_CODES, true)) {
                continue;
            }

            if ($type === 'asset') {
                if ($this->isCurrentAsset($code)) {
                    $assetsCurrent += $balance;
                } else {
                    $assetsNonCurrent += $balance;
                }
                if ($balance != 0) {
                    $assetsDetailed[] = ['code' => $code, 'name' => $account['name'], 'balance' => $balance, 'is_current' => $this->isCurrentAsset($code)];
                }
            } elseif ($type === 'liability') {
                if ($this->isCurrentLiability($code)) {
                    $liabilitiesCurrent += $balance;
                } else {
                    $liabilitiesNonCurrent += $balance;
                }
                if ($balance != 0) {
                    $liabilitiesDetailed[] = ['code' => $code, 'name' => $account['name'], 'balance' => $balance, 'is_current' => $this->isCurrentLiability($code)];
                }
            } elseif ($type === 'equity') {
                $equityTotal += $balance;
                if ($balance != 0) {
                    $equityDetailed[] = ['code' => $code, 'name' => $account['name'], 'balance' => $balance];
                }
            }
        }

        // Calculate Laba tahun berjalan = net profit up to asOf
        $this->includeClosing = true; // 3-2000 sudah memuat laba tahun yang ditutup; laba berjalan = sisa akun laba-rugi
        try {
            $income = $this->incomeStatement('1970-01-01', $asOf, $entityId);
        } finally {
            $this->includeClosing = false;
        }
        $labaTahunBerjalan = $income['laba_periode_berjalan'] ?? 0;

        $totalAssets = $assetsCurrent + $assetsNonCurrent;
        $totalLiabilities = $liabilitiesCurrent + $liabilitiesNonCurrent;
        $totalEquity = $equityTotal + $labaTahunBerjalan;
        $balanced = abs($totalAssets - ($totalLiabilities + $totalEquity)) < 0.01;

        return [
            'assets_current' => round($assetsCurrent, 2),
            'assets_non_current' => round($assetsNonCurrent, 2),
            'liabilities_current' => round($liabilitiesCurrent, 2),
            'liabilities_non_current' => round($liabilitiesNonCurrent, 2),
            'equity_total' => round($equityTotal, 2),
            'laba_tahun_berjalan' => round($labaTahunBerjalan, 2),
            'total_assets' => round($totalAssets, 2),
            'total_liabilities' => round($totalLiabilities, 2),
            'total_equity' => round($totalEquity, 2),
            'balanced' => $balanced,
            'assets_detail' => $assetsDetailed,
            'liabilities_detail' => $liabilitiesDetailed,
            'equity_detail' => $equityDetailed,
        ];
    }

    /**
     * Omzet (net revenue) from journals, net of returns — shared by
     * FinancialStatementService::incomeStatement and ReportController::dashboardStats.
     */
    public function omzet(string $from, string $to, ?int $entityId = null): float
    {
        $pendapatan = $this->sumDebitNormal('revenue', null, $from, $to, $entityId);
        $potonganJual = abs($this->getAccountBalance('4-1500', $from, $to, $entityId));
        $returJual = abs($this->getAccountBalance('4-1600', $from, $to, $entityId));
        return max(0, $pendapatan - $potonganJual - $returJual);
    }

    /**
      * Income Statement (Laporan Laba Rugi) PSAK 201 order.
      */
     public function incomeStatement(string $from, string $to, ?int $entityId = null): array
     {
         $pendapatanBersih = $this->omzet($from, $to, $entityId);

         // Pendapatan (4-xxxx): total from journal (revenue type = 4-xxxx & 7-xxxx)
         $pendapatan = $this->sumDebitNormal('revenue', null, $from, $to, $entityId);

         // Potongan Jual (4-1500) and Retur Jual (4-1600) - contra-revenue (credit balance, subtract)
         $potonganJual = abs($this->getAccountBalance('4-1500', $from, $to, $entityId));
         $returJual = abs($this->getAccountBalance('4-1600', $from, $to, $entityId));

         // Pendapatan bersih (net of contra-revenue) — via shared omzet() method

        // Beban Pokok Penjualan (5-1300 HPP from journal)
        // HPP is expense type, normal balance debit from journal, only 5-xxxx (cost group)
        $hpp = $this->sumDebitNormal('expense', '5', $from, $to, $entityId);

        // Laba Bruto = Pendapatan - HPP
        $labaBruto = $pendapatanBersih - $hpp;

        // Beban Usaha (6-xxxx biaya operasional)
        $bebanUsaha = $this->sumDebitNormal('expense', '6', $from, $to, $entityId);

        // Laba Usaha
        $labaUsaha = $labaBruto - $bebanUsaha;

        // Pendapatan/Beban Lain (7-xxxx/8-xxxx)
        $pendapatanLain = abs($this->getAccountBalance('7-1000', $from, $to, $entityId)); // currency exchange gain
        $bebanLain = abs($this->getAccountBalance('8-1000', $from, $to, $entityId)); // other expense

        // Laba Sebelum Pajak
        $labaSebelumPajak = $labaUsaha + $pendapatanLain - $bebanLain;

        // Laba Periode Berjalan = Laba Sebelum Pajak
        $labaPeriode = $labaSebelumPajak;

        return [
            'pendapatan' => round($pendapatan, 2),
            'potongan_jual' => round($potonganJual, 2),
            'retur_jual' => round($returJual, 2),
            'pendapatan_bersih' => round($pendapatanBersih, 2),
            'hpp' => round($hpp, 2),
            'laba_bruto' => round($labaBruto, 2),
            'beban_usaha' => round($bebanUsaha, 2),
            'laba_usaha' => round($labaUsaha, 2),
            'pendapatan_lain' => round($pendapatanLain, 2),
            'beban_lain' => round($bebanLain, 2),
            'laba_sebelum_pajak' => round($labaSebelumPajak, 2),
            'laba_periode_berjalan' => round($labaPeriode, 2),
        ];
    }

    /**
     * Equity Changes (Kelapa Ekuitas): opening + laba periode + other = closing.
     */
    public function equityChanges(string $from, string $to, ?int $entityId = null): array
    {
        // Opening equity: sum of all equity accounts (except 3-3000) before $from
        $equityOpening = $this->getOpeningEquity($from, $entityId);

        // Laba periode from income statement
        $income = $this->incomeStatement($from, $to, $entityId);
        $labaPeriode = $income['laba_periode_berjalan'];

        // Other movements on 3-xxxx (excluding 3-3000 Laba Tahun Berjalan)
        $otherMovements = $this->sumOtherEquityMovements($from, $to, $entityId);

        $equityClosing = $equityOpening + $labaPeriode + $otherMovements;

        return [
            'equity_opening' => round($equityOpening, 2),
            'laba_periode' => round($labaPeriode, 2),
            'other_movements' => round($otherMovements, 2),
            'equity_closing' => round($equityClosing, 2),
        ];
    }

    /**
     * Cash Flow (ARUS KAS) DIRECT method from journal_lines.
     */
    public function cashFlow(string $from, string $to, ?int $entityId = null): array
    {
        // All cash & bank accounts (1-11xx)
        $cashAccounts = ChartOfAccount::whereNull('entity_id')
            ->where('code', 'LIKE', '1-11%')
            ->where('is_active', true)
            ->get();

        // Opening cash balance
        $openingCash = 0.0;
        $closingCash = 0.0;

        foreach ($cashAccounts as $account) {
            // Opening cash = balance at END of the day BEFORE $from (exclusive of the
            // first day), so the first day's cash activity is only counted in net flow.
            $openingCash += (float) $this->getAccountBalance(
                $account->code,
                '1970-01-01',
                Carbon::parse($from)->subDay()->toDateString(),
                $entityId
            );
            $closingCash += (float) $this->getAccountBalance($account->code, '1970-01-01', $to, $entityId);
        }

        // Net cash flow from journal lines
        // Classify each cash posting by counter-account:
        // Operating: 4-xxxx (revenue), 5-xxxx (cost), 6-xxxx (opex), 1-14xx (PPN masuk), 2-1xx/2-4xx
        // Investing: non-current asset disposals (1-5xxx credit = reduction)
        // Financing: 3-xxxx (equity), non-current liabilities (2-6xxx, 2-9xxx)

        $operating = 0.0;
        $investing = 0.0;
        $financing = 0.0;

        foreach ($cashAccounts as $cashAccount) {
            $code = $cashAccount->code;
            $id = $cashAccount->id;

            // Get all journal lines for this cash account in the period [from, to] inclusive
            $lines = collect(DB::table('journal_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
                ->where('journal_lines.account_id', $id)
                ->when($from, fn($q) => $q->where('journal_entries.entry_date', '>=', $from))
                ->when($to, fn($q) => $q->where('journal_entries.entry_date', '<=', $to))
                ->when($entityId, fn($q) => $q->where('journal_entries.entity_id', $entityId))
                ->select(
                    'journal_lines.id',
                    'journal_lines.journal_entry_id',
                    'journal_lines.debit',
                    'journal_lines.credit',
                    'journal_entries.entry_date',
                    DB::raw("CONCAT(journal_entries.reference_type, ':', journal_entries.reference_id) as ref")
                )
                ->get());

            foreach ($lines as $line) {
                // Net cash effect for this cash account line (debit = cash in, credit = cash out)
                $netCash = (float) $line->debit - (float) $line->credit;

                if ($netCash == 0) {
                    continue;
                }

                // Find counter account from the same journal entry
                $counterAccount = $this->getCounterAccountCode($id, $line->journal_entry_id);

                if ($this->isOperatingAccount($counterAccount)) {
                    $operating += $netCash;
                } elseif ($this->isInvestingAccount($counterAccount)) {
                    $investing += $netCash;
                } elseif ($this->isFinancingAccount($counterAccount)) {
                    $financing += $netCash;
                } else {
                    // Counter-account (e.g. 1-1230 PIUTANG KARYAWAN for kasbon) is in
                    // no I/F category — default to operating so EVERY cash line is classified.
                    $operating += $netCash;
                }
            }
        }

        $netCash = $operating + $investing + $financing;
        $computedClosing = $openingCash + $netCash;
        // Net must equal closing − opening, otherwise unbalanced.
        $expectedNet = $closingCash - $openingCash;
        $balanced = abs($netCash - $expectedNet) < 0.01 && abs($computedClosing - $closingCash) < 0.01;

        return [
            'operating' => round($operating, 2),
            'investing' => round($investing, 2),
            'financing' => round($financing, 2),
            'opening_cash' => round($openingCash, 2),
            'net_cash' => round($netCash, 2),
            'closing_cash' => round($closingCash, 2),
            'balanced' => $balanced,
        ];
    }

    // -------------------------------------------------------------------------
    // Helper methods
    // -------------------------------------------------------------------------

    /**
     * Sum signed account balances for a given type.
     * Uses debit−credit for expense (5-/6-/8-) and credit−debit for revenue (4-/7-).
     * A credit balance on a debit-normal cost account (e.g. 5-2201 stock surplus)
     * correctly REDUCES cost because the signed balance is negative.
     */
    protected function sumDebitNormal(string $type, ?string $prefix, string $from, string $to, ?int $entityId = null): float
    {
        // Revenue type should sum credit-normal accounts only (excludes contra-revenue
        // like 4-1500 Potongan / 4-1600 Retur which have debit normal balance).
        // Expense type should sum debit-normal accounts only (excludes contra-HPP
        // like 5-1600 Retur Beli / 5-199X01 Potongan Beli which have credit normal).
        $expectedNormal = $type === 'revenue' ? 'credit' : 'debit';

        $query = ChartOfAccount::whereNull('entity_id')
            ->where('type', $type)
            ->where('normal_balance', $expectedNormal)
            ->where('is_active', true);

        if ($prefix !== null) {
            $query->where('code', 'like', $prefix . '-%');
        }

        // K99b: satu query agregat untuk semua akun terpilih (dulu 2 query per akun).
        // Saldo bertanda: debit-kredit untuk beban, kredit-debit untuk pendapatan; akun kontra yang saldonya
        // berlawanan mengurangi (tidak dibuang diam-diam).
        return array_sum($this->balancesFor($query->get(), $from, $to, $entityId));
    }

    /**
     * Saldo bertanda (arah normal akun = positif) untuk sekumpulan akun dengan SATU query.
     * Filter identik dengan getAccountBalance, termasuk pengabaian jurnal Tutup Buku untuk akun laba-rugi (group >= 4).
     *
     * @return array<string,float> kode akun => saldo
     */
    protected function balancesFor($accounts, string $from, string $to, ?int $entityId = null): array
    {
        if ($accounts->isEmpty()) {
            return [];
        }
        $lowGroupIds = $accounts->filter(fn ($a) => (int) $a->group_code < 4)->pluck('id')->all();

        $sums = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $accounts->pluck('id')->all())
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<=', $to))
            ->when($entityId, fn ($q) => $q->where('journal_entries.entity_id', $entityId))
            ->when(! $this->includeClosing, fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('journal_entries.reference_type')
                ->orWhere('journal_entries.reference_type', 'not like', 'year_close:%')
                ->orWhereIn('journal_lines.account_id', $lowGroupIds)))
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id as aid, COALESCE(SUM(journal_lines.debit), 0) as debit, COALESCE(SUM(journal_lines.credit), 0) as credit')
            ->get()
            ->keyBy('aid');

        $out = [];
        foreach ($accounts as $a) {
            $d = (float) ($sums[$a->id]->debit ?? 0);
            $c = (float) ($sums[$a->id]->credit ?? 0);
            $out[$a->code] = $a->normal_balance === 'debit' ? $d - $c : $c - $d;
        }

        return $out;
    }

    /**
     * Get opening equity before $from (excluding 3-3000 which is calculated).
     */
    protected function getOpeningEquity(string $from, ?int $entityId = null): float
    {
        $accounts = ChartOfAccount::whereNull('entity_id')
            ->where('type', 'equity')
            ->where('code', '!=', '3-3000')
            ->where('is_active', true)
            ->get();

        return array_sum($this->balancesFor($accounts, '1970-01-01', $from, $entityId));
    }

    /**
     * Sum other equity movements (3-xxxx except 3-3000) in period.
     */
    protected function sumOtherEquityMovements(string $from, string $to, ?int $entityId = null): float
    {
        $accounts = ChartOfAccount::whereNull('entity_id')
            ->where('type', 'equity')
            ->where('code', '!=', '3-3000')
            ->where('is_active', true)
            ->get();

        return array_sum($this->balancesFor($accounts, $from, $to, $entityId));
    }

    /**
     * Get signed balance for an account from journal_lines.
     * Positive = normal direction.
     */
    protected function getAccountBalance(string $accountCode, string $from, string $to, ?int $entityId = null): float
    {
        $account = ChartOfAccount::where('code', $accountCode)
            ->whereNull('entity_id')
            ->first();

        if (!$account) {
            return 0.0;
        }

        $result = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->id)
            ->when($from, fn($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn($q) => $q->where('journal_entries.entry_date', '<=', $to))
                ->when($entityId, fn($q) => $q->where('journal_entries.entity_id', $entityId))
            ->when(! $this->includeClosing && (int) $account->group_code >= 4, fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('journal_entries.reference_type')->orWhere('journal_entries.reference_type', 'not like', 'year_close:%')))
            ->select(
                DB::raw('COALESCE(SUM(journal_lines.debit), 0) as debit'),
                DB::raw('COALESCE(SUM(journal_lines.credit), 0) as credit')
            )
            ->first();

        $debit = (float) $result->debit;
        $credit = (float) $result->credit;

        // Normal balance determines direction
        if ($account->normal_balance === 'debit') {
            return $debit - $credit;
        }

        return $credit - $debit;
    }

    /**
     * Get counter account code from journal entry.
     */
    protected function getCounterAccountCode(int $accountId, int $journalEntryId): ?string
    {
        // Prefer non-cash counter accounts so multi-cash entries (e.g. capital deposit
        // Dr 1-1110 + Dr 1-1120 / Cr 3-1000) classify by the equity account, not another cash account.
        $counter = DB::table('journal_lines')
            ->where('journal_lines.journal_entry_id', $journalEntryId)
            ->where('journal_lines.account_id', '!=', $accountId)
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
            ->whereNot('chart_of_accounts.code', 'LIKE', '1-11%')
            ->select('chart_of_accounts.code')
            ->first();

        if ($counter) {
            return $counter->code;
        }

        // Fallback: if all counter accounts are cash/bank, return the first one
        $fallback = DB::table('journal_lines')
            ->where('journal_lines.journal_entry_id', $journalEntryId)
            ->where('journal_lines.account_id', '!=', $accountId)
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
            ->select('chart_of_accounts.code')
            ->first();

        return $fallback?->code;
    }

    /**
     * Check if code is current asset (1-1xxx/1-2xxx).
     */
    protected function isCurrentAsset(string $code): bool
    {
        // 1-1xxx or 1-2xxx pattern but NOT 1-2000 PERSEDIAAN (which is 1-2010, current)
        // Actually per TODO: 1-1xxx/1-2xxx all current assets
        return (bool) preg_match('/^1-(1\d{3}|2\d{3})$/', $code);
    }

    /**
     * Check if code is current liability (2-1xxx..2-4xxx).
     */
    protected function isCurrentLiability(string $code): bool
    {
        return (bool) preg_match('/^2-(1\d{3}|2\d{3}|3\d{3}|4\d{3})$/', $code);
    }

    /**
     * Check if account is operating (revenue, cost, opex, related cash accounts).
     */
    protected function isOperatingAccount(?string $code): bool
    {
        if (!$code) {
            return false;
        }
        // 4-xxxx revenue, 5-xxxx cost, 6-xxxx opex
        // Related to cash: 1-11xx, 1-14xx (PPN), 2-11x/2-4x (related liabilities)
        return (bool) preg_match('/^(4-|5-|6-|1-11|1-14|2-11|2-4)/', $code);
    }

    /**
     * Check if account is investing (non-current assets).
     */
    protected function isInvestingAccount(?string $code): bool
    {
        if (!$code) {
            return false;
        }
        // 1-5xxx aset tetap, 1-3xxx peralitan (disposal)
        return (bool) preg_match('/^1-(3\d{2}|5\d{2})$/', $code);
    }

    /**
     * Check if account is financing (equity, non-current liabilities).
     */
    protected function isFinancingAccount(?string $code): bool
    {
        if (!$code) {
            return false;
        }
        // 3-xxxx equity, 2-6xxx/2-9xxx non-current liabilities
        return (bool) preg_match('/^(3-|2-6|2-9)/', $code);
    }
}