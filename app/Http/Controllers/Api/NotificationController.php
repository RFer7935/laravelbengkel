<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    /**
     * M10-6: Selective low-stock notification.
     *
     * Returns products that:
     *   1. Have `is_flagged_for_alert` = true (or equivalent flag)
     *   2. Current stock is <= `min_stock_threshold`
     *
     * Until M2 creates the full products table, this returns an empty
     * data set with a helpful message so the API contract is stable.
     */
    public function lowStock(): JsonResponse
    {
        // Check if products table exists (will be created in M2)
        $hasProductsTable = DB::getSchemaBuilder()->hasTable('products');

        if (! $hasProductsTable) {
            return response()->json([
                'data'    => [],
                'message' => 'Modul Master Data (M2) belum diimplementasikan. Notifikasi stok rendah akan aktif setelah tabel produk tersedia.',
                'total'   => 0,
            ]);
        }

        // D5: satu query agregat (dulu get() semua produk + accessor total_stock per produk = N+1, timeout di 15 rb produk).
        $alerts = \App\Models\Product::query()
            ->select('id', 'name', 'sku', 'min_stock_threshold')
            ->withSum('stockBatches as stock_sum', 'quantity_remaining')
            ->where('is_flagged_for_alert', true)
            ->where('min_stock_threshold', '>', 0) // T2: sama dengan laporan stok (min > 0)
            ->notBundle() // K102a
            ->whereNotIn('product_type', ['service', 'non_inventory']) // K51: jasa tanpa stok; K98a: Non-Inventaris juga
            ->havingRaw('COALESCE(stock_sum, 0) <= min_stock_threshold')
            ->toBase()->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'stock' => (float) ($p->stock_sum ?? 0),
                'min_stock_threshold' => $p->min_stock_threshold,
            ])
            ->values();

        return response()->json([
            'data'  => $alerts,
            'total' => $alerts->count(),
        ]);
    }
}
