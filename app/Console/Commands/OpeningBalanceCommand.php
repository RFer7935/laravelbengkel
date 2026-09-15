<?php

namespace App\Console\Commands;

use App\Exceptions\JournalException;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Services\DerivedBalanceService;
use App\Services\JournalService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Command: accounting:opening-balance
 *
 * Buat SATU jurnal penyesuaian transisi (transition adjustment) yang
 * menyeimbangkan selisih antara saldo turunan (dihitung dari tabel
 * transaksional) dan saldo buku besar (dari journal_lines), pakai akun
 * 3-9000 HISTORICAL BALANCING sebagai akun penyeimbang.
 *
 * Ini BUKAN migrasi dan BUKAN seeder — data transaksional yang dijalankan
 * sekali dan sengaja, bukan otomatis tiap deploy.
 *
 * Idempotent: entry_number tetap (JSA-TRANSISI-001). Jika sudah ada,
 * perintah berhenti dengan pesan jelas dan exit code non-nol.
 *
 * Dasar akuntansi: SAK EP / SAK EMKM, PSAK 201 (ekuitas).
 * 3-9000 adalah akun suspense temporer — HARUS dipindahkan ke 3-2000 atau
 * 3-1000 setelah diverifikasi pemilik.
 *
 * @see DerivedBalanceService  Reusable per-account derived-balance logic.
 * @see JournalService::createEntry  Enforces double-entry invariants.
 */
class OpeningBalanceCommand extends Command
{
    protected $signature = 'accounting:opening-balance
                            {--date= : Tanggal potong (Y-m-d) — saldo s.d. tanggal ini}
                            {--dry-run : Cetak tabel selisih tanpa menulis apa pun}';

    protected $description = 'Buat jurnal penyesuaian transisi (opening balance) dengan akun 3-9000 HISTORICAL BALANCING';

    /** @var string Entry number tetap untuk idempotency. */
    private const ENTRY_NUMBER = 'JSA-TRANSISI-001';

    /** @var string Reference type tetap. */
    private const REFERENCE_TYPE = 'OpeningBalance';

    /** @var int Reference id sentinel untuk uniqueness constraint. */
    private const REFERENCE_ID = 1;

    /** @var string Kode akun penyeimbang. */
    private const BALANCING_ACCOUNT_CODE = '3-9000';

    /** @var float Epsilon untuk pembulatan. */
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

        // Cek idempotency: apakah entry sudah ada?
        if (JournalEntry::where('entry_number', self::ENTRY_NUMBER)->exists()) {
            $this->error("Jurnal penyesuaian transisi sudah ada (entry_number: " . self::ENTRY_NUMBER . ").");
            $this->error("Jangan jalankan dua kali. Hapus jurnal lama atau gunakan --dry-run untuk pemeriksaan.");
            return Command::FAILURE;
        }

        // Defense-in-depth: cek reference duplicate
        if (JournalEntry::where('reference_type', self::REFERENCE_TYPE)
            ->where('reference_id', self::REFERENCE_ID)
            ->exists()) {
            $this->error("Jurnal penyesuaian transisi sudah ada untuk referensi "
                . self::REFERENCE_TYPE . " (id " . self::REFERENCE_ID . ").");
            return Command::FAILURE;
        }

        // Hitung selisih
        $service = app(DerivedBalanceService::class);
        $derivedBalances = $service->balancesToDate($dateStr);

        $accounts = ChartOfAccount::where('is_active', true)
            ->where('code', '!=', self::BALANCING_ACCOUNT_CODE)
            ->orderBy('code')
            ->get();

        $rows = [];
        $lines = [];
        $sortOrder = 1;
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($accounts as $account) {
            $derived = (float) ($derivedBalances[$account->code] ?? 0.0);

            // Saldo buku besar: SUM(debit) - SUM(credit) dari journal_lines
            // untuk akun ini, dibatasi entry_date <= $dateStr
            $bookRaw = $this->bookBalanceRaw($account->id, $dateStr);

            // Konversi ke konvensi arah normal balance (positif = normal direction)
            $book = $account->normal_balance === 'debit' ? $bookRaw : -$bookRaw;

            $diff = $derived - $book;

            if (abs($diff) < self::EPSILON) {
                continue;
            }

            $amount = round(abs($diff), 2);
            $isDebitNormal = $account->normal_balance === 'debit';

            // diff > 0: akun kurang di arah normal → tambah di arah normal
            // diff < 0: akun lebih → kurangi (arah berlawanan)
            $isDebitLine = ($diff > 0 && $isDebitNormal) || ($diff < 0 && !$isDebitNormal);

            $direction = $isDebitLine ? 'D' : 'K';

            $rows[] = [
                'code'      => $account->code,
                'name'      => $account->name,
                'derived'   => $derived,
                'book'      => $book,
                'diff'      => $diff,
                'direction' => $direction,
                'amount'    => $amount,
            ];

            // Update totals (same for both modes)
            if ($isDebitLine) {
                $totalDebit += $amount;
            } else {
                $totalCredit += $amount;
            }

            if (!$isDryRun) {
                $lines[] = $this->buildLine($account->code, $account->name, $amount, $isDebitLine, $sortOrder++);
            }
        }

