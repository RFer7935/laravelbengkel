<?php

namespace App\Services;

use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Exceptions\JournalException;
use Illuminate\Support\Facades\Auth;

/**
 * Menghubungkan penerimaan barang (GoodsReceiving) ke jurnal akuntansi.
 *
  * Jurnal utama (PSAK 214):
  *   Dr  1-2010 PERSEDIAAN BARANG  total_akhir − pajak_nominal
  *   Dr  1-1410 PPN MASUKAN        pajak_nominal (hanya bila > 0)
  *       Cr  2-1101 HUTANG USAHA    total_akhir (nilai faktur — sumber kebenaran utang)
  *
  * Utang ditentukan oleh FAKTUR, bukan Σ(qty × unit_cost) yang bisa meleset karena
  * pembulatan per unit. Selisih pembulatan diserap ke persediaan (aset), bukan ke
  * utang — agar saldo 2-1101 nol saat bon dilunasi sesuai faktur. Biaya perolehan
  * (unit_cost) sudah dialokasikan ke stock_batches secara proporsional pot_faktur /
  * biaya_lain (lihat WarehouseController). purchase_price tetap harga faktur mentah.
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
        $pajakNominal = (float) ($receiving->pajak_nominal ?? 0);

        // Sumber kebenaran tunggal: nilai UTANG = faktur pemasok (total_akhir).
        // Faktur menentukan kewajiban kepada pemasok; Σ(qty × unit_cost) bisa
        // meleset akibat pembulatan per unit (lihat WarehouseController). Selisih
        // pembulatan harus diserap ASET (persediaan), bukan ke kewajiban.
        $totalUtang = (float) $receiving->total_akhir;

        // Debit persediaan = total_utang − pajak; PPN masuk aset tersendiri (1-1410).
        // K98a: bagian barang Non-Inventaris langsung jadi biaya (5-1310), bukan persediaan.
        $nonInv = $this->nonInventoryValue($receiving, $totalUtang - $pajakNominal);
        $persediaanDebit = round($totalUtang - $pajakNominal - $nonInv, 2);

        // K105a: barang sudah datang dibukukan di Tanggal Barang Datang; CBD yang masih di jalan memakai Tanggal Faktur.
        $entryDate = ($receiving->arrival_status === 'in_transit' ? $receiving->received_date : $receiving->stockDate()) ?? $receiving->created_at;

        $entry = [
            'entity_id'       => $receiving->entity_id,
            'reference_type'  => GoodsReceiving::class,
            'reference_id'    => $receiving->id,
            'entry_date'      => $entryDate->format('Y-m-d'),
            'posting_period'  => $entryDate->format('Y-m'),
            'description'     => 'Penerimaan barang ' . $this->receiptNumber($receiving),
            'created_by'      => $this->resolveCreatedBy($receiving),
        ];

        $lines = [];
        $i = 1;

        // Dr: Persediaan Barang = total_akhir − pajak_nominal (faktur minus PPN).
        // Bon CBD yang barangnya belum datang masuk ke 1-2020 (Persediaan Dalam Perjalanan).
        if ($persediaanDebit > 0) {
            $inventoryCode = $receiving->arrival_status === 'in_transit' ? '1-2020' : '1-2010';
            $lines[] = $this->dLine($inventoryCode, $persediaanDebit,
                'Persediaan barang masuk ' . $this->receiptNumber($receiving), $i++);
        }

        if ($nonInv > 0) {
            $lines[] = $this->dLine('5-1310', $nonInv,
                'Pembelian barang non-inventaris ' . $this->receiptNumber($receiving), $i++);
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
     * Barang bon CBD datang: pindahkan nilai persediaan dari 1-2020 ke 1-2010.
     * Referensi 'receiving_arrival' agar tidak bentrok dengan jurnal bon (idempoten per referensi).
     */
    public function createArrivalJournal(GoodsReceiving $receiving): ?JournalEntry
    {
        $amount = round((float) $receiving->total_akhir - (float) $receiving->pajak_nominal, 2);
        $amount = round($amount - $this->nonInventoryValue($receiving, $amount), 2); // K98a: Non-Inventaris sudah jadi biaya saat bon
        $date = $receiving->arrival_date ?? now(); // K105a

        if ($amount <= 0) {
            return null;
        }

        return $this->journalService->createEntry([
            'entity_id'      => $receiving->entity_id,
            'reference_type' => 'receiving_arrival',
            'reference_id'   => $receiving->id,
            'entry_date'     => $date->format('Y-m-d'),
            'posting_period' => $date->format('Y-m'),
            'description'    => 'Barang datang ' . $this->receiptNumber($receiving),
            'created_by'     => auth()->id(),
        ], [
            $this->dLine('1-2010', $amount, 'Persediaan barang datang ' . $this->receiptNumber($receiving), 1),
            $this->cLine('1-2020', $amount, 'Persediaan dalam perjalanan ' . $this->receiptNumber($receiving), 2),
        ]);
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

    /**
     * K92c: sebelum jurnal bon diposting ulang setelah bon diubah, batalkan efek jurnal lama
     * (jurnal penerimaan + semua jurnal koreksi item) dengan jurnal pembalik di tanggal aslinya,
     * lalu geser referensi jurnal lama (":diganti", id = id jurnalnya) supaya referensi utama bebas untuk jurnal baru
     * dan hitungan sisa utang (outstandingFor) hanya membaca jurnal terbaru. Buku tetap append-only.
     */
    public function supersedeForEdit(GoodsReceiving $receiving): void
    {
        $itemIds = GoodsReceivingItem::where('receiving_id', $receiving->id)->pluck('id');
        $entries = JournalEntry::with('lines')
            ->where(function ($q) use ($receiving, $itemIds) {
                $q->where(fn ($w) => $w->where('reference_type', GoodsReceiving::class)->where('reference_id', $receiving->id))
                  ->orWhere(fn ($w) => $w->where('reference_type', GoodsReceivingItem::class)->whereIn('reference_id', $itemIds))
                  // K92i: jurnal kedatangan CBD (1-2020 -> 1-2010) ikut dibalik; jurnal bon baru langsung ke 1-2010.
                  ->orWhere(fn ($w) => $w->where('reference_type', 'receiving_arrival')->where('reference_id', $receiving->id));
            })->get();

        foreach ($entries as $e) {
            $lines = [];
            foreach ($e->lines as $i => $l) {
                $lines[] = [
                    'account_id' => $l->account_id,
                    'debit'      => $l->credit,
                    'credit'     => $l->debit,
                    'memo'       => 'Pembalik ubah bon ' . $this->receiptNumber($receiving),
                    'sort_order' => $i + 1,
                ];
            }
            $this->journalService->createEntry([
                'entity_id'      => $e->entity_id,
                'reference_type' => JournalEntry::class,
                'reference_id'   => $e->id,
                'entry_date'     => $e->entry_date->format('Y-m-d'),
                'posting_period' => $e->posting_period,
                'description'    => 'Pembalik ubah bon masuk ' . $this->receiptNumber($receiving),
                'created_by'     => Auth::id(),
            ], $lines);
            // reference_id ikut id jurnalnya sendiri agar unik di edit berikutnya
            $e->update(['reference_type' => $e->reference_type . ':diganti', 'reference_id' => $e->id]);
        }
    }

    /** K98a: Σ(qty dasar × unit_cost) item bon yang produknya Non-Inventaris, dibatasi $max (nilai persediaan bon). */
    protected function nonInventoryValue(GoodsReceiving $receiving, float $max): float
    {
        $v = (float) GoodsReceivingItem::where('receiving_id', $receiving->id)
            ->whereIn('product_id', Product::withTrashed()->where('product_type', Product::TYPE_NON_INVENTORY)->select('id'))
            ->selectRaw('COALESCE(SUM(quantity_in_base_unit * unit_cost), 0) as v')->value('v');

        return max(0.0, min(round($v, 2), round($max, 2)));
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