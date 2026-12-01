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
    public function deductStock(Product $product, float $quantity, SaleItem $saleItem, ?int $warehouseId = null): void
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
                    $this->deductProductStock($compProd, $component->quantity * $quantity, $saleItem, $warehouseId);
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
                        $this->deductProductStock($matProd, $bomItem->quantity * $quantity, $saleItem, $warehouseId);
                    }
                }
            }
            return;
        }

        // Case 3: Standard Product
        $this->deductProductStock($product, $quantity, $saleItem, $warehouseId);
    }

    /**
     * Deduct standard product stock.
     */
    protected function deductProductStock(Product $product, float $quantity, SaleItem $saleItem, ?int $warehouseId = null): void
    {
        if ($quantity <= 0) {
            return;
        }

        $remainingToDeduct = $quantity;

        // Fetch active batches of the product, sorted by oldest first
        $batches = StockBatch::where('product_id', $product->id)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('quantity_remaining', '>', 0)
            ->orderBy('received_at', 'asc')
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get();

        $totalAvailable = $batches->sum('quantity_remaining');
        if ($totalAvailable < $remainingToDeduct) {
            if ($warehouseId) {
                $whName = \App\Models\Warehouse::find($warehouseId)?->name ?? "#{$warehouseId}";
                throw new \RuntimeException("Stok '{$product->name}' di {$whName} tidak cukup. Dibutuhkan: {$quantity}, Tersedia: {$totalAvailable}.");
            }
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
            // Gunakan unit_cost (harga beli setelah diskon) jika ada (> 0),
            // atau fallback ke purchase_price untuk batch legacy tanpa unit_cost.
            // Fallback hanya diperlukan untuk batch yang dibuat sebelum
            // penambahan kolom unit_cost (issue: biaya kotor masih dipakai).
            $hpp = ($batch->unit_cost ?? 0) > 0 ? $batch->unit_cost : $batch->purchase_price;
            $saleItem->itemBatches()->create([
                'stock_batch_id' => $batch->id,
                'quantity_deducted' => $deducted,
                'hpp_at_sale' => $hpp,
            ]);

            $remainingToDeduct -= $deducted;
        }
    }

    /**
     * K92b: kembalikan stok semua baris bon ke batch asal TANPA menandai void,
     * lalu hapus baris bon (sale_item_batches ikut terhapus). Dipakai saat bon diubah;
     * kartu stok dibaca dari sale_item_batches, jadi tidak perlu log pembalik.
     */
    public function releaseForEdit(Sale $sale): void
    {
        $sale->loadMissing('items.itemBatches');
        foreach ($sale->items as $item) {
            foreach ($item->itemBatches as $itemBatch) {
                $stockBatch = StockBatch::lockForUpdate()->find($itemBatch->stock_batch_id);
                if ($stockBatch) {
                    $stockBatch->quantity_remaining += $itemBatch->quantity_deducted;
                    $stockBatch->save();
                }
            }
        }
        $sale->items()->delete();
    }

    /**
     * Reverse stock deductions when a sale is voided.
     * For bundle sales, creates PhysicalStockLog entries for EACH component product
     * (not just the bundle product) so the stock card shows the reversal.
     */
    public function voidSale(Sale $sale): void
    {
        DB::transaction(function () use ($sale) {
            foreach ($sale->items as $item) {
                // Group itemBatches by product_id (component products for bundles,
                // or the sale item's product for standard sales).
                $byProduct = [];
                $entityIds = [];
                $warehouseIds = [];

                foreach ($item->itemBatches as $itemBatch) {
                    $stockBatch = StockBatch::lockForUpdate()->find($itemBatch->stock_batch_id);
                    if ($stockBatch) {
                        $stockBatch->quantity_remaining += $itemBatch->quantity_deducted;
                        $stockBatch->save();

                        $productId = $stockBatch->product_id;
                        if (!isset($byProduct[$productId])) {
                            $byProduct[$productId] = [
                                'qty' => 0,
                                'entity_id' => $stockBatch->entity_id,
                                'warehouse_id' => $stockBatch->warehouse_id,
                                'rack_id' => null,
                                'last_stock' => 0,
                            ];
                        }
                        $byProduct[$productId]['qty'] += (float) $itemBatch->quantity_deducted;
                        $entityIds[$productId] = $stockBatch->entity_id;
                        $warehouseIds[$productId] = $stockBatch->warehouse_id;
                    }
                }

                // Create one PhysicalStockLog per product affected (bundle components included)
                foreach ($byProduct as $productId => $info) {
                    if ($info['qty'] > 0) {
                        $product = \App\Models\Product::find($productId);
                        $currentStock = (float) ($product?->total_stock ?? 0);

                        \App\Models\PhysicalStockLog::record([
                            'product_id'     => $productId,
                            'entity_id'      => $info['entity_id'],
                            'warehouse_id'   => $info['warehouse_id'],
                            'rack_id'        => $product?->rack_location_id,
                            'reference_type' => Sale::class,
                            'reference_id'   => $sale->id,
                            'event_type'     => 'void_sale',
                            'qty_before'     => $currentStock - $info['qty'],
                            'qty_change'     => $info['qty'],
                            'qty_after'      => $currentStock,
                            'notes'          => 'Void transaksi Faktur #' . $sale->invoice_number,
                            'user_id'        => auth()->id() ?? $sale->voided_by,
                        ]);
                    }
                }
            }
        });
    }
}