        // Hitung net untuk akun penyeimbang (3-9000)
        $net = $totalDebit - $totalCredit;
        $balancingLine = null;
        if (abs($net) >= self::EPSILON) {
            $amount = round(abs($net), 2);
            $isDebit = $net < 0; // net > 0 → kredit 3-9000; net < 0 → debit 3-9000
            $balancingLine = [
                'account_code' => self::BALANCING_ACCOUNT_CODE,
                'debit'        => $isDebit ? $amount : 0,
                'credit'       => $isDebit ? 0 : $amount,
                'memo'         => 'Hisaldo penyeimbang transisi (3-9000 HISTORICAL BALANCING)',
                'direction'    => $isDebit ? 'D' : 'K',
                'amount'       => $amount,
            ];
            if ($isDebit) {
                $totalDebit += $amount;
            } else {
                $totalCredit += $amount;
            }
        }

        // Dry-run: cetak tabel, jangan tulis
        if ($isDryRun) {
            $this->printDryRunTable($rows, $balancingLine, $totalDebit, $totalCredit);
            return Command::SUCCESS;
        }

        // Real mode: buat jurnal
        if (empty($lines)) {
            $this->info('Tidak ada selisih — buku besar sudah cocok dengan saldo turunan.');
            $this->info('Tidak membuat entri jurnal.');
            return Command::SUCCESS;
        }

        if ($balancingLine !== null) {
            $lines[] = $balancingLine;
            unset($lines[count($lines) - 1]['direction'], $lines[count($lines) - 1]['amount']);
        }

        // Validasi: minimal 2 baris and seimbang
        if (count($lines) < 2) {
            $this->error('Hanya ada 1 baris — tidak dapat membuat jurnal (minimal 2 baris).');
            return Command::FAILURE;
        }

        $entry = [
            'entry_number'   => self::ENTRY_NUMBER,
            'entry_date'     => $dateStr,
            'entity_id'      => null,
            'posting_period' => $parsed->format('Y-m'),
            'reference_type' => self::REFERENCE_TYPE,
            'reference_id'   => self::REFERENCE_ID,
            'description'    => "Penyesuaian transisi pembukuan s.d. {$dateStr} "
                . "(opening balance): menyeimbangkan selisih saldo turunan vs buku besar "
                . "dengan akun 3-9000 HISTORICAL BALANCING.",
        ];

        try {
            $journalService = app(JournalService::class);
            $journalEntry = $journalService->createEntry($entry, $lines);

            $this->info("Jurnal penyesuaian transisi berhasil dibuat:");
            $this->info("  Entry number: {$journalEntry->entry_number}");
            $this->info("  Entry date:   {$dateStr}");
            $this->info("  Baris:        " . count($lines));
            $this->info("  Total debit:  " . number_format($totalDebit, 2));
            $this->info("  Total credit: " . number_format($totalCredit, 2));
            $this->info("  Referensi:    " . self::REFERENCE_TYPE . " (id " . self::REFERENCE_ID . ")");
            $this->warn("  CATATAN: Akun 3-9000 HISTORICAL BALANCING adalah akun suspense —");
            $this->warn("  harus dipindahkan ke 3-2000 LABA DITAHAN atau 3-1000 MODAL setelah diverifikasi pemilik.");

            return Command::SUCCESS;
        } catch (JournalException $e) {
            $this->error("Gagal membuat jurnal: " . $e->getMessage());
            return Command::FAILURE;
        }
    }

    /**
     * Hitung saldo buku besar mentah (SUM(debit) - SUM(credit)) dari journal_lines
     * untuk akun tertentu, dibatasi entry_date <= $dateStr.
     */
    private function bookBalanceRaw(int $accountId, string $dateStr): float
    {
        $result = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $accountId)
            ->where('journal_entries.entry_date', '<=', $dateStr)
            ->selectRaw('COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(credit), 0) as total_credit')
            ->first();

        return (float) ($result->total_debit ?? 0) - (float) ($result->total_credit ?? 0);
    }

    /**
     * Build a journal line array for JournalService::createEntry.
     */
    private function buildLine(string $code, string $name, float $amount, bool $isDebit, int $sort): array
    {
        return [
            'account_code' => $code,
            'debit'        => $isDebit ? $amount : 0,
            'credit'       => $isDebit ? 0 : $amount,
            'memo'         => "Selisih saldo awal {$code} - {$name}",
            'sort_order'   => $sort,
        ];
    }

    /**
     * Print dry-run results as a table.
     */
    private function printDryRunTable(array $rows, ?array $balancingLine, float $totalDebit, float $totalCredit): void
    {
        $tableRows = [];
        foreach ($rows as $row) {
            $tableRows[] = [
                $row['code'],
                $row['name'],
                number_format($row['derived'], 2),
                number_format($row['book'], 2),
                number_format($row['diff'], 2),
                $row['direction'],
            ];
        }

        // Tambahkan baris penyeimbang jika ada
        if ($balancingLine !== null) {
            $tableRows[] = [
                self::BALANCING_ACCOUNT_CODE,
                'HISTORICAL BALANCING (penyeimbang)',
                '0.00',
                '0.00',
                number_format($balancingLine['amount'], 2),
                $balancingLine['direction'],
            ];
        }

        $headers = ['Kode', 'Nama', 'Saldo Turunan', 'Saldo Buku', 'Selisih', 'D/K'];
        $this->table($headers, $tableRows);

        $finalNet = $totalDebit - $totalCredit;
        $this->line('');
        $this->line("Total debit:  " . number_format($totalDebit, 2));
        $this->line("Total credit: " . number_format($totalCredit, 2));
        $this->line("Net:          " . number_format($finalNet, 2));
        $this->line("Seimbang:     " . (abs($finalNet) < self::EPSILON ? 'YA ✓' : 'TIDAK ✗'));
        $this->info("DRY RUN — tidak ada data yang ditulis.");
    }
}
