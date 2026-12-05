<?php

namespace App\Services;

use App\Models\GoodsReceivingItem;
use App\Models\GoodsReturn;
use App\Models\JournalEntry;
use App\Exceptions\JournalException;
use Illuminate\Support\Facades\DB;

/**
 * Menghubungkan dokumen retur pembelian (GoodsReturn) ke jurnal akuntansi.
 *
 * Sistem perpetual — retur mengurangi persediaan langsung:
 *
 *   Dr  2-1101 UTANG USAHA        senilai retur (+ PPN bila ada)
 *       Cr  1-2010 PERSEDIAAN BARANG
 *       Cr  1-1410 PPN MASUKAN     bila bon asal kena PPN
 *
 * Akun 5-1600 RETUR PEMBELIAN (kontra-HPP, credit balance) TIDAK dipakai —
 * itu akun sistem periodik yang agar bertahan tapi ditinggalkan. Untuk
 * melacak volume retur secara statistik, gunakan kolom `reason`/quantity
 * di goods_return_items (bukan akun jurnal).
 *
 * PPN retur dipro-rata dari pajak_nominal bon penerimaan asal, proporsional
 * dengan nilai barang yang diretur dibanding total nilai semua barang pada bon.
 */
class GoodsReturnJournalService
{
    protected JournalService $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /**
     * @throws JournalException Jika jurnal gagal (total tidak seimbang, akun tidak ditemukan, duplikat, dll).
     */
    public function createForReturn(GoodsReturn $return): ?JournalEntry
    {
        $receiving = $return->receiving()->firstOrFail();

        // Σ (quantity × unit_cost) per baris retur = nilai barang yang dikembalikan
        $totalReturValue = 0.0;
        $niReturValue = 0.0; // K98a: bagian Non-Inventaris (tanpa batch) membalik 5-1310, bukan 1-2010
        foreach ($return->items as $item) {
            $v = (float) $item->quantity * (float) $item->unit_cost;
            $totalReturValue += $v;
            if ($item->stock_batch_id === null) {
                $niReturValue += $v;
            }
        }

        // Total nilai semua item pada bon penerimaan asal (untuk pro-rata PPN)
        // Pakai stock_batches.unit_cost yang sudah dialokasikan pot_faktur/biaya_lain
        $totalReceivingItems = (float) $receiving->stockBatches()->sum(
            DB::raw('quantity_received * unit_cost')
        );
        // K98a: item Non-Inventaris tanpa batch ikut dasar pro-rata (unit_cost tersimpan di item)
        $totalReceivingItems += (float) GoodsReceivingItem::where('receiving_id', $receiving->id)
            ->whereIn('product_id', \App\Models\Product::withTrashed()->where('product_type', \App\Models\Product::TYPE_NON_INVENTORY)->select('id'))
            ->selectRaw('COALESCE(SUM(quantity_in_base_unit * unit_cost), 0) as v')->value('v');

        // Pajak nominal pada bon asal (per-bon, bukan per-item)
        $pajakNominal = (float) ($receiving->pajak_nominal ?? 0);

        // Pro-rata PPN: pajak_nominal × (nilai retur / total nilai semua item)
        $ppnRetur = 0.0;
        if ($pajakNominal > 0 && $totalReceivingItems > 0) {
            $ppnRetur = round($pajakNominal * ($totalReturValue / $totalReceivingItems), 2);
        }

        $totalUtang = round($totalReturValue + $ppnRetur, 2);

        $entry = [
            'entity_id'      => $receiving->entity_id,
            'reference_type' => GoodsReturn::class,
            'reference_id'   => $return->id,
            'entry_date'     => $return->return_date
                ? $return->return_date->format('Y-m-d')
                : now()->format('Y-m-d'),
            'posting_period' => $return->return_date
                ? $return->return_date->format('Y-m')
                : now()->format('Y-m'),
            'description'    => 'Retur pembelian ' . $this->returnNumber($return),
            'created_by'     => $return->created_by,
        ];

        $lines = [];
        $i = 1;

        // Cr: Persediaan Barang = Σ (quantity × unit_cost)
        if ($totalReturValue - $niReturValue > 0.004) {
            $lines[] = $this->cLine('1-2010', $totalReturValue - $niReturValue,
                'Pengembalian persediaan retur ' . $this->returnNumber($return), $i++);
        }
        if ($niReturValue > 0.004) {
            $lines[] = $this->cLine('5-1310', $niReturValue,
                'Pembalik pembelian non-inventaris retur ' . $this->returnNumber($return), $i++);
        }

        // Cr: PPN Masukan = PPN pro-rata (bila ada)
        if ($ppnRetur > 0) {
            $lines[] = $this->cLine('1-1410', $ppnRetur,
                'PPN masukan retur ' . $this->returnNumber($return), $i++);
        }

        // Dr: Utang Usaha = total
        $lines[] = $this->dLine('2-1101', $totalUtang,
            'Utang usaha retur ' . $this->returnNumber($return), $i++);

        return $this->journalService->createEntry($entry, $lines);
    }

    protected function dLine(string $code, float $amount, string $memo, int $sort): array
    {
        return [
            'account_code' => $code,
            'debit'        => $amount,
            'credit'       => 0,
            'memo'         => $memo,
            'sort_order'   => $sort,
        ];
    }

    protected function cLine(string $code, float $amount, string $memo, int $sort): array
    {
        return [
            'account_code' => $code,
            'debit'        => 0,
            'credit'       => $amount,
            'memo'         => $memo,
            'sort_order'   => $sort,
        ];
    }

    protected function returnNumber(GoodsReturn $return): string
    {
        return $return->receipt_number ?? "ID {$return->id}";
    }
}
