<?php

namespace App\Services;

use App\Models\CustomerPayment;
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
            'entity_id'      => null,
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
            'entity_id'      => null,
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
     * Hitung outstanding piutang untuk sebuah sale.
     * Outstanding = receivable part - Σ customer payments.
     *   - lunas (non-kredit): 0
     *   - hutang: grand_total
     *   - dp/pending: grand_total - down_payment
     *   - kredit: grand_total (card company receivable)
     *   - split_payments with kredit part: kredit part amount only
     *   - Card settlement payments are tracked via CustomerPayment table
     *     (type from settle-card endpoint).
     */
    public function outstandingFor(Sale $sale): array
    {
        $grandTotal = (float) $sale->grand_total;
        $downPayment = (float) ($sale->down_payment ?? 0);

        // Determine receivable amount
        if ($sale->split_payments) {
            // Split sale: only the kredit parts create card receivables (1-1220).
            // Other parts are paid immediately (cash/bank), so no customer receivable.
            $kreditParts = collect($sale->split_payments)
                ->where('method', 'kredit')
                ->sum('amount');
            $receivable = (float) $kreditParts;
        } elseif ($sale->payment_method === 'kredit') {
            // Single kredit sale: seluruh grand_total adalah piutang kartu
            $receivable = $grandTotal;
        } elseif ($sale->bon_status === 'lunas') {
            $receivable = 0.0;
        } else {
            // hutang/dp/pending: receivable = grand_total - down_payment yang sudah dibayar
            $receivable = max(0, $grandTotal - $downPayment);
        }

        $totalPaid = (float) CustomerPayment::where('sale_id', $sale->id)->sum('amount');
        $outstanding = max(0, $receivable - $totalPaid);

        $payments = CustomerPayment::where('sale_id', $sale->id)
            ->orderBy('paid_at', 'desc')
            ->get()
            ->map(fn ($p) => [
                'id'            => $p->id,
                'amount'        => (float) $p->amount,
                'paid_at'       => $p->paid_at?->format('d/m/Y'),
                'account_code'  => $p->account_code,
                'notes'         => $p->notes,
            ]);

        return [
            'sale_id'      => $sale->id,
            'invoice'      => $sale->invoice_number,
            'grand_total'  => $grandTotal,
            'receivable'   => $receivable,
            'paid'         => $totalPaid,
            'outstanding'  => $outstanding,
            'bon_status'   => $sale->bon_status,
            'payments'     => $payments,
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
