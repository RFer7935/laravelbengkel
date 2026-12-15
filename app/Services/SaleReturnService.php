<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Models\StockBatch;
use App\Models\SalesReturn as ReturnDocument;
use App\Models\SaleReturnItem as ReturnItemModel;
use App\Models\SaleReturnItemBatch as ReturnItemBatchModel;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\PhysicalStockLog;
use App\Models\AuditLog;
use App\Models\ClosedPeriod;
use App\Exceptions\JournalException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class SaleReturnService
{
    protected JournalService $journalService;

    protected IntercompanyService $ic;

    /** K95d: jurnal sisi pemilik retur = prefix + id entitas pemilik (reference_id = id retur). */
    public const OWNER_REF_PREFIX = 'return_ic_';

    public function __construct(JournalService $journalService, IntercompanyService $ic)
    {
        $this->journalService = $journalService;
        $this->ic = $ic;
    }

    /**
     * Hitung kuantitas yang sudah pernah diretur untuk sale_item tertentu.
     */
    public function getAlreadyReturnedQuantity(int $saleItemId): float
    {
        $total = \DB::table('return_item_batches as rib')
            ->join('return_items as ri', 'ri.id', '=', 'rib.return_item_id')
            ->join('returns as r', 'r.id', '=', 'ri.return_id')
            ->whereNull('r.deleted_at') // K162: retur yang dihapus membebaskan jumlahnya lagi
            ->where('ri.sale_item_id', $saleItemId)
            ->sum('rib.quantity_returned');

        return round((float) $total, 4);
    }

    /**
     * Hitung HPP total untuk sale_item berdasarkan itemBatches.
     */
    public function calculateItemHpp(SaleItem $item): float
    {
        $total = 0;
        foreach ($item->itemBatches as $batch) {
            $total += (float) $batch->hpp_at_sale * (float) $batch->quantity_deducted;
        }
        return round($total, 2);
    }

    /**
     * Hitung HPP per unit untuk sale_item.
     */
    public function calculateItemUnitHpp(SaleItem $item): float
    {
        $hpp = $this->calculateItemHpp($item);
        $qty = (float) $item->quantity;
        return $qty > 0 ? round($hpp / $qty, 2) : 0;
    }

    /**
     * Hitung sisa kuantitas yang dapat diretur untuk sale_item.
     */
    public function getRemainReturnable(SaleItem $item): float
    {
        $soldQty = (float) $item->quantity;
        $returnedQty = $this->getAlreadyReturnedQuantity($item->id);
        return max(0, $soldQty - $returnedQty);
    }

    /**
     * Hitung nilai jurnal retur dari SalesReturn yang sudah selesai.
     *
     * Public helper untuk reuse: dipanggil oleh processReturn() setelah
     * items dan batches dibuat, serta oleh repair command.
     * Menyimpan formula diskon sebagai satu sumber tunggal.
     *
     * @return array{salesValue: float, taxValue: float, hppValue: float,
     *               refundedCash: float, paymentMethod: string}
     *
     * @throws \InvalidArgumentException bila net unit price < 0
     */
    /**
     * Calculate global discount allocation per sale item.
     * Returns [sale_item_id => globalDiscountPerUnit].
     * Allocation is proportional to each line's value after per-line discount.
     * Rounding-safe: remainder given to last item.
     */
    protected function calculateGlobalDiscountPerUnit(Sale $sale): array
    {
        $sale->load('items');

        $rawDiscount = (float) ($sale->discount_amount ?? 0);
        if ($rawDiscount <= 0) {
            return [];
        }

        // Resolve actual discount amount based on discount_type
        $discountType = $sale->discount_type ?? 'fixed';
        $discount = $discountType === 'percentage'
            ? (float) $sale->subtotal * ($rawDiscount / 100)
            : $rawDiscount;

        if ($discount <= 0 || $sale->items->isEmpty()) {
            return [];
        }

        // Compute each line's net value (after per-line discount) for weighting
        $lineNetValues = [];
        $totalNetValue = 0.0;

        foreach ($sale->items as $item) {
            $perLineDiscount = 0;
            if ($item->discount_type === 'percentage') {
                $perLineDiscount = (float) $item->unit_price * ((float) $item->discount_amount / 100);
            } else {
                $perLineDiscount = (float) $item->discount_amount;
            }
            $qty = (float) $item->quantity;
            $lineNetValue = $qty > 0
                ? ((float) $item->unit_price - $perLineDiscount) * $qty
                : 0;
            $lineNetValues[$item->id] = $lineNetValue;
            $totalNetValue += $lineNetValue;
        }

        if ($totalNetValue <= 0) {
            return [];
        }

        // Allocate discount proportionally, rounding-safe
        $result = [];
        $allocated = 0.0;
        $sortedItems = $sale->items->sortBy('id')->values();
        $lastIndex = $sortedItems->count() - 1;

        foreach ($sortedItems as $idx => $item) {
            $qty = (float) $item->quantity;
            $share = $discount * $lineNetValues[$item->id] / $totalNetValue;

            // Last line gets the rounding remainder
            if ($idx === $lastIndex) {
                $share = $discount - $allocated;
            } else {
                $share = round($share, 2);
                $allocated += $share;
            }

            $result[$item->id] = $qty > 0 ? $share / $qty : 0;
        }

        return $result;
    }

    public function calculateReturnJournalValues(ReturnDocument $return): array
    {
        $return->load([
            'items.saleItem.product',
            'items.batches.stockBatch.entity',
            'sale'
        ]);

        $sale = $return->sale;
        $taxMode = $sale->tax_mode ?? 'exclude';
        $paymentMethod = $sale->payment_method;

        // Calculate sale-level global discount allocation per unit
        $globalDiscountPerUnit = $this->calculateGlobalDiscountPerUnit($sale);

        $salesValue = 0.0;
        $taxValue = 0.0;
        $hppValue = 0.0;
        $raw = []; // K95d: pemilik batch (0 = ABC) => [sales, tax, hpp] sebelum pembulatan
        $svc = ['sales' => 0.0, 'tax' => 0.0]; // K95h: bagian retur yang berupa jasa (dulu dibagi rata ke pemilik)
        $pkpSvc = app(PkpService::class);

        foreach ($return->items as $returnItem) {
            $saleItem = $returnItem->saleItem;
            $itemName = $saleItem->product?->name
                ?? $saleItem->custom_print_name
                ?? 'Produk';
            $returnQty = (float) $returnItem->quantity_returned;

            // Get global discount share for this sale item (0 if no global discount)
            $itemGlobalDiscountPerUnit = $globalDiscountPerUnit[$saleItem->id] ?? 0.0;

            // Per-unit discount calculation (single source of truth)
            $netUnitPrice = $this->calculateNetUnitPrice($saleItem, $itemName, $itemGlobalDiscountPerUnit);
            $itemSalesValue = $netUnitPrice * $returnQty;

            // Tax per item
            $itemTax = 0;
            if ((float) $saleItem->tax_rate > 0) {
                if ($taxMode === 'include') {
                    $itemTax = round($itemSalesValue * (float) $saleItem->tax_rate / (100 + (float) $saleItem->tax_rate), 2);
                } else {
                    $itemTax = round($itemSalesValue * (float) $saleItem->tax_rate / 100, 2);
                }
            }

            // K97c: bon dengan sebagian barang milik entitas non-PKP hanya memungut PPN atas bagian PKP-nya
            // (tax_amount tersimpan < rumus penuh); PPN retur ikut proporsi itu dan jatuh ke pemilik PKP saja.
            if ($itemTax > 0) {
                $fullTax = (float) $saleItem->subtotal * (float) $saleItem->tax_rate / ($taxMode === 'include' ? 100 + (float) $saleItem->tax_rate : 100);
                if ($fullTax > 0.02 && abs($fullTax - (float) $saleItem->tax_amount) > 0.02) {
                    $itemTax = round($itemTax * min(1, (float) $saleItem->tax_amount / $fullTax), 2);
                }
            }

            // HPP from returned batches
            $sliceQty = (float) $returnItem->batches->sum('quantity_returned');
            $pkpQty = (float) $returnItem->batches->filter(fn ($b) => $pkpSvc->goodsPkp($this->ic->ownerId($b->stockBatch)))->sum('quantity_returned');
            foreach ($returnItem->batches as $batch) {
                $hppValue += (float) $batch->hpp_at_return * (float) $batch->quantity_returned;
                $k = $this->ic->ownerId($batch->stockBatch) ?? 0;
                $share = $sliceQty > 0 ? (float) $batch->quantity_returned / $sliceQty : 0;
                $taxShare = $pkpQty > 0 ? ($pkpSvc->goodsPkp($k ?: null) ? (float) $batch->quantity_returned / $pkpQty : 0) : $share;
                $raw[$k]['sales'] = ($raw[$k]['sales'] ?? 0) + $itemSalesValue * $share;
                $raw[$k]['tax'] = ($raw[$k]['tax'] ?? 0) + $itemTax * $taxShare;
                $raw[$k]['hpp'] = ($raw[$k]['hpp'] ?? 0) + (float) $batch->hpp_at_return * (float) $batch->quantity_returned;
            }
            if ($sliceQty <= 0) { // jasa / tanpa batch: tetap di ABC (Non-Inventaris K98a: milik pemilik produk, tanpa HPP)
                $owners0 = $this->ic->nonInventoryOwners($saleItem->product, $saleItem->sale?->created_at) ?: [0]; // K147: bagi rata = sama besar per pemilik
                foreach ($owners0 as $k0) {
                    $raw[$k0]['sales'] = ($raw[$k0]['sales'] ?? 0) + $itemSalesValue / count($owners0);
                    $raw[$k0]['tax'] = ($raw[$k0]['tax'] ?? 0) + $itemTax / count($owners0);
                }
                if ($saleItem->product?->product_type === 'service') {
                    $svc['sales'] += $itemSalesValue;
                    $svc['tax'] += $itemTax;
                }
            }

            $salesValue += $itemSalesValue;
            $taxValue += $itemTax;
        }

        $refundedCash = round($salesValue + $taxValue, 2);

        // Pembulatan per pemilik: jumlahnya harus persis sama dengan total (sisa ke pemilik terakhir).
        $byOwner = [];
        foreach (['sales' => $salesValue, 'tax' => $taxValue, 'hpp' => $hppValue] as $m => $total) {
            $col = array_map(fn ($r) => $r[$m] ?? 0, $raw);
            $sum = array_sum($col);
            $parts = $this->ic->allocate($total, $sum > 0 ? array_map(fn ($x) => $x / $sum, $col) : [0 => 1.0]);
            foreach ($parts as $k => $v) {
                $byOwner[$k][$m] = $v;
            }
        }

        return [
            'salesValue' => round($salesValue, 2),
            'taxValue' => round($taxValue, 2),
            'hppValue' => round($hppValue, 2),
            'refundedCash' => $refundedCash,
            'paymentMethod' => $paymentMethod,
            'byOwner' => $byOwner,
            'svc' => ['sales' => round($svc['sales'], 2), 'tax' => round($svc['tax'], 2)],
        ];
    }

    /**
     * Hitung harga bersih per unit, luluskan jurnal retur.
     *
     * - Untuk discount_type='fixed': diskon diperkirakan sebagai rupiah
     *   per unit = discount_amount / quantity.
     * - Untuk discount_type='percentage' (baris legacy): diskon = unit_price * percent.
     * - Global sale-level discount share (already allocated per unit by
     *   calculateGlobalDiscountPerUnit()) is subtracted additionally.
     *
     * @throws \InvalidArgumentException jika net unit price < 0
     */
    protected function calculateNetUnitPrice(SaleItem $item, string $itemName, float $globalDiscountPerUnit = 0.0): float
    {
        $unitPrice = (float) $item->unit_price;
        $unitDiscount = 0;

        if ($item->discount_type === 'percentage') {
            // Legacy percentage rows: discount_amount is a percent.
            $unitDiscount = $unitPrice * ((float) $item->discount_amount / 100);
        } else {
            // FIXED: discount_amount is the rupiah total for the line,
            // prorated per unit. quantity > 0 is guaranteed by DB schema.
            $unitDiscount = (float) $item->discount_amount / (float) $item->quantity;
        }

        $netUnitPrice = $unitPrice - $unitDiscount - $globalDiscountPerUnit;

        // Fail loudly — never silently skip a return because the
        // computed net price went negative (e.g. rupiah amount misread
        // as a percentage).
        if ($netUnitPrice < 0) {
            throw new \InvalidArgumentException(
                "Harga bersih item '{$itemName}' negatif (unit_price={$unitPrice}, "
                . "unit_discount={$unitDiscount}) — discount_amount tidak konsisten."
            );
        }

        return $netUnitPrice;
    }

    /**
     * Proses retur penjualan.
     *
     * @param int $saleId Invoice yang diretur
     * @param array $returns Array of ['sale_item_id' => int, 'quantity' => float]
     * @param string|null $reason Alasan retur
     * @return array Result with return document and journal entry
     * @throws \InvalidArgumentException jika validasi gagal
     * @throws JournalException jika jurnal gagal (rollback otomatis)
     */
    public function processReturn(int $saleId, array $returns, ?string $reason = null): array
    {
        $sale = Sale::with(['items', 'items.itemBatches.stockBatch.entity'])
            ->findOrFail($saleId);

        if (!in_array($sale->status, [Sale::STATUS_COMPLETED, Sale::STATUS_VOIDED])) {
            throw new \InvalidArgumentException('Transaksi hanya dapat diretur jika statusnya selesai atau sudah dipangblang.');
        }

        return DB::transaction(function () use ($sale, $returns, $reason) {
            // Buat dokumen retur header
            $returnDocument = ReturnDocument::create([
                'sale_id' => $sale->id,
                'customer_id' => $sale->customer_id,
                'refunded_by' => Auth::id(),
                'refunded_at' => now(),
                'reason' => $reason,
                'status' => ReturnDocument::STATUS_PENDING,
            ]);

            foreach ($returns as $ret) {
                $saleItem = SaleItem::where('sale_id', $sale->id)
                    ->where('id', $ret['sale_item_id'])
                    ->firstOrFail();

                $returnQty = (float) ($ret['quantity'] ?? 0);

                // Validasi kuantitas
                $itemName = $saleItem->product?->name ?? $saleItem->custom_print_name ?? 'Produk';
                $maxReturnable = $this->getRemainReturnable($saleItem);
                if ($returnQty <= 0) {
                    throw new \InvalidArgumentException(
                        "Kuantitas retur harus lebih dari 0 untuk item '{$itemName}'."
                    );
                }
                if ($returnQty > $maxReturnable) {
                    throw new \InvalidArgumentException(
                        "Kuantitas retur melebihi sisa. Maksimum: {$maxReturnable} untuk item '{$itemName}'."
                    );
                }

                // Buat return item
                $returnItem = ReturnItemModel::create([
                    'return_id' => $returnDocument->id,
                    'sale_item_id' => $saleItem->id,
                    'quantity_returned' => $returnQty,
                ]);

                // Kembalikan stok ke batch asal
                $this->returnStockToBatches($returnItem, $saleItem, $returnQty);

                // Catat log stok fisik untuk retur konsumen (K98a: Non-Inventaris tidak punya stok fisik)
                if ($saleItem->product?->isNonInventory()) {
                    continue;
                }
                $warehouseId = \DB::table('return_item_batches as rib')
                    ->join('stock_batches as sb', 'rib.stock_batch_id', '=', 'sb.id')
                    ->where('rib.return_item_id', $returnItem->id)
                    ->value('sb.warehouse_id');

                $currentStock = (float) ($saleItem->product?->total_stock ??
                    \DB::table('stock_batches')->where('product_id', $saleItem->product_id)->sum('quantity_remaining'));

                PhysicalStockLog::record([
                    'product_id'     => $saleItem->product_id,
                    'warehouse_id'   => $warehouseId,
                    'rack_id'        => $saleItem->product?->rack_location_id,
                    'reference_type' => ReturnDocument::class,
                    'reference_id'   => $returnDocument->id,
                    'event_type'     => 'sale_return',
                    'qty_before'     => $currentStock - $returnQty,
                    'qty_change'     => $returnQty,
                    'qty_after'      => $currentStock,
                    'notes'          => 'Retur konsumen - Invoice asal: ' . $sale->invoice_number,
                    'user_id'        => $returnDocument->refunded_by,
                ]);
            }

            // Hitung nilai jurnal menggunakan helper (tanpa duplikasi formula)
            $values = $this->calculateReturnJournalValues($returnDocument);

            // Buat jurnal retur
            $journalEntry = $this->createReturnJournal(
                $returnDocument,
                $sale,
                $values['salesValue'],
                $values['taxValue'],
                $values['hppValue'],
                $values['refundedCash'],
                $sale->payment_method,
                $values['byOwner'],
                $values['svc']
            );

            $returnDocument->update(['status' => ReturnDocument::STATUS_COMPLETED]);

            return [
                'return' => $returnDocument->load('items.saleItem.product', 'items.batches.stockBatch'),
                'journal' => $journalEntry,
                'total_returned_hpp' => $values['hppValue'],
                'total_returned_sales_value' => $values['salesValue'],
                'total_returned_tax' => $values['taxValue'],
            ];
        }, 3);
    }

    /**
     * K162: hapus retur konsumen = BATALKAN efeknya (bukan sekadar sembunyikan), semua-atau-tidak-sama-sekali:
     *  - jurnal retur dicerminkan (jurnal lama tidak dihapus) + buku bantu antar entitas dibalik;
     *  - stok yang dulu kembali diambil lagi dari batch yang sama (ditolak bila sudah terpakai/dipindah);
     *  - jumlah retur pada baris bon bebas lagi (query "sudah diretur" mengabaikan retur terhapus);
     *  - baris retur ditandai deleted_at/deleted_by + AuditLog.
     * Retur konsumen selalu mengembalikan barang ke stok (tidak masuk daftar Barang Rusak K132), jadi tak ada catatan K132 yang ikut dibalik.
     *
     * @throws \DomainException bila tidak bisa dibatalkan (pesan Indonesia siap tampil)
     * @throws JournalException tahun buku tertutup / pembukuan gagal
     */
    public function deleteReturn(ReturnDocument $return, int $userId, ?string $reason = null): void
    {
        DB::transaction(function () use ($return, $userId, $reason) {
            $return = ReturnDocument::lockForUpdate()->findOrFail($return->id);
            $return->load('sale', 'items.saleItem.product');
            $inv = $return->sale?->invoice_number ?? ('#' . $return->sale_id);

            // 1. Jurnal asli ada di tahun yang sudah ditutup Tutup Buku -> tolak (jurnal pembalik hari ini tidak boleh menyiasati).
            $origs = JournalEntry::where('reference_id', $return->id)
                ->where(fn ($q) => $q->where('reference_type', ReturnDocument::class)->orWhere('reference_type', 'like', self::OWNER_REF_PREFIX . '%'))
                ->orderBy('id')->get();
            ClosedPeriod::assertOpen($return->refunded_at);
            foreach ($origs as $orig) {
                ClosedPeriod::assertOpen($orig->entry_date);
            }

            // 2. Stok hasil retur masih ada di batch-nya? (cek semua dulu sebelum mengubah apa pun)
            $rows = ReturnItemBatchModel::whereIn('return_item_id', $return->items->pluck('id'))->get();
            $take = [];
            foreach ($rows->groupBy('stock_batch_id') as $batchId => $group) {
                $batch = StockBatch::lockForUpdate()->find($batchId);
                if (! $batch) {
                    continue; // batch sudah tidak ada: saat retur dulu stok pun tidak ditambahkan (lihat returnStockToBatches)
                }
                $qty = round((float) $group->sum('quantity_returned'), 4);
                if ((float) $batch->quantity_remaining + 0.00005 < $qty) {
                    $name = $batch->product?->name ?? ('produk #' . $batch->product_id);
                    throw new \DomainException("Retur {$inv} tidak bisa dihapus: stok {$name} dari retur ini sudah terjual/dipindah (sisa {$batch->quantity_remaining}, perlu {$qty}).");
                }
                $take[] = [$batch, $qty];
            }

            // 3. Ambil lagi stoknya dari batch yang sama + bersihkan log fisik retur.
            foreach ($take as [$batch, $qty]) {
                $batch->quantity_remaining = round((float) $batch->quantity_remaining - $qty, 4);
                $batch->save();
                \App\Models\BatchMovement::record($batch, -$qty, 'return_undo', $return);
            }
            PhysicalStockLog::where('reference_type', ReturnDocument::class)->where('reference_id', $return->id)
                ->where('event_type', 'sale_return')->delete();

            // 4. Jurnal pembalik (cermin tiap jurnal retur, entitas sama) + buku bantu antar entitas.
            $now = now();
            $byCreditor = [];
            foreach ($origs as $orig) {
                $lines = [];
                $i = 1;
                foreach ($orig->lines()->get() as $l) {
                    $lines[] = ['account_id' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit,
                        'memo' => "Pembalik hapus retur {$inv}", 'sort_order' => $i++];
                }
                $mirror = $this->journalService->createEntry([
                    'entity_id' => $orig->entity_id,
                    'reference_type' => JournalEntry::class,
                    'reference_id' => $orig->id,
                    'entry_date' => $now->format('Y-m-d'),
                    'posting_period' => $now->format('Y-m'),
                    'description' => "Hapus retur penjualan {$inv} (Retur #{$return->id})",
                    'created_by' => $userId,
                ], $lines);
                if ($orig->reference_type !== ReturnDocument::class) {
                    $byCreditor[(int) $orig->entity_id] = $mirror->id;
                }
            }
            if ($origs->isNotEmpty()) {
                $this->ic->reverseSource('sale_return', $return->id, $now, "Hapus retur {$inv}", $byCreditor);
            }

            // 5. Tandai + jejak audit.
            $snapshot = [
                'invoice_number' => $inv,
                'refunded_at' => $return->refunded_at?->format('Y-m-d H:i:s'),
                'reason' => $return->reason,
                'items' => $return->items->map(fn ($it) => [
                    'sale_item_id' => $it->sale_item_id, 'quantity' => (float) $it->quantity_returned,
                ])->all(),
            ];
            $return->forceFill(['deleted_by' => $userId, 'delete_reason' => $reason])->save();
            $return->delete();
            AuditLog::create([
                'user_id' => $userId, 'action' => 'delete', 'module' => 'retur_penjualan',
                'subject_type' => ReturnDocument::class, 'subject_id' => $return->id,
                'old_values' => $snapshot, 'new_values' => ['delete_reason' => $reason],
                'ip_address' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 1000),
            ]);
        }, 3);
    }

    /**
     * Kembalikan stok ke batch asal, kebalikan urutan keluar (LIFO sejak K95b: batch yang keluar terakhir kembali dulu).
     */
    protected function returnStockToBatches(
        ReturnItemModel $returnItem,
        SaleItem $saleItem,
        float $returnQty
    ): void {
        // Dapatkan item batches yang terpakai, urut DESC id = kebalikan urutan keluar
        $itemBatches = SaleItemBatch::where('sale_item_id', $saleItem->id)
            ->orderBy('id', 'desc')
            ->get();

        $remaining = $returnQty;

        foreach ($itemBatches as $itemBatch) {
            if ($remaining <= 0) {
                break;
            }

            $batchReturnQty = min($remaining, (float) $itemBatch->quantity_deducted);

            // Update stock batch: kembalikan quantity
            $stockBatch = StockBatch::lockForUpdate()->find($itemBatch->stock_batch_id);
            if ($stockBatch) {
                $stockBatch->quantity_remaining += $batchReturnQty;
                $stockBatch->save();
                // K95b menambah BatchMovement; di cabang tanpa kelas itu dilewati.
                if (class_exists(\App\Models\BatchMovement::class)) {
                    \App\Models\BatchMovement::record($stockBatch, $batchReturnQty, 'return', $returnItem->salesReturn);
                }
            }

            // Buat return item batch catatan
            ReturnItemBatchModel::create([
                'return_item_id' => $returnItem->id,
                'sale_item_batch_id' => $itemBatch->id,
                'stock_batch_id' => $itemBatch->stock_batch_id,
                'quantity_returned' => $batchReturnQty,
                'hpp_at_return' => $itemBatch->hpp_at_sale,
            ]);

            $remaining -= $batchReturnQty;
        }
    }

    /**
     * Buat jurnal untuk retur penjualan.
     *
     * Jurnal Pair 1:
     *   Dr  4-1600 RETUR JUAL          = sales value returned
     *   Dr  2-4110 PPN KELUAR (jika ada) = tax returned
     *       Cr  Kas/Piutang              = cash refunded
     *
     * Jurnal Pair 2:
     *   Dr  1-2010 PERSEDIAAN BARANG   = HPP value returned
     *       Cr  5-1300 HPP
     *
     * K95d: bon yang dulu ditagihkan antar entitas dibalik per pemilik batch menurut basis aslinya
     * (sale_price: retur jual + PPN di buku pemilik, ABC Dr 2-1400; hpp: ABC Dr 2-1400 / Cr 5-1300,
     * pemilik Dr 1-2010 / Cr 1-1260). Bon tanpa tagihan (sebelum K95d) tetap satu jurnal ABC.
     *
     * @param  array<int,array{sales:float,tax:float,hpp:float}>  $byOwner  id pemilik (0 = ABC) => nilai
     */
    protected function createReturnJournal(
        ReturnDocument $return,
        Sale $sale,
        float $salesValue,
        float $taxAmount,
        float $hppValue,
        float $refundedCash,
        string $paymentMethod,
        array $byOwner = [],
        array $svc = ['sales' => 0.0, 'tax' => 0.0]
    ): JournalEntry {
        $basis = $this->ic->basisOf('sale', $sale->id) ?? $this->ic->basisOf('sale_wip', $sale->id);
        $byOwner = array_map(fn ($v) => ['sales' => $v['sales'] ?? 0, 'tax' => $v['tax'] ?? 0, 'hpp' => $v['hpp'] ?? 0], $byOwner);
        $owners = $basis === null ? [] : array_filter($byOwner, fn ($v, $k) => $k !== 0, ARRAY_FILTER_USE_BOTH);
        $abc = $owners ? ($byOwner[0] ?? ['sales' => 0, 'tax' => 0, 'hpp' => 0])
            : ['sales' => $salesValue, 'tax' => $taxAmount, 'hpp' => $hppValue];
        $priceBasis = $basis === IntercompanyService::BASIS_SALE_PRICE;
        $inv = "{$sale->invoice_number}";

        $lines = [];
        $i = 1;

        // Dr 4-1600 RETUR JUAL = nilai penjualan yang diretur (bagian ABC)
        $abcSales = $priceBasis ? $abc['sales'] : $salesValue;
        if ($abcSales > 0) {
            $lines[] = [
                'account_code' => '4-1600',
                'debit' => $abcSales,
                'credit' => 0,
                'memo' => "Retur jual {$inv}",
                'sort_order' => $i++,
            ];
        }

        // Dr 2-4110 PPN KELUAR = pajak yang dikembalikan
        $abcTax = $priceBasis ? $abc['tax'] : $taxAmount;
        if ($abcTax > 0) {
            $lines[] = [
                'account_code' => '2-4110',
                'debit' => $abcTax,
                'credit' => 0,
                'memo' => "PPN keluar retur {$inv}",
                'sort_order' => $i++,
            ];
        }

        // Dr 2-1400 = tagihan pemilik yang gugur (sale_price: harga jual + PPN barang)
        $ownerLines = [];
        $icAmounts = [];
        if ($priceBasis) {
            foreach ($owners as $k => $v) {
                $amt = round($v['sales'] + $v['tax'], 2);
                if ($amt > 0) {
                    $lines[] = ['account_code' => '2-1400', 'debit' => $amt, 'credit' => 0,
                        'memo' => "Utang antar entitas retur {$inv}", 'sort_order' => $i++];
                    $ownerLines[$k] = [];
                    if ($v['sales'] > 0) {
                        $ownerLines[$k][] = ['account_code' => '4-1600', 'debit' => $v['sales'], 'credit' => 0,
                            'memo' => "Retur jual {$inv}", 'sort_order' => count($ownerLines[$k]) + 1];
                    }
                    if ($v['tax'] > 0) {
                        $ownerLines[$k][] = ['account_code' => '2-4110', 'debit' => $v['tax'], 'credit' => 0,
                            'memo' => "PPN keluar retur {$inv}", 'sort_order' => count($ownerLines[$k]) + 1];
                    }
                    $ownerLines[$k][] = ['account_code' => '1-1260', 'debit' => 0, 'credit' => $amt,
                        'memo' => "Piutang antar entitas retur {$inv}", 'sort_order' => count($ownerLines[$k]) + 1];
                    $icAmounts[$k] = -$amt;
                }
            }
        }

        // K95h: retur jasa. Pendapatan jasa dulu dibagi rata ke pemilik; pembaliknya ikut proporsi buku bantu 'jasa'.
        $jasaRecs = [];
        $jasaNet = ($svc['sales'] + $svc['tax']) > 0
            ? \App\Models\IntercompanyEntry::where('source_type', 'sale')->where('source_id', $sale->id)
                ->where('memo', IntercompanyService::MEMO_JASA)->groupBy('creditor_entity_id')
                ->selectRaw('creditor_entity_id, SUM(amount) n')->pluck('n', 'creditor_entity_id')
                ->filter(fn ($n) => $n > 0.004)->map(fn ($n) => (float) $n)->all()
            : [];
        if ($jasaNet) {
            $total = array_sum($jasaNet);
            $shares = array_map(fn ($n) => $n / $total, $jasaNet);
            $sPart = $this->ic->allocate($svc['sales'], $shares);
            // K97c: PPN jasa hanya ke pemilik PKP
            $pkpSvc = app(PkpService::class);
            $tShares = array_filter($shares, fn ($x, $k) => $pkpSvc->isPkp($k), ARRAY_FILTER_USE_BOTH);
            $tSum = array_sum($tShares);
            $tPart = array_fill_keys(array_keys($shares), 0.0);
            if ($tSum > 0) {
                $tPart = array_replace($tPart, $this->ic->allocate($svc['tax'], array_map(fn ($x) => $x / $tSum, $tShares)));
            }
            // bagian ABC tidak lagi memuat jasa: kurangi baris retur jual / PPN ABC, lalu buang baris yang jadi nol
            foreach ($lines as &$ln) {
                if ($ln['account_code'] === '4-1600') {
                    $ln['debit'] = round($ln['debit'] - $svc['sales'], 2);
                } elseif ($ln['account_code'] === '2-4110') {
                    $ln['debit'] = round($ln['debit'] - $svc['tax'], 2);
                }
            }
            unset($ln);
            foreach ($jasaNet as $k => $_) {
                $amt = round($sPart[$k] + $tPart[$k], 2);
                if ($amt <= 0) {
                    continue;
                }
                $lines[] = ['account_code' => '2-1400', 'debit' => $amt, 'credit' => 0,
                    'memo' => "Utang antar entitas retur jasa {$inv}", 'sort_order' => $i++];
                $oj = $ownerLines[$k] ?? [];
                if ($sPart[$k] > 0) {
                    $oj[] = ['account_code' => '4-1600', 'debit' => $sPart[$k], 'credit' => 0,
                        'memo' => "Retur jasa {$inv}", 'sort_order' => count($oj) + 1];
                }
                if ($tPart[$k] > 0) {
                    $oj[] = ['account_code' => '2-4110', 'debit' => $tPart[$k], 'credit' => 0,
                        'memo' => "PPN keluar retur jasa {$inv}", 'sort_order' => count($oj) + 1];
                }
                $oj[] = ['account_code' => '1-1260', 'debit' => 0, 'credit' => $amt,
                    'memo' => "Piutang antar entitas retur jasa {$inv}", 'sort_order' => count($oj) + 1];
                $ownerLines[$k] = $oj;
                $jasaRecs[$k] = -$amt;
            }
            $lines = array_values(array_filter($lines, fn ($ln) => $ln['debit'] >= 0.005 || $ln['credit'] >= 0.005));
        }

        // Cr Kas/Piutang = uang yang dikembalikan ke pelanggan
        if ($refundedCash > 0) {
            $kasAccount = match ($paymentMethod) {
                'cash' => '1-1110',    // Kas Kecil
                'debit' => '1-1120',   // Bank BCA
                'kredit' => '1-1220',  // Piutang Kartu Kredit
                'qris' => '1-1120',    // K56: QRIS lewat EDC -> Bank
                default => '1-1110',
            };

            $lines[] = [
                'account_code' => $kasAccount,
                'debit' => 0,
                'credit' => $refundedCash,
                'memo' => "Refund retur {$inv}",
                'sort_order' => $i++,
            ];
        }

        // Dr 1-2010 PERSEDIAAN BARANG / Cr 5-1300 HPP = HPP yang dikembalikan (bagian ABC)
        $abcHpp = $owners ? $abc['hpp'] : $hppValue;
        if ($abcHpp > 0) {
            $lines[] = [
                'account_code' => '1-2010',
                'debit' => $abcHpp,
                'credit' => 0,
                'memo' => "Persediaan barang kembalinya retur {$inv}",
                'sort_order' => $i++,
            ];
            $lines[] = [
                'account_code' => '5-1300',
                'debit' => 0,
                'credit' => $abcHpp,
                'memo' => "HPP retur {$inv}",
                'sort_order' => $i++,
            ];
        }

        // HPP milik pemilik: pembalikan HPP di buku pemilik (sale_price) atau di buku ABC (hpp).
        foreach ($owners as $k => $v) {
            $h = $v['hpp'];
            if ($h <= 0) {
                continue;
            }
            if ($priceBasis) {
                $ownerLines[$k][] = ['account_code' => '1-2010', 'debit' => $h, 'credit' => 0,
                    'memo' => "Persediaan barang kembalinya retur {$inv}", 'sort_order' => count($ownerLines[$k] ?? []) + 1];
                $ownerLines[$k][] = ['account_code' => '5-1300', 'debit' => 0, 'credit' => $h,
                    'memo' => "HPP retur {$inv}", 'sort_order' => count($ownerLines[$k]) + 1];
            } else {
                $lines[] = ['account_code' => '2-1400', 'debit' => $h, 'credit' => 0,
                    'memo' => "Utang antar entitas retur {$inv}", 'sort_order' => $i++];
                $lines[] = ['account_code' => '5-1300', 'debit' => 0, 'credit' => $h,
                    'memo' => "HPP retur {$inv}", 'sort_order' => $i++];
                $n = count($ownerLines[$k] ?? []);
                $ownerLines[$k] = array_merge($ownerLines[$k] ?? [], [
                    ['account_code' => '1-2010', 'debit' => $h, 'credit' => 0,
                        'memo' => "Persediaan barang kembalinya retur {$inv}", 'sort_order' => $n + 1],
                    ['account_code' => '1-1260', 'debit' => 0, 'credit' => $h,
                        'memo' => "Piutang antar entitas retur {$inv}", 'sort_order' => $n + 2],
                ]);
                $icAmounts[$k] = -$h;
            }
        }

        $date = now();
        $entry = [
            'entity_id' => Entity::abc()->id,
            'reference_type' => ReturnDocument::class,
            'reference_id' => $return->id,
            'entry_date' => $date->format('Y-m-d'),
            'posting_period' => $date->format('Y-m'),
            'description' => "Retur penjualan {$inv}",
            'created_by' => $return->refunded_by,
        ];

        $abcEntry = $this->journalService->createEntry($entry, $lines);

        foreach ($ownerLines as $k => $oLines) {
            if (count($oLines) < 2) {
                continue;
            }
            $ownerEntry = $this->journalService->createEntry([
                'entity_id' => $k,
                'reference_type' => self::OWNER_REF_PREFIX . $k,
                'reference_id' => $return->id,
                'entry_date' => $entry['entry_date'],
                'posting_period' => $entry['posting_period'],
                'description' => $entry['description'],
                'created_by' => $return->refunded_by,
            ], $oLines);
            if (isset($icAmounts[$k])) {
                $this->ic->record(Entity::abc()->id, $k, $icAmounts[$k], $basis, 'sale_return', $return->id,
                    $date, $entry['description'], $ownerEntry->id);
            }
            if (isset($jasaRecs[$k])) {
                $this->ic->record(Entity::abc()->id, $k, $jasaRecs[$k], $basis, 'sale_return', $return->id,
                    $date, IntercompanyService::MEMO_JASA, $ownerEntry->id);
            }
        }

        return $abcEntry;
    }
}
