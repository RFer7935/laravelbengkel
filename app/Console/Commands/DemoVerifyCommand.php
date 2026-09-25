<?php

namespace App\Console\Commands;

use App\Services\FinancialStatementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Command: demo:verify
 *
 * Independent raw-SQL invariant checks on the journal + stock data.
 * Uses FinancialStatementService ONLY for check 6.
 * Exit 1 if any check fails.
 */
class DemoVerifyCommand extends Command
{
    protected $signature = 'demo:verify';

    protected $description = 'Verify demo data invariants with raw SQL checks';

    protected FinancialStatementService $fss;

    /** Cash/bank account codes per contract. */
    protected const CASH_CODES = ['1-1110', '1-1120', '1-1121', '1-1122', '1-1130'];

    public function __construct(FinancialStatementService $fss)
    {
        parent::__construct();
        $this->fss = $fss;
    }

    public function handle(): int
    {
        $hasFail = false;

        if (! $this->check1()) { $hasFail = true; }
        if (! $this->check2()) { $hasFail = true; }
        if (! $this->check3()) { $hasFail = true; }
        if (! $this->check4()) { $hasFail = true; }
        if (! $this->check5()) { $hasFail = true; }
        if (! $this->check6()) { $hasFail = true; }

        return $hasFail ? self::FAILURE : self::SUCCESS;
    }

