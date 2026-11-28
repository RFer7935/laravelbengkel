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

        $alerts = \App\Models\Product::withSum('stockBatches as total_stock', 'quantity_remaining')
            ->where('is_flagged_for_alert', true)
            ->where('product_type', '!=', 'service') // K51: jasa tanpa stok
            ->get()
            ->filter(function ($product) {
                $stock = $product->total_stock ?? 0;
                return $stock <= $product->min_stock_threshold;
            })
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'stock' => (float) ($product->total_stock ?? 0),
                    'min_stock_threshold' => $product->min_stock_threshold,
                ];
            })
            ->values();

        return response()->json([
            'data'  => $alerts,
            'total' => $alerts->count(),
        ]);
    }
}
