<?php

namespace App\Console\Commands;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\SalesReturn as ReturnDocument;
use App\Services\JournalService;
use App\Services\SaleReturnService;
use Illuminate\Console\Command;

/**
 * Command: returns:repair-journal
 *
 * Post koreksi jurnal untuk retur penjualan yang diskon bug (F1-A1).
 * Bug: SaleController::store menyimpan discount_amount rupiah namun
 * discount_type 'percentage', sehingga SaleReturnService menginterpretasikan
 * nilai rupiah sebagai persen → net unit price negatif → tidak ada baris
 * 4-1600, 2-4110, kas (hanya baris dengan value > 0 yang ditambahkan).
 *
 * Untuk setiap SalesReturn yang punya journal entry (reference_type=SalesReturn)
 * TANPA baris 4-1600 (RETUR JUAL) dan nilai penjualan yang diretur > 0 →
 * buat jurnal koreksi terpisah.
 *
 * Jurnal koreksi:
 *   Dr 4-1600 RETUR JUAL            = net sales value
 *   Dr 2-4110 PPN KELUAR (jika ada) = tax
 *       Cr  Kas/Piutang             = cash refunded
 *
 * Idempotent: cek ada tidaknya jurnal koreksi dengan reference_type=JournalEntry
 * dan reference_id = ID jurnal asli.
 */
class RepairSaleReturnJournalCommand extends Command
{
    protected $signature = 'returns:repair-journal {--dry-run : Cetak daftar jurnal tanpa menulis}';

    protected $description = 'Perbaiki jurnal koreksi untuk retur penjualan yang diskon bug';

    protected SaleReturnService $returnService;
    protected JournalService $journalService;

    public function __construct(SaleReturnService $returnService, JournalService $journalService)
    {
        parent::__construct();
        $this->returnService = $returnService;
        $this->journalService = $journalService;
    }

    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');

        $returns = $this->findReturnsWithMissingRevenue();

        if ($returns->isEmpty()) {
            $this->info('Tidak ada retur yang memerlukan koreksi jurnal.');
            if (!$isDryRun) {
                $this->info('Tidak ada jurnal yang ditulis.');
            }
            return Command::SUCCESS;
        }

        $corrections = $this->buildCorrections($returns);

        if ($isDryRun) {
            $this->printDryRunTable($corrections);
            return Command::SUCCESS;
        }

