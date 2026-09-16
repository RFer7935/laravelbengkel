<?php

namespace App\Console\Commands;

use App\Models\PhysicalStockLog;
use App\Models\Product;
use App\Models\StockBatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Command: stock:restore-orphaned
 *
 * Pulihkan stok fisik yang terpotong tapi tidak terjelaskan oleh transaksi
 * (penjualan uji yang dihapus langsung dari database tanpa mengembalikan stok).
 *
 * Rumus per batch:
 *   yatim = quantity_received - quantity_remaining
 *           - Σ sale_item_batches.quantity_deducted
 *           + Σ return_item_batches.quantity_returned
 *           - Σ goods_return_items.quantity
 *
 * Batch dengan yatim > 0: quantity_remaining += yatim.
 * Log ke physical_stock_logs (event_type = restore_orphaned).
 * Tidak membuat journal_entries.
 */
class RestoreOrphanedStockCommand extends Command
{
    protected $signature = 'stock:restore-orphaned
                            {--dry-run : Hitung & cetak tabel tanpa menulis apa pun}';

    protected $description = 'Pulihkan potongan stok yatim (penjualan uji yang dihapus) ke quantity_remaining';

    /**
     * Epsilon untuk perbandingan desimal.
     */
    private const EPSILON = 0.0001;

    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');

        $batches = $this->computeOrphanedStock();

        if ($batches->isEmpty()) {
            $this->info('Tidak ada batch stok yatim ditemukan.');
            if (!$isDryRun) {
                $this->info('Tidak ada yang dipulihkan atau dicatat.');
            }
            return Command::SUCCESS;
        }

        // ---- Print table (dry-run or real preview) ----
        $this->printTable($batches);

        if ($isDryRun) {
            $this->info('DRY RUN — tidak ada data yang ditulis.');
            return Command::SUCCESS;
        }

        // ---- Real mode: restore in a transaction ----
        DB::transaction(function () use ($batches) {
            foreach ($batches as $b) {
                /** @var StockBatch $batch */
                $batch = $b['batch'];
                $yatim = (float) $b['yatim'];

                $qtyBefore = (float) $batch->quantity_remaining;
                $qtyAfter  = $qtyBefore + $yatim;

                // Update quantity_remaining
                $batch->increment('quantity_remaining', $yatim);
                // Force fresh read for accurate logging
                $batch->refresh();

                if ((float) $batch->quantity_remaining !== $qtyAfter) {
                    throw new \RuntimeException(
                        "Batch {$batch->id} quantity_remaining mismatch after restore."
                    );
                }

                // Log to physical_stock_logs
                PhysicalStockLog::record([
                    'product_id'    => $batch->product_id,
                    'entity_id'     => $batch->entity_id,
                    'warehouse_id'  => $batch->warehouse_id,
                    'event_type'    => 'restore_orphaned',
                    'qty_before'    => $qtyBefore,
                    'qty_change'    => $yatim,
                    'qty_after'     => $qtyAfter,
                    'notes'         => 'Pemulihan stok yatim: penjualan uji nomor #8–#12 dihapus langsung dari database tanpa mengembalikan stok. Potongan tidak pernah terekspor ke jurnal akuntansi.',
                    'user_id'       => null,
                ]);

                $this->info("  ✓ Batch {$batch->id}: +{$yatim} unit ({$qtyBefore} → {$batch->quantity_remaining})");
            }
        });

        $this->info('Pemulihan selesai.');

