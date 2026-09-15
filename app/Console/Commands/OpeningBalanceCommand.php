<?php

namespace App\Console\Commands;

use App\Exceptions\JournalException;
use App\Models\GoodsReceiving;
use App\Models\JournalEntry;
use App\Models\StockBatch;
use App\Services\JournalService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Command: accounting:opening-balance
 *
 * Jurnal untuk dokumen penerimaan barang (goods_receivings) yang belum
 * berjurnal, sampai tanggal tertentu. Setiap dokumen dijurnal secara
 * individu dengan reference_type=GoodsReceiving::class.
 *
 * Pendekatan baru: jurnal per dokumen, bukan selisih saldo per akun.
 * Ini menghindari cacat DerivedBalanceService (tidak ada kasus 4-1600 RETUR JUAL,
 * tidak mengenal tanggal, total_akhir=0 pada dokumen lama).
 *
 * Dua jenis GR:
 * 1. TANPA baris item (stock awal bawaan sistem): Dr 1-2010 / Cr 3-9000
 *    Nilai = Σ stock_batches(quantity_received × COALESCE(unit_cost, purchase_price))
 * 2. ADA baris item (pembelian nyata): Dr 1-2010 (+1-1410 bila pajak) / Cr 2-1101
 *    Nilai = total_akhir jika >0, else Σ items.total_price
 *
 * Idempotent per dokumen via reference_type=GoodsReceiving, reference_id=gr.id.
 * Akun 3-9000 HISTORICAL BALANCING adalah akun suspense — harus dipindah
 * ke 3-2000 LABA DITAHAN atau 3-1000 MODAL setelah verifikasi pemilik.
 *
 * Dasar akuntansi: SAK EP / SAK EMKM, PSAK 201 (ekuitas).
 *
 * @see JournalService::createEntry  Enforces double-entry invariants.
 */
class OpeningBalanceCommand extends Command
{
    protected $signature = 'accounting:opening-balance
                           {--date= : Tanggal potong (Y-m-d) — proses GR diterima s.d. tanggal ini}
                           {--dry-run : Cetak daftar dokumen tanpa menulis apa pun}';

    protected $description = 'Jurnal GR yang belum berjurnal s.d. tanggal tertentu (opening balance)';

    /** @var string Format entry number per dokumen */
    private const ENTRY_FORMAT = 'JSA-GR-{receipt}';

    /** @var string Kode akun */
    private const ACCOUNT_PERSEDIAAN = '1-2010';
    private const ACCOUNT_PPN_MASUKAN = '1-1410';
    private const ACCOUNT_HUTANG_USAHA = '2-1101';
    private const ACCOUNT_BALANCING = '3-9000';

    /** @var float Epsilon untuk pembulatan */
    private const EPSILON = 0.01;

    public function handle(): int
    {
        $date = $this->option('date');
        if (!$date) {
            $this->error('Opsi --date wajib. Contoh: --date=2026-09-15');
            return Command::FAILURE;
        }

        $parsed = Carbon::parse($date);
        $dateStr = $parsed->format('Y-m-d');
        $isDryRun = (bool) $this->option('dry-run');

        // Cari GR yang belum berjurnal, diterima s.d. --date
        $receivings = $this->findUnjournaledGoodsReceptions($dateStr);

        if ($receivings->isEmpty()) {
            $this->info("Tidak ada penerimaan barang yang belum berjurnal s.d. {$dateStr}.");
            if (!$isDryRun) {
                $this->info("Tidak membuat entri jurnal.");
            }
            return Command::SUCCESS;
        }

        $entriesToCreate = [];

        foreach ($receivings as $gr) {
            $journalData = $this->buildJournalForGoodsReceiving($gr);

            if ($journalData === null) {
                // GR tidak valid untuk jurnal (should not happen)
                continue;
            }

            $entriesToCreate[] = [
                'receiving' => $gr,
                'lines' => $journalData['lines'],
                'type' => $journalData['type'],
                'value' => $journalData['value'],
                'contra_account' => $journalData['contra_account'],
                'total_debit' => $journalData['total_debit'],
                'total_credit' => $journalData['total_credit'],
            ];
        }

        // Dry-run: cetak daftar dokumen
        if ($isDryRun) {
            $this->printDryRunTable($entriesToCreate);
            return Command::SUCCESS;
        }

        // Real mode: buat jurnal per GR
        return $this->createJournals($entriesToCreate, $dateStr, $parsed);
    }

