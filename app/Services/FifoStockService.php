<?php

namespace App\Services;

use App\Models\BatchMovement;
use App\Models\Entity;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

/**
 * Pemilih batch tunggal untuk SEMUA potongan stok. Walau namanya FifoStockService (nama dipertahankan agar tidak
 * ada churn), urutan keluarnya (K210): lapisan faktur bermodal tertinggi dulu, lalu batch tanpa faktur secara LIFO;
 * saldo awal paling akhir (K95b) kecuali alur non-faktur (K126).
 * Tes penjaga: tests/Feature/K124LifoGuardTest.php, tests/Feature/K210PotongModalTertinggiTest.php.
 */
class FifoStockService
{
    /**
     * Deduct stock for a product (urutan K210, lihat orderedBatches; K129: $warehouseId ada = hanya gudang itu, kosong = semua gudang; lihat consumeBatches).
     * Throws an exception if the aggregated stock is insufficient.
     * Automatically handles Virtual Bundles (M2-C2) and Service BOMs (M2-C3).
     */
    public function deductStock(Product $product, float $quantity, SaleItem $saleItem, ?int $warehouseId = null): void
    {
        if ($quantity <= 0) {
            return;
        }

        foreach ($this->materials($product, $quantity) as [$material, $qty]) {
            $this->deductProductStock($material, $qty, $saleItem, $warehouseId);
        }
    }

    /**
     * Barang fisik yang benar-benar dipotong untuk $quantity produk ini: komponen Virtual Bundle (M2-C2),
     * bahan BOM jasa (M2-C3; jasa tanpa BOM = kosong), atau produk itu sendiri.
     *
     * @return array<int, array{0: Product, 1: float}>
     */
    public function materials(Product $product, float $quantity): array
    {
        // K98a: Non-Inventaris tidak punya stok -> tidak ada yang dipotong (kosong).
        if ($product->isNonInventory()) {
            return [];
        }
        $product->loadMissing(['bundle.components.componentProduct', 'serviceBom.material']);

        if ($product->product_type === 'product' && $product->bundle) {
            return $product->bundle->components->filter(fn ($c) => $c->componentProduct && ! $c->componentProduct->isNonInventory())
                ->map(fn ($c) => [$c->componentProduct, (float) $c->quantity * $quantity])->values()->all();
        }
        if ($product->product_type === 'service') {
            return $product->serviceBom->filter(fn ($b) => $b->material && ! $b->material->isNonInventory())
                ->map(fn ($b) => [$b->material, (float) $b->quantity * $quantity])->values()->all();
        }

        return [[$product, $quantity]];
    }

    /**
     * K97c: simulasi potongan stok penjualan TANPA menulis apa pun (urutan sama dengan consumeBatches).
     * $lines = [['product_id' => id, 'quantity' => qty satuan dasar], ...]; $credit = [batchId => qty] stok
     * yang dianggap sudah kembali (ubah bon). $lock = kunci baris batch (dipakai di dalam transaksi simpan).
     * Stok kurang tidak dilempar di sini; potongan nyata yang menolaknya. K129: $warehouseId = hanya batch gudang itu.
     *
     * @return array<int, array<int, float>> indeks baris => [entity_id batch => qty terpotong]
     */
    public function simulate(array $lines, array $credit = [], bool $lock = false, ?int $warehouseId = null): array
    {
        $left = [];  // batchId => sisa selama simulasi
        $out = [];
        foreach ($lines as $i => $line) {
            $out[$i] = [];
            $product = Product::find($line['product_id']);
            if (! $product) {
                continue;
            }
            foreach ($this->materials($product, (float) $line['quantity']) as [$material, $qty]) {
                $need = $qty;
                foreach ($this->orderedBatches($material->id, $warehouseId, 'auto', $lock, array_keys($credit)) as $batch) {
                    if ($need <= 0) {
                        break;
                    }
                    $left[$batch->id] ??= (float) $batch->quantity_remaining + ($credit[$batch->id] ?? 0);
                    $take = min($need, $left[$batch->id]);
                    if ($take <= 0) {
                        continue;
                    }
                    $left[$batch->id] -= $take;
                    $need -= $take;
                    $out[$i][(int) $batch->entity_id] = ($out[$i][(int) $batch->entity_id] ?? 0) + $take;
                }
            }
        }

        return $out;
    }

    /**
     * K126: satu-satunya pemetaan jenis alur -> mode bucket, otomatis (tanpa pilihan operator).
     * Item keluar tanpa bon, opname kurang, dan penyesuaian kurang memotong Saldo Awal (<2027) dulu;
     * penjualan/bon/pindah gudang tetap 'auto' (stok 2027 dulu, Saldo Awal paling akhir).
     */
    public static function modeFor(string $flow): string
    {
        return in_array($flow, ['out', 'opname', 'adjust'], true) ? 'opening_first' : 'auto';
    }

