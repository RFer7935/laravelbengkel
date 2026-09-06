<?php

namespace App\Services;

use App\Models\GoodsReceiving;
use App\Models\JournalEntry;
use App\Exceptions\JournalException;

/**
 * Menghubungkan penerimaan barang (GoodsReceiving) ke jurnal akuntansi.
 *
 * Jurnal utama (sesuai brief):
 *   Dr  Persediaan Barang (1-2010)   Σ total_price (harga bersih setelah diskon)
 *   Dr  PPN Masukan (1-1410)         pajak_nominal (hanya bila > 0)
 *       Cr  Utang Usaha (2-1101)      total_akhir = Σ total_price - pot_faktur + biaya_lain + pajak_nominal
 *
 * Catatan:
 * - biaya_lain tidak dijurnal terpisah; termasuk dalam total_akhir Hutang Usaha.
 *   Diperlukan kolom footer yang benar-benar difungsikan untuk membagi ke akun tersendiri.
 * - pajak_nominal = 0 hari ini; baris PPN tidak dibuat. Namun kode akun tetap ditulis
 *   agar otomatis jurnal bila nilai tertambah di masa depan.
 * - unit_cost (harga pokok setelah diskon) disimpan di stock_batches, bukan purchase_price.
 *   purchase_price tetap harga faktur/kotor untuk tampilan.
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
        // Σ total_price per item = nilai barang yang masuk (setelah diskon per item)
        $totalItems = (float) $receiving->items()->sum('total_price');
        $potFaktur  = (float) ($receiving->pot_faktur ?? 0);
        $pajakNominal = (float) ($receiving->pajak_nominal ?? 0);
        $biayaLain   = (float) ($receiving->biaya_lain ?? 0);

        // Total yang terutang: Σ total_price - pot_faktur + biaya_lain + pajak_nominal
        $totalUtang = $totalItems - $potFaktur + $biayaLain + $pajakNominal;

        // Gunakan total_akhir jika ada, atau hitung dari komponen
        $utiAmount = $totalUtang;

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

        // Dr: Persediaan Barang = Σ total_price
        if ($totalItems > 0) {
            $lines[] = $this->dLine('1-2010', $totalItems,
                'Persediaan barang masuk ' . $this->receiptNumber($receiving), $i++);
        }

        // Dr: PPN Masukan = pajak_nominal (hanya bila > 0, tetapi kode tetap ditulis)
        // Ponytail: dibiarkan 0 hari ini, tapi kode akun ditulis untuk scaling di masa depan
        if ($pajakNominal > 0) {
            $lines[] = $this->dLine('1-1410', $pajakNominal,
                'PPN masukan ' . $this->receiptNumber($receiving), $i++);
        }

        // Cr: Utang Usaha = total_akhir
        $lines[] = $this->cLine('2-1101', $utiAmount,
            'Utang usaha ' . $this->receiptNumber($receiving), $i++);

        // Cr: Potongan Beli = pot_faktur (jika ada, menjadi kredit kontra PPN/HW)
        // Ponytail: belum diperlukan karena pot_faktur hanya mempengaruhi utang,
        // tidak perlu akun khusus. Jika diperlukan, tambahkan akun 5-199X01.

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