    /**
     * Cari GR yang belum berjurnal (reference_type=GoodsReceiving tidak ada di journal_entries)
     */
    protected function findUnjournaledGoodsReceptions(string $dateStr)
    {
        return GoodsReceiving::where('received_date', '<=', $dateStr)
            ->whereDoesntHave('journalEntries', fn($q) =>
                $q->where('reference_type', GoodsReceiving::class)
            )
            ->with(['items', 'stockBatches', 'supplier', 'warehouse'])
            ->orderBy('received_date')
            ->get();
    }

    /**
     * Bangun data jurnal untuk satu GR.
     *
     * @return array|null ['lines' => [...], 'type' => 'stock_awal'|'pembelian', 'value' => float, 'is_balance' => bool]
     */
    protected function buildJournalForGoodsReceiving(GoodsReceiving $gr): ?array
    {
        $hasItems = $gr->items()->exists();

        if (!$hasItems) {
            // Stock awal bawaan sistem: Dr 1-2010 / Cr 3-9000
            return $this->buildStockInitialJournal($gr);
        }

        // Pembelian nyata: Dr 1-2010 (+1-1410 bila ada PPN) / Cr 2-1101
        return $this->buildPurchaseJournal($gr);
    }

    /**
     * Stock awal: nilai dr dari stock_batches, bukan dari items.
     */
    protected function buildStockInitialJournal(GoodsReceiving $gr): ?array
    {
        $value = (float) $gr->stockBatches()->sum(
            DB::raw('quantity_received * COALESCE(unit_cost, purchase_price)')
        );

        if ($value <= 0) {
            // Tidak ada stok yang valid
            return null;
        }

        $lines = [
            [
                'account_code' => self::ACCOUNT_PERSEDIAAN,
                'debit' => $value,
                'credit' => 0,
                'memo' => "Persediaan awal (stock bawaan) GR {$gr->receipt_number}",
                'sort_order' => 1,
            ],
            [
                'account_code' => self::ACCOUNT_BALANCING,
                'debit' => 0,
                'credit' => $value,
                'memo' => "Stok awal bawaan system GR {$gr->receipt_number}",
                'sort_order' => 2,
            ],
        ];

        return [
            'lines' => $lines,
            'type' => 'stock_awal',
            'value' => $value,
            'contra_account' => self::ACCOUNT_BALANCING,
            'total_debit' => $value,
            'total_credit' => $value,
        ];
    }

    /**
     * Pembelian nyata: nilai dr dari total_akhir atau items total_price.
     */
    protected function buildPurchaseJournal(GoodsReceiving $gr): ?array
    {
        // Nilai utang: total_akhir jika > 0, selain itu Σ items.total_price
        $totalAkhir = (float) $gr->total_akhir;
        $totalItemsPrice = (float) $gr->items()->sum('total_price');

        $value = $totalAkhir > self::EPSILON ? $totalAkhir : $totalItemsPrice;

        if ($value <= 0) {
            return null;
        }

        $pajakNominal = (float) $gr->pajak_nominal;
        $persediaanDebit = $value - $pajakNominal;
        $lines = [];
        $sort = 1;

        // Dr 1-2010 Persediaan Barang
        if ($persediaanDebit > self::EPSILON) {
            $lines[] = [
                'account_code' => self::ACCOUNT_PERSEDIAAN,
                'debit' => $persediaanDebit,
                'credit' => 0,
                'memo' => "Persediaan GR {$gr->receipt_number}",
                'sort_order' => $sort++,
            ];
        }

        // Dr 1-1410 PPN Masukan
        if ($pajakNominal > self::EPSILON) {
            $lines[] = [
                'account_code' => self::ACCOUNT_PPN_MASUKAN,
                'debit' => $pajakNominal,
                'credit' => 0,
                'memo' => "PPN masukan GR {$gr->receipt_number}",
                'sort_order' => $sort++,
            ];
        }

        // Cr 2-1101 Hutang Usaha
        $lines[] = [
            'account_code' => self::ACCOUNT_HUTANG_USAHA,
            'debit' => 0,
            'credit' => $value,
            'memo' => "Hutang usaha GR {$gr->receipt_number}",
            'sort_order' => $sort,
        ];

        return [
            'lines' => $lines,
            'type' => 'pembelian',
            'value' => $value,
            'contra_account' => self::ACCOUNT_HUTANG_USAHA,
            'total_debit' => $persediaanDebit + $pajakNominal,
            'total_credit' => $value,
        ];
    }

