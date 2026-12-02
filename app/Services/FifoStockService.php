<?php

namespace App\Services;

use App\Models\BatchMovement;
use App\Models\Entity;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class FifoStockService
{
    /**
     * Deduct stock for a product using LIFO across all warehouses (see consumeBatches).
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
     * Deduct standard product stock (LIFO lintas gudang, K95b).
     */
    protected function deductProductStock(Product $product, float $quantity, SaleItem $saleItem, ?int $warehouseId = null): void
    {
        if ($quantity <= 0) {
            return;
        }

        $sale = $saleItem->sale;
        $this->consumeBatches($product->id, $quantity, $warehouseId, 'auto', function (array $slice) use ($saleItem) {
            $saleItem->itemBatches()->create([
                'stock_batch_id' => $slice['batch']->id,
                'quantity_deducted' => $slice['qty'],
                'hpp_at_sale' => $slice['unit_hpp'],
            ]);
        }, 'sale', $sale);
    }

    /**
     * Satu-satunya pemilih batch (K95b). Urutan: batch non-saldo-awal terbaru dulu
     * (received_at DESC, id DESC), batch saldo awal paling akhir. Pemilik batch
     * (entitas) dan gudang tidak mempengaruhi urutan.
     *
     * $openingMode: 'auto' (non-saldo-awal lalu saldo awal), 'opening_first' (saldo awal
     * dulu, sisanya non-saldo-awal), 'skip_opening' (abaikan saldo awal sama sekali).
     *
     * Ketersediaan dihitung lebih dulu; bila kurang, RuntimeException dilempar sebelum
     * batch mana pun disentuh. Kata "tidak mencukupi" dipakai SaleController untuk 422.
     *
     * Tiap potongan dicatat di batch_movements dengan $movementType ('sale', 'out', 'opname',
     * 'adjust', 'transfer_out') dan $movementRef (model referensi, opsional).
     *
     * @return array<int, array{batch: StockBatch, qty: float, unit_hpp: float}>
     */
    public function consumeBatches(int $productId, float $qty, ?int $warehouseId = null, string $openingMode = 'auto', ?callable $onSlice = null, string $movementType = 'out', $movementRef = null): array
    {
        if ($qty <= 0) {
            return [];
        }

        $batches = StockBatch::where('product_id', $productId)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('quantity_remaining', '>', 0)
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        $openingIds = Entity::where('kind', Entity::KIND_OPENING)->pluck('id')->all();
        [$opening, $regular] = $batches->partition(fn ($b) => in_array($b->entity_id, $openingIds, true));

        $ordered = match ($openingMode) {
            'opening_first' => $opening->concat($regular),
            'skip_opening' => $regular,
            default => $regular->concat($opening),
        };

        $available = (float) $ordered->sum('quantity_remaining');
        if ($available + 0.0001 < $qty) {
            $name = Product::whereKey($productId)->value('name') ?? "#{$productId}";
            $where = $warehouseId ? ' di ' . (\App\Models\Warehouse::whereKey($warehouseId)->value('name') ?? "gudang #{$warehouseId}") : '';
            throw new \RuntimeException("Stok '{$name}'{$where} tidak mencukupi. Dibutuhkan: {$qty}, Tersedia: {$available}.");
        }

        $slices = [];
        $left = $qty;
        foreach ($ordered as $batch) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, (float) $batch->quantity_remaining);
            $batch->quantity_remaining -= $take;
            $batch->save();

            // unit_cost (harga beli setelah diskon); batch lama tanpa unit_cost jatuh ke purchase_price.
            $slice = [
                'batch' => $batch,
                'qty' => $take,
                'unit_hpp' => (float) (($batch->unit_cost ?? 0) > 0 ? $batch->unit_cost : $batch->purchase_price),
            ];
            $slices[] = $slice;
            BatchMovement::record($batch, -$take, $movementType, $movementRef);
            if ($onSlice) {
                $onSlice($slice);
            }
            $left -= $take;
        }

        return $slices;
    }

    /** Nilai persediaan dari hasil consumeBatches (Σ qty x HPP). */
    public function valueOf(array $slices): float
    {
        return round(array_sum(array_map(fn ($s) => round($s['qty'] * $s['unit_hpp'], 2), $slices)), 2);
    }

    /** K95g: nilai persediaan hasil consumeBatches dipecah per pemilik batch (entity_id => nilai). */
    public function valueByOwner(array $slices): array
    {
        $by = [];
        foreach ($slices as $s) {
            $by[(int) $s['batch']->entity_id] = round(($by[(int) $s['batch']->entity_id] ?? 0) + round($s['qty'] * $s['unit_hpp'], 2), 2);
        }

        return $by;
    }

    /**
     * Nolkan sisa semua batch saldo awal sebuah produk (mode skip_opening).
     * Pemanggil wajib membuat log + jurnal dari nilai yang dikembalikan.
     *
     * @return array{qty: float, value: float}
     */
    public function exhaustOpeningBatches(int $productId, ?int $warehouseId = null): array
    {
        $batches = StockBatch::where('product_id', $productId)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('quantity_remaining', '>', 0)
            ->whereIn('entity_id', Entity::where('kind', Entity::KIND_OPENING)->pluck('id'))
            ->lockForUpdate()
            ->get();

        $qty = 0.0;
        $value = 0.0;
        foreach ($batches as $batch) {
            $left = (float) $batch->quantity_remaining;
            $hpp = (float) (($batch->unit_cost ?? 0) > 0 ? $batch->unit_cost : $batch->purchase_price);
            $qty += $left;
            $value += round($left * $hpp, 2);
            $batch->quantity_remaining = 0;
            $batch->save();
            BatchMovement::record($batch, -$left, 'opening_exhausted');
        }

        return ['qty' => $qty, 'value' => round($value, 2)];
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
                    BatchMovement::record($stockBatch, (float) $itemBatch->quantity_deducted, 'sale_edit_release', $sale);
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
                        BatchMovement::record($stockBatch, (float) $itemBatch->quantity_deducted, 'sale_void', $sale);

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