        return Command::SUCCESS;
    }

    /**
     * Hitung yatim untuk setiap batch.
     *
     * Menggunakan DB query langsung (bukan Eloquent relationship) agar
     * konsisten dengan pola kode yang ada dan menghindari N+1.
     *
     * @return \Illuminate\Support\Collection
     */
    protected function computeOrphanedStock()
    {
        $rows = DB::table('stock_batches as sb')
            ->select([
                'sb.id',
                'sb.product_id',
                'sb.entity_id',
                'sb.warehouse_id',
                'sb.quantity_received',
                'sb.quantity_remaining',
                'sb.unit_cost',
            ])
            ->selectRaw('COALESCE(SUM(sib.quantity_deducted), 0) as total_sold')
            ->selectRaw('COALESCE(SUM(rib.quantity_returned), 0) as total_returned')
            ->selectRaw('COALESCE(SUM(grp.quantity), 0) as total_goods_return')
            ->leftJoin('sale_item_batches as sib', 'sib.stock_batch_id', '=', 'sb.id')
            ->leftJoin('return_item_batches as rib', 'rib.stock_batch_id', '=', 'sb.id')
            ->leftJoin('goods_return_items as grp', 'grp.stock_batch_id', '=', 'sb.id')
            ->groupBy('sb.id', 'sb.product_id', 'sb.entity_id', 'sb.warehouse_id', 'sb.quantity_received', 'sb.quantity_remaining', 'sb.unit_cost')
            ->havingRaw(
                'quantity_received - quantity_remaining - COALESCE(SUM(sib.quantity_deducted), 0) + COALESCE(SUM(rib.quantity_returned), 0) - COALESCE(SUM(grp.quantity), 0) > ?',
                [self::EPSILON]
            )
            ->orderBy('sb.id')
            ->get();

        $batchIds = $rows->pluck('id')->all();

        // Eager load product names
        $products = Product::whereIn('id', $rows->pluck('product_id')->unique()->toArray())
            ->get()
            ->keyBy('id');

        $result = collect();

        foreach ($rows as $row) {
            $yatim = (float) $row->quantity_received
                - (float) $row->quantity_remaining
                - (float) $row->total_sold
                + (float) $row->total_returned
                - (float) $row->total_goods_return;

            // Skip if not truly positive (guard against floating point noise below epsilon)
            if ($yatim <= self::EPSILON) {
                continue;
            }

            // Fetch the StockBatch model for increment + logging
            $batch = StockBatch::find($row->id);

            $productName = $products[$row->product_id]->name ?? 'Unknown';

            $result->push([
                'batch' => $batch,
                'id'    => $row->id,
                'product'       => $productName,
                'quantity_received' => (float) $row->quantity_received,
                'quantity_remaining' => (float) $row->quantity_remaining,
                'total_sold'    => (float) $row->total_sold,
                'total_returned' => (float) $row->total_returned,
                'total_goods_return' => (float) $row->total_goods_return,
                'yatim'    => $yatim,
                'nilai'    => $yatim * (float) $row->unit_cost,
            ]);
        }

        return $result;
    }

    /**
     * Cetak tabel batch yatim + total.
     */
    protected function printTable(\Illuminate\Support\Collection $batches): void
    {
        $headers = ['BATCH ID', 'PRODUK', 'DITERIMA', 'SISA', 'TERJUAL', 'RETUR JUAL', 'RETUR BELI', 'YATIM', 'NILAI'];

        $rows = [];
        foreach ($batches as $b) {
            $rows[] = [
                $b['id'],
                $b['product'],
                number_format($b['quantity_received'], 4, '.', ''),
                number_format($b['quantity_remaining'], 4, '.', ''),
                number_format($b['total_sold'], 4, '.', ''),
                number_format($b['total_returned'], 4, '.', ''),
                number_format($b['total_goods_return'], 4, '.', ''),
                number_format($b['yatim'], 4, '.', ''),
                number_format($b['nilai'], 2, '.', ''),
            ];
        }

        $this->table($headers, $rows);

        $totalYatim = $batches->sum('yatim');
        $totalNilai = $batches->sum('nilai');

        $this->newLine();
        $this->line('Total yatim:  ' . number_format($totalYatim, 4, '.', '') . ' unit');
        $this->line('Total nilai:  Rp ' . number_format($totalNilai, 2, '.', ','));
        $this->line('Jumlah batch: ' . $batches->count());
    }
}
