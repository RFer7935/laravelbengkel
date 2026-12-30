<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\GoodsReturn;
use App\Models\SupplierPayment;
use App\Exceptions\JournalException;
use Illuminate\Support\Facades\DB;

/**
 * Menghubungkan pembayaran hutang usaha (SupplierPayment) ke jurnal akuntansi.
 *
 *   Dr  2-1101 HUTANG USAHA    amount
 *       Cr  1-1110/1-1120/1-1121/1-1122/1-1130  (Kas Kecil/BCA/Mandiri/BRI/BNI)
 */
class SupplierPaymentJournalService
{
    protected JournalService $journalService;

    protected IntercompanyService $ic;

    public function __construct(JournalService $journalService, IntercompanyService $ic)
    {
        $this->journalService = $journalService;
        $this->ic = $ic;
    }

    /**
     * Buat jurnal untuk pembayaran hutang usaha.
     *
     * @throws JournalException Jika akun tidak ditemukan atau jurnal tidak seimbang.
     */
    public function createForPayment(SupplierPayment $payment): ?JournalEntry
    {
        $receiving = $payment->receiving()->firstOrFail();

        // K95d: dibayar entitas lain (default ABC) untuk bon milik pemilik: ABC menalangi lewat 1-1260 / 2-1400.
        // Bon legacy (gudang lama) atau tanpa entitas tetap satu buku seperti dulu.
        $owner = $receiving->entity_id ? Entity::find($receiving->entity_id) : null;
        $payer = $payment->payer_entity_id ? Entity::find($payment->payer_entity_id) : Entity::abc();
        // K97a: "MODAL AWAL otomatis": kantong terlama dikuras dulu (pemilik bon yang kantong Modal Awal membayar dari bukunya sendiri).
        if ($payment->payer_auto_pool && $owner && ! in_array($owner->kind, [Entity::KIND_LEGACY, Entity::KIND_OPENING], true)) {
            return app(ModalAwalService::class)->settle(
                $owner, (float) $payment->amount, SupplierPayment::class, $payment->id, $payment->paid_at,
                'Pembayaran hutang ' . ($receiving->receipt_number ?? "ID {$receiving->id}"),
                '2-1101', $payment->account_code, $payment->created_by
            );
        }
        if ($owner && $owner->kind !== Entity::KIND_LEGACY && $payer && $payer->id !== $owner->id) {
            return $this->ic->settle(
                $payer, $owner, (float) $payment->amount, SupplierPayment::class, $payment->id, $payment->paid_at,
                'Pembayaran hutang ' . ($receiving->receipt_number ?? "ID {$receiving->id}"),
                '2-1101', $payment->account_code, $payment->created_by
            );
        }

        $entry = [
            'entity_id'      => $receiving->entity_id,
            'reference_type' => SupplierPayment::class,
            'reference_id'   => $payment->id,
            'entry_date'     => $payment->paid_at->format('Y-m-d'),
            'posting_period' => $payment->paid_at->format('Y-m'),
            'description'    => 'Pembayaran hutang ' . ($receiving->receipt_number ?? "ID {$receiving->id}"),
            'created_by'     => $payment->created_by,
        ];

        $lines = [];
        $i = 1;

        // Dr: Utang Usaha = amount
        $lines[] = $this->dLine('2-1101', (float) $payment->amount,
            'Pembayaran hutang ' . ($receiving->receipt_number ?? "ID {$receiving->id}"), $i++);

        // Cr: Kas/Bank = amount (account_code from payment)
        $lines[] = $this->cLine($payment->account_code, (float) $payment->amount,
            'Pembayaran keluar ke supplier', $i++);

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * Hitung outstanding hutang usaha untuk suatu bon penerimaan.
     *
     * Outstanding = Σcredit(2-1101) - Σdebit(2-1101)
     * - Σcredit dari jurnal penerimaan (2-1101 = total_akhir)
     * - selisih (Cr atau Dr) dari jurnal Koreksi item bon (K226; yang sudah ":diganti" Ubah Bon tidak ikut)
     * - Σdebit dari jurnal retur pembelian
     * - Σdebit dari jurnal pembayaran supplier
     */
    public function outstandingFor(GoodsReceiving $receiving): array
    {
        // Entry IDs for receiving, returns belonging to receiving, and payments
        $receivingEntryId = JournalEntry::where('reference_type', GoodsReceiving::class)
            ->where('reference_id', $receiving->id)
            ->value('id');

        // K228: semua koreksi yang masih berlaku, bukan hanya yang pertama per baris.
        $correctionEntryIds = JournalEntry::liveCorrections(GoodsReceivingItem::where('receiving_id', $receiving->id)->pluck('id'))
            ->pluck('id');

        $returnEntryIds = JournalEntry::where('reference_type', GoodsReturn::class)
            ->whereIn('reference_id', GoodsReturn::where('receiving_id', $receiving->id)->pluck('id'))
            ->pluck('id');

        // K132: retur barang rusak (dari batch bon ini) juga mengurangi utang bon: Dr 2-1101 pada jurnal damaged_retur*.
        $returnEntryIds = $returnEntryIds->merge(
            JournalEntry::where(fn ($q) => $q->where('reference_type', 'damaged_retur')->orWhere('reference_type', 'like', 'damaged_retur\_ic\_%'))
                ->whereIn('reference_id', \App\Models\DamagedItem::where('receiving_id', $receiving->id)->where('status', \App\Models\DamagedItem::RETURNED)->pluck('id'))
                ->pluck('id')
        );

        $paymentEntryIds = JournalEntry::where('reference_type', SupplierPayment::class)
            ->whereIn('reference_id', SupplierPayment::where('goods_receiving_id', $receiving->id)->pluck('id'))
            ->pluck('id');

        // Get account id for 2-1101
        $accountId = DB::table('chart_of_accounts')
            ->where('code', '2-1101')
            ->value('id');

        $payableEntryIds = collect([$receivingEntryId])->merge($correctionEntryIds)->filter()->values();

        $allEntryIds = $payableEntryIds
            ->merge($returnEntryIds)
            ->merge($paymentEntryIds)
            ->filter()
            ->unique()
            ->values();

        $sums = JournalLine::join('journal_entries as je', 'journal_lines.journal_entry_id', '=', 'je.id')
            ->join('chart_of_accounts as coa', 'journal_lines.account_id', '=', 'coa.id')
            ->whereIn('je.id', $allEntryIds)
            ->where('coa.code', '2-1101')
            ->selectRaw("
                COALESCE(SUM(journal_lines.credit), 0) as total_credit,
                COALESCE(SUM(journal_lines.debit), 0) as total_debit
            ")
            ->first();

        // Utang bon neto = jurnal penerimaan + koreksi (koreksi turun berupa debit).
        $payable = round((float) JournalLine::join('chart_of_accounts as coa', 'journal_lines.account_id', '=', 'coa.id')
            ->whereIn('journal_lines.journal_entry_id', $payableEntryIds)
            ->where('coa.code', '2-1101')
            ->selectRaw('COALESCE(SUM(journal_lines.credit - journal_lines.debit), 0) as net')
            ->value('net'), 2);

        $totalCredit = (float) ($sums->total_credit ?? 0);
        $totalDebit = (float) ($sums->total_debit ?? 0);
        $outstanding = $totalCredit - $totalDebit;
        // K156: sisa di bawah 1 rupiah (pecahan PPN/diskon) dianggap lunas; jurnal lama tidak diubah.
        if ($outstanding > 0 && $outstanding < 1) {
            $outstanding = 0.0;
        }

        // Calculate paid and returned separately
        $paid = 0.0;
        $returned = 0.0;

        if ($paymentEntryIds->isNotEmpty()) {
            $paidSums = JournalLine::join('journal_entries as je', 'journal_lines.journal_entry_id', '=', 'je.id')
                ->join('chart_of_accounts as coa', 'journal_lines.account_id', '=', 'coa.id')
                ->whereIn('je.id', $paymentEntryIds)
                ->where('coa.code', '2-1101')
                ->sum('journal_lines.debit');
            $paid = (float) $paidSums;
        }

        if ($returnEntryIds->isNotEmpty()) {
            $returnSums = JournalLine::join('journal_entries as je', 'journal_lines.journal_entry_id', '=', 'je.id')
                ->join('chart_of_accounts as coa', 'journal_lines.account_id', '=', 'coa.id')
                ->whereIn('je.id', $returnEntryIds)
                ->where('coa.code', '2-1101')
                ->sum('journal_lines.debit');
            $returned = (float) $returnSums;
        }

        $payments = SupplierPayment::where('goods_receiving_id', $receiving->id)
            ->orderBy('paid_at', 'desc')
            ->get()
            ->map(fn($p) => [
                'id'        => $p->id,
                'amount'      => (float) $p->amount,
                'paid_at'     => $p->paid_at?->format('d/m/Y'),
                'account_code'=> $p->account_code,
                'notes'       => $p->notes,
            ]);

        return [
            'receiving_id' => $receiving->id,
            'total_payable'=> $payable,
            'paid'         => $paid,
            'returned'     => $returned,
            'outstanding'  => $outstanding,
            'payments'     => $payments,
        ];
    }

    /** Pesan 422 bila total bon sudah lebih kecil dari yang dibayar/diretur (Ubah Bon dan Koreksi); null = aman. */
    public function shortfallMessage(GoodsReceiving $receiving, ?array $os = null): ?string
    {
        $os ??= $this->outstandingFor($receiving);
        if ((float) $os['outstanding'] >= -0.01) {
            return null;
        }

        return 'Total baru (Rp ' . number_format((float) $receiving->total_akhir, 0, ',', '.') . ') lebih kecil dari yang sudah dibayar/diretur (Rp '
            . number_format((float) $os['paid'] + (float) $os['returned'], 0, ',', '.') . ').';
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