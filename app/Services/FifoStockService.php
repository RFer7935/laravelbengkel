<?php

namespace App\Services;

use App\Models\Product;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class FifoStockService
{
    /**
     * Deduct stock for a product using the absolute FIFO algorithm.
     * Throws an exception if the aggregated stock is insufficient.
     * Automatically handles Virtual Bundles (M2-C2) and Service BOMs (M2-C3).
     */
    public function deductStock(Product $product, float $quantity, SaleItem $saleItem): void
    {
        if ($quantity <= 0) {
            return;
        }

        $product->loadMissing(['bundle.components.componentProduct', 'serviceBom.material']);

        // Case 1: Virtual Bundle (M2-C2)
        if ($product->product_type === 'product' && $product->bundle) {
            foreach ($product->bundle->components as $component) {
                $compProd = $component->componentProduct;
                if ($compProd) {
                    $this->deductProductStock($compProd, $component->quantity * $quantity, $saleItem);
                }
            }
            return;
        }

        // Case 2: Service with BOM (M2-C3)
        if ($product->product_type === 'service') {
            if ($product->serviceBom->isNotEmpty()) {
                foreach ($product->serviceBom as $bomItem) {
                    $matProd = $bomItem->material;
                    if ($matProd) {
                        $this->deductProductStock($matProd, $bomItem->quantity * $quantity, $saleItem);
                    }
                }
            }
            return;
        }

        // Case 3: Standard Product
        $this->deductProductStock($product, $quantity, $saleItem);
    }

    /**
     * Deduct standard product stock.
     */
    protected function deductProductStock(Product $product, float $quantity, SaleItem $saleItem): void
    {
        if ($quantity <= 0) {
            return;
        }

        $remainingToDeduct = $quantity;

        // Fetch active batches of the product, sorted by oldest first
        $batches = StockBatch::where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->orderBy('received_at', 'asc')
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get();

        $totalAvailable = $batches->sum('quantity_remaining');
        if ($totalAvailable < $remainingToDeduct) {
            throw new \RuntimeException("Stok untuk produk '{$product->name}' tidak mencukupi. Dibutuhkan: {$quantity}, Tersedia: {$totalAvailable}.");
        }

        foreach ($batches as $batch) {
            if ($remainingToDeduct <= 0) {
                break;
            }

            $deducted = min($remainingToDeduct, $batch->quantity_remaining);
            $batch->quantity_remaining -= $deducted;
            $batch->save();

            // Record the HPP at sale snapshot
            $saleItem->itemBatches()->create([
                'stock_batch_id' => $batch->id,
                'quantity_deducted' => $deducted,
                'hpp_at_sale' => $batch->purchase_price,
            ]);

            $remainingToDeduct -= $deducted;
        }
    }

    /**
     * Reverse stock deductions when a sale is voided.
     */
    public function voidSale(Sale $sale): void
    {
        DB::transaction(function () use ($sale) {
            foreach ($sale->items as $item) {
                foreach ($item->itemBatches as $itemBatch) {
                    $stockBatch = StockBatch::lockForUpdate()->find($itemBatch->stock_batch_id);
                    if ($stockBatch) {
                        $stockBatch->quantity_remaining += $itemBatch->quantity_deducted;
                        $stockBatch->save();
                    }
                }
            }
        });
    }
}
