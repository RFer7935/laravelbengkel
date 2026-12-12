<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Sale;
use App\Models\JournalEntry;
use App\Exceptions\JournalException;
use Illuminate\Support\Collection;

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

    protected IntercompanyService $ic;

    public function __construct(JournalService $journalService, IntercompanyService $ic)
    {
        $this->journalService = $journalService;
        $this->ic = $ic;
    }

    /** Reference type for WIP journals (install/in_progress sales). */
    public const WIP_REF_TYPE = 'sale_wip';

    /** K95d: jurnal sisi pemilik batch = prefix + id entitas pemilik (reference_id = id penjualan). */
    public const OWNER_REF_PREFIX = 'sale_ic_';
    public const WIP_OWNER_REF_PREFIX = 'sale_wip_ic_';

    /**
     * Buat jurnal WIP untuk penjualan install yang in_progress (D7).
     * Dr 1-3010 PERSEDIAAN BARANG DALAM PROSES / Cr 1-2010 PERSEDIAAN BARANG
     * sejumlah HPP (LIFO). Stok sudah terpotong di FifoStockService; jurnal
     * memindahkan nilai stok dari persediaan jadi ke dalam proses.
     */
    public function createForInProgressSale(Sale $sale): ?JournalEntry
    {
        if ($sale->status !== Sale::STATUS_IN_PROGRESS) {
            return null;
        }

        $hpp = $this->calculateTotalHpp($sale->items);
        $basis = IntercompanyService::basis();
        $hppBy = $this->ic->saleSplit($sale)['hpp'];
        $ownerHpp = array_filter($hppBy, fn ($h, $k) => $k !== 0 && $h > 0, ARRAY_FILTER_USE_BOTH);
        // Milik ABC (atau batch tanpa pemilik) tetap di jurnal ABC; sisanya di jurnal pemilik.
        $abcHpp = empty($hppBy) ? $hpp : round($hpp - array_sum($ownerHpp), 2);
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

        // WIP stock lines: Dr 1-3010 / Cr 1-2010 at HPP (LIFO) cost
        if ($abcHpp > 0) {
            $lines[] = $this->dLine('1-3010', $abcHpp,
                'WIP dari penjualan ' . $sale->invoice_number, $i++);
            $lines[] = $this->cLine('1-2010', $abcHpp,
                'Persediaan keluar (WIP) ' . $sale->invoice_number, $i++);
        }

        // K95d: stok milik pemilik. sale_price: WIP di buku pemilik. hpp: ABC membeli stok itu (Cr 2-1400), pemilik Dr 1-1260.
        $ownerLines = [];
        foreach ($ownerHpp as $ownerId => $h) {
            if ($basis === IntercompanyService::BASIS_HPP) {
                $lines[] = $this->dLine('1-3010', $h, 'WIP dari penjualan ' . $sale->invoice_number, $i++);
                $lines[] = $this->cLine('2-1400', $h, 'Utang antar entitas ' . $sale->invoice_number, $i++);
                $ownerLines[$ownerId] = [
                    $this->dLine('1-1260', $h, 'Piutang antar entitas ' . $sale->invoice_number, 1),
                    $this->cLine('1-2010', $h, 'Persediaan keluar (WIP) ' . $sale->invoice_number, 2),
                ];
            } else {
                $ownerLines[$ownerId] = [
                    $this->dLine('1-3010', $h, 'WIP dari penjualan ' . $sale->invoice_number, 1),
                    $this->cLine('1-2010', $h, 'Persediaan keluar (WIP) ' . $sale->invoice_number, 2),
                ];
            }
        }

        $date = $sale->created_at->format('Y-m-d');
        $abcEntry = null;
        // Need at least 2 lines for a valid journal entry
        if (count($lines) >= 2) {
            $abcEntry = $this->journalService->createEntry([
                'entity_id'        => Entity::abc()->id,
                'reference_type'   => self::WIP_REF_TYPE,
                'reference_id'     => $sale->id,
                'entry_date'       => $date,
                'posting_period'   => $sale->created_at->format('Y-m'),
                'description'      => 'WIP Penjualan ' . $sale->invoice_number,
                'created_by'       => $sale->cashier_id,
            ], $lines);
        }

        // Basis sale_price tidak membuat tagihan pada tahap WIP (hanya pindah stok di buku pemilik).
        $icAmounts = $basis === IntercompanyService::BASIS_HPP ? $ownerHpp : [];
        $posted = $this->ic->postSaleSplit($sale, self::WIP_OWNER_REF_PREFIX, 'sale_wip', $ownerLines, $icAmounts,
            $basis, 'WIP Penjualan ' . $sale->invoice_number, $date);

        return $abcEntry ?? (reset($posted) ?: null);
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

        // HPP dari batch LIFO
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

        // K95d: pecah per pemilik batch. WIP lama (sebelum K95d, entity null) tetap satu buku;
        // WIP baru memakai basis yang dipakai waktu WIP.
        $wipJournal = $this->findAdvanceJournal($sale);
        $wipMode = ! $wipJournal ? null
            : ($wipJournal->entity_id === null ? 'legacy'
                : ($this->ic->basisOf('sale_wip', $sale->id) !== null ? 'hpp' : 'sale_price'));
        $basis = in_array($wipMode, ['hpp', 'sale_price'], true) ? $wipMode : IntercompanyService::basis();
        $split = $wipMode === 'legacy' ? ['hpp' => [], 'v' => [], 't' => []] : $this->ic->saleSplit($sale);
        $ownerKeys = array_values(array_filter(array_keys($split['hpp']), fn ($k) => $k !== 0));
        $ownerHpp = [];
        foreach ($ownerKeys as $k) {
            $ownerHpp[$k] = (float) $split['hpp'][$k];
        }
        $abcHpp = $ownerKeys ? round($hpp - array_sum($ownerHpp), 2) : $hpp;
        $stockAccount = ($sale->mode === Sale::MODE_INSTALL) ? '1-3010' : '1-2010';

        // Pendapatan barang pemilik (basis sale_price): bersih diskon global, plus PPN barangnya.
        $ownerGross = 0.0;
        $ownerDisc = 0.0;
        $revBy = [];
        $taxBy = [];
        if ($basis === IntercompanyService::BASIS_SALE_PRICE && $ownerKeys) {
            $goodsItems = $sale->items->filter(fn ($it) => ! ($it->product && $it->product->product_type === 'service'));
            $goodsSub = (float) $goodsItems->sum('subtotal');
            $allItemTax = (float) $sale->items->sum('tax_amount');
            $taxRatio = $allItemTax > 0 ? (float) $goodsItems->sum('tax_amount') / $allItemTax
                : ($subtotal > 0 ? $goodsSub / $subtotal : 0);
            $goodsTax = max(0, $tax - $serviceTaxAmount) * $taxRatio;
            $discGoods = $subtotal > 0 ? $discount * $goodsSub / $subtotal : 0;

            $vShare = array_intersect_key($split['v'], array_flip($ownerKeys));
            $tShare = array_intersect_key($split['t'], array_flip($ownerKeys));
            $ownerGross = round($revenueGoods * array_sum($vShare), 2);
            $ownerDisc = min($ownerGross, round($discGoods * array_sum($vShare), 2));
            $norm = fn (array $w) => array_sum($w) > 0 ? array_map(fn ($x) => $x / array_sum($w), $w)
                : array_fill_keys($ownerKeys, 1 / count($ownerKeys));
            $revBy = $this->ic->allocate($ownerGross - $ownerDisc, $norm($vShare + array_fill_keys($ownerKeys, 0)));
            $taxBy = $this->ic->allocate(round($goodsTax * array_sum($tShare), 2), $norm($tShare + array_fill_keys($ownerKeys, 0)));
        }
        $ownerTaxTotal = array_sum($taxBy);
        $ownerReceivable = [];
        foreach ($revBy as $k => $r) {
            $ownerReceivable[$k] = round($r + $taxBy[$k], 2);
        }

        // K95h: pendapatan jasa (+ PPN jasa) dibagi rata ke pemilik; ABC hanya menampung uangnya (Cr 2-1400).
        $revenueService = $serviceFee > 0 ? (($taxMode === 'include') ? $serviceFee - $serviceTaxAmount : $serviceFee) : 0.0;
        $svcTaxAll = min(max(0.0, $tax - $ownerTaxTotal), $serviceTaxAmount + (float) $svcLines->sum('tax_amount'));
        $jasa = $this->ic->serviceShares(round($svcRevenue + $revenueService, 2), round($svcTaxAll, 2));
        $jasaTax = round(array_sum(array_column($jasa, 'tax')), 2);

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
        if ($discount - $ownerDisc > 0.004) {
            $lines[] = $this->dLine('4-1500', round($discount - $ownerDisc, 2),
                'Potongan jual ' . $sale->invoice_number, $i++);
        }

        // Dr HPP. sale_price: hanya yang dipegang ABC (HPP pemilik di jurnal pemilik).
        // hpp: seluruhnya di ABC; bagian pemilik dibayar lewat Cr 2-1400 (atau 1-3010 bila stok sudah di WIP ABC).
        $hppInAbc = $basis === IntercompanyService::BASIS_HPP ? $hpp : $abcHpp;
        if ($hppInAbc > 0) {
            $lines[] = $this->dLine('5-1300', $hppInAbc,
                'HPP penjualan ' . $sale->invoice_number, $i++);
        }

        // Cr Pendapatan Jual (bagian ABC; bagian pemilik lewat 2-1400)
        $revenueAbc = round($revenueGoods - $ownerGross, 2);
        foreach ($ownerReceivable as $k => $amount) {
            if ($amount > 0) {
                $lines[] = $this->cLine('2-1400', $amount,
                    'Utang antar entitas ' . $sale->invoice_number, $i++);
            }
        }
        if ($revenueAbc > 0.004 || ($svcRevenue <= 0 && ! array_sum($ownerReceivable))) {
            $lines[] = $this->cLine('4-1100', $revenueAbc,
                'Pendapatan jual ' . $sale->invoice_number, $i++);
        }
        foreach ($jasa as $k => $share) {
            if ($share['rev'] + $share['tax'] > 0) {
                $lines[] = $this->cLine('2-1400', round($share['rev'] + $share['tax'], 2),
                    'Utang antar entitas jasa ' . $sale->invoice_number, $i++);
            }
        }
        if ($svcRevenue > 0 && ! $jasa) {
            $lines[] = $this->cLine('4-2000', $svcRevenue,
                'Pendapatan jasa (item) ' . $sale->invoice_number, $i++);
        }

        // Cr Pendapatan Jasa
        if ($serviceFee > 0 && ! $jasa) {
            $memo = 'Pendapatan jasa ' . $sale->invoice_number;
            if ($sale->service_name) {
                $memo .= ' - ' . $sale->service_name;
            }
            $lines[] = $this->cLine('4-2000', $revenueService, $memo, $i++);
        }

        // Cr PPN Keluaran
        if ($tax - $ownerTaxTotal - $jasaTax > 0.004) {
            $lines[] = $this->cLine('2-4110', round($tax - $ownerTaxTotal - $jasaTax, 2),
                'PPN Keluaran ' . $sale->invoice_number, $i++);
        }

        // Cr Persediaan Barang
        // D7: Untuk sale install (in_progress), gunakan 1-3010 (WIP), bukan 1-2010
        $ownerLines = [];
        $icAmounts = [];
        if ($basis === IntercompanyService::BASIS_HPP) {
            // ABC menanggung HPP penuh; stok pemilik dibayar ke pemilik (2-1400), kecuali sudah dibukukan di WIP.
            if ($abcHpp > 0) {
                $lines[] = $this->cLine($stockAccount, $abcHpp,
                    'Persediaan barang keluar ' . $sale->invoice_number, $i++);
            }
            foreach ($ownerHpp as $k => $h) {
                if ($h <= 0) {
                    continue;
                }
                if ($wipMode === 'hpp') {
                    $lines[] = $this->cLine('1-3010', $h, 'Persediaan barang keluar ' . $sale->invoice_number, $i++);
                    continue;
                }
                $lines[] = $this->cLine('2-1400', $h, 'Utang antar entitas ' . $sale->invoice_number, $i++);
                $ownerLines[$k] = [
                    $this->dLine('1-1260', $h, 'Piutang antar entitas ' . $sale->invoice_number, 1),
                    $this->cLine($stockAccount, $h, 'Persediaan barang keluar ' . $sale->invoice_number, 2),
                ];
                $icAmounts[$k] = $h;
            }
        } else {
            if ($abcHpp > 0) {
                $lines[] = $this->cLine($stockAccount, $abcHpp,
                    'Persediaan barang keluar ' . $sale->invoice_number, $i++);
            }
            foreach ($ownerReceivable + array_fill_keys($ownerKeys, 0.0) as $k => $amount) {
                $oLines = [];
                $j = 1;
                if ($amount > 0) {
                    $oLines[] = $this->dLine('1-1260', $amount, 'Piutang antar entitas ' . $sale->invoice_number, $j++);
                    if ($revBy[$k] > 0) {
                        $oLines[] = $this->cLine('4-1100', $revBy[$k], 'Pendapatan jual ' . $sale->invoice_number, $j++);
                    }
                    if ($taxBy[$k] > 0) {
                        $oLines[] = $this->cLine('2-4110', $taxBy[$k], 'PPN Keluaran ' . $sale->invoice_number, $j++);
                    }
                    $icAmounts[$k] = $amount;
                }
                if (($ownerHpp[$k] ?? 0) > 0) {
                    $oLines[] = $this->dLine('5-1300', $ownerHpp[$k], 'HPP penjualan ' . $sale->invoice_number, $j++);
                    $oLines[] = $this->cLine($stockAccount, $ownerHpp[$k], 'Persediaan barang keluar ' . $sale->invoice_number, $j++);
                }
                $ownerLines[$k] = $oLines;
            }
        }

        // K95h: sisi pemilik untuk jasa (digabung ke jurnal pemilik yang sama bila ia juga pemilik barang).
        foreach ($jasa as $k => $share) {
            $amt = round($share['rev'] + $share['tax'], 2);
            if ($amt <= 0) {
                continue;
            }
            $oLines = $ownerLines[$k] ?? [];
            $j = count($oLines) + 1;
            $oLines[] = $this->dLine('1-1260', $amt, 'Piutang antar entitas jasa ' . $sale->invoice_number, $j++);
            if ($share['rev'] > 0) {
                $oLines[] = $this->cLine('4-2000', $share['rev'], 'Pendapatan jasa ' . $sale->invoice_number, $j++);
            }
            if ($share['tax'] > 0) {
                $oLines[] = $this->cLine('2-4110', $share['tax'], 'PPN Keluaran jasa ' . $sale->invoice_number, $j++);
            }
            $ownerLines[$k] = $oLines;
        }

        $date = $sale->created_at->format('Y-m-d');
        $abcEntry = $this->journalService->createEntry([
            'entity_id'        => Entity::abc()->id,
            'reference_type'   => Sale::class,
            'reference_id'     => $sale->id,
            'entry_date'       => $date,
            'posting_period'   => $sale->created_at->format('Y-m'),
            'description'      => 'Penjualan ' . $sale->invoice_number,
            'created_by'       => $sale->cashier_id,
        ], $lines);

        $posted = $this->ic->postSaleSplit($sale, self::OWNER_REF_PREFIX, 'sale', $ownerLines, $icAmounts, $basis,
            'Penjualan ' . $sale->invoice_number, $date);

        // Baris buku bantu jasa terpisah (memo "jasa") supaya Setoran Tutup Toko bisa merinci modal/omzet/jasa.
        foreach ($jasa as $k => $share) {
            $amt = round($share['rev'] + $share['tax'], 2);
            if ($amt > 0) {
                $this->ic->record(Entity::abc()->id, $k, $amt, $basis, 'sale', $sale->id, $date,
                    IntercompanyService::MEMO_JASA, isset($posted[$k]) ? $posted[$k]->id : null);
            }
        }

        return $abcEntry;
    }

    /**
     * Buat jurnal pembalik untuk penjualan yang di-void.
     * Menggunakan JURNAL ASLI sebagai sumber (bukan recalculate): jurnal ABC + jurnal tiap pemilik (K95d).
     */
    public function createReverseForVoidedSale(Sale $sale): ?JournalEntry
    {
        if ($sale->status !== Sale::STATUS_VOIDED) {
            return null;
        }

        $postedAt = $sale->voided_at ?? $sale->updated_at;

        return $this->mirrorAll(
            $this->entriesOf(Sale::class, self::OWNER_REF_PREFIX, $sale->id),
            'sale', $sale, 'Pembalik void ' . $sale->invoice_number, 'Void (reverse) ' . $sale->invoice_number,
            $postedAt, $sale->voided_by
        );
    }

    /** K130: akun biaya barang Rusak dan awalan referensi jurnal pemilik. */
    public const DAMAGED_EXPENSE_ACCOUNT = '6-4003';
    /** K132: barang Rusak parkir di sini sampai diretur ke supplier atau dibuang (baru ke 6-4003). */
    public const DAMAGED_PENDING_ACCOUNT = '1-2050';
    public const DAMAGED_REF_TYPE = 'sale_damaged';
    public const DAMAGED_OWNER_REF_PREFIX = 'sale_damaged_ic_';

    /**
     * K130: void dengan barang Rusak. Pembalik void sudah mengembalikan HPP -> Persediaan penuh;
     * barang Rusak tidak kembali ke stok, jadi nilainya dipindah ke Persediaan Barang Rusak (menunggu retur, K132):
     * Dr 1-2050 / Cr 1-2010 sebesar HPP item Rusak (stok pemilik batch dibukukan di buku pemilik). Persediaan bersih
     * tetap berkurang. Biaya (6-4003) baru terbit bila barang dibuang (DamagedItemService). Dipanggil SETELAH pembalik void.
     */
    public function createForDamagedVoid(Sale $sale): ?JournalEntry
    {
        $sale->loadMissing('items.itemBatches.stockBatch.entity');
        $byOwner = [];
        foreach ($sale->items->where('is_damaged', true) as $item) {
            foreach ($item->itemBatches as $slice) {
                $owner = $this->ic->ownerId($slice->stockBatch) ?? 0;
                $byOwner[$owner] = ($byOwner[$owner] ?? 0) + (float) $slice->hpp_at_sale * (float) $slice->quantity_deducted;
            }
        }
        $postedAt = $sale->voided_at ?? now();
        $entry = null;
        foreach ($byOwner as $owner => $amount) {
            $amount = round($amount, 2);
            if ($amount <= 0) {
                continue;
            }
            $created = $this->journalService->createEntry([
                'entity_id'      => $owner ?: Entity::abc()->id,
                'reference_type' => $owner ? self::DAMAGED_OWNER_REF_PREFIX . $owner : self::DAMAGED_REF_TYPE,
                'reference_id'   => $sale->id,
                'entry_date'     => $postedAt->format('Y-m-d'),
                'posting_period' => $postedAt->format('Y-m'),
                'description'    => 'Barang rusak void ' . $sale->invoice_number,
                'created_by'     => $sale->voided_by,
            ], [
                $this->dLine(self::DAMAGED_PENDING_ACCOUNT, $amount, 'Barang rusak menunggu retur ' . $sale->invoice_number, 1),
                $this->cLine('1-2010', $amount, 'Persediaan rusak (tidak kembali ke stok) ' . $sale->invoice_number, 2),
            ]);
            $entry = $owner ? $entry : $created;
        }

        return $entry;
    }

    /**
     * K92b: bon diubah. Balik jurnal penjualan lama (tanggal bon), lalu pindahkan
     * referensinya ke 'sale_superseded_{id}' supaya jurnal baru bisa memakai referensi Sale
     * (unik per referensi). Jurnal lama + pembaliknya tetap tersimpan sebagai jejak audit.
     */
    public function supersedeForEdit(Sale $sale): void
    {
        $this->supersedeEntries($this->entriesOf(Sale::class, self::OWNER_REF_PREFIX, $sale->id), 'sale', $sale);
        // K122: bon pengerjaan juga punya jurnal WIP (stok + uang muka); dibalik supaya bisa diposting ulang dengan isi baru.
        $this->supersedeEntries($this->entriesOf(self::WIP_REF_TYPE, self::WIP_OWNER_REF_PREFIX, $sale->id), 'sale_wip', $sale);
    }

    protected function supersedeEntries(Collection $origs, string $icSource, Sale $sale): void
    {
        if ($origs->isEmpty()) {
            return;
        }

        $this->mirrorAll($origs, $icSource, $sale, 'Pembalik ubah bon ' . $sale->invoice_number,
            'Ubah bon (reverse) ' . $sale->invoice_number, $sale->created_at, auth()->id());

        foreach ($origs as $orig) {
            $orig->update(['reference_type' => $icSource . '_superseded_' . $orig->id]);
        }
    }

    /**
     * Buat jurnal pembalik untuk WIP journal (in_progress sale yang di-void).
     * D7: Void of in_progress reverses the WIP journal and returns stock.
     * Membalikkan jurnal WIP: Cr 1-3010 / Dr 1-2010 (K95d: ABC + tiap pemilik).
     */
    public function createReverseForVoidedInProgressSale(Sale $sale): ?JournalEntry
    {
        $postedAt = $sale->voided_at ?? $sale->updated_at;

        return $this->mirrorAll(
            $this->entriesOf(self::WIP_REF_TYPE, self::WIP_OWNER_REF_PREFIX, $sale->id),
            'sale_wip', $sale, 'Pembalik WIP void ' . $sale->invoice_number, 'Void WIP (reverse) ' . $sale->invoice_number,
            $postedAt, $sale->voided_by
        );
    }

    /** Jurnal ABC (referensi $abcType) + jurnal pemilik (referensi $ownerPrefix + id pemilik) milik satu penjualan. */
    protected function entriesOf(string $abcType, string $ownerPrefix, int $saleId): Collection
    {
        return JournalEntry::where('reference_id', $saleId)
            ->where(fn ($q) => $q->where('reference_type', $abcType)->orWhere('reference_type', 'like', $ownerPrefix . '%'))
            ->orderBy('id')
            ->get();
    }

    /**
     * Cermin tiap jurnal (debit/kredit ditukar, entitas sama) + balikkan sisa tagihan antar entitas.
     * Mengembalikan pembalik jurnal ABC (null bila tidak ada jurnal).
     */
    protected function mirrorAll(Collection $origs, string $icSource, Sale $sale, string $lineMemo, string $description, $postedAt, $createdBy): ?JournalEntry
    {
        $abcMirror = null;
        $byCreditor = [];
        // K97a: void/ubah bon atas jurnal di tahun buku yang sudah ditutup ditolak (pembalik bertanggal hari ini lolos kunci biasa).
        foreach ($origs as $orig) {
            \App\Models\ClosedPeriod::assertOpen($orig->entry_date);
        }
        foreach ($origs as $orig) {
            $lines = [];
            $i = 1;
            foreach ($orig->lines()->get() as $l) {
                $lines[] = [
                    'account_id' => $l->account_id,
                    'debit'      => $l->credit,
                    'credit'     => $l->debit,
                    'memo'       => $lineMemo,
                    'sort_order' => $i++,
                ];
            }
            $mirror = $this->journalService->createEntry([
                'entity_id'      => $orig->entity_id,
                'reference_type' => JournalEntry::class,
                'reference_id'   => $orig->id,
                'entry_date'     => $postedAt->format('Y-m-d'),
                'posting_period' => $postedAt->format('Y-m'),
                'description'    => $description,
                'created_by'     => $createdBy,
            ], $lines);
            if (in_array($orig->reference_type, [Sale::class, self::WIP_REF_TYPE], true)) {
                $abcMirror = $mirror;
            } else {
                $byCreditor[(int) $orig->entity_id] = $mirror->id;
            }
        }
        if ($origs->isNotEmpty()) {
            $this->ic->reverseSource($icSource, $sale->id, $postedAt, $description, $byCreditor);
        }

        return $abcMirror;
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