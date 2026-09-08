<?php

namespace App\Services;

use App\Models\GoodsReceiving;
use App\Models\JournalEntry;
use App\Exceptions\JournalException;
use Illuminate\Support\Facades\DB;

/**
 * Menghubungkan penerimaan barang (GoodsReceiving) ke jurnal akuntansi.
 *
 * Jurnal utama (PSAK 214):
 *   Dr  1-2010 PERSEDIAAN BARANG  Σ (qty × unit_cost) = total_price - pot_faktur + biaya_lain
 *   Dr  1-1410 PPN MASUKAN        pajak_nominal (hanya bila > 0)
 *       Cr  2-1101 HUTANG USAHA    total_akhir = Σ (qty × unit_cost) + pajak_nominal
 *
 * Biaya perolehan persediaan (unit_cost) sudah disimpan di stock_batches secara
 * proporsional dari pot_faktur dan biaya_lain. purchase_price tetap harga faktur
 * mentah per unit untuk tampilan.
 *
 * PPN tidak masuk kos persediaan — ia aset pajak tersendiri (1-1410).
 */
class GoodsReceivingJournalService
{
    protected JournalService $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /**
     * Buat jurnal untuk penerimaan barang yang sudah disimpan.
     *
     * @throws JournalException Jika journal gagal (total tidak seimbang, duplikat, dll).
     */
    public function createForReceiving(GoodsReceiving $receiving): ?JournalEntry
    {
        // Total persediaan = Σ (qty × unit_cost) dari stock_batches
        // unit_cost sudah termasuk alokasi pot_faktur/biaya_lain
        $totalPersediaan = (float) $receiving->stockBatches()->sum(
            DB::raw('quantity_remaining * unit_cost')
        );

        // Kalau tidak ada data stock_batches, gunakan formula manual
        if ($totalPersediaan == 0) {
            $totalItems = (float) $receiving->items()->sum('total_price');
            $potFaktur = (float) ($receiving->pot_faktur ?? 0);
            $biayaLain = (float) ($receiving->biaya_lain ?? 0);
            $totalPersediaan = $totalItems - $potFaktur + $biayaLain;
        }

        $pajakNominal = (float) ($receiving->pajak_nominal ?? 0);

        // Sumber kebenaran tunggal agar jurnal selalu seimbang (PSAK 214):
        // total_akhir = Σ (qty × unit_cost) + pajak_nominal.
        // unit_cost sudah termasuk alokasi pot_faktur/biaya_lain;
        // debit pakai persediaan, kredit pakai persediaan + pajak supaya selalu seimbang.
        $totalUtang = $totalPersediaan + $pajakNominal;

        $entry = [
            'entity_id'       => $receiving->entity_id,
            'reference_type'  => GoodsReceiving::class,
            'reference_id'    => $receiving->id,
            'entry_date'      => $receiving->received_date
                ? $receiving->received_date->format('Y-m-d')
                : $receiving->created_at->format('Y-m-d'),
            'posting_period'  => $receiving->received_date
                ? $receiving->received_date->format('Y-m')
                : $receiving->created_at->format('Y-m'),
            'description'     => 'Penerimaan barang ' . $this->receiptNumber($receiving),
            'created_by'      => $this->resolveCreatedBy($receiving),
        ];

        $lines = [];
        $i = 1;

        // Dr: Persediaan Barang = Σ (qty × unit_cost)
        if ($totalPersediaan > 0) {
            $lines[] = $this->dLine('1-2010', $totalPersediaan,
                'Persediaan barang masuk ' . $this->receiptNumber($receiving), $i++);
        }

        // Dr: PPN Masukan = pajak_nominal (hanya bila > 0)
        if ($pajakNominal > 0) {
            $lines[] = $this->dLine('1-1410', $pajakNominal,
                'PPN masukan ' . $this->receiptNumber($receiving), $i++);
        }

        // Cr: Utang Usaha = total_akhir (persediaan + pajak). Lewati bila nol
        // supaya tidak menghasilkan baris debit=0 & credit=0.
        if ($totalUtang > 0) {
            $lines[] = $this->cLine('2-1101', $totalUtang,
                'Utang usaha ' . $this->receiptNumber($receiving), $i++);
        }

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * Buat jurnal pembalik untuk penerimaan yang dibatalkan.
     * Merujuk pada JournalEntry asal (bukan recalculate).
     */
    public function createReverseForCanceledReceiving(GoodsReceiving $receiving): ?JournalEntry
    {
        $originalEntry = JournalEntry::where('reference_type', GoodsReceiving::class)
            ->where('reference_id', $receiving->id)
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
                'memo'       => 'Pembalik batal penerimaan ' . $this->receiptNumber($receiving),
                'sort_order' => $i++,
            ];
        }

        $postedAt = $receiving->updated_at;

        $entry = [
            'entity_id'       => $receiving->entity_id,
            'reference_type'  => JournalEntry::class,
            'reference_id'    => $originalEntry->id,
            'entry_date'      => $postedAt->format('Y-m-d'),
            'posting_period'  => $postedAt->format('Y-m'),
            'description'     => 'Batal penerimaan ' . $this->receiptNumber($receiving),
            'created_by'      => $this->resolveCreatedBy($receiving),
        ];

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

    protected function receiptNumber(GoodsReceiving $receiving): string
    {
        return $receiving->receipt_number ?? "ID {$receiving->id}";
    }

    protected function resolveCreatedBy(GoodsReceiving $receiving): ?int
    {
        return $receiving->received_by;
    }
}