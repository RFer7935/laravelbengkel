<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StockBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockBatchController extends Controller
{
    /**
     * Return available stock batches grouped by product.
     * Used by POS to show real stock from DB.
     */
    public function available(Request $request): JsonResponse
    {
        $isSuperAdmin = $request->user() && $request->user()->hasRole('super_admin');

        $batches = StockBatch::with(['product:id,sku,name,min_stock_threshold', 'entity:id,name'])
            ->where('quantity_remaining', '>', 0)
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('product_id')
            ->map(function ($productBatches, $productId) use ($isSuperAdmin) {
                $product = $productBatches->first()->product;
                $totalStock = $productBatches->sum('quantity_remaining');

                $batchesDetail = $productBatches->map(function ($b) use ($isSuperAdmin) {
                    $detail = [
                        'id' => $b->id,
                        'entity_id' => $b->entity_id,
                        'entity_name' => $b->entity?->name,
                        'quantity_remaining' => (float) $b->quantity_remaining,
                        'received_at' => $b->received_at?->format('Y-m-d'),
                    ];

                    if ($isSuperAdmin) {
                        $detail['purchase_price'] = (float) $b->purchase_price;
                    }

                    return $detail;
                });

                return [
                    'product_id' => $productId,
                    'sku' => $product->sku ?? '',
                    'name' => $product->name ?? '',
                    'total_stock' => $totalStock,
                    'min_stock_threshold' => $product->min_stock_threshold ?? 0,
                    'batches' => $batchesDetail,
                ];
            })->values();

        return response()->json($batches);
    }
}