    /**
     * Batch urut pakai. Non-saldo-awal (K210): lapisan faktur dengan Harga Modal Faktur tertinggi dulu (seri = tertua),
     * lalu batch tanpa faktur terbaru dulu (LIFO). Saldo awal sesuai $openingMode. $creditIds ikut walau sisanya 0.
     */
    protected function orderedBatches(int $productId, ?int $warehouseId, string $openingMode, bool $lock = true, array $creditIds = [])
    {
        $batches = StockBatch::where('product_id', $productId)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where(fn ($q) => $q->where('quantity_remaining', '>', 0)->when($creditIds, fn ($w) => $w->orWhereIn('id', $creditIds)))
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get();

        $openingIds = Entity::where('kind', Entity::KIND_OPENING)->pluck('id')->all();
        [$opening, $regular] = $batches->partition(fn ($b) => in_array($b->entity_id, $openingIds, true));

        if ($regular->count() > 1) {
            $rank = array_flip(array_keys(app(InvoiceCostService::class)->modalByBatch($productId, $regular->pluck('id')->all())));
            $regular = $regular->sortBy(fn ($b) => $rank[$b->id] ?? PHP_INT_MAX)->values(); // stabil: sisanya tetap LIFO
        }

        return match ($openingMode) {
            'opening_first' => $opening->concat($regular),
            default => $regular->concat($opening),
        };
    }

    /**
     * Deduct standard product stock (lintas gudang, urutan orderedBatches).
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
     * Satu-satunya pemilih batch (K95b). Urutan: lihat orderedBatches (K210). Pemilik batch
     * (entitas) dan gudang tidak mempengaruhi urutan. HPP tiap potongan = unit_cost batch yang diambil.
     *
     * $openingMode: 'auto' (non-saldo-awal lalu saldo awal) atau 'opening_first' (saldo awal
     * dulu, sisanya non-saldo-awal). Pemanggil non-faktur memakai modeFor().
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

        $ordered = $this->orderedBatches($productId, $warehouseId, $openingMode);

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
     * K130: item is_damaged (Rusak) TIDAK kembali ke stok; kartu stok mendapat baris info 'void_damaged'
     * (qty 0, baris penjualan asli tetap sebagai keluar, jadi kartu tetap selaras dengan stok fisik).
     *
     * @return array{returned:int, damaged:int} jumlah item kembali ke stok / dicatat Rusak (jasa tanpa batch tidak dihitung)
     */
    public function voidSale(Sale $sale): array
    {
        $count = ['returned' => 0, 'damaged' => 0];
        DB::transaction(function () use ($sale, &$count) {
            foreach ($sale->items as $item) {
                if ($item->is_damaged) {
                    $this->logDamagedVoid($sale, $item, $count);
                    continue;
                }
                if ($item->itemBatches->isNotEmpty()) {
                    $count['returned']++;
                }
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

        return $count;
    }

    /** K130: barang Rusak saat void: stok tidak kembali, hanya jejak di kartu stok (qty 0) per produk/gudang. */
    private function logDamagedVoid(Sale $sale, $item, array &$count): void
    {
        $byProduct = [];
        foreach ($item->itemBatches as $itemBatch) {
            $b = StockBatch::find($itemBatch->stock_batch_id);
            if (! $b) {
                continue;
            }
            $key = $b->product_id . '|' . $b->warehouse_id;
            $byProduct[$key] ??= ['product_id' => $b->product_id, 'entity_id' => $b->entity_id, 'warehouse_id' => $b->warehouse_id, 'qty' => 0.0];
            $byProduct[$key]['qty'] += (float) $itemBatch->quantity_deducted;
        }
        if (! $byProduct) {
            return;
        }
        $count['damaged']++;
        foreach ($byProduct as $info) {
            $product = \App\Models\Product::find($info['product_id']);
            $stock = (float) ($product?->total_stock ?? 0);
            \App\Models\PhysicalStockLog::record([
                'product_id'     => $info['product_id'],
                'entity_id'      => $info['entity_id'],
                'warehouse_id'   => $info['warehouse_id'],
                'rack_id'        => $product?->rack_location_id,
                'reference_type' => Sale::class,
                'reference_id'   => $sale->id,
                'event_type'     => 'void_damaged',
                'qty_before'     => $stock,
                'qty_change'     => 0,
                'qty_after'      => $stock,
                'notes'          => 'Rusak (void ' . $sale->invoice_number . '): ' . rtrim(rtrim(number_format($info['qty'], 4, '.', ''), '0'), '.') . ' unit tidak kembali ke stok',
                'user_id'        => auth()->id() ?? $sale->voided_by,
            ]);
        }
    }
}
