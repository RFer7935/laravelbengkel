<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\JournalEntry;
use InvalidArgumentException;

/**
 * Menghubungkan penjualan (Sale) ke jurnal akuntansi.
 *
 * Operasional di atas JournalService::createEntry() (invarian SUM(debit)=SUM(credit),
 * penolakan nilai negatif, idempotensi per referensi).
 *
 * @package App\Services
 */
class SaleJournalService
{
    protected JournalService $journalService;

    /** Mapping payment_method → akun debit kas/bank/piutang. */
    protected array $receiveAccountMap = [
        'cash'   => '1-1110', // Kas Kecil
        'debit'  => '1-1120', // Bank BCA
        'kredit' => '1-1220', // Piutang Kartu Kredit
        // NOTE: 'qris' deliberately NOT in map.
        // Setiap QRIS payment needs explicit bank account mapping.
        // Tanpa pemilik yang tentukan, uang QRIS tidak dapat dipastikan ke rekening mana.
    ];

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /**
     * Buat jurnal untuk penjualan yang sudah COMPLETED.
     *
     * Jurnal utama:
     *   Dr  Kas/Bank/Piutang     = kas yang benar-benar masuk
     *   Dr  Piutang Usaha        = grand_total - kas (jika non-lunas)
     *   Dr  Potongan Jual        = diskon
     *   Dr  HPP                  = Σ(hpp_at_sale × quantity)
     *       Cr  Pendapatan Jual  = subtotal (atau subtotal-tax jika include)
     *       Cr  Pendapatan Jasa  = service_fee
     *       Cr  PPN Keluaran     = tax_amount
     *       Cr  Persediaan Barang = HPP
     */
    public function createForCompletedSale(Sale $sale): ?JournalEntry
    {
        if ($sale->status !== Sale::STATUS_COMPLETED) {
            return null;
        }

        // Resolve akun penerima — THROW exception jika tidak dikenal.
        $method = $sale->payment_method;
        if (!isset($this->receiveAccountMap[$method])) {
            throw new InvalidArgumentException(
                "Metode pembayaran '{$method}' tidak dikenal untuk jurnal penjualan. "
                . "Tentukan akun bank yang sesuai atau tambahkan ke mapping."
            );
        }
        $account = $this->receiveAccountMap[$method];

        // HPP dari FIFO batches
        $hpp = $this->calculateTotalHpp($sale->items);

        // KAS YANG BENAR-BENAR MASUK:
        // - Tunai: cash_received - change_amount + down_payment
        // - Non-lunas: selisih jadi piutang
        $taxMode   = $sale->tax_mode ?? 'exclude';
        $discount  = (float) ($sale->discount_amount ?? 0);
        $tax       = (float) ($sale->tax_amount ?? 0);
        $serviceFee = (float) ($sale->service_fee ?? 0);
        $subtotal  = (float) $sale->subtotal;
        $bonStatus = $sale->bon_status ?? 'lunas';

        // Kas yang masuk (setelah kembalian) + DP
        $received   = (float) ($sale->cash_received ?? 0);
        $change     = (float) ($sale->change_amount ?? 0);
        $downPay    = (float) ($sale->down_payment ?? 0);
        $netCash    = $received - $change + $downPay; // Kas bersih yang masuk

        // Pendapatan Jual:
        // - exclude: subtotal
        // - include: subtotal - tax (pajak sudah termasuk, keluarkan untuk jurnal)
        $revenueGoods = ($taxMode === 'include') ? $subtotal - $tax : $subtotal;

        $lines = [];
        $i = 1;

        // Dr Kas/Bank/Piutang
        if ($method === 'kredit') {
            // Kartu kredit: seluruhnya jadi Piutang KPK = grand_total
            $lines[] = $this->dLine($account, $sale->grand_total,
                'Piutang KPK dari penjualan ' . $sale->invoice_number, $i++);
        } elseif ($bonStatus === 'lunas') {
            // Lunas (tunai/qris/debit): kas/bank = grand_total.
            // cash_received hanya dipakai menghitung kembalian, bukan menentukan nilai jurnal.
            $lines[] = $this->dLine($account, $sale->grand_total,
                'Kas/Bank dari penjualan ' . $sale->invoice_number, $i++);
        } else {
            // Non-lunas: kas yang benar-benar masuk (dibatasi maksimal grand_total)
            $cashIn = min($netCash, (float) $sale->grand_total);
            if ($cashIn > 0) {
                $lines[] = $this->dLine($account, $cashIn,
                    'Kas/Bank dari penjualan ' . $sale->invoice_number, $i++);
            }

            // Piutang = sisa grand_total yang belum dibayar
            $ar = max(0, (float) $sale->grand_total - $cashIn);
            if ($ar > 0) {
                $lines[] = $this->dLine('1-1210', $ar,
                    'Piutang usaha dari penjualan ' . $sale->invoice_number, $i++);
            }
        }

        // Dr Potongan Jual
        if ($discount > 0) {
            $lines[] = $this->dLine('4-1500', $discount,
                'Potongan jual ' . $sale->invoice_number, $i++);
        }

        // Dr HPP
        if ($hpp > 0) {
            $lines[] = $this->dLine('5-1300', $hpp,
                'HPP penjualan ' . $sale->invoice_number, $i++);
        }

        // Cr Pendapatan Jual
        $lines[] = $this->cLine('4-1100', $revenueGoods,
            'Pendapatan jual ' . $sale->invoice_number, $i++);

        // Cr Pendapatan Jasa
        if ($serviceFee > 0) {
            $memo = 'Pendapatan jasa ' . $sale->invoice_number;
            if ($sale->service_name) {
                $memo .= ' - ' . $sale->service_name;
            }
            $lines[] = $this->cLine('4-2000', $serviceFee, $memo, $i++);
        }

        // Cr PPN Keluaran
        if ($tax > 0) {
            $lines[] = $this->cLine('2-4110', $tax,
                'PPN Keluaran ' . $sale->invoice_number, $i++);
        }

        // Cr Persediaan Barang
        if ($hpp > 0) {
            $lines[] = $this->cLine('1-2010', $hpp,
                'Persediaan barang keluar ' . $sale->invoice_number, $i++);
        }

        $entry = [
            'reference_type'   => Sale::class,
            'reference_id'     => $sale->id,
            'entry_date'       => $sale->created_at->format('Y-m-d'),
            'posting_period'   => $sale->created_at->format('Y-m'),
            'description'      => 'Penjualan ' . $sale->invoice_number,
            'created_by'       => $sale->cashier_id,
        ];

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * Buat jurnal pembalik untuk penjualan yang di-void.
     * Menggunakan JURNAL ASLI sebagai sumber (bukan recalculate).
     */
    public function createReverseForVoidedSale(Sale $sale): ?JournalEntry
    {
        if ($sale->status !== Sale::STATUS_VOIDED) {
            return null;
        }

        $originalEntry = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->first();

        if (! $originalEntry) {
            return null;
        }

        $originalLines = $originalEntry->lines()->get();

        $lines = [];
        $i = 1;
        foreach ($originalLines as $orig) {
            $lines[] = [
                'account_id' => $orig->account_id,
                'debit'      => $orig->credit,
                'credit'     => $orig->debit,
                'memo'       => 'Pembalik void ' . $sale->invoice_number,
                'sort_order' => $i++,
            ];
        }

        $postedAt = $sale->voided_at ?? $sale->updated_at;

        $entry = [
            'reference_type'   => JournalEntry::class,
            'reference_id'     => $originalEntry->id,
            'entry_date'       => $postedAt->format('Y-m-d'),
            'posting_period'   => $postedAt->format('Y-m'),
            'description'      => 'Void (reverse) ' . $sale->invoice_number,
            'created_by'       => $sale->voided_by,
        ];

        return $this->journalService->createEntry($entry, $lines);
    }

    protected function calculateTotalHpp($items): float
    {
        $total = 0;
        foreach ($items as $item) {
            foreach ($item->itemBatches as $batch) {
                $total += (float) $batch->hpp_at_sale * (float) $batch->quantity_deducted;
            }
        }
        return round($total, 2);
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
}