<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Product;

/**
 * K97c: saklar PKP per entitas (`entities.is_pkp`, default true). PPN hanya dipungut atas bagian barang yang
 * batchnya milik entitas PKP dan bagian jasa milik pemilik PKP. Semua entitas PKP = perilaku lama persis.
 */
class PkpService
{
    public function __construct(protected FifoStockService $fifo)
    {
    }

    /** Semua entitas PKP (default): POS tidak perlu meminta pratinjau. */
    public static function allPkp(): bool
    {
        return ! Entity::where('is_pkp', false)->exists();
    }

    /** Flag entitas apa adanya; null / bukan pemilik-saldo-awal (ABC, legacy, batch tanpa pemilik) = flag ABC. */
    public function isPkp(?int $entityId): bool
    {
        $e = $entityId ? Entity::find($entityId) : null;
        if ($e && in_array($e->kind, [Entity::KIND_OWNER, Entity::KIND_OPENING], true)) {
            return (bool) $e->is_pkp;
        }

        return (bool) (Entity::where('code', 'ABC')->value('is_pkp') ?? true);
    }

    /** Flag untuk BARANG: pada basis HPP penjual = ABC (pemilik hanya ditagih HPP), jadi flag ABC. */
    public function goodsPkp(?int $entityId): bool
    {
        return IntercompanyService::basis() === IntercompanyService::BASIS_HPP ? $this->isPkp(null) : $this->isPkp($entityId);
    }

    /** Bagian (0..1) pendapatan jasa yang kena PPN: pemilik PKP / semua pemilik (rata), atau flag ABC bila jasa tidak dibagi. */
    public function serviceShare(): float
    {
        if (IntercompanyService::serviceSplit() !== 'equal_owners') {
            return $this->isPkp(null) ? 1.0 : 0.0;
        }
        $owners = Entity::active()->owners()->bookable()->get(['is_pkp']);

        return $owners->isEmpty() ? ($this->isPkp(null) ? 1.0 : 0.0) : $owners->where('is_pkp', true)->count() / $owners->count();
    }

    /**
     * Bagian kena PPN (0..1) tiap baris keranjang. Baris jasa = serviceShare(); baris barang = qty batch PKP / qty terpotong
     * hasil simulasi LIFO. Baris tanpa potongan (jasa tanpa BOM, dll) memakai flag ABC.
     *
     * @param  array<int, array{product_id: int, quantity: float}>  $lines  quantity = satuan dasar
     * @return array<int, float> indeks baris => bagian
     */
    public function lineShares(array $lines, array $credit = [], bool $lock = false, ?int $warehouseId = null): array
    {
        $svc = $this->serviceShare();
        $sim = $this->fifo->simulate($lines, $credit, $lock, $warehouseId);
        $out = [];
        foreach ($lines as $i => $line) {
            $product = Product::find($line['product_id']);
            $isService = $product?->product_type === 'service';
            $by = $sim[$i] ?? [];
            $total = array_sum($by);
            if ($isService) {
                $out[$i] = $svc;
            } elseif ($product?->isNonInventory()) {
                // K98a: bagian PPN mengikuti flag PKP pemilik barang Non-Inventaris (kosong = ABC)
                // K147: bagi rata = bagian pemilik PKP dari semua pemilik
                $owners = app(IntercompanyService::class)->nonInventoryOwners($product);
                $out[$i] = count($owners) > 1
                    ? count(array_filter($owners, fn ($id) => $this->goodsPkp($id))) / count($owners)
                    : ($this->goodsPkp($product->owner_entity_id ? (int) $product->owner_entity_id : null) ? 1.0 : 0.0);
            } elseif ($total <= 0) {
                $out[$i] = $this->goodsPkp(null) ? 1.0 : 0.0;
            } else {
                $pkpQty = 0.0;
                foreach ($by as $entityId => $q) {
                    $pkpQty += $this->goodsPkp($entityId) ? $q : 0;
                }
                $out[$i] = $pkpQty / $total; // tanpa pembulatan: dasar PPN dibulatkan sekali (sen) oleh pemanggil
            }
        }

        return $out;
    }
}
