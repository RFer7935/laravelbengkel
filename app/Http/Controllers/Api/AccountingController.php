<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\Sale;
use App\Models\Expense;
use App\Models\GoodsReceiving;
use App\Models\StockBatch;
use App\Models\SaleItemBatch;
use App\Models\Payroll;
use App\Models\JournalLine;
use App\Models\Setting;
use App\Services\LedgerBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AccountingController extends Controller
{
    // ─────────── PRIVATE CONSTANTS (from 864324f for derived calculations) ───────────

    private const CODE_PENDAPATAN_JASA = '4-2000';
    private const CODE_PENDAPATAN_JUAL = '4-1100';
    private const CODE_HPP = '5-1300';
    private const CODE_BEBAN_GAJI = '6-3001';
    private const CODE_BEBAN_SEWA = '6-1101';
    private const CODE_BEBAN_LISTRIK = '6-1100';
    private const CODE_BEBAN_ATK = '6-1102';
    private const CODE_BEBAN_PEMASARAN = '6-2000';
    private const CODE_BEBAN_PENYUSUTAN = '6-5001';
    private const CODE_PERSEDIAAN = '1-2010';
    private const CODE_KAS = '1-1110';
    private const CODE_HUTANG_USAHA = '2-1101';
    private const CODE_PPN_MASUKAN = '1-1410';
    private const CODE_PPN_KELUARAN = '2-4110';

    // ─────────── PERIOD HELPERS ───────────

    /**
     * Batas atas EKSKLUSIF suatu periode (hari pertama periode berikutnya).
     */
    private static function periodStart(int $year, int $month, string $period = 'monthly'): string
    {
        return $period === 'yearly'
            ? sprintf('%04d-01-01', $year)
            : sprintf('%04d-%02d-01', $year, $month);
    }

    private static function periodEndExclusive(string $startDate, string $period = 'monthly'): string
    {
        return $period === 'yearly'
            ? date('Y-m-d', strtotime($startDate . ' +1 year'))
            : date('Y-m-d', strtotime($startDate . ' +1 month'));
    }

    // ─────────── PUBLIC ENDPOINTS ───────────

    /**
     * Get chart of accounts.
     */
    public function chartOfAccounts(Request $request): JsonResponse
    {
        $query = ChartOfAccount::where('is_active', true);

        if ($request->entity_id) {
            $query->where(function ($q) use ($request) {
                $q->where('entity_id', $request->entity_id)
                  ->orWhereNull('entity_id');
            });
        }

        $accounts = $query->orderBy('code')->get();

        return response()->json([
            'accounts' => $accounts,
            'total' => $accounts->count(),
        ]);
    }

    /**
     * Trial balance konsolidasi + internal breakdown.
     * Default: seluruh badan usaha.
     * Dengan entity_id: internal scope per gudang + disclaimer.
     */
    public function trialBalance(Request $request): JsonResponse
    {
        $period = $request->period ?? 'monthly';
        $month = $request->month ?? now()->month;
        $year = $request->year ?? now()->year;
        $entityId = $request->entity_id;

        $scope = $entityId ? 'internal' : 'consolidated';
        $disclaimer = $entityId ? 'Analisis internal per gudang — bukan laporan keuangan.' : null;

        $startDate = self::periodStart((int) $year, (int) $month, $period);
        $endDate = self::periodEndExclusive($startDate, $period);

        /** @var LedgerBalanceService $service */
        $service = app(LedgerBalanceService::class);

        // Consolidated balances: CLOSING BALANCE as at end of period = all entries from
        // beginning of ledger up to $endDate. Pass null for $from so the service
        // includes everything up to the end of the selected period (not just
        // that period's movement).
        $consolidatedData = $service->balances(null, $endDate, null);
        $isBalanced = abs($consolidatedData['total_debit'] - $consolidatedData['total_credit']) < 0.01;

        $consolidated = [
            'accounts'     => $consolidatedData['accounts'],
            'total_debit'  => $consolidatedData['total_debit'],
            'total_credit' => $consolidatedData['total_credit'],
            'is_balanced'  => $isBalanced,
        ];

        // Determine entities for internal breakdown
        if ($entityId) {
            $entities = Entity::where('id', $entityId)->get();
        } else {
            $entities = Entity::bookable()->get();
        }

        // Internal breakdown per entity — OLD derived calculation (864324f)
        $internalBreakdown = [];
        foreach ($entities as $entity) {
            $balances = $this->calculateEntityBalances($entity, $period, $month, $year);

            $internalBreakdown[] = [
                'entity_id'   => $entity->id,
                'entity_name' => $entity->name,
                'accounts'    => $balances['accounts'],
                'total_debit' => $balances['total_debit'],
                'total_credit' => $balances['total_credit'],
                'disclaimer'  => 'Analisis internal per gudang — bukan laporan keuangan.',
            ];
        }

        $response = [
            'consolidated'       => $consolidated,
            'internal_breakdown' => $internalBreakdown,
            'scope'              => $scope,
            'period'             => $period,
            'month'              => $month,
            'year'               => $year,
        ];

        if ($disclaimer) {
            $response['disclaimer'] = $disclaimer;
        }

        return response()->json($response);
    }

    /**
     * General ledger (Buku Besar) for a specific account.
     * Default: seluruh badan usaha (tidak ada filter entity_id).
     * Dengan entity_id: internal scope + disclaimer.
     */
    public function generalLedger(Request $request): JsonResponse
    {
        $request->validate([
            'account_id' => 'required|exists:chart_of_accounts,id',
        ]);

        $account = ChartOfAccount::findOrFail($request->account_id);
        $entityId = $request->entity_id;
        $month = $request->month ?? now()->month;
        $year = $request->year ?? now()->year;

        $startDate = self::periodStart((int) $year, (int) $month);
        $endDate = self::periodEndExclusive($startDate);

        // Determine scope
        $scope = $entityId ? 'internal' : 'consolidated';
        $disclaimer = $entityId ? 'Analisis internal per gudang — bukan laporan keuangan.' : null;

        /** @var LedgerBalanceService $service */
        $service = app(LedgerBalanceService::class);

        if ($entityId) {
            // Internal scope — OLD derived calculation (864324f)
            $entries = [];
            $totalDebit = 0;
            $totalCredit = 0;

            switch ($account->type) {
                case 'revenue':
                    $revenueData = $this->getRevenueEntries($account, $entityId, $startDate, $endDate);
                    $entries = $revenueData['entries'];
                    $totalDebit = $revenueData['total_debit'];
                    $totalCredit = $revenueData['total_credit'];
                    break;

                case 'expense':
                    $expenseData = $this->getExpenseEntries($account, $entityId, $startDate, $endDate);
                    $entries = $expenseData['entries'];
                    $totalDebit = $expenseData['total_debit'];
                    $totalCredit = $expenseData['total_credit'];
                    break;

                case 'asset':
                    $assetData = $this->getAssetEntries($account, $entityId, $startDate, $endDate);
                    $entries = $assetData['entries'];
                    $totalDebit = $assetData['total_debit'];
                    $totalCredit = $assetData['total_credit'];
                    break;

                default:
                    $entries = [];
            }

            $response = [
                'account'      => $account,
                'period'       => ['month' => (int)$month, 'year' => (int)$year],
                'scope'        => $scope,
                'entries'      => $entries,
                'total_debit'  => $totalDebit,
                'total_credit' => $totalCredit,
                'balance'      => $totalDebit - $totalCredit,
            ];
        } else {
            // Consolidated — from the JOURNAL
            $ledgerData = $service->ledger($account->code, $startDate, $endDate, null);

            $response = [
                'account'      => $account,
                'period'       => ['month' => (int)$month, 'year' => (int)$year],
                'scope'        => $scope,
                'entries'      => $ledgerData['entries'],
                'total_debit'  => $ledgerData['total_debit'],
                'total_credit' => $ledgerData['total_credit'],
                'balance'      => $ledgerData['balance'],
            ];
        }

        if ($disclaimer) {
            $response['disclaimer'] = $disclaimer;
        }

        return response()->json($response);
    }

    /**
     * Tax report (SPT) per entity.
     * Monthly omzet & pembelian for SPT reporting.
     */
    public function taxReport(Request $request): JsonResponse
    {
        $entityId = $request->entity_id;
        $year = $request->year ?? now()->year;

        $entities = $entityId
            ? Entity::where('id', $entityId)->get()
            : Entity::bookable()->get();

        $result = [];
        $taxRate = (float) Setting::get('tax_rate', 11);

        // Pre-compute monthly VAT once at company level from consolidated journal.
        // Sales journals have entity_id = NULL; VAT must not be filtered by entity.
        $monthlyVat = [];
        $yearlyPpnKeluaran = 0.0;
        $yearlyPpnMasukan = 0.0;

        for ($m = 1; $m <= 12; $m++) {
            $startDate = self::periodStart((int) $year, (int) $m);
            $endDate = self::periodEndExclusive($startDate);

            // C8: PPN Keluaran — consolidated journal, NO entity_id filter.
            $vOut = (float) DB::table('journal_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
                ->where('chart_of_accounts.code', '2-4110')
                ->whereDate('journal_entries.entry_date', '>=', $startDate)
                ->whereDate('journal_entries.entry_date', '<', $endDate)
                ->value(DB::raw('COALESCE(SUM(journal_lines.credit - journal_lines.debit), 0)')) ?? 0;

            // C8: PPN Masukan — consolidated journal, NO entity_id filter.
            $vIn = (float) DB::table('journal_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
                ->where('chart_of_accounts.code', '1-1410')
                ->whereDate('journal_entries.entry_date', '>=', $startDate)
                ->whereDate('journal_entries.entry_date', '<', $endDate)
                ->value(DB::raw('COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0)')) ?? 0;

            $monthlyVat[$m] = [
                'ppn_omzet'      => round($vOut, 2),
                'ppn_pembelian'  => round($vIn, 2),
            ];
            $yearlyPpnKeluaran += $monthlyVat[$m]['ppn_omzet'];
            $yearlyPpnMasukan += $monthlyVat[$m]['ppn_pembelian'];
        }
        $yearlyPpnKeluaran = round($yearlyPpnKeluaran, 2);
        $yearlyPpnMasukan = round($yearlyPpnMasukan, 2);

        foreach ($entities as $entity) {
            $monthlyData = [];

            for ($m = 1; $m <= 12; $m++) {
                $startDate = self::periodStart((int) $year, (int) $m);
                $endDate = self::periodEndExclusive($startDate);

                // Monthly omzet (completed sales) — scope per entity via stock_batches
                $monthlyOmzet = DB::table('sale_item_batches')
                    ->join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                    ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('stock_batches.entity_id', $entity->id)
                    ->where('sales.status', 'completed')
                    ->where('sales.created_at', '>=', $startDate)
                    ->where('sales.created_at', '<', $endDate)
                    ->sum(DB::raw('sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal')) ?? 0;

                // Monthly purchases (goods receiving) — calculate from items
                $monthlyPembelian = DB::table('goods_receiving_items')
                    ->join('goods_receivings', 'goods_receivings.id', '=', 'goods_receiving_items.receiving_id')
                    ->where('goods_receivings.entity_id', $entity->id)
                    ->where('goods_receivings.created_at', '>=', $startDate)
                    ->where('goods_receivings.created_at', '<', $endDate)
                    ->sum(DB::raw('goods_receiving_items.quantity * goods_receiving_items.purchase_price')) ?? 0;

                // VAT is company-level: use pre-computed consolidated values
                $vat = $monthlyVat[$m] ?? ['ppn_omzet' => 0.0, 'ppn_pembelian' => 0.0];

                $monthlyData[] = [
                    'month'            => $m,
                    'month_name'       => date('F', mktime(0, 0, 0, $m, 1)),
                    'omzet'            => (float) $monthlyOmzet,
                    'pembelian'        => (float) $monthlyPembelian,
                    'ppn_omzet'        => $vat['ppn_omzet'],
                    'ppn_pembelian'    => $vat['ppn_pembelian'],
                ];
            }

            $yearTotalOmzet = array_sum(array_column($monthlyData, 'omzet'));
            $yearTotalPembelian = array_sum(array_column($monthlyData, 'pembelian'));

            // K97c: PPN keluaran dibukukan di entitas pemungutnya (hanya PKP); tampilkan per entitas + statusnya.
            $yearStart = self::periodStart((int) $year, 1);
            $yearEnd = self::periodEndExclusive(self::periodStart((int) $year, 12));
            $entityPpn = (float) DB::table('journal_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
                ->where('chart_of_accounts.code', '2-4110')
                ->where('journal_entries.entity_id', $entity->id)
                ->whereDate('journal_entries.entry_date', '>=', $yearStart)
                ->whereDate('journal_entries.entry_date', '<', $yearEnd)
                ->value(DB::raw('COALESCE(SUM(journal_lines.credit - journal_lines.debit), 0)')) ?? 0;
            // VAT totals are pre-computed as company-level (not summed per entity)

            $result[] = [
                'entity_id'              => $entity->id,
                'entity_name'            => $entity->name,
                'year'                   => (int)$year,
                'is_pkp'                 => (bool) $entity->is_pkp,
                'ppn_keluaran_entitas'   => round($entityPpn, 2),
                'monthly'                => $monthlyData,
                'year_total_omzet'       => round((float) $yearTotalOmzet, 2),
                'year_total_pembelian'   => round((float) $yearTotalPembelian, 2),
                // VAT is company-level, not per-entity — per-entity fields are zero.
                'ppn_terutang'           => 0.0,
                'ppn_masukan'            => 0.0,
            ];
        }

        return response()->json([
            'entities'        => $result,
            'year'            => (int)$year,
            'ppn_terutang'    => $yearlyPpnKeluaran,   // Company-level, counted once
            'ppn_masukan'     => $yearlyPpnMasukan,    // Company-level, counted once
        ]);
    }

    /**
     * Saldo awal & modal awal report.
     * Default: konsolidasi (seluruh badan usaha).
     * Dengan entity_id: internal per gudang + disclaimer.
     */
    public function initialBalance(Request $request): JsonResponse
    {
        $entityId = $request->entity_id;

        /** @var LedgerBalanceService $service */
        $service = app(LedgerBalanceService::class);

        // Get equity accounts (company-level: entity_id IS NULL) for consolidated
        $equityAccounts = ChartOfAccount::where('type', 'equity')
            ->whereNull('entity_id')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        // Get asset accounts (company-level: entity_id IS NULL) for consolidated
        $assetAccounts = ChartOfAccount::where('type', 'asset')
            ->whereNull('entity_id')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        // Get liability accounts (company-level: entity_id IS NULL) for consolidated
        $liabilityAccounts = ChartOfAccount::where('type', 'liability')
            ->whereNull('entity_id')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        if ($entityId) {
            // Internal scope — use ledger figures from journal.
            $entity = Entity::find($entityId);

            // For internal scope, get entity-specific accounts too
            $equityAccounts = ChartOfAccount::where('type', 'equity')
                ->where(function ($q) use ($entityId) {
                    $q->where('entity_id', $entityId)
                      ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $assetAccounts = ChartOfAccount::where('type', 'asset')
                ->where(function ($q) use ($entityId) {
                    $q->where('entity_id', $entityId)
                      ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $liabilityAccounts = ChartOfAccount::where('type', 'liability')
                ->where(function ($q) use ($entityId) {
                    $q->where('entity_id', $entityId)
                      ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            // C30: Ledger-based balances instead of derived calculations
            $inventoryValue = (float) $service->ledger('1-2010', null, null, $entityId)['balance'] ?? 0;
            $cashBankCodes = ['1-1110', '1-1120', '1-1121', '1-1122', '1-1130'];
            $cashBankBalance = 0.0;
            foreach ($cashBankCodes as $code) {
                $cashBankBalance += (float) $service->ledger($code, null, null, $entityId)['balance'] ?? 0;
            }

            // Modal = sum of equity account balances from journal
            $modalBalance = 0.0;
            foreach ($equityAccounts as $eqAccount) {
                $modalBalance += (float) $service->ledger($eqAccount->code, null, null, $entityId)['balance'] ?? 0;
            }

            // Sum total assets and liabilities for entity
            $totalEntityAssets = 0.0;
            $totalEntityLiabilities = 0.0;
            foreach ($assetAccounts as $acc) {
                $totalEntityAssets += (float) $service->ledger($acc->code, null, null, $entityId)['balance'] ?? 0;
            }
            foreach ($liabilityAccounts as $acc) {
                $totalEntityLiabilities += (float) $service->ledger($acc->code, null, null, $entityId)['balance'] ?? 0;
            }

            $estimatedNetWorth = $totalEntityAssets - $totalEntityLiabilities;

            return response()->json([
                'scope'                  => 'internal',
                'entity_id'              => $entityId,
                'entity_name'            => $entity?->name,
                'equity_accounts'        => $equityAccounts,
                'asset_accounts'         => $assetAccounts,
                'inventory_value'        => $inventoryValue,
                'cash_bank_balance'      => $cashBankBalance,
                'modal_balance'          => $modalBalance,
                'estimated_net_worth'    => $estimatedNetWorth,
                'disclaimer'             => 'Analisis internal per gudang — bukan laporan keuangan.',
            ]);
        }

        // Consolidated — all entities + NULL — from the JOURNAL
        $consolidatedData = $service->balances(null, null, null);
        $accountBalances = collect($consolidatedData['accounts'])->keyBy('code');

        $inventoryValue = (float) ($accountBalances->get('1-2010', ['balance' => 0])['balance'] ?? 0);

        // Sum all cash/bank accounts
        $cashBankCodes = ['1-1110', '1-1120', '1-1121', '1-1122', '1-1130'];
        $cashBankBalance = 0.0;
        foreach ($cashBankCodes as $code) {
            $cashBankBalance += (float) ($accountBalances->get($code, ['balance' => 0])['balance'] ?? 0);
        }

        // Sum all equity accounts
        $modalBalance = 0.0;
        foreach ($equityAccounts as $eqAccount) {
            $modalBalance += (float) ($accountBalances->get($eqAccount->code, ['balance' => 0])['balance'] ?? 0);
        }

        // Sum total assets and liabilities from consolidated balances
        $totalAssets = 0.0;
        $totalLiabilities = 0.0;
        foreach ($consolidatedData['accounts'] as $account) {
            if ($account['type'] === 'asset') {
                $totalAssets += (float) $account['balance'];
            }
            if ($account['type'] === 'liability') {
                $totalLiabilities += (float) $account['balance'];
            }
        }
        $consolidatedNetWorth = $totalAssets - $totalLiabilities;

        // Internal breakdown per entity — from the JOURNAL
        $internalBreakdown = [];
        $cashBankCodes = ['1-1110', '1-1120', '1-1121', '1-1122', '1-1130'];
        $entities = Entity::bookable()->get();
        foreach ($entities as $entity) {
            $entityEquityAccounts = ChartOfAccount::where('type', 'equity')
                ->where(function ($q) use ($entity) {
                    $q->where('entity_id', $entity->id)
                      ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $entityAssetAccounts = ChartOfAccount::where('type', 'asset')
                ->where(function ($q) use ($entity) {
                    $q->where('entity_id', $entity->id)
                      ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $entityLiabilityAccounts = ChartOfAccount::where('type', 'liability')
                ->where(function ($q) use ($entity) {
                    $q->where('entity_id', $entity->id)
                      ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            // C30: Ledger-based values per entity
            $entityInventory = (float) $service->ledger('1-2010', null, null, $entity->id)['balance'] ?? 0;
            $entityCashBank = 0.0;
            foreach ($cashBankCodes as $code) {
                $entityCashBank += (float) $service->ledger($code, null, null, $entity->id)['balance'] ?? 0;
            }
            $entityModal = 0.0;
            foreach ($entityEquityAccounts as $eqAccount) {
                $entityModal += (float) $service->ledger($eqAccount->code, null, null, $entity->id)['balance'] ?? 0;
            }

            // Sum total assets and liabilities for this entity
            $totalEntityAssets = 0.0;
            $totalEntityLiabilities = 0.0;
            foreach ($entityAssetAccounts as $acc) {
                $totalEntityAssets += (float) $service->ledger($acc->code, null, null, $entity->id)['balance'] ?? 0;
            }
            foreach ($entityLiabilityAccounts as $acc) {
                $totalEntityLiabilities += (float) $service->ledger($acc->code, null, null, $entity->id)['balance'] ?? 0;
            }

            $internalBreakdown[] = [
                'entity_id'           => $entity->id,
                'entity_name'         => $entity->name,
                'equity_accounts'     => $entityEquityAccounts,
                'asset_accounts'      => $entityAssetAccounts,
                'inventory_value'     => $entityInventory,
                'cash_bank_balance'   => $entityCashBank,
                'modal_balance'       => $entityModal,
                'estimated_net_worth' => $totalEntityAssets - $totalEntityLiabilities,
                'disclaimer'          => 'Analisis internal per gudang — bukan laporan keuangan.',
            ];
        }

        return response()->json([
            'scope'                  => 'consolidated',
            'equity_accounts'        => $equityAccounts,
            'asset_accounts'         => $assetAccounts,
            'inventory_value'        => $inventoryValue,
            'cash_bank_balance'      => $cashBankBalance,
            'modal_balance'          => $modalBalance,
            'estimated_net_worth'    => (float) $consolidatedNetWorth,
            'internal_breakdown'     => $internalBreakdown,
        ]);
    }

    // ─────────── COA CRUD (for Settings management) ───────────

    /**
     * Get all accounts (including inactive) for management.
     */
    public function allAccounts(Request $request): JsonResponse
    {
        $query = ChartOfAccount::with('entity');

        if ($request->entity_id) {
            $query->where('entity_id', $request->entity_id);
        }

        $accounts = $query->orderBy('code')->get();

        return response()->json([
            'accounts' => $accounts,
            'total'    => $accounts->count(),
        ]);
    }

    /**
     * Create a new account.
     */
    public function storeAccount(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code'          => 'required|string|max:20',
            'name'          => 'required|string|max:100',
            'type'          => 'required|in:asset,liability,equity,revenue,expense',
            'node_type'     => 'nullable|in:header,detail',
            'parent_id'     => 'nullable|integer|exists:chart_of_accounts,id',
            'currency'      => 'nullable|string|max:3',
            'is_cash_bank'  => 'boolean',
            'normal_balance'=> 'required|in:debit,credit',
            'description'   => 'nullable|string|max:255',
            'entity_id'     => 'nullable|exists:entities,id',
            'is_active'     => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exists = ChartOfAccount::where('code', $request->code)
            ->where('entity_id', $request->entity_id)
            ->exists();

        if ($exists) {
            return response()->json([
                'errors' => ['code' => ['Kode akun sudah ada untuk entitas ini.']],
            ], 422);
        }

        if ($parentError = $this->validateParent($request->parent_id)) {
            return $parentError;
        }

        $nodeType = $request->node_type ?? 'detail';

        $account = ChartOfAccount::create([
            'code'           => $request->code,
            'name'           => $request->name,
            'type'           => $request->type,
            'node_type'      => $nodeType,
            'parent_id'      => $request->parent_id,
            'currency'       => $request->currency ?? ($nodeType === 'detail' ? 'IDR' : null),
            'is_cash_bank'   => $nodeType === 'detail' ? (bool) $request->boolean('is_cash_bank') : false,
            'normal_balance' => $request->normal_balance,
            'description'    => $request->description,
            'entity_id'      => $request->entity_id,
            'is_active'      => $request->is_active ?? true,
        ]);

        return response()->json($account->load('entity'), 201);
    }

    /**
     * Guard: akun Header tidak boleh dijadikan induk untuk posting/hierarki campur —
     * hanya akun Header yang boleh menjadi parent_id akun lain.
     */
    private function validateParent($parentId): ?JsonResponse
    {
        if (! $parentId) {
            return null;
        }

        $parent = ChartOfAccount::find($parentId);

        if (! $parent || $parent->node_type !== 'header') {
            return response()->json([
                'errors' => ['parent_id' => ['Induk akun harus berupa akun bertipe Header.']],
            ], 422);
        }

        return null;
    }

    /**
     * Walk the NEW parent's ancestry chain looking for $account's own id -- catches
     * indirect cycles (A -> parent B -> parent C -> parent back to A), not just the
     * direct self-parent case updateAccount() already rejects on its own.
     */
    private function detectParentCycle(ChartOfAccount $account, int $newParentId): ?JsonResponse
    {
        $current = ChartOfAccount::find($newParentId);
        $guard = 0;
        while ($current) {
            if ($guard++ > 50) {
                return response()->json([
                    'errors' => ['parent_id' => ['Rantai induk akun ini terlalu dalam atau tidak wajar -- perubahan ditolak untuk keamanan.']],
                ], 422);
            }
            if ($current->id === $account->id) {
                return response()->json([
                    'errors' => ['parent_id' => ['Akun ini tidak bisa dijadikan induk untuk akun tersebut -- akan membuat siklus (akun menjadi induk dari dirinya sendiri lewat rantai turunannya).']],
                ], 422);
            }
            $current = $current->parent_id ? ChartOfAccount::find($current->parent_id) : null;
        }
        return null;
    }

    /**
     * Update an account.
     */
    public function updateAccount(Request $request, $id): JsonResponse
    {
        $account = ChartOfAccount::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'code'          => 'sometimes|required|string|max:20',
            'name'          => 'sometimes|required|string|max:100',
            'type'          => 'sometimes|required|in:asset,liability,equity,revenue,expense',
            'node_type'     => 'sometimes|required|in:header,detail',
            'parent_id'     => 'nullable|integer|exists:chart_of_accounts,id',
            'currency'      => 'nullable|string|max:3',
            'is_cash_bank'  => 'boolean',
            'normal_balance'=> 'sometimes|required|in:debit,credit',
            'description'   => 'nullable|string|max:255',
            'entity_id'     => 'nullable|exists:entities,id',
            'is_active'     => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        if ($request->code && $request->code !== $account->code) {
            $exists = ChartOfAccount::where('code', $request->code)
                ->where('entity_id', $request->entity_id ?? $account->entity_id)
                ->where('id', '!=', $id)
                ->exists();
            if ($exists) {
                return response()->json([
                    'errors' => ['code' => ['Kode akun sudah ada untuk entitas ini.']],
                ], 422);
            }
        }

        if ($request->filled('parent_id')) {
            if ((int) $request->parent_id === (int) $id) {
                return response()->json([
                    'errors' => ['parent_id' => ['Akun tidak boleh menjadi induk dari dirinya sendiri.']],
                ], 422);
            }
            if ($parentError = $this->validateParent($request->parent_id)) {
                return $parentError;
            }
            if ($cycleError = $this->detectParentCycle($account, (int) $request->parent_id)) {
                return $cycleError;
            }
        }

        if ($request->has('node_type') && $request->node_type === 'detail' && $account->node_type === 'header') {
            $hasChildren = ChartOfAccount::where('parent_id', $account->id)->exists();
            if ($hasChildren) {
                return response()->json([
                    'errors' => ['node_type' => ['Akun ini masih punya anak akun di bawahnya -- pindahkan atau hapus anak akunnya dulu sebelum mengubah tipe jadi Detail. Header dengan anak akun harus tetap Header supaya hierarki tidak rusak.']],
                ], 422);
            }
        }

        $account->update($request->only([
            'code', 'name', 'type', 'node_type', 'parent_id', 'currency', 'is_cash_bank',
            'normal_balance', 'description', 'entity_id', 'is_active',
        ]));

        return response()->json($account->fresh()->load('entity'));
    }

    /**
     * Delete (deactivate) an account.
     * C17: Reject if account has journal lines or a non-zero balance.
     */
    public function destroyAccount($id): JsonResponse
    {
        $account = ChartOfAccount::findOrFail($id);

        // C17: Check balance first (includes derived balances like KAS from sales).
        $service = app(LedgerBalanceService::class);
        $balances = $service->balances(null, null, null);
        $accountBalances = collect($balances['accounts'])->keyBy('code');
        $balance = $accountBalances->get($account->code, ['balance' => 0])['balance'] ?? 0;

        if (abs((float) $balance) > 0.01) {
            return response()->json([
                'success' => false,
                'message' => "Akun '{$account->code} {$account->name}' tidak dapat dinonaktifkan karena masih memiliki saldo " . number_format((float) $balance, 2, ',', '.') . ".",
            ], 422);
        }

        // Also reject if there are journal lines (account was historically used).
        $hasJournalLines = JournalLine::where('account_id', $account->id)->exists();
        if ($hasJournalLines) {
            return response()->json([
                'success' => false,
                'message' => "Akun '{$account->code} {$account->name}' tidak dapat dinonaktifkan karena memiliki jurnal yang sudah terposting.",
            ], 422);
        }

        $account->update(['is_active' => false]);

        return response()->json(['message' => 'Akun dinonaktifkan.']);
    }

    // ─────────── PRIVATE HELPERS (derived calculations from 864324f) ───────────

    /**
     * Trial balance internal breakdown for a single entity — OLD derived calculation.
     */
    private function calculateEntityBalances(Entity $entity, string $period, int $month, int $year): array
    {
        $startDate = self::periodStart((int) $year, (int) $month, $period);
        $endDate = self::periodEndExclusive($startDate, $period);

        $accounts = ChartOfAccount::where(function ($q) use ($entity) {
                $q->where('entity_id', $entity->id)
                  ->orWhereNull('entity_id');
            })
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $resultAccounts = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($accounts as $account) {
            $balance = 0;

            switch ($account->code) {
                case self::CODE_PENDAPATAN_JASA:
                    $balance = (float) Sale::where('status', 'completed')
                        ->whereHas('items.product', fn($q) => $q->where('product_type', 'service'))
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('grand_total');
                    break;

                case self::CODE_PENDAPATAN_JUAL:
                    // Pendapatan produk per entitas — proporsional per batch
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum(DB::raw('sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal'));
                    break;

                case self::CODE_HPP:
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum(DB::raw('sale_item_batches.hpp_at_sale * sale_item_batches.quantity_deducted'));
                    break;

                case self::CODE_BEBAN_GAJI:
                    $balance = (float) Payroll::where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('net_salary');
                    break;

                case self::CODE_BEBAN_SEWA:
                case self::CODE_BEBAN_LISTRIK:
                case self::CODE_BEBAN_ATK:
                case self::CODE_BEBAN_PEMASARAN:
                    $cats = self::expenseCategoryKeywords($account->code);
                    // K95c: bagian entitas = jumlah alokasi, bukan seluruh nominal pengeluaran.
                    $balance = (float) \App\Models\ExpenseAllocation::where('entity_id', $entity->id)
                        ->whereHas('expense', function ($eq) use ($cats, $startDate, $endDate) {
                            $eq->where('status', 'approved')
                                ->where(function ($q) use ($cats) {
                                    foreach ($cats as $c) {
                                        $q->orWhere('category', 'like', "%{$c}%");
                                    }
                                })
                                ->where('created_at', '>=', $startDate)
                                ->where('created_at', '<', $endDate);
                        })
                        ->sum('amount');
                    break;

                case self::CODE_BEBAN_PENYUSUTAN:
                    $balance = 0;
                    break;

                case self::CODE_PERSEDIAAN:
                    $balance = (float) StockBatch::where('entity_id', $entity->id)
                        ->where('quantity_remaining', '>', 0)
                        ->select(DB::raw('COALESCE(SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)), 0) as total'))
                        ->first()
                        ->total ?? 0;
                    break;

                case self::CODE_KAS:
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum(DB::raw('sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal'));
                    break;

                case self::CODE_HUTANG_USAHA:
                    $balance = (float) GoodsReceiving::where('entity_id', $entity->id)
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('total_akhir');
                    break;

                case self::CODE_PPN_MASUKAN:
                    $balance = (float) GoodsReceiving::where('entity_id', $entity->id)
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->where('pajak_nominal', '>', 0)
                        ->sum('pajak_nominal');
                    break;

                case self::CODE_PPN_KELUARAN:
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum('sales.tax_amount');
                    break;
            }

            $isDebit = $account->normal_balance === 'debit';
            $displayBalance = $balance;

            if ($isDebit) {
                $totalDebit += $displayBalance;
            } else {
                $totalCredit += $displayBalance;
            }

            $resultAccounts[] = [
                'id'             => $account->id,
                'code'           => $account->code,
                'name'           => $account->name,
                'type'           => $account->type,
                'normal_balance' => $account->normal_balance,
                'balance'        => $displayBalance,
            ];
        }

        return [
            'accounts'     => $resultAccounts,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    /**
     * Kata kunci kategori Expense per akun biaya (dipakai getExpenseEntries).
     */
    private static function expenseCategoryKeywords(string $code): array
    {
        return [
            self::CODE_BEBAN_SEWA      => ['sewa'],
            self::CODE_BEBAN_LISTRIK   => ['listrik', 'air', 'utilitas'],
            self::CODE_BEBAN_ATK       => ['atk', 'alat tulis', 'operasional'],
            self::CODE_BEBAN_PEMASARAN => ['pemasaran', 'iklan', 'promosi'],
        ][$code] ?? [];
    }

    /**
     * Revenue entries for general ledger — OLD derived calculation.
     */
    private function getRevenueEntries(ChartOfAccount $account, ?int $entityId, string $startDate, string $endDate): array
    {
        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        $sales = Sale::with(['items.product', 'cashier'])
            ->where('status', 'completed')
            ->where('created_at', '>=', $startDate)
            ->where('created_at', '<', $endDate)
            ->get();

        foreach ($sales as $sale) {
            $description = $account->code === self::CODE_PENDAPATAN_JASA
                ? "Pendapatan Jasa Servis - {$sale->invoice_number}"
                : "Penjualan Produk - {$sale->invoice_number}";

            if ($account->code === self::CODE_PENDAPATAN_JUAL) {
                $amount = (float) $sale->items->filter(fn($i) => $i->product && $i->product->product_type !== 'service')
                    ->sum('subtotal');
            } elseif ($account->code === self::CODE_PENDAPATAN_JASA) {
                $amount = (float) $sale->items->filter(fn($i) => $i->product && $i->product->product_type === 'service')
                    ->sum('subtotal');
            } else {
                $amount = 0;
            }

            if ($amount <= 0) continue;

            $entries[] = [
                'date'        => $sale->created_at->format('Y-m-d'),
                'reference'   => $sale->invoice_number,
                'description' => $description,
                'debit'       => 0,
                'credit'      => $amount,
                'source'      => 'sales',
            ];

            $totalCredit += $amount;
        }

        return [
            'entries'      => $entries,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    /**
     * Expense entries for general ledger — OLD derived calculation.
     */
    private function getExpenseEntries(ChartOfAccount $account, ?int $entityId, string $startDate, string $endDate): array
    {
        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        if ($account->code === self::CODE_BEBAN_GAJI) {
            $payrolls = Payroll::where('created_at', '>=', $startDate)
                ->where('created_at', '<', $endDate)
                ->get();
            foreach ($payrolls as $p) {
                $entries[] = [
                    'date'        => $p->created_at->format('Y-m-d'),
                    'reference'   => "GJL-{$p->id}",
                    'description' => "Beban Gaji - {$p->period}",
                    'debit'       => (float) $p->net_salary,
                    'credit'      => 0,
                    'source'      => 'payroll',
                ];
                $totalDebit += (float) $p->net_salary;
            }
        } elseif (in_array($account->code, [
            self::CODE_BEBAN_SEWA, self::CODE_BEBAN_LISTRIK, self::CODE_BEBAN_ATK, self::CODE_BEBAN_PEMASARAN,
        ])) {
            $cats = self::expenseCategoryKeywords($account->code);

            $expenses = Expense::with('allocations')->where('status', 'approved')
                ->when($entityId, fn($q) => $q->whereHas('allocations', fn($a) => $a->where('entity_id', $entityId)))
                ->where(function ($q) use ($cats) {
                    foreach ($cats as $c) {
                        $q->orWhere('category', 'like', "%{$c}%");
                    }
                })
                ->where('created_at', '>=', $startDate)
                ->where('created_at', '<', $endDate)
                ->get();

            foreach ($expenses as $e) {
                // K95c: untuk satu entitas, hanya bagian alokasinya.
                $share = $entityId ? (float) $e->allocations->where('entity_id', $entityId)->sum('amount') : (float) $e->amount;
                $entries[] = [
                    'date'        => $e->created_at->format('Y-m-d'),
                    'reference'   => "EXP-{$e->id}",
                    'description' => $e->description,
                    'debit'       => $share,
                    'credit'      => 0,
                    'source'      => 'expense',
                ];
                $totalDebit += $share;
            }
        }

        return [
            'entries'      => $entries,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    /**
     * Asset entries for general ledger — OLD derived calculation.
     */
    private function getAssetEntries(ChartOfAccount $account, ?int $entityId, string $startDate, string $endDate): array
    {
        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        if ($account->code === self::CODE_PERSEDIAAN) {
            $batches = StockBatch::where('quantity_remaining', '>', 0)
                ->when($entityId, fn($q) => $q->where('entity_id', $entityId))
                ->where('created_at', '>=', $startDate)
                ->where('created_at', '<', $endDate)
                ->get();

            foreach ($batches as $b) {
                $value = (float) ($b->quantity_remaining * ($b->unit_cost ?? $b->purchase_price));
                if ($value <= 0) continue;

                $entries[] = [
                    'date'        => $b->created_at->format('Y-m-d'),
                    'reference'   => "PO-{$b->receiving_id}",
                    'description' => 'Persediaan: ' . ($b->product->name ?? 'Produk#' . $b->product_id),
                    'debit'       => $value,
                    'credit'      => 0,
                    'source'      => 'stock',
                ];
                $totalDebit += $value;
            }
        }

        if ($account->code === self::CODE_KAS) {
            $sales = Sale::where('status', 'completed')
                ->where('created_at', '>=', $startDate)
                ->where('created_at', '<', $endDate)
                ->get();
            foreach ($sales as $s) {
                $entityShare = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                    ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                    ->where('sale_items.sale_id', $s->id)
                    ->where('stock_batches.entity_id', $entityId)
                    ->sum(DB::raw('sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0)'));
                $entityShare = min(1.0, max(0.0, $entityShare));
                $amount = (float) $s->grand_total * $entityShare;
                if ($amount <= 0) continue;
                $entries[] = [
                    'date'        => $s->created_at->format('Y-m-d'),
                    'reference'   => $s->invoice_number,
                    'description' => "Penerimaan Kas - {$s->invoice_number}",
                    'debit'       => $amount,
                    'credit'      => 0,
                    'source'      => 'sales',
                ];
                $totalDebit += $amount;
            }
        }

        return [
            'entries'      => $entries,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }
}