        return $this->createCorrectionJournals($corrections);
    }

    /**
     * Cari SalesReturn yang punya journal entry tanpa baris 4-1600
     * dan nilai penjualan yang diretur > 0.
     */
    protected function findReturnsWithMissingRevenue()
    {
        $returAccountId = ChartOfAccount::where('code', '4-1600')->value('id');

        if (!$returAccountId) {
            $this->error('Akun 4-1600 (RETUR JUAL) tidak ditemukan di chart of accounts.');
            return collect();
        }

        // Load all returns with their sale; filter in PHP.
        return ReturnDocument::with('sale')->orderBy('id')->get()->filter(function ($return) use ($returAccountId) {
            $journal = JournalEntry::where('reference_type', ReturnDocument::class)
                ->where('reference_id', $return->id)
                ->first();

            // Tidak ada journal affliate retur → di luar ruang lingkup perbaikan ini
            if (!$journal) {
                return false;
            }

            // Sudah ada baris 4-1600 → tidak butuh koreksi
            $has41600 = JournalLine::where('journal_entry_id', $journal->id)
                ->where('account_id', $returAccountId)
                ->exists();
            if ($has41600) {
                return false;
            }

            // Hitung nilai via helper SaleReturnService (no duplicate formula)
            $values = $this->returnService->calculateReturnJournalValues($return);

            return $values['salesValue'] > 0;
        })->values();
    }

    /**
     * Bangun data koreksi untuk tiap return, lewati yang sudah dikoreksi.
     *
     * @return array[{return, originalEntry, salesValue, taxValue, refundedCash, paymentMethod}]
     */
    protected function buildCorrections($returns)
    {
        $corrections = [];

        foreach ($returns as $return) {
            $originalEntry = JournalEntry::where('reference_type', ReturnDocument::class)
                ->where('reference_id', $return->id)
                ->first();

            if (!$originalEntry) {
                continue;
            }

            // Idempotent: skip jika koreksi sudah ada
            $hasCorrection = JournalEntry::where('reference_type', JournalEntry::class)
                ->where('reference_id', $originalEntry->id)
                ->exists();

            if ($hasCorrection) {
                $this->info("Retur {$return->id} sudah punya koreksi jurnal, skip.");
                continue;
            }

            $values = $this->returnService->calculateReturnJournalValues($return);

            $corrections[] = [
                'return' => $return,
                'originalEntry' => $originalEntry,
                'salesValue' => $values['salesValue'],
                'taxValue' => $values['taxValue'],
                'refundedCash' => $values['refundedCash'],
                'paymentMethod' => $values['paymentMethod'],
            ];
        }

        return $corrections;
    }

    /**
     * Mapping payment_method → akun kas/piutang (sama seperti SaleReturnService).
     */
    protected function resolveRefundAccount(string $paymentMethod): string
    {
        return match ($paymentMethod) {
            'cash' => '1-1110',    // Kas Kecil
            'debit' => '1-1120',   // Bank BCA
            'kredit' => '1-1220',  // Piutang Kartu Kredit
            'qris' => '1-1120',    // K56: QRIS lewat EDC -> Bank
            default => '1-1110',
        };
    }

    /**
     * Buat jurnal koreksi per return.
     */
    protected function createCorrectionJournals(array $corrections): int
    {
        $successCount = 0;
        $failCount = 0;

        foreach ($corrections as $data) {
            $return = $data['return'];
            $salesValue = $data['salesValue'];
            $taxValue = $data['taxValue'];
            $refundedCash = $data['refundedCash'];

            $lines = [];
            $i = 1;

            // Dr 4-1600 RETUR JUAL
            $lines[] = [
                'account_code' => '4-1600',
                'debit' => $salesValue,
                'credit' => 0,
                'memo' => "Koreksi jurnal retur #{$return->id}",
                'sort_order' => $i++,
            ];

            // Dr 2-4110 PPN KELUAR
            if ($taxValue > 0) {
                $lines[] = [
                    'account_code' => '2-4110',
                    'debit' => $taxValue,
                    'credit' => 0,
                    'memo' => "PPN koreksi retur #{$return->id}",
                    'sort_order' => $i++,
                ];
            }

            // Cr Kas/Piutang
            $kasAccount = $this->resolveRefundAccount($data['paymentMethod']);
            $lines[] = [
                'account_code' => $kasAccount,
                'debit' => 0,
                'credit' => $refundedCash,
                'memo' => "Refund koreksi retur #{$return->id}",
                'sort_order' => $i++,
            ];

            $originalEntry = $data['originalEntry'];

            $entry = [
                'reference_type' => JournalEntry::class,
                'reference_id' => $originalEntry->id,
                'entry_date' => now()->format('Y-m-d'),
                'posting_period' => now()->format('Y-m'),
                'description' => "Koreksi jurnal retur #{$return->id}",
                'created_by' => $originalEntry->created_by ?? null,
            ];

            try {
                $this->journalService->createEntry($entry, $lines);
                $successCount++;
                $this->info("✓ Jurnal koreksi retur #{$return->id} dibuat.");
            } catch (\Exception $e) {
                $failCount++;
                $this->error("✗ Gagal jurnal koreksi retur #{$return->id}: {$e->getMessage()}");
            }
        }

        if ($successCount > 0) {
            $this->info("✓ Berhasil: {$successCount} jurnal koreksi diterbitkan.");
        }
        if ($failCount > 0) {
            $this->warn("Catatan: {$failCount} koreksi gagal.");
        }

        // SUCCESS bila tidak ada failure (termasuk saat tidak ada yang perlu dikoreksi)
        return $failCount > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Cetak dry-run output sebagai tabel daftar jurnal koreksi.
     */
    protected function printDryRunTable(array $corrections): void
    {
        if (empty($corrections)) {
            $this->info('DRY RUN — tidak ada retur yang memerlukan koreksi.');
            return;
        }

        $this->info('DRY RUN — daftar jurnal koreksi yang akan dibuat:');
        $this->newLine();

        $rows = [];
        $totalDr41600 = 0;
        $totalDr24110 = 0;
        $totalCrKas = 0;

        foreach ($corrections as $data) {
            $return = $data['return'];
            $rows[] = [
                'retur_id' => $return->id,
                'invoice' => $return->sale?->invoice_number ?? '-',
                '4-1600 (Dr)' => 'Rp ' . number_format($data['salesValue'], 2),
                '2-4110 (Dr)' => $data['taxValue'] > 0 ? 'Rp ' . number_format($data['taxValue'], 2) : '-',
                'Kas/Piutang (Cr)' => 'Rp ' . number_format($data['refundedCash'], 2),
                'total' => 'Rp ' . number_format($data['salesValue'] + $data['taxValue'], 2),
            ];
            $totalDr41600 += $data['salesValue'];
            $totalDr24110 += $data['taxValue'];
            $totalCrKas += $data['refundedCash'];
        }

        $headers = ['RETUR_ID', 'INVOICE', '4-1600', '2-4110', 'KAS/PIUTANG', 'TOTAL'];
        $this->table($headers, $rows);

        $this->newLine();
        $this->line('Total debit 4-1600:  ' . 'Rp ' . number_format($totalDr41600, 2));
        $this->line('Total debit 2-4110:  ' . 'Rp ' . number_format($totalDr24110, 2));
        $this->line('Total credit kas:    ' . 'Rp ' . number_format($totalCrKas, 2));
        $this->line('Jumlah retur:        ' . count($corrections));
        $this->info('DRY RUN — tidak ada data yang ditulis.');
    }
}