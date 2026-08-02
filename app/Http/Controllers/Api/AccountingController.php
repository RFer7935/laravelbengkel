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
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AccountingController extends Controller
{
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
     * Trial balance per entity.
     * Aggregates from operational data as simulated journal.
     */
    public function trialBalance(Request $request): JsonResponse
    {
        $entityId = $request->entity_id;
        $period = $request->period ?? 'monthly'; // monthly, yearly
        $month = $request->month ?? now()->month;
        $year = $request->year ?? now()->year;

        $entities = $entityId
            ? Entity::where('id', $entityId)->get()
            : Entity::all();

        $result = [];

        foreach ($entities as $entity) {
            $balances = $this->calculateEntityBalances($entity, $period, $month, $year);

            $result[] = [
                'entity_id'   => $entity->id,
                'entity_name' => $entity->name,
                'accounts'    => $balances['accounts'],
                'total_debit' => $balances['total_debit'],
                'total_credit' => $balances['total_credit'],
            ];
        }

        return response()->json([
            'entities' => $result,
            'period' => $period,
            'month' => $month,
            'year' => $year,
        ]);
    }

    /**
     * General ledger (Buku Besar) for a specific account.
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

        $startDate = "{$year}-{$month}-01";
        $endDate = date('Y-m-t', strtotime($startDate));

        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        // Based on account type, pull transactions from operational tables
        switch ($account->type) {
            case 'revenue':
                // Pendapatan Jasa Servis (4101) or Penjualan Produk (4102)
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

        return response()->json([
            'account' => $account,
            'period' => ['month' => (int)$month, 'year' => (int)$year],
            'entries' => $entries,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'balance' => $totalDebit - $totalCredit,
        ]);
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
                $startDate = "{$year}-{$m}-01";
                $endDate = date('Y-m-t', strtotime($startDate));

                // Monthly omzet (completed sales)
                $monthlyOmzet = Sale::where('status', 'completed')
                    ->whereBetween('created_at', [$startDate, $endDate])
                    ->sum('grand_total');

                // Monthly purchases (goods receiving) — calculate from items
                $monthlyPembelian = DB::table('goods_receiving_items')
                    ->join('goods_receivings', 'goods_receivings.id', '=', 'goods_receiving_items.receiving_id')
                    ->where('goods_receivings.entity_id', $entity->id)
                    ->whereBetween('goods_receivings.created_at', [$startDate, $endDate])
                    ->select(DB::raw('COALESCE(SUM(goods_receiving_items.quantity * goods_receiving_items.purchase_price), 0) as total'))
                    ->first()
                    ->total ?? 0;

                $monthlyData[] = [
                    'month'            => $m,
                    'month_name'       => date('F', mktime(0, 0, 0, $m, 1)),
                    'omzet'            => (float) $monthlyOmzet,
                    'pembelian'        => (float) $monthlyPembelian,
                    'ppn_omzet'        => round((float) $monthlyOmzet * $taxRate / 100, 2), // PPN rate dinamis
                    'ppn_pembelian'    => round((float) $monthlyPembelian * $taxRate / 100, 2),
                ];
            }

            $yearTotalOmzet = array_sum(array_column($monthlyData, 'omzet'));
            $yearTotalPembelian = array_sum(array_column($monthlyData, 'pembelian'));

            $result[] = [
                'entity_id'          => $entity->id,
                'entity_name'        => $entity->name,
                'year'               => (int)$year,
                'monthly'            => $monthlyData,
                'year_total_omzet'   => $yearTotalOmzet,
                'year_total_pembelian' => $yearTotalPembelian,
                'ppn_terutang'       => round($yearTotalOmzet * $taxRate / 100, 2),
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
     */
    public function initialBalance(Request $request): JsonResponse
    {
        $entityId = $request->entity_id;

        $entities = $entityId
            ? Entity::where('id', $entityId)->get()
            : Entity::all();

        $result = [];

        foreach ($entities as $entity) {
            // Get equity accounts for this entity
            $equityAccounts = ChartOfAccount::where('type', 'equity')
                ->where(function ($q) use ($entity) {
                    $q->where('entity_id', $entity->id)
                      ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->get();

            // Get asset accounts
            $assetAccounts = ChartOfAccount::where('type', 'asset')
                ->where(function ($q) use ($entity) {
                    $q->where('entity_id', $entity->id)
                      ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->get();

            // Calculate current asset value from inventory
            $inventoryValue = StockBatch::where('entity_id', $entity->id)
                ->where('quantity_remaining', '>', 0)
                ->select(DB::raw('COALESCE(SUM(quantity_remaining * purchase_price), 0) as total'))
                ->first()
                ->total ?? 0;

            // Cash from sales (completed)
            $cashFromSales = Sale::where('status', 'completed')
                ->sum('grand_total');

            $result[] = [
                'entity_id'       => $entity->id,
                'entity_name'     => $entity->name,
                'equity_accounts' => $equityAccounts,
                'asset_accounts'  => $assetAccounts,
                'inventory_value' => (float) $inventoryValue,
                'cash_from_sales' => (float) $cashFromSales,
                'estimated_net_worth' => (float) ($inventoryValue + $cashFromSales),
            ];
        }

        return response()->json([
            'entities' => $result,
        ]);
    }

    // ─────────── PRIVATE HELPERS ───────────

    private function calculateEntityBalances(Entity $entity, string $period, int $month, int $year): array
    {
        $startDate = $period === 'yearly'
            ? "{$year}-01-01"
            : "{$year}-{$month}-01";
        $endDate = $period === 'yearly'
            ? "{$year}-12-31"
            : date('Y-m-t', strtotime($startDate));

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
                case '4101': // Pendapatan Jasa Servis
                    $balance = (float) Sale::where('status', 'completed')
                        ->whereHas('items.product', fn($q) => $q->where('product_type', 'service'))
                        ->whereBetween('created_at', [$startDate, $endDate])
                        ->sum('grand_total');
                    break;

                case '4102': // Pendapatan Penjualan Produk
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->whereBetween('sales.created_at', [$startDate, $endDate])
                        ->sum('sale_items.subtotal');
                    break;

                case '5101': // HPP
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->whereBetween('sales.created_at', [$startDate, $endDate])
                        ->sum('sale_item_batches.hpp_at_sale');
                    break;

                case '5201': // Beban Gaji
                    $balance = (float) \App\Models\Payroll::whereBetween('created_at', [$startDate, $endDate])
                        ->sum('net_salary');
                    break;

                case '5202': // Beban Sewa
                case '5203': // Beban Listrik & Air
                case '5204': // Beban ATK
                case '5205': // Beban Pemasaran
                    $expenseCategories = [
                        '5202' => ['sewa'],
                        '5203' => ['listrik', 'air', 'utilitas'],
                        '5204' => ['atk', 'alat tulis', 'operasional'],
                        '5205' => ['pemasaran', 'iklan', 'promosi'],
                    ];
                    $cats = $expenseCategories[$account->code] ?? [];
                    $balance = (float) Expense::where('entity_id', $entity->id)
                        ->where('status', 'approved')
                        ->where(function ($q) use ($cats) {
                            foreach ($cats as $c) {
                                $q->orWhere('category', 'like', "%{$c}%");
                            }
                        })
                        ->whereBetween('created_at', [$startDate, $endDate])
                        ->sum('amount');
                    break;

                case '5206': // Penyusutan
                    $balance = 0; // Simplified — not implemented yet
                    break;

                case '1301': // Persediaan
                    $balance = (float) StockBatch::where('entity_id', $entity->id)
                        ->where('quantity_remaining', '>', 0)
                        ->select(DB::raw('COALESCE(SUM(quantity_remaining * purchase_price), 0) as total'))
                        ->first()
                        ->total ?? 0;
                    break;

                case '1101': // Kas
                    $balance = (float) Sale::where('status', 'completed')
                        ->whereBetween('created_at', [$startDate, $endDate])
                        ->sum('grand_total');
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

    private function getRevenueEntries(ChartOfAccount $account, ?int $entityId, string $startDate, string $endDate): array
    {
        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        $sales = Sale::with(['items.product', 'cashier'])
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->get();

        foreach ($sales as $sale) {
            $amount = (float) $sale->grand_total;

            $description = $account->code === '4101'
                ? "Pendapatan Jasa Servis - {$sale->invoice_number}"
                : "Penjualan Produk - {$sale->invoice_number}";

            if ($account->code === '4102') {
                // Only count product revenue
                $amount = (float) $sale->items->filter(fn($i) => $i->product && $i->product->product_type !== 'service')
                    ->sum('subtotal');
            } elseif ($account->code === '4101') {
                $amount = (float) $sale->items->filter(fn($i) => $i->product && $i->product->product_type === 'service')
                    ->sum('subtotal');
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

    private function getExpenseEntries(ChartOfAccount $account, ?int $entityId, string $startDate, string $endDate): array
    {
        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        if ($account->code === '5201') {
            // Beban Gaji
            $payrolls = \App\Models\Payroll::whereBetween('created_at', [$startDate, $endDate])->get();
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
        } elseif (in_array($account->code, ['5202', '5203', '5204', '5205'])) {
            $expenseCategories = [
                '5202' => ['sewa'],
                '5203' => ['listrik', 'air', 'utilitas'],
                '5204' => ['atk', 'alat tulis', 'operasional'],
                '5205' => ['pemasaran', 'iklan', 'promosi'],
            ];
            $cats = $expenseCategories[$account->code] ?? [];

            $expenses = Expense::where('status', 'approved')
                ->when($entityId, fn($q) => $q->where('entity_id', $entityId))
                ->where(function ($q) use ($cats) {
                    foreach ($cats as $c) {
                        $q->orWhere('category', 'like', "%{$c}%");
                    }
                })
                ->whereBetween('created_at', [$startDate, $endDate])
                ->get();

            foreach ($expenses as $e) {
                $entries[] = [
                    'date'        => $e->created_at->format('Y-m-d'),
                    'reference'   => "EXP-{$e->id}",
                    'description' => $e->description,
                    'debit'       => (float) $e->amount,
                    'credit'      => 0,
                    'source'      => 'expense',
                ];
                $totalDebit += (float) $e->amount;
            }
        }

        return [
            'entries'      => $entries,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    private function getAssetEntries(ChartOfAccount $account, ?int $entityId, string $startDate, string $endDate): array
    {
        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        if ($account->code === '1301') {
            // Persediaan — use stock batches as asset entries
            $batches = StockBatch::where('quantity_remaining', '>', 0)
                ->when($entityId, fn($q) => $q->where('entity_id', $entityId))
                ->whereBetween('created_at', [$startDate, $endDate])
                ->get();

            foreach ($batches as $b) {
                $value = (float) ($b->quantity_remaining * $b->purchase_price);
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

        if ($account->code === '1101') {
            // Kas — from sales
            $sales = Sale::where('status', 'completed')
                ->whereBetween('created_at', [$startDate, $endDate])
                ->get();
            foreach ($sales as $s) {
                $entries[] = [
                    'date'        => $s->created_at->format('Y-m-d'),
                    'reference'   => $s->invoice_number,
                    'description' => "Penerimaan Kas - {$s->invoice_number}",
                    'debit'       => (float) $s->grand_total,
                    'credit'      => 0,
                    'source'      => 'sales',
                ];
                $totalDebit += (float) $s->grand_total;
            }
        }

        return [
            'entries'      => $entries,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    // ==========================================
    // COA CRUD (for Settings management)
    // ==========================================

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

        $account = ChartOfAccount::create([
            'code'           => $request->code,
            'name'           => $request->name,
            'type'           => $request->type,
            'normal_balance' => $request->normal_balance,
            'description'    => $request->description,
            'entity_id'      => $request->entity_id,
            'is_active'      => $request->is_active ?? true,
        ]);

        return response()->json($account->load('entity'), 201);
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

        $account->update($request->only([
            'code', 'name', 'type', 'normal_balance',
            'description', 'entity_id', 'is_active',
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
