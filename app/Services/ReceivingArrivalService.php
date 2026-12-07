<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BatchMovement;
use App\Models\GoodsReceiving;
use App\Models\Product;
use App\Models\StockBatch;
use Illuminate\Support\Facades\Auth;

/**
 * Stok masuk dari bon masuk. Dipakai bon COD (langsung saat simpan) dan
 * bon CBD (saat tombol "Barang sudah datang" ditekan).
 */
class ReceivingArrivalService
{
    public function __construct(protected GoodsReceivingJournalService $journal)
    {
    }

    /** Buat batch stok untuk satu item bon + pindahkan rak produk bila diisi. */
    public function stockIn(
        GoodsReceiving $receiving,
        int $productId,
        float $baseQty,
        float $unitCost,
        float $purchasePricePerBase,
        float $discountAmount,
        int $baseUnitId,
        ?int $rackLocationId
    ): StockBatch {
        // K95b/K105a: urutan LIFO mengikuti Tanggal Barang Datang (awal hari + jam input, agar bon sehari tetap berurutan).
        $receivedAt = $receiving->stockDate()
            ? $receiving->stockDate()->copy()->startOfDay()->setTimeFrom(now())
            : now();

        $batch = StockBatch::create([
            'product_id'         => $productId,
            'entity_id'          => $receiving->entity_id,
            'warehouse_id'       => $receiving->warehouse_id,
            'supplier_id'        => $receiving->supplier_id,
            'receiving_id'       => $receiving->id,
            'purchase_price'     => $purchasePricePerBase,
            'unit_cost'          => $unitCost,
            'discount_amount'    => $discountAmount,
            'quantity_received'  => $baseQty,
            'quantity_remaining' => $baseQty,
            'unit_id'            => $baseUnitId,
            'received_at'        => $receivedAt,
        ]);
        BatchMovement::record($batch, $baseQty, 'in_receiving', $receiving, $receivedAt);

        if ($rackLocationId) {
            Product::where('id', $productId)->update(['rack_location_id' => $rackLocationId]);
        }

        return $batch;
    }

    /**
     * Barang bon CBD datang. Dipanggil di dalam DB::transaction milik pemanggil.
     *
     * @throws \DomainException bila bon bukan CBD / sudah datang.
     */
    public function arrive(GoodsReceiving $receiving, $arrivalDate = null): GoodsReceiving
    {
        // lockForUpdate: dua klik bersamaan tidak boleh menggandakan stok.
        $receiving = GoodsReceiving::whereKey($receiving->id)->lockForUpdate()->firstOrFail();
        if ($receiving->arrival_status !== 'in_transit') {
            throw new \DomainException('Barang bon ini sudah datang.');
        }
        // K105a: tanggal datang dipilih pengguna (bawaan hari ini); dipakai batch stok dan jurnal kedatangan.
        $receiving->arrival_date = $arrivalDate ?: now()->toDateString();

        foreach ($receiving->items()->with('product:id,base_unit_id,product_type')->get() as $item) {
            if ($item->product?->isNonInventory()) {
                continue; // K98a: tanpa stok; biaya sudah dibukukan saat bon dibuat
            }
            $baseQty = (float) $item->quantity_in_base_unit;
            $factor = (float) $item->quantity > 0 ? $baseQty / (float) $item->quantity : 1.0;
            $this->stockIn(
                $receiving,
                $item->product_id,
                $baseQty,
                (float) $item->unit_cost,
                (float) $item->purchase_price / $factor,
                (float) $item->discount_amount,
                $item->product->base_unit_id ?? $item->unit_id,
                $item->rack_location_id
            );
        }

        $receiving->update([
            'arrival_status' => 'arrived',
            'arrived_at'     => now(),
            'arrived_by'     => Auth::id(),
        ]);

        $this->journal->createArrivalJournal($receiving);

        AuditLog::create([
            'user_id'      => Auth::id(),
            'action'       => 'Barang Datang (CBD)',
            'module'       => 'Warehouse',
            'subject_type' => GoodsReceiving::class,
            'subject_id'   => $receiving->id,
            'old_values'   => json_encode(['arrival_status' => 'in_transit']),
            'new_values'   => json_encode(['arrival_status' => 'arrived']),
            'ip_address'   => request()->ip(),
        ]);

        return $receiving;
    }
}
