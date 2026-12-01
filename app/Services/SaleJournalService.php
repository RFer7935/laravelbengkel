<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\JournalEntry;
use App\Exceptions\JournalException;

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
        // K56: QRIS dibayar lewat mesin EDC toko -> masuk rekening bank yang sama dengan Debit.
        'qris'   => '1-1120', // Bank BCA
    ];

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /** Reference type for WIP journals (install/in_progress sales). */
    public const WIP_REF_TYPE = 'sale_wip';

    /**
     * Buat jurnal WIP untuk penjualan install yang in_progress (D7).
     * Dr 1-3010 PERSEDIAAN BARANG DALAM PROSES / Cr 1-2010 PERSEDIAAN BARANG
     * sejumlah HPP FIFO. Stok sudah terpotong di FifoStockService; jurnal
     * memindahkan nilai stok dari persediaan jadi ke dalam proses.
     */
    public function createForInProgressSale(Sale $sale): ?JournalEntry
    {
        if ($sale->status !== Sale::STATUS_IN_PROGRESS) {
            return null;
        }

        $hpp = $this->calculateTotalHpp($sale->items);
        $lines = [];
        $i = 1;
        $bonStatus = $sale->bon_status ?? 'lunas';
        $downPayment = (float) ($sale->down_payment ?? 0);

        // D15: Case B — DP advance for install mode (work not finished yet).
        // Dr cash = down_payment, Cr 2-3100 (DP net of VAT), Cr 2-4110 (VAT on DP).
        // Revenue NOT recognised yet.
        if (in_array($bonStatus, ['dp', 'hutang', 'pending']) && $downPayment > 0) {
            $method = $sale->payment_method;
            if (!isset($this->receiveAccountMap[$method])) {
                throw new JournalException(
                    "Metode pembayaran '{$method}' tidak dikenal untuk jurnal penjualan. "
                    . "Tentukan akun bank yang sesuai atau tambahkan ke mapping."
                );
            }
            $account = $this->receiveAccountMap[$method];

            // VAT on DP proportional to overall VAT in grand_total
            $tax = (float) ($sale->tax_amount ?? 0);
            $grandTotal = (float) $sale->grand_total;
            $vatOnDp = ($grandTotal > 0 && $tax > 0)
                ? round($downPayment * $tax / $grandTotal, 2)
                : 0;
            $dpNet = round($downPayment - $vatOnDp, 2);

            $lines[] = $this->dLine($account, $downPayment,
                'Uang muka dari penjualan ' . $sale->invoice_number, $i++);
            $lines[] = $this->cLine('2-3100', $dpNet,
                'Uang muka pesanan penjualan ' . $sale->invoice_number, $i++);
            if ($vatOnDp > 0) {
                $lines[] = $this->cLine('2-4110', $vatOnDp,
                    'PPN uang muka ' . $sale->invoice_number, $i++);
            }
        }

        // WIP stock lines: Dr 1-3010 / Cr 1-2010 at HPP FIFO cost
        if ($hpp > 0) {
            $lines[] = $this->dLine('1-3010', $hpp,
                'WIP dari penjualan ' . $sale->invoice_number, $i++);
            $lines[] = $this->cLine('1-2010', $hpp,
                'Persediaan keluar (WIP) ' . $sale->invoice_number, $i++);
        }

        // Need at least 2 lines for a valid journal entry
        if (count($lines) < 2) {
            return null;
        }

        $entry = [
            'reference_type'   => self::WIP_REF_TYPE,
            'reference_id'     => $sale->id,
            'entry_date'       => $sale->created_at->format('Y-m-d'),
            'posting_period'   => $sale->created_at->format('Y-m'),
            'description'      => 'WIP Penjualan ' . $sale->invoice_number,
            'created_by'       => $sale->cashier_id,
        ];

        return $this->journalService->createEntry($entry, $lines);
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
            throw new JournalException(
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
        // Calculate actual discount amount based on discount_type
        $rawDiscount = (float) ($sale->discount_amount ?? 0);
        $discount = $rawDiscount;
        if (($sale->discount_type ?? 'fixed') === 'percentage') {
            $discount = $sale->subtotal * ($rawDiscount / 100);
        }
        $tax       = (float) ($sale->tax_amount ?? 0);
        $serviceFee = (float) ($sale->service_fee ?? 0);
        $serviceTaxAmount = (float) ($sale->service_tax_amount ?? 0);
        $subtotal  = (float) $sale->subtotal;
        $bonStatus = $sale->bon_status ?? 'lunas';

        // Kas yang masuk: cash_received sudah termasuk down_payment.
        // Jangan tambah down_payment lagi (double-count bug).
        $received   = (float) ($sale->cash_received ?? 0);
        $change     = (float) ($sale->change_amount ?? 0);
        $netCash    = $received - $change;

        // Pendapatan Jual:
        // - exclude: subtotal
        // - include: subtotal - (tax - service_tax_amount) (remove only goods VAT)
        $revenueGoods = ($taxMode === 'include') ? $subtotal - ($tax - $serviceTaxAmount) : $subtotal;

        // K51: baris jasa (product_type=service) -> Pendapatan Jasa, bukan Pendapatan Jual
        $svcLines = $sale->items->filter(fn ($it) => $it->product && $it->product->product_type === 'service');
        $svcSubtotal = (float) $svcLines->sum('subtotal');
        $svcRevenue = ($taxMode === 'include') ? $svcSubtotal - (float) $svcLines->sum('tax_amount') : $svcSubtotal;
        $revenueGoods -= $svcRevenue;

        $lines = [];
        $i = 1;

        // Dr Kas/Bank/Piutang
        $splitPayments = $sale->split_payments;

        if (!empty($splitPayments)) {
            // F-25: Split payment — one debit line per part to its own account.
            //   cash   -> 1-1110 Kas Kecil
            //   debit  -> 1-1120 Bank BCA
            //   kredit -> 1-1220 Piutang KPK
            // The parts describe only the amount paid now; the remaining
            // (for non-lunas) still becomes 1-1210 Piutang Usaha.
            foreach ($splitPayments as $part) {
                $partMethod = $part['method'];
                if (!isset($this->receiveAccountMap[$partMethod])) {
                    throw new JournalException(
                        "Metode pembayaran '{$partMethod}' tidak dikenal untuk jurnal penjualan. "
                        . "Tentukan akun bank yang sesuai atau tambahkan ke mapping."
                    );
                }
                $partAccount = $this->receiveAccountMap[$partMethod];
                $partAmount = (float) $part['amount'];
                if ($partAmount > 0) {
                    $isKredit = ($partMethod === 'kredit');
                    $memo = $isKredit
                        ? 'Piutang KPK dari penjualan ' . $sale->invoice_number
                        : 'Kas/Bank dari penjualan ' . $sale->invoice_number;
                    $lines[] = $this->dLine($partAccount, $partAmount, $memo, $i++);
                }
            }

            // Non-lunas: the unpaid portion remains as Piutang Usaha (1-1210).
            if ($bonStatus !== 'lunas') {
                $ar = max(0, (float) $sale->grand_total - (float) $sale->down_payment);
                if ($ar > 0) {
                    $lines[] = $this->dLine('1-1210', $ar,
                        'Piutang usaha dari penjualan ' . $sale->invoice_number, $i++);
                }
            }
        } elseif ($method === 'kredit') {
            // Kartu kredit: seluruhnya jadi Piutang KPK = grand_total
            $lines[] = $this->dLine($account, $sale->grand_total,
                'Piutang KPK dari penjualan ' . $sale->invoice_number, $i++);
        } elseif ($bonStatus === 'lunas') {
            // Lunas (tunai/qris/debit): kas/bank = grand_total.
            // cash_received hanya dipakai menghitung kembalian, bukan menentukan nilai jurnal.
            $lines[] = $this->dLine($account, $sale->grand_total,
                'Kas/Bank dari penjualan ' . $sale->invoice_number, $i++);
        } else {
            // D15: Non-lunas (dp/hutang/pending) — cash = down_payment.
            // BUT: for install mode, the advance was already booked in the
            // WIP journal at in_progress time. Check for that journal and,
            // if found, reverse the 2-3100/2-4110 advance instead of booking
            // cash again — otherwise cash, VAT, and 2-3100 are double-counted.
            $wipJournal = $this->findAdvanceJournal($sale);

            if ($wipJournal) {
                // Completion of install DP sale: reverse the advance, recognise
                // revenue + full VAT, book remaining AR. NO cash (already booked).
                $dpNet   = $this->advanceLineAmount($wipJournal, '2-3100');
                $vatOnDp = $this->advanceLineAmount($wipJournal, '2-4110');

                if ($dpNet > 0) {
                    $lines[] = $this->dLine('2-3100', $dpNet,
                        'Pembalikan uang muka ' . $sale->invoice_number, $i++);
                }
                if ($vatOnDp > 0) {
                    $lines[] = $this->dLine('2-4110', $vatOnDp,
                        'Pembalikan PPN uang muka ' . $sale->invoice_number, $i++);
                }
            } else {
                // Case A: no advance journal (purchase mode or no prior DP booking).
                // Cash = down_payment, AR = grand_total - down_payment.
                $cashIn = (float) $sale->down_payment;
                if ($cashIn > 0) {
                    $lines[] = $this->dLine($account, $cashIn,
                        'Kas/Bank dari penjualan ' . $sale->invoice_number, $i++);
                }
            }

            // Piutang = sisa grand_total setelah uang muka
            $ar = max(0, (float) $sale->grand_total - (float) $sale->down_payment);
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
        if ($revenueGoods > 0.004 || $svcRevenue <= 0) {
            $lines[] = $this->cLine('4-1100', $revenueGoods,
                'Pendapatan jual ' . $sale->invoice_number, $i++);
        }
        if ($svcRevenue > 0) {
            $lines[] = $this->cLine('4-2000', $svcRevenue,
                'Pendapatan jasa (item) ' . $sale->invoice_number, $i++);
        }

        // Cr Pendapatan Jasa
        if ($serviceFee > 0) {
            $revenueService = ($taxMode === 'include') ? $serviceFee - $serviceTaxAmount : $serviceFee;
            $memo = 'Pendapatan jasa ' . $sale->invoice_number;
            if ($sale->service_name) {
                $memo .= ' - ' . $sale->service_name;
            }
            $lines[] = $this->cLine('4-2000', $revenueService, $memo, $i++);
        }

        // Cr PPN Keluaran
        if ($tax > 0) {
            $lines[] = $this->cLine('2-4110', $tax,
                'PPN Keluaran ' . $sale->invoice_number, $i++);
        }

        // Cr Persediaan Barang
        // D7: Untuk sale install (in_progress), gunakan 1-3010 (WIP), bukan 1-2010
        if ($hpp > 0) {
            $stockAccount = ($sale->mode === Sale::MODE_INSTALL) ? '1-3010' : '1-2010';
            $lines[] = $this->cLine($stockAccount, $hpp,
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

    /**
     * K92b: bon diubah. Balik jurnal penjualan lama (tanggal bon), lalu pindahkan
     * referensinya ke 'sale_superseded_{id}' supaya jurnal baru bisa memakai referensi Sale
     * (unik per referensi). Jurnal lama + pembaliknya tetap tersimpan sebagai jejak audit.
     */
    public function supersedeForEdit(Sale $sale): void
    {
        $orig = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->first();
        if (! $orig) {
            return;
        }

        $lines = [];
        $i = 1;
        foreach ($orig->lines()->get() as $l) {
            $lines[] = [
                'account_id' => $l->account_id,
                'debit'      => $l->credit,
                'credit'     => $l->debit,
                'memo'       => 'Pembalik ubah bon ' . $sale->invoice_number,
                'sort_order' => $i++,
            ];
        }

        $this->journalService->createEntry([
            'reference_type' => JournalEntry::class,
            'reference_id'   => $orig->id,
            'entry_date'     => $sale->created_at->format('Y-m-d'),
            'posting_period' => $sale->created_at->format('Y-m'),
            'description'    => 'Ubah bon (reverse) ' . $sale->invoice_number,
            'created_by'     => auth()->id(),
        ], $lines);

        $orig->update(['reference_type' => 'sale_superseded_' . $orig->id]);
    }

    /**
     * Buat jurnal pembalik untuk WIP journal (in_progress sale yang di-void).
     * D7: Void of in_progress reverses the WIP journal and returns stock.
     * Membalikkan jurnal WIP: Cr 1-3010 / Dr 1-2010.
     */
    public function createReverseForVoidedInProgressSale(Sale $sale): ?JournalEntry
    {
        $wipEntry = JournalEntry::where('reference_type', self::WIP_REF_TYPE)
            ->where('reference_id', $sale->id)
            ->first();

        if (! $wipEntry) {
            return null;
        }

        $originalLines = $wipEntry->lines()->get();

        $lines = [];
        $i = 1;
        foreach ($originalLines as $orig) {
            $lines[] = [
                'account_id' => $orig->account_id,
                'debit'      => $orig->credit,
                'credit'     => $orig->debit,
                'memo'       => 'Pembalik WIP void ' . $sale->invoice_number,
                'sort_order' => $i++,
            ];
        }

        $postedAt = $sale->voided_at ?? $sale->updated_at;

        $entry = [
            'reference_type'   => JournalEntry::class,
            'reference_id'     => $wipEntry->id,
            'entry_date'       => $postedAt->format('Y-m-d'),
            'posting_period'   => $postedAt->format('Y-m'),
            'description'      => 'Void WIP (reverse) ' . $sale->invoice_number,
            'created_by'       => $sale->voided_by,
        ];

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * Cari jurnal WIP (advance) untuk sale ini.
     */
    protected function findAdvanceJournal(Sale $sale): ?JournalEntry
    {
        return JournalEntry::where('reference_type', self::WIP_REF_TYPE)
            ->where('reference_id', $sale->id)
            ->with('lines.account')
            ->first();
    }

    /**
     * Ambil jumlah credit pada akun tertentu dari jurnal WIP.
     */
    protected function advanceLineAmount(JournalEntry $journal, string $code): float
    {
        $line = $journal->lines->first(fn ($l) => $l->account?->code === $code && (float) $l->credit > 0);
        return $line ? (float) $line->credit : 0;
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