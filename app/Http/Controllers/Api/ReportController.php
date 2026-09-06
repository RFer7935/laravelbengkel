<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Expense;
use App\Models\Kasbon;
use App\Models\Payroll;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /**
     * P&L per entity.
     * Revenue from sale_items→sale_item_batches→stock_batches (entity_id).
     * HPP from sale_item_batches.hpp_at_sale.
     * OPEX from expenses (approved) grouped by entity_id.
     * Service revenue (no stock_batch link) shown as unallocated.
     */
    public function profitLoss(): JsonResponse
    {
        $entities = Entity::all()->keyBy('id');

        // Product revenue per entity via stock_batch chain.
        // Revenue is split proportionally per batch row:
        //   quantity_deducted × (subtotal ÷ sale_item.quantity)
        // where sale_items.subtotal already = net after per-item discount
        // (SaleController stores subtotal = (qty × unit_price) − discount_amount),
        // so the proportional share reflects value actually paid, not gross price.
        $prodRevenue = DB::table('sale_item_batches')
            ->join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
            ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where(function ($q) {
                $q->whereNull('sales.status')
                  ->orWhereNotIn('sales.status', ['void', Sale::STATUS_VOIDED]);
            })
            ->select(
                'stock_batches.entity_id',
                DB::raw('SUM(sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal) as revenue'),
                DB::raw('SUM(sale_item_batches.hpp_at_sale * sale_item_batches.quantity_deducted) as hpp')
            )
            ->groupBy('stock_batches.entity_id')
            ->get()
            ->keyBy('entity_id');

        // Service revenue (items where product_type='service') not linked to stock_batches
        $serviceRevenue = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('products.product_type', 'service')
            ->where(function ($q) {
                $q->whereNull('sales.status')
                  ->orWhereNotIn('sales.status', ['void', Sale::STATUS_VOIDED]);
            })
            ->select(DB::raw('COALESCE(SUM(sale_items.subtotal), 0) as total'))
            ->first()
            ->total ?? 0;

        // OPEX per entity (approved expenses)
        $opexByEntity = Expense::where('status', 'approved')
            ->select('entity_id', DB::raw('SUM(amount) as total'))
            ->groupBy('entity_id')
            ->get()
            ->keyBy('entity_id');

        // Shared expenses — split equally among entities
        $sharedOpex = Expense::where('status', 'approved')
            ->where('allocation_type', 'shared')
            ->sum('amount');
        $entityCount = max($entities->count(), 1);
        $sharedOpexPerEntity = $sharedOpex / $entityCount;

        // Build per-entity result
        $result = [];
        $totals = ['revenue' => 0, 'hpp' => 0, 'opex' => 0, 'net' => 0, 'prod_revenue' => 0, 'service_revenue' => 0];

        foreach ($entities as $eid => $entity) {
            $prodRev = (float) ($prodRevenue[$eid]->revenue ?? 0);
            $hpp = (float) ($prodRevenue[$eid]->hpp ?? 0);
            $opex = (float) ($opexByEntity[$eid]->total ?? 0) + $sharedOpexPerEntity;
            $gross = $prodRev - $hpp;
            $net = $gross - $opex;

            $result[] = [
                'entity_id'       => $eid,
                'entity_name'     => $entity->name,
                'prod_revenue'    => $prodRev,
                'service_revenue' => 0, // not allocatable by entity yet
                'total_revenue'   => $prodRev,
                'hpp'             => $hpp,
                'gross_profit'    => $gross,
                'opex'            => $opex,
                'net_profit'      => $net,
            ];

            $totals['prod_revenue'] += $prodRev;
            $totals['revenue'] += $prodRev;
            $totals['hpp'] += $hpp;
            $totals['opex'] += $opex;
            $totals['net'] += $net;
        }

        $totals['gross_profit'] = $totals['revenue'] - $totals['hpp'];

        return response()->json([
            'entities'          => $result,
            'totals'            => $totals,
            'service_revenue'   => (float) $serviceRevenue,
            'entity_count'      => $entityCount,
        ]);
    }

    /**
     * Stock on hand per product per entity.
     * Query stock_batches grouped by product + entity.
     */
    public function stockActual(): JsonResponse
    {
        $entities = Entity::select('id', 'name')->orderBy('id')->get();

        $stocks = StockBatch::select(
                'product_id',
                'entity_id',
                DB::raw('SUM(quantity_remaining) as total_qty')
            )
            ->where('quantity_remaining', '>', 0)
            ->groupBy('product_id', 'entity_id')
            ->get()
            ->groupBy('product_id');

        $products = Product::select('id', 'sku', 'name', 'min_stock_threshold')
            ->orderBy('name')
            ->get();

        $result = [];
        foreach ($products as $p) {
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
     *          monthly chart data (last 5 months).
     */
    public function dashboardStats(): JsonResponse
    {
        $now = now();
        $startOfMonth = $now->copy()->startOfMonth();
        $endOfMonth = $now->copy()->endOfMonth();

        // 1. Omzet bulan ini
        $monthlyOmset = Sale::where('status', 'completed')
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
            ->sum('grand_total');

        // 2. OPEX bulan ini
        $monthlyOpex = Expense::where('status', 'approved')
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        // 3. Total gaji dibayar
        $totalGaji = Payroll::sum('net_salary');

        // 4. Kasbon berjalan (approved or paid, not rejected)
        $kasbonBerjalan = Kasbon::whereIn('status', ['approved', 'paid'])->sum('amount');

        // 5. Monthly chart data (last 5 months)
        $chartData = [];
        for ($i = 4; $i >= 0; $i--) {
            $monthStart = $now->copy()->subMonths($i)->startOfMonth();
            $monthEnd = $now->copy()->subMonths($i)->endOfMonth();
            $monthLabel = $monthStart->format('M');

            $revenue = Sale::where('status', 'completed')
                ->whereBetween('created_at', [$monthStart, $monthEnd])
                ->sum('grand_total');

            $opex = Expense::where('status', 'approved')
                ->whereBetween('created_at', [$monthStart, $monthEnd])
                ->sum('amount');

            $chartData[] = [
                'month'   => $monthLabel,
                'revenue' => (float) $revenue,
                'opex'    => (float) $opex,
            ];
        }

        return response()->json([
            'omzet_bulan_ini' => (float) $monthlyOmset,
            'opex_bulan_ini' => (float) $monthlyOpex,
            'total_gaji'      => (float) $totalGaji,
            'kasbon_berjalan' => (float) $kasbonBerjalan,
            'chart'           => $chartData,
        ]);
    }
}
