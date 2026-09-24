<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\Setting;
use App\Services\LedgerBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AccountingController extends Controller
{
    /**
     * Batas atas EKSKLUSIF suatu periode (hari pertama periode berikutnya).
     *
     * Sebelumnya endDate dihitung sebagai tanggal tanpa jam (mis. date('Y-m-t', ...)
     * -> "2026-08-31"), lalu dipakai sebagai batas ATAS whereBetween. MySQL
     * membandingkan tanggal tanpa jam itu sebagai "2026-08-31 00:00:00", sehingga
     * SETIAP transaksi yang terjadi setelah tengah malam pada hari terakhir
     * bulan/tahun yang sedang dilaporkan hilang dari trial balance/general ledger
     * tanpa error apa pun. Dengan batas EKSKLUSIF (hari pertama periode berikutnya)
     * dan perbandingan `>= start` DAN `< end`, seluruh hari terakhir periode ikut
     * terhitung, termasuk detik-detik menjelang tengah malam berikutnya.
     */
    /**
     * Hari pertama periode (batas ATAS EKSKLUSIF adalah periode berikutnya).
     *
     * Wajib nol-padded (mis. "2026-08-01", bukan "2026-8-01") karena SQLite
     * membandingkan datetime TEXT secara leksikografis. Bulan tak ter-padding
     * membuat '2026-8-01' > '2026-08-31 23:59:59' ('8' > '0' pada indeks ke-5),
     * sehingga transaksi akhir bulan tak pernah terjangkau. MySQL memakai parser
     * date-anda yang toleran sehingga bug tidak kelihatan hanya di sana.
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

        // Consolidated balances (all entities + NULL)
        $consolidatedData = $service->balances($startDate, $endDate, null);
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
            $entities = Entity::all();
        }

        // Internal breakdown per entity
        $internalBreakdown = [];
        foreach ($entities as $entity) {
            $entityData = $service->balances($startDate, $endDate, $entity->id);

            $internalBreakdown[] = [
                'entity_id'   => $entity->id,
                'entity_name' => $entity->name,
                'accounts'    => $entityData['accounts'],
                'total_debit' => $entityData['total_debit'],
                'total_credit' => $entityData['total_credit'],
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

        $ledgerData = $service->ledger($account->code, $startDate, $endDate, $entityId);

        $response = [
            'account'      => $account,
            'period'       => ['month' => (int)$month, 'year' => (int)$year],
            'scope'        => $scope,
            'entries'      => $ledgerData['entries'],
            'total_debit'  => $ledgerData['total_debit'],
            'total_credit' => $ledgerData['total_credit'],
            'balance'      => $ledgerData['balance'],
        ];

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
            : Entity::all();

        $result = [];
        $taxRate = (float) Setting::get('tax_rate', 11);

        foreach ($entities as $entity) {
            $monthlyData = [];

            for ($m = 1; $m <= 12; $m++) {
                $startDate = self::periodStart((int) $year, (int) $m);
                $endDate = self::periodEndExclusive($startDate);

                // Monthly omzet & PPN (completed sales) — scope per entity via stock_batches
                // Use subtotal for omzet (DPP), tax_amount stored per transaction
                $monthlyOmzetAndTax = DB::table('sale_item_batches')
                    ->join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                    ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('stock_batches.entity_id', $entity->id)
                    ->where('sales.status', 'completed')
                    ->where('sales.created_at', '>=', $startDate)
                    ->where('sales.created_at', '<', $endDate)
                    ->select(
                        DB::raw('SUM(sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal) as omzet'),
                        DB::raw('SUM(sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.tax_amount) as ppn')
                    )
                    ->first();

                $monthlyOmzet = $monthlyOmzetAndTax->omzet ?? 0;
                $monthlyPpn = $monthlyOmzetAndTax->ppn ?? 0;

                // Monthly purchases (goods receiving) — calculate from items
                $monthlyPembelian = DB::table('goods_receiving_items')
                    ->join('goods_receivings', 'goods_receivings.id', '=', 'goods_receiving_items.receiving_id')
                    ->where('goods_receivings.entity_id', $entity->id)
                    ->where('goods_receivings.created_at', '>=', $startDate)
                    ->where('goods_receivings.created_at', '<', $endDate)
                    ->select(DB::raw('COALESCE(SUM(goods_receiving_items.quantity * goods_receiving_items.purchase_price), 0) as total'))
                    ->first()
                    ->total ?? 0;

                $monthlyData[] = [
                    'month'            => $m,
                    'month_name'       => date('F', mktime(0, 0, 0, $m, 1)),
                    'omzet'            => (float) $monthlyOmzet,
                    'pembelian'        => (float) $monthlyPembelian,
                    'ppn_omzet'        => (float) $monthlyPpn,
                    'ppn_pembelian'    => round((float) $monthlyPembelian * $taxRate / 100, 2),
                ];
            }

            $yearTotalOmzet = array_sum(array_column($monthlyData, 'omzet'));
            $yearTotalPembelian = array_sum(array_column($monthlyData, 'pembelian'));
            $yearTotalPpn = array_sum(array_column($monthlyData, 'ppn_omzet'));

            $result[] = [
                'entity_id'          => $entity->id,
                'entity_name'        => $entity->name,
                'year'               => (int)$year,
                'monthly'            => $monthlyData,
                'year_total_omzet'   => $yearTotalOmzet,
                'year_total_pembelian' => $yearTotalPembelian,
                'ppn_terutang'       => (float) $yearTotalPpn,
                'ppn_masukan'        => round($yearTotalPembelian * $taxRate / 100, 2),
            ];
        }

        return response()->json([
            'entities' => $result,
            'year' => (int)$year,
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

        // Get equity accounts (company-level: entity_id IS NULL)
        $equityAccounts = ChartOfAccount::where('type', 'equity')
            ->whereNull('entity_id')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        // Get asset accounts (company-level: entity_id IS NULL)
        $assetAccounts = ChartOfAccount::where('type', 'asset')
            ->whereNull('entity_id')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        if ($entityId) {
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

            // Get balances from journals for this entity
            $inventoryData = $service->balances(null, null, $entityId);
            $accountBalances = collect($inventoryData['accounts'])->keyBy('code');

            $inventoryValue = $accountBalances->get('1-2010', ['balance' => 0])['balance'] ?? 0;
            $cashFromSales = $accountBalances->get('1-1110', ['balance' => 0])['balance'] ?? 0;

            return response()->json([
                'scope'               => 'internal',
                'entity_id'           => $entityId,
                'entity_name'         => $entity?->name,
                'equity_accounts'   => $equityAccounts,
                'asset_accounts'    => $assetAccounts,
                'inventory_value'     => (float) $inventoryValue,
                'cash_from_sales'     => (float) $cashFromSales,
                'estimated_net_worth' => (float) ($inventoryValue + $cashFromSales),
                'disclaimer'          => 'Analisis internal per gudang — bukan laporan keuangan.',
            ]);
        }

        // Consolidated — all entities + NULL
        $consolidatedData = $service->balances(null, null, null);
        $accountBalances = collect($consolidatedData['accounts'])->keyBy('code');

        $inventoryValue = $accountBalances->get('1-2010', ['balance' => 0])['balance'] ?? 0;
        $cashFromSales = $accountBalances->get('1-1110', ['balance' => 0])['balance'] ?? 0;
        $consolidatedNetWorth = (float) $inventoryValue + (float) $cashFromSales;

        // Internal breakdown per entity
        $internalBreakdown = [];
        $entities = Entity::all();
        foreach ($entities as $entity) {
            $entityData = $service->balances(null, null, $entity->id);
            $entityBalances = collect($entityData['accounts'])->keyBy('code');

            $entityInventoryValue = $entityBalances->get('1-2010', ['balance' => 0])['balance'] ?? 0;
            $entityCashFromSales = $entityBalances->get('1-1110', ['balance' => 0])['balance'] ?? 0;

            $internalBreakdown[] = [
                'entity_id'           => $entity->id,
                'entity_name'         => $entity->name,
                'equity_accounts'     => $equityAccounts,
                'asset_accounts'      => $assetAccounts,
                'inventory_value'     => (float) $entityInventoryValue,
                'cash_from_sales'     => (float) $entityCashFromSales,
                'estimated_net_worth' => (float) ($entityInventoryValue + $entityCashFromSales),
                'disclaimer'          => 'Analisis internal per gudang — bukan laporan keuangan.',
            ];
        }

        return response()->json([
            'scope'            => 'consolidated',
            'equity_accounts'  => $equityAccounts,
            'asset_accounts'   => $assetAccounts,
            'inventory_value'  => (float) $inventoryValue,
            'cash_from_sales'  => (float) $cashFromSales,
            'estimated_net_worth' => $consolidatedNetWorth,
            'internal_breakdown' => $internalBreakdown,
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
                // Existing hierarchy is already unexpectedly deep/broken -- refuse rather
                // than loop forever or silently accept a possibly-corrupt chain.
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

        // Check unique code if changed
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
     */
    public function destroyAccount($id): JsonResponse
    {
        $account = ChartOfAccount::findOrFail($id);
        $account->update(['is_active' => false]);

        return response()->json(['message' => 'Akun dinonaktifkan.']);
    }
}