    /**
     * Buat journal entries untuk semua GR yang ditemukan.
     */
    protected function createJournals(array $entries, string $dateStr, Carbon $parsed): int
    {
        $journalService = app(JournalService::class);
        $successCount = 0;

        foreach ($entries as $entryData) {
            $gr = $entryData['receiving'];
            $lines = $entryData['lines'];

            $entryNumber = $this->formatEntryNumber($gr->receipt_number);

            $entry = [
                'entry_number' => $entryNumber,
                'entry_date' => $dateStr,
                'entity_id' => $gr->entity_id,
                'posting_period' => $parsed->format('Y-m'),
                'reference_type' => GoodsReceiving::class,
                'reference_id' => $gr->id,
                'description' => "Penerimaan barang GR {$gr->receipt_number}",
                'created_by' => $gr->received_by,
            ];

            try {
                $journalEntry = $journalService->createEntry($entry, $lines);
                $successCount++;

                $this->info("✓ Jurnal GR {$gr->receipt_number} dibuat: entry {$entryNumber}");
            } catch (JournalException $e) {
                $this->error("✗ Gagal jurnal GR {$gr->receipt_number}: {$e->getMessage()}");
                return Command::FAILURE;
            }
        }

        $this->info("✓ Berhasil: {$successCount} jurnal diterbitkan.");

        if ($successCount < count($entries)) {
            $this->warn("Catatan: Beberapa GR mungkin sudah berjurnal atau tidak valid.");
        }

        return Command::SUCCESS;
    }

    /**
     * Format entry number unik per dokumen
     */
    protected function formatEntryNumber(string $receiptNumber): string
    {
        // Sanitize receipt number for use in entry_number
        $clean = preg_replace('/[^A-Za-z0-9\-]/', '_', $receiptNumber);
        return 'JSA-GR-' . $clean;
    }

    /**
     * Cetak dry-run output sebagai tabel daftar dokumen
     */
    protected function printDryRunTable(array $entries): void
    {
        if (empty($entries)) {
            $this->info('DRY RUN — tidak ada penerimaan yang belum berjurnal.');
            return;
        }

        $this->info('DRY RUN — daftar dokumen yang akan dijurnal:');
        $this->newLine();

        $tableRows = [];
        foreach ($entries as $entryData) {
            $gr = $entryData['receiving'];
            $typeLabel = $entryData['type'] === 'stock_awal' ? 'Stok Awal' : 'Pembelian';

            $tableRows[] = [
                $gr->receipt_number,
                $gr->received_date->format('Y-m-d'),
                $typeLabel,
                'Rp ' . number_format($entryData['value'], 2),
                $entryData['contra_account'],
            ];
        }

        $headers = ['NOMOR_BON', 'TANGGAL', 'JENIS', 'NILAI', 'AKUN LAWAN'];
        $this->table($headers, $tableRows);

        $totalDebit = array_sum(array_column($entries, 'total_debit'));
        $totalCredit = array_sum(array_column($entries, 'total_credit'));

        $this->newLine();
        $this->line('Total debit:  ' . number_format($totalDebit, 2));
        $this->line('Total credit: ' . number_format($totalCredit, 2));
        $this->line('Jumlah GR:    ' . count($entries));
        $this->info('DRY RUN — tidak ada data yang ditulis.');
    }
}