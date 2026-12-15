<?php

namespace App\Services;

use App\Models\CustomerPayment;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Sale;
use App\Exceptions\JournalException;
use Illuminate\Support\Facades\DB;

/**
 * Menghubungkan pembayaran piutang pelanggan (CustomerPayment) ke jurnal akuntansi.
 *
 * Jurnal pembayaran piutang:
 *   Dr  1-1110/1-1120/1-1121/1-1122/1-1130  (Kas/Bank)
 *   Cr  1-1210 PIUTANG USAHA                 amount
 *
 * Jurnal settlement kartu kredit (card settlement):
 *   Dr  1-1120 (Bank)                        amount_received - fee
 *   Dr  8-1000 (Biaya Lain)                  fee
 *   Cr  1-1220 PIUTANG KARTU KREDIT          amount_received
 */
class CustomerPaymentJournalService
{
    protected JournalService $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /**
     * Pembayaran piutang pelanggan (settlement of receivable).
     * Dr kas/bank / Cr 1-1210.
     */
    public function createForPayment(CustomerPayment $payment): ?JournalEntry
    {
        $sale = $payment->sale;

        $entry = [
            'entity_id'      => Entity::abc()->id,
            'reference_type' => CustomerPayment::class,
            'reference_id'   => $payment->id,
            'entry_date'     => $payment->paid_at->format('Y-m-d'),
            'posting_period' => $payment->paid_at->format('Y-m'),
            'description'    => 'Pelunasan piutang ' . ($sale->invoice_number ?? "ID {$sale->id}"),
            'created_by'     => $payment->created_by,
        ];

        $lines = [];
        $i = 1;

        // Dr: Kas/Bank = amount
        $lines[] = $this->dLine($payment->account_code, (float) $payment->amount,
            'Pembayaran piutang ' . ($sale->invoice_number ?? "ID {$sale->id}"), $i++);

        // Cr: 1-1210 PIUTANG USAHA = amount
        $lines[] = $this->cLine('1-1210', (float) $payment->amount,
            'Pelunasan piutang usaha ' . ($sale->invoice_number ?? "ID {$sale->id}"), $i++);

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * Card settlement: pencairan kartu kredit.
     * Dr bank / Cr 1-1220 (piutang kartu kredit).
     * Jika ada fee: tambahan Dr 8-1000 BIAYA LAIN.
     */
    public function createForCardSettlement(Sale $sale, float $amountReceived, ?float $feeAmount, string $bankAccountCode, ?string $notes = null, ?int $paymentId = null): ?JournalEntry
    {
        $fee = (float) ($feeAmount ?? 0);
        $bankCredit = $amountReceived - $fee;

        // Bank credit = net to bank; Cr 1-1220 = gross (gross receivable cleared)
        $lines = [];
        $i = 1;

        // Dr: Bank = net amount
        $lines[] = $this->dLine($bankAccountCode, $bankCredit,
            'Pencairan kartu kredit ' . ($sale->invoice_number ?? "ID {$sale->id}"), $i++);

        // Dr: Fee (if any)
        if ($fee > 0) {
            $lines[] = $this->dLine('8-1000', $fee,
                'Biaya administrasi kartu kredit ' . ($sale->invoice_number ?? "ID {$sale->id}"), $i++);
        }

        // Cr: 1-1220 PIUTANG KARTU KREDIT = gross amount received + fee must clear full receivable
        $lines[] = $this->cLine('1-1220', (float) $amountReceived,
            'Penyelesaian piutang kartu kredit ' . ($sale->invoice_number ?? "ID {$sale->id}"), $i++);

        $entry = [
            'entity_id'      => Entity::abc()->id,
            'reference_type' => CustomerPayment::class,
            'reference_id'   => $paymentId ?? $sale->id,
            'entry_date'     => now()->toDateString(),
            'posting_period' => now()->format('Y-m'),
            'description'    => 'Settlement kartu kredit ' . ($sale->invoice_number ?? "ID {$sale->id}"),
            'created_by'     => auth()->id(),
        ];

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * Reverse all journal entries for a customer payment (void).
     * Finds the original entry by reference (CustomerPayment::class, payment->id),
     * creates a mirror entry with debit/credit swapped.
     */
    public function reverseForPayment(CustomerPayment $payment): ?JournalEntry
    {
        $originalEntry = JournalEntry::where('reference_type', CustomerPayment::class)
            ->where('reference_id', $payment->id)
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
                'memo'       => 'Pembalik void pembayaran ' . $payment->sale->invoice_number,
                'sort_order' => $i++,
            ];
        }

        $postedAt = now();

        $entry = [
            'entity_id'      => $originalEntry->entity_id,
            'reference_type' => JournalEntry::class,
            'reference_id'   => $originalEntry->id,
            'entry_date'     => $postedAt->format('Y-m-d'),
            'posting_period' => $postedAt->format('Y-m'),
            'description'    => 'Void (reverse) payment ' . $payment->sale->invoice_number,
            'created_by'     => $payment->created_by,
        ];

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * Hitung outstanding piutang untuk sebuah sale.
     *
     * Two receivable pools:
     *   AR pool (1-1210 Piutang Usaha) — settled by ordinary customer payments.
     *   Card pool (1-1220 Piutang KPK)        — settled by card settlements.
     *
     * AR receivable:
     *   - lunas (non-kredit): 0
     *   - hutang/dp/pending: grand_total - down_payment (the unpaid remainder)
     * Card receivable:
     *   - single kredit sale: grand_total
     *   - split sale with kredit parts: Σ kredit part amounts
     *
     * Ordinary payments reduce the AR pool; card settlements reduce the card pool.
     */
    public function outstandingFor(Sale $sale, ?\Illuminate\Support\Collection $preloadedPayments = null): array
    {
        $grandTotal  = (float) $sale->grand_total;
        $downPayment = (float) ($sale->down_payment ?? 0);

        // --- Compute card receivable (1-1220) ---
        if ($sale->payment_method === 'kredit' && !$sale->split_payments) {
            $cardReceivable = $grandTotal;
        } elseif ($sale->split_payments) {
            $cardReceivable = (float) collect($sale->split_payments)
                ->where('method', 'kredit')
                ->sum('amount');
        } else {
            $cardReceivable = 0.0;
        }

        // --- Compute AR receivable (1-1210) ---
        if ($sale->payment_method === 'kredit' && !$sale->split_payments) {
            $arReceivable = 0.0;
        } elseif ($sale->bon_status === 'lunas') {
            $arReceivable = 0.0;
        } else {
            // For DP/hutang/pending: AR = grand_total - down_payment
            $arReceivable = max(0, $grandTotal - $downPayment);
        }

        // --- Total receivable (both pools) ---
        $receivable = $arReceivable + $cardReceivable;

        // --- Payments: split into card settlements and ordinary ---
        // K99b: daftar bon memuat pembayaran semua bon sekali ($preloadedPayments), bukan 3 query per bon.
        $rows = $preloadedPayments ?? CustomerPayment::where('sale_id', $sale->id)->whereNull('voided_at')->get();
        $rows = $rows->whereNull('voided_at')->sortByDesc('paid_at')->values();
        $payments = $rows->map(fn ($p) => [
            'id'                 => $p->id,
            'amount'             => (float) $p->amount,
            'paid_at'            => $p->paid_at?->format('d/m/Y'),
            'account_code'       => $p->account_code,
            'is_card_settlement' => (bool) $p->is_card_settlement,
            'notes'              => $p->notes,
            'voided_at'          => $p->voided_at?->format('Y-m-d H:i'),
        ]);

        $cardPaid   = (float) $rows->where('is_card_settlement', true)->sum('amount');
        $arPaid     = (float) $rows->where('is_card_settlement', false)->sum('amount');

        $cardOutstanding = max(0, $cardReceivable - $cardPaid);
        $arOutstanding   = max(0, $arReceivable - $arPaid);
        $totalPaid       = $cardPaid + $arPaid;
        $outstanding     = max(0, $receivable - $totalPaid);
        // K156: sisa di bawah 1 rupiah (pecahan) dianggap lunas; pembayaran lama tidak diubah.
        $cardOutstanding = $cardOutstanding < 1 ? 0 : $cardOutstanding;
        $arOutstanding   = $arOutstanding < 1 ? 0 : $arOutstanding;
        $outstanding     = $outstanding < 1 ? 0 : $outstanding;

        return [
            'sale_id'           => $sale->id,
            'invoice'           => $sale->invoice_number,
            'grand_total'       => $grandTotal,
            'receivable'        => $receivable,
            'ar_receivable'     => $arReceivable,
            'card_receivable'   => $cardReceivable,
            'paid'              => $totalPaid,
            'outstanding'       => $outstanding,
            'ar_outstanding'    => $arOutstanding,
            'card_outstanding'  => $cardOutstanding,
            'bon_status'        => $sale->bon_status,
            'payment_method'    => $sale->payment_method,
            'payments'          => $payments,
        ];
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
