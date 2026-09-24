<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Models\StockBatch;
use App\Models\SalesReturn as ReturnDocument;
use App\Models\SaleReturnItem as ReturnItemModel;
use App\Models\SaleReturnItemBatch as ReturnItemBatchModel;
use App\Models\JournalEntry;
use App\Models\PhysicalStockLog;
use App\Exceptions\JournalException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class SaleReturnService
{
    protected JournalService $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /**
     * Hitung kuantitas yang sudah pernah diretur untuk sale_item tertentu.
     */
    public function getAlreadyReturnedQuantity(int $saleItemId): float
    {
        $total = \DB::table('return_item_batches as rib')
            ->join('return_items as ri', 'ri.id', '=', 'rib.return_item_id')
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
     * Proses retur penjualan.
     *
     * @param int $saleId Invoice yang diretur
     * @param array $returns Array of ['sale_item_id' => int, 'quantity' => float]
     * @param string|null $reason Alasan retur
     * @return array Result with return document and journal entry
     *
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

            $totalReturnedSalesValue = 0; // untuk 4-1600
            $totalReturnedTax = 0;       // untuk 2-4110
            $totalReturnedHpp = 0;       // untuk 1-2010/5-1300
            $totalRefundedCash = 0;      // untuk Kas/Piutang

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

                // Hitung nilai penjualan yang diretur (per item)
                $unitPrice = (float) $saleItem->unit_price;
                $unitDiscount = 0;
                if ($saleItem->discount_type === 'percentage') {
                    // Legacy percentage rows: discount_amount is a percent.
                    $unitDiscount = $unitPrice * ((float) $saleItem->discount_amount / 100);
                } else {
                    // FIXED: discount_amount is the rupiah total for the line,
                    // prorated per unit. quantity > 0 is guaranteed by DB schema.
                    $unitDiscount = (float) $saleItem->discount_amount / (float) $saleItem->quantity;
                }
                $netUnitPrice = $unitPrice - $unitDiscount;
                // Fail loudly — never silently skip a return because the
                // computed net price went negative (e.g. rupiah amount misread
                // as a percentage).
                if ($netUnitPrice < 0) {
                    throw new \InvalidArgumentException(
                        "Harga bersih item '{$itemName}' negatif (unit_price={$unitPrice}, "
                        . "unit_discount={$unitDiscount}) — discount_amount tidak konsisten."
                    );
                }
                $itemSalesValue = $netUnitPrice * $returnQty;

                // Hitung PPN per item
                $itemTax = 0;
                if ((float) $saleItem->tax_rate > 0) {
                    // PPN diikututi tax_mode sale
                    $taxMode = $sale->tax_mode ?? 'exclude';
                    if ($taxMode === 'include') {
                        // Jika include, tax sudah termasuk, kembalikan sebagian
                        $taxRate = (float) $saleItem->tax_rate;
                        $itemTax = round($itemSalesValue * $taxRate / (100 + $taxRate), 2);
                    } else {
                        $itemTax = round($itemSalesValue * (float) $saleItem->tax_rate / 100, 2);
                    }
                }

                // Kembalikan stok ke batch asal dan dapatkan HPP dari batch yang dikembalikan
                $this->returnStockToBatches($returnItem, $saleItem, $returnQty);

                // Catat log stok fisik untuk retur konsumen (qty masuk kembali)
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

                // Hitung HPP yang dikembalikan dari batch yang sudah ditambahkan di returnStockToBatches
                $itemHpp = 0;
                foreach ($returnItem->batches as $batch) {
                    $itemHpp += (float) $batch->hpp_at_return * (float) $batch->quantity_returned;
                }

                $totalReturnedSalesValue += $itemSalesValue;
                $totalReturnedTax += $itemTax;
                $totalReturnedHpp += $itemHpp;

                // Uang yang dikembalikan = nilai penjualan + PPN (grand total yang diretur)
                // Cash refunded = sales value + tax (uang yang dikembalikan ke pelanggan)
                $totalRefundedCash += $itemSalesValue + $itemTax;
            }

            // Buat jurnal retur
            $journalEntry = $this->createReturnJournal(
                $returnDocument,
                $sale,
                $totalReturnedSalesValue,
                $totalReturnedTax,
                $totalReturnedHpp,
                $totalRefundedCash,
                $sale->payment_method
            );

            $returnDocument->update(['status' => ReturnDocument::STATUS_COMPLETED]);

            return [
                'return' => $returnDocument->load('items.saleItem.product', 'items.batches.stockBatch'),
                'journal' => $journalEntry,
                'total_returned_hpp' => $totalReturnedHpp,
                'total_returned_sales_value' => $totalReturnedSalesValue,
                'total_returned_tax' => $totalReturnedTax,
            ];
        }, 3);
    }

    /**
     * Kembalikan stok ke batch asal sesuai FIFO (kebalikan urutan keluar).
     */
    protected function returnStockToBatches(
        ReturnItemModel $returnItem,
        SaleItem $saleItem,
        float $returnQty
    ): void {
        // Dapatkan item batches yang terpakai, urut DESC id (kebalikan FIFO)
        // FIFO keluar = oldest batch first, so FIFO return = newest batch first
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
     */
    protected function createReturnJournal(
        ReturnDocument $return,
        Sale $sale,
        float $salesValue,
        float $taxAmount,
        float $hppValue,
        float $refundedCash,
        string $paymentMethod
    ): JournalEntry {
        $lines = [];
        $i = 1;

        // Dr 4-1600 RETUR JUAL = nilai penjualan yang diretur
        if ($salesValue > 0) {
            $lines[] = [
                'account_code' => '4-1600',
                'debit' => $salesValue,
                'credit' => 0,
                'memo' => "Retur jual {$sale->invoice_number}",
                'sort_order' => $i++,
            ];
        }

        // Dr 2-4110 PPN KELUAR = pajak yang dikembalikan
        if ($taxAmount > 0) {
            $lines[] = [
                'account_code' => '2-4110',
                'debit' => $taxAmount,
                'credit' => 0,
                'memo' => "PPN keluar retur {$sale->invoice_number}",
                'sort_order' => $i++,
            ];
        }

        // Cr Kas/Piutang = uang yang dikembalikan ke pelanggan
        if ($refundedCash > 0) {
            $kasAccount = match ($paymentMethod) {
                'cash' => '1-1110',    // Kas Kecil
                'debit' => '1-1120',   // Bank BCA
                'kredit' => '1-1220',  // Piutang Kartu Kredit
                'qris' => '1-1110',    // Default ke Kas (bisa ditentukan lewat setting)
                default => '1-1110',
            };

            $lines[] = [
                'account_code' => $kasAccount,
                'debit' => 0,
                'credit' => $refundedCash,
                'memo' => "Refund retur {$sale->invoice_number}",
                'sort_order' => $i++,
            ];
        }

        // Dr 1-2010 PERSEDIAAN BARANG = HPP yang dikembalikan
        if ($hppValue > 0) {
            $lines[] = [
                'account_code' => '1-2010',
                'debit' => $hppValue,
                'credit' => 0,
                'memo' => "Persediaan barang kembalinya retur {$sale->invoice_number}",
                'sort_order' => $i++,
            ];
        }

        // Cr 5-1300 HPP = biaya pokok yang dikembalikan
        if ($hppValue > 0) {
            $lines[] = [
                'account_code' => '5-1300',
                'debit' => 0,
                'credit' => $hppValue,
                'memo' => "HPP retur {$sale->invoice_number}",
                'sort_order' => $i++,
            ];
        }

        $entry = [
            'reference_type' => ReturnDocument::class,
            'reference_id' => $return->id,
            'entry_date' => now()->format('Y-m-d'),
            'posting_period' => now()->format('Y-m'),
            'description' => "Retur penjualan {$sale->invoice_number}",
            'created_by' => $return->refunded_by,
        ];

        return $this->journalService->createEntry($entry, $lines);
    }
}