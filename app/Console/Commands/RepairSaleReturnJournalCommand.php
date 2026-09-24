<?php

namespace App\Console\Commands;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\SalesReturn as ReturnDocument;
use App\Services\SaleReturnService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Command: returns:repair-journal
 *
 * Post koreksi jurnal untuk retur penjualan yang diskonitem bug (F1-A1).
 * Bug: SaleController::store menyimpan discount_amount rupiah namun discount_type
 * 'percentage', sehingga SaleReturnService menginterpretasikan nilai rupiah
 * sebagai persen → net unit price negatif → tidak ada baris 4-1600, 2-4110, kas.
 *
 * Untuk setiap SalesReturn:
 * - Jika journal entry-nya TIDAK punya baris 4-1600 (RETUR JUAL) TAPI
 *   nilai penjualan yang diretur > 0 → buat jurnal koreksi terpisah.
 *
 * Jurnal koreksi:
 *   Dr 4-1600 RETUR JUAL          = nilai penjualan (net)
 *   Dr 2-4110 PPN KELUAR (jika ada)
 *       Cr  Kas/Piutang           = uang yang dikembalikan
 *
 * Idempotent: cek ada tidaknya jurnal koreksi dengan reference_type=JournalEntry
 * dan reference_id = ID jurnal asli.
 */
class RepairSaleReturnJournalCommand extends Command
{
    protected $signature = 'returns:repair-journal {--dry-run : Cetak daftar jurnal tanpa menulis}';

    protected $description = 'Perbaiki jurnal koreksi untuk retur penjualan yang diskon bug';

    protected SaleReturnService $returnService;

    public function __construct(SaleReturnService $returnService)
    {
        parent::__construct();
        $this->returnService = $returnService;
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

        // Real mode: create correction journals
        return $this->createCorrectionJournals($corrections);
    }

    /**
     * Cari SalesReturn yang:
     * - Punya journal entry (reference_type=SalesReturn)
     * - Journal tidak punya baris 4-1600
     * - Nilai penjualan yang diretur > 0
     */
    protected function findReturnsWithMissingRevenue()
    {
        return ReturnDocument::with('sale')
            ->whereHas('journalEntries', fn($q) =>
                $q->where('reference_type', ReturnDocument::class)
            )
            ->get()
            ->filter(function ($return) {
                // Cek ada tidaknya baris 4-1600 di journal
                $has41600 = JournalLine::where('journal_entry_id', function ($q) use ($return) {
                    $q->select('id')
                        ->from('journal_entries')
                        ->where('reference_type', ReturnDocument::class)
                        ->where('reference_id', $return->id);
                })
                    ->exists();

                if ($has41600) {
                    return false;
                }

                // Hitung nilai penjualan via helper SaleReturnService
                $values = $this->returnService->calculateReturnJournalValues($return);

                return $values['salesValue'] > 0;
            })
            ->values();
    }

    /**
     * Bangun data koreksi untuk tiap return.
     *
     * @return array[{return, originalEntry, salesValue, taxValue, refundedCash, paymentMethod}]
     */
    protected function buildCorrections($returns)
    {
        $corrections = [];

        foreach ($returns as $return) {
            // Cek sudah ada koreksi (idempotent)
            $originalEntry = JournalEntry::where('reference_type', ReturnDocument::class)
                ->where('reference_id', $return->id)
                ->first();

            if (!$originalEntry) {
                continue;
            }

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
            'qris' => '1-1110',    // Default ke Kas
            default => '1-1110',
        };
    }

    /**
     * Buat jurnal koreksi.
     */
    protected function createCorrectionJournals(array $corrections): int
    {
        $successCount = 0;
        $journalService = app(\App\Services\JournalService::class);

        foreach ($corrections as $data) {
            $return = $data['return'];
            $salesValue = $data['salesValue'];
            $taxValue = $data['taxValue'];
            $refundedCash = $data['refundedCash'];
            $paymentMethod = $data['paymentMethod'];

            $lines = [];
            $i = 1;

            // Dr 4-1600 RETUR JUAL
            $lines[] = [
                'account_code' => '4-1600',
                'debit' => $salesValue,
                'credit' => 0,
                'memo' => "Koreksi jurnal retur #" . $return->id,
                'sort_order' => $i++,
            ];

            // Dr 2-4110 PPN KELUAR
            if ($taxValue > 0) {
                $lines[] = [
                    'account_code' => '2-4110',
                    'debit' => $taxValue,
                    'credit' => 0,
                    'memo' => "PPN koreksi retur #" . $return->id,
                    'sort_order' => $i++,
                ];
            }

            // Cr Kas/Piutang
            $kasAccount = $this->resolveRefundAccount($paymentMethod);
            $lines[] = [
                'account_code' => $kasAccount,
                'debit' => 0,
                'credit' => $refundedCash,
                'memo' => "Refund koreksi retur #" . $return->id,
                'sort_order' => $i++,
            ];

            // HPP lines from original already posted; koreksi hanya 4-1600/2-4110/cash

            $entry = [
                'reference_type' => JournalEntry::class,
                'reference_id' => $data['originalEntry']->id, // link to original return journal
                'entry_date' => now()->format('Y-m-d'),
                'posting_period' => now()->format('Y-m'),
                'description' => "Koreksi jurnal retur #" . $return->id,
                'created_by' => $data['originalEntry']->created_by ?? null,
            ];

            try {
                $journalService->createEntry($entry, $lines);
                $successCount++;
                $this->info("✓ Jurnal koreksi retur #{$return->id} dibuat.");
            } catch (\Exception $e) {
                $this->error("✗ Gagal jurnal koreksi retur #{$return->id}: {$e->getMessage()}");
            }
        }

        if ($successCount < count($corrections)) {
            $this->warn("Catatan: Beberapa koreksi mungkin gagal atau sudah ada.");
        }

        $this->info("✓ Berhasil: {$successCount} jurnal koreksi diterbitkan.");

        return $successCount > 0 ? Command::SUCCESS : Command::FAILURE;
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