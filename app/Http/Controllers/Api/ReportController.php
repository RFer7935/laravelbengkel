<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Expense;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Payroll;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\StockBatch;
use App\Models\User;
use App\Services\FinancialStatementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ReportController extends Controller
{
    /**
     * P&L consolidated + internal breakdown per entity.
     * Consolidated: SATU angka untuk seluruh badan usaha.
     * Internal breakdown: rincian per gudang dengan disclaimer.
     *
     * Optional from/to (Y-m-d) filter: default = current month start.
     * Revenue & HPP only count sales.status = 'completed'.
     */
    public function profitLoss(Request $request): JsonResponse
    {
        $from = $request->filled('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->copy()->startOfMonth();
        $to = $request->filled('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->copy()->endOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $entities = Entity::bookable()->get()->keyBy('id');
        $entityCount = max($entities->count(), 1);

        // ── Consolidated P&L read from journal_entries + journal_lines (source of truth) ──
        // Captures sale returns (4-1600), HPP reversal (5-1300 Cr), stock adjustments
        // (5-2201 surplus / 5-2202 shortage) and OPEX (6-xxxx, incl. payroll 6-3001) —
        // all of which the old derived calculation missed.
        $pnl = $this->journalPnL($from, $to);

        $consolidatedRevenue = $pnl['netSales'] + $pnl['serviceRevenue'];
        $consolidatedGrossProfit = $consolidatedRevenue - $pnl['hpp'];
        $consolidatedOpex = $pnl['opex'];
        $consolidatedNetProfit = $pnl['netProfit'];

        // K95c: OPEX per entitas = jumlah alokasi (expense_allocations) pengeluaran disetujui.
        $opexByEntity = DB::table('expense_allocations')
            ->join('expenses', 'expenses.id', '=', 'expense_allocations.expense_id')
            ->whereNull('expenses.deleted_at')
            ->where('expenses.status', 'approved')
            ->whereBetween('expenses.expense_date', [$from, $to])
            ->select('expense_allocations.entity_id', DB::raw('SUM(expense_allocations.amount) as total'))
            ->groupBy('expense_allocations.entity_id')
            ->get()
            ->keyBy('entity_id');

        // Internal breakdown per entity (OLD derived calculation — sale journals have
        // entity_id NULL, so per-warehouse revenue stays attributed via stock_batches).
        // E3-02: Aggregate batches in subquery to sum revenue once per sale_item,
        // using total quantity_deducted as denominator to prevent double-counting when
        // a sale item has multiple batches.
        $internalBreakdown = [];
        $itemQtySubquery = DB::table('sale_item_batches')
            ->select('sale_item_id', DB::raw('SUM(quantity_deducted) as total_qty'))
            ->groupBy('sale_item_id');
        foreach ($entities as $eid => $entity) {
            $entityFinancials = DB::table('sale_item_batches')
                ->join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->joinSub($itemQtySubquery, 'item_totals', 'item_totals.sale_item_id', '=', 'sale_items.id')
                ->where('stock_batches.entity_id', $eid)
                ->where('sales.status', Sale::STATUS_COMPLETED)
                ->whereBetween('sales.created_at', [$from, $to])
                ->select(
                    DB::raw('SUM(sale_item_batches.quantity_deducted / NULLIF(item_totals.total_qty, 0) * sale_items.subtotal) as revenue'),
                    DB::raw('SUM(sale_item_batches.hpp_at_sale * sale_item_batches.quantity_deducted) as hpp')
                )
                ->first();

            $prodRev = (float) ($entityFinancials->revenue ?? 0);
            $hpp = (float) ($entityFinancials->hpp ?? 0);

            $opex = (float) ($opexByEntity[$eid]->total ?? 0);

            $gross = $prodRev - $hpp;
            $net = $gross - $opex;

            $internalBreakdown[] = [
                'entity_id'       => $eid,
                'entity_name'     => $entity->name,
                'is_active'       => (bool) $entity->is_active,
                'prod_revenue'    => $prodRev,
                'service_revenue' => 0,
                'total_revenue'   => $prodRev,
                'hpp'             => $hpp,
                'gross_profit'    => $gross,
                'opex'            => $opex,
                'net_profit'      => $net,
                'disclaimer'      => 'Analisis internal per gudang — bukan laporan keuangan.',
            ];
        }

        return response()->json([
            'consolidated'       => [
                'revenue'      => round($consolidatedRevenue, 2),
                'hpp'          => round($pnl['hpp'], 2),
                'gross_profit' => round($consolidatedGrossProfit, 2),
                'opex'         => round($consolidatedOpex, 2),
                'net_profit'   => round($consolidatedNetProfit, 2),
            ],
            'internal_breakdown' => $internalBreakdown,
            'service_revenue'    => round($pnl['serviceRevenue'], 2),
            'sales_returns'      => round($pnl['salesReturns'], 2),
            'stock_adjustments'  => round($pnl['stockAdjustments'], 2),
            'other_income'       => round($pnl['otherIncome'], 2),
            'other_expense'      => round($pnl['otherExpense'], 2),
            'lines'              => $pnl['lines'],
            'entity_count'       => $entityCount,
            'period'             => [
                'from' => $from->format('Y-m-d'),
                'to'   => $to->format('Y-m-d'),
            ],
        ]);
    }

    /**
     * Aggregated P&L computed from journal_entries + journal_lines (consolidated: no
     * entity filter — sale journals carry entity_id NULL, warehouse journals carry
     * entity_id; both are summed so the consolidated number is the whole business).
     *
     * Code PREFIXES from the shared chart (database/seeders/ChartOfAccountsPdfSeeder.php):
     *   4-1 net sales  (4-1100/4-1101 revenue; 4-1500 POTONGAN & 4-1600 RETUR as contra)
     *   4-2 service revenue (4-2000)
     *   5-1 HPP        (5-1300; 5-1600 retur beli, 5-199X01 potongan beli as contra)
     *   5-2 stock adjustments (5-2201 surplus, 5-2202 shortage, 5-2100/5-2200)
     *   6-  OPEX       (incl. 6-3001 payroll)
     *   7-  other income ; 8-  other expense
     *
     * Profit contribution per account = credit - debit. This holds for revenue AND
     * contra accounts alike (a debit to 4-1600 still reduces profit), so Σ(credit-debit)
     * over all income-statement accounts equals net_profit.
     */
    private function journalPnL(Carbon $from, Carbon $to): array
    {
        $rows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'journal_lines.account_id')
            ->where('coa.entity_id', null)
            ->where('coa.is_active', true)
            ->whereIn('coa.group_code', [4, 5, 6, 7, 8])
            ->whereDate('journal_entries.entry_date', '>=', $from->format('Y-m-d'))
            ->whereDate('journal_entries.entry_date', '<=', $to->format('Y-m-d'))
            // K97a: jurnal Tutup Buku tidak ikut laporan laba rugi periode
            ->where(fn ($w) => $w->whereNull('journal_entries.reference_type')->orWhere('journal_entries.reference_type', 'not like', 'year_close:%'))
            ->groupBy('coa.code', 'coa.name', 'coa.type', 'coa.normal_balance', 'coa.group_code')
            ->select(
                'coa.code',
                'coa.name',
                'coa.type',
                'coa.normal_balance',
                'coa.group_code',
                DB::raw('COALESCE(SUM(journal_lines.debit), 0) as debit'),
                DB::raw('COALESCE(SUM(journal_lines.credit), 0) as credit'),
            )
            ->orderBy('coa.code')
            ->get();

        $netSales = $serviceRevenue = $hpp = $opex = $otherIncome = $otherExpense = $returns = 0.0;
        $stockAdjustments = 0.0;
        $lines = [];
        $netProfit = 0.0;

        foreach ($rows as $r) {
            $debit = (float) $r->debit;
            $credit = (float) $r->credit;
            $net = $credit - $debit; // contribution to net profit
            $netProfit += $net;

            $lines[] = [
                'code'   => $r->code,
                'name'   => $r->name,
                'type'   => $r->type,
                'debit'  => round($debit, 2),
                'credit' => round($credit, 2),
                'net'    => round($net, 2),
            ];

            // 4-1600 RETUR JUAL amount (capture before the 4-1 bucket; 4-16 ⊂ 4-1).
            if (str_starts_with($r->code, '4-16')) {
                $returns += $net; // debit-driven → negative; flipped below to a positive magnitude
            }
            if (str_starts_with($r->code, '4-1')) {
                $netSales += $net;
            } elseif (str_starts_with($r->code, '4-2')) {
                $serviceRevenue += $net;
            } elseif (str_starts_with($r->code, '5-1')) {
                $hpp += $net;
            } elseif (str_starts_with($r->code, '5-2')) {
                $hpp += $net;
                $stockAdjustments += $net;
            } elseif (str_starts_with($r->code, '6-')) {
                $opex += $net;
            } elseif (str_starts_with($r->code, '7-')) {
                $otherIncome += $net;
            } elseif (str_starts_with($r->code, '8-')) {
                $otherExpense += $net;
            }
        }

        // Cost buckets are accumulated in profit-direction (negative); flip to cost-direction.
        return [
            'netSales'         => round($netSales, 2),
            'serviceRevenue'   => round($serviceRevenue, 2),
            'hpp'              => round(-$hpp, 2),           // 5-1xxx + net 5-2xxx (positive cost)
            'stockAdjustments' => round(-$stockAdjustments, 2), // net 5-2xxx (neg = surplus income)
            'opex'             => round(-$opex, 2),
            'otherIncome'      => round($otherIncome, 2),
            'otherExpense'     => round(-$otherExpense, 2),
            'salesReturns'     => round(-$returns, 2),        // magnitude of retur jual
            'netProfit'        => round($netProfit, 2),       // = Σ(credit - debit) over P&L
            'lines'            => $lines,
        ];
    }

    /**
     * Mechanic leaderboard (M9-7).
     * Per-mechanic: vehicle count, service revenue, total revenue.
     * Only counts completed sales within the from/to period.
     */
    public function mechanicLeaderboard(Request $request): JsonResponse
    {
        $request->validate([
            'from' => 'nullable|date',
            'to'   => 'nullable|date',
        ]);

        $from = $request->filled('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->copy()->startOfMonth();
        $to = $request->filled('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->copy()->endOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $svc = Sale::serviceRevenueSql('s'); // K100a: Biaya Jasa lama + item Jasa
        $rows = DB::table('employees as e')
            ->join('sales as s', 's.mechanic_id', '=', 'e.id')
            ->where('s.status', Sale::STATUS_COMPLETED)
            ->whereBetween('s.created_at', [$from, $to])
            ->select(
                'e.id as employee_id',
                'e.name',
                DB::raw('COUNT(s.id) as vehicles'),
                DB::raw("COALESCE(SUM({$svc}), 0) as service_revenue"),
                DB::raw('COALESCE(SUM(s.grand_total), 0) as total_revenue'),
                'e.commission_percent',
                DB::raw("COALESCE(SUM({$svc}), 0) * e.commission_percent / 100 as commission_amount_raw"),
            )
            ->groupBy('e.id', 'e.name', 'e.commission_percent')
            ->orderByDesc('total_revenue')
            ->get();

        $leaderboard = $rows->map(function ($r) {
            return [
                'employee_id'        => (int) $r->employee_id,
                'name'               => $r->name,
                'vehicles'           => (int) $r->vehicles,
                'service_revenue'    => (float) $r->service_revenue,
                'total_revenue'      => (float) $r->total_revenue,
                'commission_percent' => (float) ($r->commission_percent ?? 0),
                'commission_amount'  => round((float) $r->commission_amount_raw, 2),
            ];
        })->values()->all();

        return response()->json([
            'leaderboard' => $leaderboard,
            'period'      => [
                'from' => $from->format('Y-m-d'),
                'to'   => $to->format('Y-m-d'),
            ],
        ]);
    }

    /**
     * Sales recap (M9-4).
     * Group by day|week|month within from/to range for completed sales.
     * Net of returns: subtract refunded cash (from SalesReturn journal entries)
     * from both gross and net columns. Both columns include service_fee.
     * Returns rows: period, transactions, gross, discount, tax, returns, net.
     * K203c: group juga year (per tahun); cashier_id menyaring bon (dan retur bon itu) per akun kasir, kosong = semua.
     */
    public function salesRecap(Request $request): JsonResponse
    {
        $group = $request->input('group', 'day');
        $validGroups = ['day', 'week', 'month', 'year'];
        if (!in_array($group, $validGroups, true)) {
            $group = 'day';
        }
        $cashierId = ctype_digit((string) $request->input('cashier_id', '')) ? (int) $request->input('cashier_id') : null;

        $from = $request->filled('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->copy()->startOfMonth();
        $to = $request->filled('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->copy()->endOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        // MySQL date_format expressions for grouping
        $dateFormat = match ($group) {
            'day'   => '%Y-%m-%d',
            'week'  => '%Y-%u',
            'month' => '%Y-%m',
            'year'  => '%Y',
        };

        $rows = DB::table('sales')
            ->where('status', Sale::STATUS_COMPLETED)
            ->when($cashierId, fn ($q) => $q->where('cashier_id', $cashierId))
            ->whereBetween('created_at', [$from, $to])
            ->select(
                DB::raw("DATE_FORMAT(created_at, '{$dateFormat}') as period"),
                DB::raw('COUNT(*) as transactions'),
                DB::raw('COALESCE(SUM(subtotal + service_fee), 0) as gross'),
                DB::raw('COALESCE(SUM(discount_amount), 0) as discount'),
                DB::raw('COALESCE(SUM(tax_amount), 0) as tax'),
                DB::raw('COALESCE(SUM(grand_total), 0) as net')
            )
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        // Returned value per period: SUM(debit) of 4-1600 (sales value) + 2-4110 (PPN)
        $returnAccountCodes = ['4-1600', '2-4110'];
        $refundRows = DB::table('journal_entries as je')
            ->join('journal_lines as jl', 'jl.journal_entry_id', '=', 'je.id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
            ->join('returns as r', 'r.id', '=', 'je.reference_id')
            ->whereNull('r.deleted_at') // K162: retur yang dihapus tidak dihitung
            ->when($cashierId, fn ($q) => $q->join('sales as rs', 'rs.id', '=', 'r.sale_id')->where('rs.cashier_id', $cashierId)) // K203c
            // K95d/K95g: sisi pemilik retur (basis harga jual) ada di jurnal return_ic_<entitas>
            ->where(fn ($w) => $w->where('je.reference_type', SalesReturn::class)->orWhere('je.reference_type', 'like', 'return_ic_%'))
            ->whereDate('je.entry_date', '>=', $from->format('Y-m-d'))
            ->whereDate('je.entry_date', '<=', $to->format('Y-m-d'))
            ->where('jl.debit', '>', 0)
            ->whereIn('coa.code', $returnAccountCodes)
            ->select(
                DB::raw("DATE_FORMAT(je.entry_date, '{$dateFormat}') as period"),
                DB::raw('COALESCE(SUM(jl.debit), 0) as returned')
            )
            ->groupBy('period')
            ->pluck('returned', 'period');

        $recap = $rows->map(function ($r) use ($group, $refundRows) {
            $label = match ($group) {
                'day'   => $r->period,
                'week'  => 'Week ' . $r->period,
                'month', 'year' => $r->period,
            };
            $returned = (float) ($refundRows[$r->period] ?? 0);
            return [
                'period'       => $label,
                'transactions' => (int) $r->transactions,
                'gross'        => (float) $r->gross,
                'discount'     => (float) $r->discount,
                'tax'          => (float) $r->tax,
                'returns'      => $returned,
                'net'          => (float) $r->net - $returned,
            ];
        })->values()->all();

        // K203c: isi dropdown akun kasir = peran kasir + siapa pun yang pernah jadi kasir sebuah bon.
        $cashiers = User::query()
            ->where(fn ($q) => $q->whereHas('role', fn ($r) => $r->where('name', 'kasir'))
                ->orWhereIn('id', DB::table('sales')->whereNotNull('cashier_id')->select('cashier_id')))
            ->orderBy('name')->get(['id', 'name']);

        return response()->json([
            'group'      => $group,
            'cashier_id' => $cashierId,
            'cashiers'   => $cashiers,
            'recap'      => $recap,
            'period'     => [
                'from' => $from->format('Y-m-d'),
                'to'   => $to->format('Y-m-d'),
            ],
        ]);
    }

    /**
     * Stock on hand per product per entity.
     * Query stock_batches grouped by product + entity.
     */
    public function stockActual(Request $request): JsonResponse
    {
        $entities = Entity::bookable()->get(['id', 'name']);
        $entityIds = $entities->pluck('id')->all();

        // K99b: satu halaman dari server (per_page maks 100) + cari (q) + stok kritis (low=1).
        // Dulu: seluruh produk (15 rb+) dikirim sekaligus dan disaring di browser.
        $query = Product::query()
            ->select('products.id', 'products.sku', 'products.name', 'products.min_stock_threshold')
            ->notBundle() // K102a: paket tak punya stok sendiri
            ->whereNotIn('products.product_type', ['service', 'non_inventory']); // K51; K98a: Non-Inventaris tanpa stok

        if ($request->filled('q')) {
            $query->search((string) $request->input('q'));
        }
        if ($request->boolean('low')) {
            $total = StockBatch::query()
                ->selectRaw('product_id, SUM(quantity_remaining) as qty')
                ->where('quantity_remaining', '>', 0)
                ->whereIn('entity_id', $entityIds)
                ->groupBy('product_id');
            $query->leftJoinSub($total, 'sb', 'sb.product_id', '=', 'products.id')
                ->whereRaw('products.min_stock_threshold > 0 AND COALESCE(sb.qty, 0) <= products.min_stock_threshold');
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 50)));
        $page = $query->orderBy('products.name')->orderBy('products.id')->paginate($perPage);

        $stocks = StockBatch::select('product_id', 'entity_id', DB::raw('SUM(quantity_remaining) as total_qty'))
            ->whereIn('product_id', $page->getCollection()->pluck('id'))
            ->where('quantity_remaining', '>', 0)
            ->groupBy('product_id', 'entity_id')
            ->get()
            ->groupBy('product_id');

        $result = [];
        foreach ($page->getCollection() as $p) {
            $byEntity = [];
            $totalQty = 0;
            foreach ($entities as $e) {
                $qty = 0;
                if (isset($stocks[$p->id])) {
                    $match = $stocks[$p->id]->firstWhere('entity_id', $e->id);
                    if ($match) {
                        $qty = (float) $match->total_qty;
                    }
                }
                $byEntity[] = [
                    'entity_id'   => $e->id,
                    'entity_name' => $e->name,
                    'qty'         => $qty,
                ];
                $totalQty += $qty;
            }

            $isCritical = $p->min_stock_threshold > 0 && $totalQty <= $p->min_stock_threshold;

            $result[] = [
                'product_id'         => $p->id,
                'sku'                => $p->sku,
                'name'               => $p->name,
                'min_stock_threshold' => (int) $p->min_stock_threshold,
                'by_entity'          => $byEntity,
                'total_qty'          => $totalQty,
                'is_critical'        => $isCritical,
            ];
        }

        return response()->json([
            'products' => $result,
            'entities' => $entities,
            'meta'     => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'per_page'     => $page->perPage(),
                'from'         => $page->firstItem(),
                'to'           => $page->lastItem(),
                'total'        => $page->total(),
            ],
        ]);
    }

    /**
     * Void transactions — sales with status='voided' or void_reason IS NOT NULL.
     */
    public function voidTransactions(): JsonResponse
    {
        $voids = Sale::where(function ($q) {
                $q->where('status', Sale::STATUS_VOIDED)
                  ->orWhereNotNull('void_reason');
            })
            ->with(['items.product', 'cashier', 'voidedBy'])
            ->orderByDesc('voided_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($sale) {
                $items = $sale->items->map(function ($item) {
                    return [
                        'product_name' => $item->product?->name ?? $item->custom_print_name ?? 'Produk Dihapus',
                        'quantity'     => (float) $item->quantity,
                        'unit_price'   => (float) $item->unit_price,
                        'subtotal'     => (float) $item->subtotal,
                    ];
                });

                return [
                    'id'             => $sale->id,
                    'invoice_number' => $sale->invoice_number,
                    'voided_at'      => $sale->voided_at?->format('Y-m-d H:i') ?? $sale->updated_at->format('Y-m-d H:i'),
                    'cashier_name'   => $sale->cashier?->name ?? 'Tidak diketahui',
                    'voided_by_name' => $sale->voidedBy?->name ?? 'Tidak diketahui',
                    'items'          => $items,
                    'grand_total'    => (float) $sale->grand_total,
                    'void_reason'    => $sale->void_reason ?? 'Tidak ada alasan',
                ];
            });

        return response()->json([
            'voids' => $voids,
            'count' => $voids->count(),
        ]);
    }

    /**
     * Dashboard stats for admin.
     * Returns: omzet bulan ini, opex bulan ini, total gaji dibayar, kasbon berjalan,
     *          monthly chart data (last 5 months), growth, pending_approvals.
     */
    public function dashboardStats(): JsonResponse
    {
        $now = now();
        $startOfMonth = $now->copy()->startOfMonth();
        $endOfMonth = $now->copy()->endOfMonth();

        $fs = app(FinancialStatementService::class);

        // 1. Omzet bulan ini (from journals, net of returns)
        $monthlyOmset = $fs->omzet($startOfMonth->format('Y-m-d'), $endOfMonth->format('Y-m-d'));

        // 2. OPEX bulan ini
        $monthlyOpex = Expense::where('status', 'approved')
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        // 3. Total gaji dibayar
        $totalGaji = Payroll::sum('net_salary');

        // 4. Kasbon berjalan (approved only, not paid - paid means deducted from payroll)
        $kasbonBerjalan = Kasbon::where('status', 'approved')->sum('amount');

        // 5. Omzet last month (full previous month) for reference
        $lastMonthStart = $startOfMonth->copy()->subMonth()->startOfMonth();
        $lastMonthEnd = $startOfMonth->copy()->subMonth()->endOfMonth();
        $omzetLastMonth = $fs->omzet($lastMonthStart->format('Y-m-d'), $lastMonthEnd->format('Y-m-d'));

        // 6. Growth badge: month-to-date vs SAME period last month (clamp day to last month's length).
        $growthPeriodEnd = $now->copy();
        $growthLastPeriodEnd = $startOfMonth->copy()->subMonth()->addDays($now->day - 1)->endOfDay();
        if ($growthLastPeriodEnd > $lastMonthEnd) {
            $growthLastPeriodEnd = $lastMonthEnd->copy();
        }

        $growthCurrentPeriod = $fs->omzet($startOfMonth->format('Y-m-d'), $growthPeriodEnd->format('Y-m-d'));
        $growthLastPeriod = $fs->omzet($lastMonthStart->format('Y-m-d'), $growthLastPeriodEnd->format('Y-m-d'));

        // Growth: (current_period - last_period) / last_period * 100. Hide badge when last period is 0.
        $growth = $growthLastPeriod > 0
            ? round((($growthCurrentPeriod - $growthLastPeriod) / $growthLastPeriod) * 100, 1)
            : null;

        // 7. Monthly chart data (last 5 months)
        $chartData = [];
        for ($i = 4; $i >= 0; $i--) {
            $monthStart = $now->copy()->subMonths($i)->startOfMonth();
            $monthEnd = $now->copy()->subMonths($i)->endOfMonth();
            $monthLabel = $monthStart->format('M');

            $revenue = $fs->omzet($monthStart->format('Y-m-d'), $monthEnd->format('Y-m-d'));

            $opex = Expense::where('status', 'approved')
                ->whereBetween('created_at', [$monthStart, $monthEnd])
                ->sum('amount');

            $chartData[] = [
                'month'   => $monthLabel,
                'revenue' => (float) $revenue,
                'opex'    => (float) $opex,
            ];
        }

        // 8. Pending approvals (max 5, newest first): expenses + kasbons
        $pendingExpenses = Expense::where('status', 'pending')
            ->with('creator')
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(function ($e) {
                return [
                    'type' => 'expense',
                    'description' => $e->description,
                    'amount' => (float) $e->amount,
                    'category' => $e->category,
                    'creator_name' => $e->creator->name ?? 'Tidak diketahui',
                    'created_at' => $e->created_at->format('d/m/Y'),
                    'link' => route('admin.expense'),
                ];
            });

        $pendingKasbons = Kasbon::where('status', 'pending')
            ->with('employee')
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(function ($k) {
                return [
                    'type' => 'kasbon',
                    'description' => 'Pengajuan Kasbon Pegawai',
                    'amount' => (float) $k->amount,
                    'employee_name' => $k->employee->name ?? 'Tidak diketahui',
                    'created_at' => $k->created_at->format('d/m/Y'),
                    'link' => route('admin.employee'),
                ];
            });

        // Merge and sort by created_at (newest first), limit to 5 total
        $allPending = $pendingExpenses->concat($pendingKasbons)
            ->sortByDesc('created_at')
            ->take(5)
            ->values();

        return response()->json([
            'omzet_bulan_ini' => (float) $monthlyOmset,
            'omzet_last_month' => (float) $omzetLastMonth,
            'opex_bulan_ini' => (float) $monthlyOpex,
            'total_gaji'      => (float) $totalGaji,
            'kasbon_berjalan' => (float) $kasbonBerjalan,
            'growth'          => $growth,
            'chart'           => $chartData,
            'pending_approvals' => $allPending,
        ]);
    }
}