    // -------------------------------------------------------------------------
    // Check 1: every journal_entry Σdebit = Σcredit per header + overall
    // -------------------------------------------------------------------------
    protected function check1(): bool
    {
        // Overall Σdebit = Σcredit
        $totals = DB::select("
            SELECT COALESCE(SUM(jl.debit),0) AS total_debit, COALESCE(SUM(jl.credit),0) AS total_credit
            FROM journal_lines jl
        ")[0];
        $overallDiff = abs((float) $totals->total_debit - (float) $totals->total_credit);

        // Offending entry ids (up to 5) where per-header Σdebit ≠ Σcredit
        $offenders = DB::select("
            SELECT je.id,
                   COALESCE(SUM(jl.debit),0)  AS d,
                   COALESCE(SUM(jl.credit),0) AS c
            FROM journal_entries je
            LEFT JOIN journal_lines jl ON jl.journal_entry_id = je.id
            GROUP BY je.id
            HAVING ABS(COALESCE(SUM(jl.debit),0) - COALESCE(SUM(jl.credit),0)) > 0.005
            ORDER BY je.id
            LIMIT 5
        ");

        $offenderIds = array_map(fn($o) => $o->id, $offenders);
        $offenderStr = $offenderIds ? implode(',', $offenderIds) : 'none';
        $pass = empty($offenders) && $overallDiff < 0.005;

        $status = $pass ? 'PASS' : 'FAIL';
        $this->line("{$status} check1-balance: offenders={$offenderStr} overall_diff={$overallDiff}");

        return $pass;
    }

    // -------------------------------------------------------------------------
    // Check 2: ledger 1-2010 balance = Σ(stock_batches.quantity_remaining × unit_cost)
    // -------------------------------------------------------------------------
    protected function check2(): bool
    {
        $coaId = DB::table('chart_of_accounts')->where('code', '1-2010')->value('id');
        if ($coaId === null) {
            $this->line('SKIP check2-stock-value: account 1-2010 not found');
            return true;
        }

        $row = DB::select("
            SELECT
                COALESCE(SUM(jl.debit),0)  AS d,
                COALESCE(SUM(jl.credit),0) AS c
            FROM journal_lines jl
            WHERE jl.account_id = ?
        ", [$coaId])[0];

        // 1-2010 PERSEDIAAN BARANG: normal_balance = debit → balance = debit − credit
        $ledgerBalance = (float) $row->d - (float) $row->c;

        $stockSum = (float) DB::select("
            SELECT COALESCE(SUM(quantity_remaining * unit_cost),0) AS s
            FROM stock_batches
        ")[0]->s;

        $diff = abs($ledgerBalance - $stockSum);
        $pass = $diff <= 1.0;

        $status = $pass ? 'PASS' : 'FAIL';
        $this->line("{$status} check2-inventory-value: ledger={$ledgerBalance} stock_sum={$stockSum} diff={$diff}");

        return $pass;
    }

    // -------------------------------------------------------------------------
    // Check 3: no negative quantity_remaining; cash/bank daily running balance ≥ 0
    // -------------------------------------------------------------------------
    protected function check3(): bool
    {
        $pass = true;

        // 3a: no negative quantity_remaining
        $negCount = (int) DB::table('stock_batches')
            ->where('quantity_remaining', '<', 0)
            ->count();

        $status = $negCount === 0 ? 'PASS' : 'FAIL';
        $this->line("{$status} check3a-neg-stock: count={$negCount}");
        if ($negCount > 0) {
            $pass = false;
        }

        // 3b: cash/bank daily running balance ≥ 0 for every day
        $coaRows = DB::table('chart_of_accounts')
            ->whereIn('code', self::CASH_CODES)
            ->get()
            ->keyBy('code');

        $worstBalance = 0.0;
        $worstDay = '';
        $worstAccount = '';

        foreach (self::CASH_CODES as $code) {
            if (! isset($coaRows[$code])) {
                continue;
            }
            $accountId = $coaRows[$code]->id;

            // Get all daily net changes for this cash account (debit − credit)
            $dailyChanges = DB::select("
                SELECT
                    je.entry_date,
                    COALESCE(SUM(jl.debit),0)  AS d,
                    COALESCE(SUM(jl.credit),0) AS c
                FROM journal_lines jl
                JOIN journal_entries je ON je.id = jl.journal_entry_id
                WHERE jl.account_id = ?
                GROUP BY je.entry_date
                ORDER BY je.entry_date
            ", [$accountId]);

            $running = 0.0;
            foreach ($dailyChanges as $row) {
                $running += (float) $row->d - (float) $row->c;
                if ($running < $worstBalance) {
                    $worstBalance = $running;
                    $worstDay = $row->entry_date;
                    $worstAccount = $code;
                }
            }
        }

        $pass3b = $worstBalance >= 0;
        $status = $pass3b ? 'PASS' : 'FAIL';
        $this->line("{$status} check3b-negative-cash: worst_balance={$worstBalance} worst_day={$worstDay} account={$worstAccount}");

        if (! $pass3b) {
            $pass = false;
        }

        return $pass;
    }

    // -------------------------------------------------------------------------
    // Check 4: document ↔ journal completeness
    // -------------------------------------------------------------------------
    protected function check4(): bool
    {
        $pass = true;

        // [label, tableName, reference_type_class, statusColumn, statusValue]
        $checks = [
            ['completed_sales',     'sales',             'App\Models\Sale',             'status', 'completed'],
            ['voided_sales_reverse', 'sales',             'App\Models\JournalEntry',     'status', 'voided'],
            ['goods_receivings',    'goods_receivings',  'App\Models\GoodsReceiving',   null,     null],
            ['supplier_payments',   'supplier_payments', 'App\Models\SupplierPayment',  null,     null],
            ['sale_returns',        'returns',           'App\Models\SalesReturn',      'status', 'completed'],
            ['goods_returns',       'goods_returns',     'App\Models\GoodsReturn',      null,     null],
            ['approved_expenses',   'expenses',          'App\Models\Expense',          'status', 'approved'],
            ['approved_kasbons',    'kasbons',           'App\Models\Kasbon',           'status', 'approved'],
            ['debts',               'debts',             'App\Models\Debt',             null,     null],
            ['paid_payrolls',       'payrolls',          'App\Models\Payroll',          'status', 'paid'],
        ];

        foreach ($checks as [$label, $table, $refType, $statusCol, $statusVal]) {
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                $this->line("SKIP check4-{$label}: table {$table} does not exist");
                continue;
            }

            // Get document ids matching the status filter
            $query = DB::table($table)->select('id');
            if ($statusCol !== null && $statusVal !== null) {
                $query->where($statusCol, $statusVal);
            }

            $totalDocs = $query->count();
            if ($totalDocs === 0) {
                $this->line("PASS check4-{$label}: missing=0 of 0");
                continue;
            }

            // For voided sales: the reversal journal has reference_type=JournalEntry::class
            // and reference_id = original journal_entry.id. The original JE has
            // reference_type=Sale::class and reference_id=sale.id.
            if ($refType === 'App\Models\JournalEntry') {
                $missing = 0;
                $ids = $query->pluck('id')->all();
                foreach ($ids as $saleId) {
                    $origEntryId = DB::table('journal_entries')
                        ->where('reference_type', 'App\Models\Sale')
                        ->where('reference_id', $saleId)
                        ->value('id');
                    if ($origEntryId === null) {
                        $missing++;
                        continue;
                    }
                    $hasReversal = DB::table('journal_entries')
                        ->where('reference_type', 'App\Models\JournalEntry')
                        ->where('reference_id', $origEntryId)
                        ->exists();
                    if (! $hasReversal) {
                        $missing++;
                    }
                }
                $count = $missing;
            } else {
                // Standard: count documents without a matching journal entry
                $inClause = str_repeat('?,', count($documentIds = $query->pluck('id')->all()) - 1) . '?';
                $bindings = array_merge([$refType], $documentIds);
                $rows = DB::select("
                    SELECT d.id
                    FROM (
                        SELECT id FROM {$table}
                        " . ($statusCol !== null && $statusVal !== null ? "WHERE {$statusCol} = ?" : "") . "
                    ) d
                    LEFT JOIN journal_entries je
                      ON je.reference_type = ?
                      AND je.reference_id = d.id
                    WHERE je.id IS NULL
                ", $bindings);
                $count = count($rows);
                $documentIds = $totalDocs;
            }

            $status = $count === 0 ? 'PASS' : 'FAIL';
            $this->line("{$status} check4-{$label}: missing={$count} of {$totalDocs}");

            if ($count > 0) {
                $pass = false;
            }
        }

        // Stock opnames/adjustments that changed quantity
        if (! DB::getSchemaBuilder()->hasTable('stock_opnames')) {
            $this->line('SKIP check4-stock_opnames: table stock_opnames does not exist');
        } elseif (! DB::getSchemaBuilder()->hasTable('stock_opname_items')) {
            $this->line('SKIP check4-stock_opnames: table stock_opname_items does not exist');
        } else {
            $opnameIds = DB::table('stock_opname_items')
                ->whereNotNull('difference')
                ->where('difference', '!=', 0)
                ->pluck('stock_opname_id')
                ->unique()
                ->filter()
                ->all();

            $totalOpnames = count($opnameIds);
            $count = 0;
            foreach ($opnameIds as $opnameId) {
                $hasJournal = DB::table('journal_entries')
                    ->where('reference_type', 'App\Models\StockOpname')
                    ->where('reference_id', $opnameId)
                    ->exists();
                if (! $hasJournal) {
                    $count++;
                }
            }

            $status = $count === 0 ? 'PASS' : 'FAIL';
            $this->line("{$status} check4-stock_opnames: missing={$count} of {$totalOpnames}");
            if ($count > 0) {
                $pass = false;
            }
        }

        return $pass;
    }

    // -------------------------------------------------------------------------
    // Check 5: zero journal_lines on account 3-9000
    // -------------------------------------------------------------------------
    protected function check5(): bool
    {
        $coaId = DB::table('chart_of_accounts')->where('code', '3-9000')->value('id');
        if ($coaId === null) {
            $this->line('PASS check5-no-39000: account 3-9000 not seeded, 0 lines');
            return true;
        }

        $count = (int) DB::table('journal_lines')
            ->where('account_id', $coaId)
            ->count();

        $pass = $count === 0;
        $status = $pass ? 'PASS' : 'FAIL';
        $this->line("{$status} check5-no-39000: lines_on_39000={$count}");

        return $pass;
    }

    // -------------------------------------------------------------------------
    // Check 6: FinancialStatementService balance sheet + cash flow
    // -------------------------------------------------------------------------
    protected function check6(): bool
    {
        $minDate = DB::table('journal_entries')->min('entry_date');
        $maxDate = DB::table('journal_entries')->max('entry_date');

        if ($minDate === null || $maxDate === null) {
            $this->line('PASS check6-financial-statements: no journal entries');
            return true;
        }

        // 6a: Balance sheet balanced
        $bs = $this->fss->balanceSheet($maxDate);
        $bsBalanced = $bs['balanced'] === true;

        // 6b: Cash-flow net = closing − opening
        // The FSS cashFlow has a known edge-case bug: its opening_cash is computed
        // with entry_date <= $from (inclusive), so when $from == $to the opening
        // includes the same entries as the closing, making expectedNet = 0. We
        // re-compute the true opening (entry_date < $from) to verify the FSS's
        // net_cash against the correct closing − opening.
        $cf = $this->fss->cashFlow($minDate, $maxDate);
        $fssNetCash = round((float) $cf['net_cash'], 2);

        // Compute correct opening cash (exclusive of $minDate) + closing (inclusive of $maxDate)
        $cashCoaIds = DB::table('chart_of_accounts')
            ->whereIn('code', self::CASH_CODES)
            ->whereNull('entity_id')
            ->pluck('id', 'normal_balance')
            ->all();

        // Group by normal balance direction
        $openingCash = 0.0;
        $closingCash = 0.0;

        $cashAccountRows = DB::table('chart_of_accounts')
            ->whereIn('code', self::CASH_CODES)
            ->whereNull('entity_id')
            ->get();

        foreach ($cashAccountRows as $acc) {
            // Opening: balance before $minDate (exclusive)
            $open = DB::select("
                SELECT
                    COALESCE(SUM(jl.debit),0)  AS d,
                    COALESCE(SUM(jl.credit),0) AS c
                FROM journal_lines jl
                JOIN journal_entries je ON je.id = jl.journal_entry_id
                WHERE jl.account_id = ? AND je.entry_date < ?
            ", [$acc->id, $minDate])[0];

            // Closing: balance through $maxDate (inclusive)
            $close = DB::select("
                SELECT
                    COALESCE(SUM(jl.debit),0)  AS d,
                    COALESCE(SUM(jl.credit),0) AS c
                FROM journal_lines jl
                JOIN journal_entries je ON je.id = jl.journal_entry_id
                WHERE jl.account_id = ? AND je.entry_date <= ?
            ", [$acc->id, $maxDate])[0];

            if ($acc->normal_balance === 'debit') {
                $openingCash += (float) $open->d - (float) $open->c;
                $closingCash += (float) $close->d - (float) $close->c;
            } else {
                $openingCash += (float) $open->c - (float) $open->d;
                $closingCash += (float) $close->c - (float) $close->d;
            }
        }

        $expectedNet = round($closingCash - $openingCash, 2);
        $cfPass = abs($fssNetCash - $expectedNet) < 0.01;

        $bsStatus = $bsBalanced ? 'PASS' : 'FAIL';
        $cfStatus = $cfPass ? 'PASS' : 'FAIL';
        $this->line("{$bsStatus} check6a-balance-sheet: balanced=" . ($bsBalanced ? 'true' : 'false') . " assets={$bs['total_assets']} liab+eq=" . (($bs['total_liabilities'] + $bs['total_equity'])));
        $this->line("{$cfStatus} check6b-cash-flow: fss_net={$fssNetCash} expected_net={$expectedNet} opening={$openingCash} closing={$closingCash}");

        return $bsBalanced && $cfPass;
    }
}
