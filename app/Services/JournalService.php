<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Exceptions\JournalException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class JournalService
{
    /**
     * Cari akun berdasarkan KODE.
     *
     * Pencarian mengacu pada akun tingkat perusahaan (entity_id = NULL)
     * sebagai jalur utama. Bila entityId diberikan dan akun dengan entity
     * yang sama ada, gunakan itu dulu (backward compat).
     *
     * @param  string      $code
     * @param  int|null    $entityId  Opsional; null berarti cuma cari company-level.
     */
    public function findAccount(string $code, ?int $entityId = null): ?ChartOfAccount
    {
        // Prefer entity-specific account if entityId is provided
        if ($entityId !== null) {
            $account = ChartOfAccount::where('code', $code)
                ->where('entity_id', $entityId)
                ->first();

            if ($account) {
                return $account;
            }
        }

        // Fallback (primary path): company-level account (entity_id = null)
        return ChartOfAccount::where('code', $code)
            ->whereNull('entity_id')
            ->first();
    }

    /**
     * Buat satu jurnal (header + baris) sambil menegakkan seluruh invarian.
     *
     * @param  array  $entry  Data header: entity_id (opsional, warehouse transaksi), entry_date, posting_period,
     *                        reference_type?, reference_id?, description?,
     *                        created_by?, posted_at?, entry_number?.
     * @param  array  $lines  Array baris; tiap baris butuh account_code ATAU
     *                        account_id, debit, credit, memo?, sort_order?.
     * @return JournalEntry
     *
     * @throws JournalException saat invarian dilanggar;
     *         baik dari pre-check maupun dari unique constraint violation.
     */
    public function createEntry(array $entry, array $lines): JournalEntry
    {
        $entityId      = isset($entry['entity_id']) ? (int) $entry['entity_id'] : null;
        $referenceType = $entry['reference_type'] ?? null;
        $referenceId   = $entry['reference_id'] ?? null;

        // K97a: tahun buku yang sudah ditutup tidak boleh diposting/diubah.
        \App\Models\ClosedPeriod::assertOpen($entry['entry_date'] ?? null);

        // Invarian 4 (pre-check): idempoten per referensi — fast path untuk
        // mendeteksi duplicate sebelum attempt write; memberi pesan domain jelas.
        if (! empty($referenceType) && $referenceId !== null) {
            $dupe = JournalEntry::where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->exists();
            if ($dupe) {
                throw new JournalException(
                    "Jurnal sudah ada untuk referensi {$referenceType} (id {$referenceId})."
                );
            }
        }

        // Invarian 3: minimal dua baris.
        if (count($lines) < 2) {
            throw new JournalException('Jurnal harus memiliki minimal dua baris.');
        }

        // Invarian 2 (+ perbaikan negatif): validasi tiap baris + resolve akun.
        $processed   = [];
        $totalDebit  = 0.0;
        $totalCredit = 0.0;

        foreach ($lines as $index => $line) {
            $debit  = (float) ($line['debit'] ?? 0);
            $credit = (float) ($line['credit'] ?? 0);

            // Tolak nilai negatif EKSPLISIT (poin 1).
            if ($debit < 0 || $credit < 0) {
                throw new JournalException(
                    "Baris #{$index}: debit dan credit tidak boleh negatif."
                );
            }
            // Invarian 2a: tidak boleh mengisi keduanya.
            if ($debit > 0 && $credit > 0) {
                throw new JournalException(
                    "Baris #{$index}: debit dan credit tidak boleh terisi bersamaan."
                );
            }
            // Invarian 2b: tidak boleh keduanya nol.
            if ($debit == 0 && $credit == 0) {
                throw new JournalException(
                    "Baris #{$index}: setidaknya satu dari debit atau credit harus bernilai."
                );
            }

            $account = $this->resolveAccount($line, $entityId);

            $processed[] = [
                'account_id'  => $account->id,
                'debit'       => $debit,
                'credit'      => $credit,
                'memo'        => $line['memo'] ?? null,
                'sort_order'  => (int) ($line['sort_order'] ?? $index),
            ];

            $totalDebit  += $debit;
            $totalCredit += $credit;
        }

        // Invarian 1: SUM(debit) = SUM(credit) per header.
        $diff = abs(round($totalDebit, 2) - round($totalCredit, 2));
        if ($diff > 0.005) {
            throw new JournalException(
                "Jurnal tidak seimbang: total debit {$totalDebit} "
                . "≠ total kredit {$totalCredit} (selisih {$diff})."
            );
        }

        // Invarian 5: transaksi tunggal + posted_at tidak kosong.
        return DB::transaction(function () use ($entry, $processed, $referenceType, $referenceId) {
            // Pastikan posted_at selalu diisi (hindari "hanging").
            if (empty($entry['posted_at'])) {
                $entry['posted_at'] = now();
            }

            $attempts = 0;
            while (true) {
                $attempt = $entry;
                if (empty($attempt['entry_number'])) {
                    $attempt['entry_number'] = $this->generateEntryNumber(
                        $attempt['posting_period'] ?? null,
                        $attempt['entry_date'] ?? null
                    );
                }

                try {
                    $journalEntry = JournalEntry::create($attempt);

                    foreach ($processed as $lineData) {
                        $journalEntry->lines()->create($lineData);
                    }

                    return $journalEntry;
                } catch (QueryException $e) {
                    // Tabrakan entry_number → regen & retry (poin 2).
                    if ($this->isEntryNumberViolation($e) && ++$attempts < 3) {
                        continue;
                    }

                    // Tabrakan reference (race condition lolos pre-check) →
                    // ubah jadi JournalException (poin 3 - turunan InvalidArgumentException).
                    if (! empty($referenceType) && $referenceId !== null
                        && $this->isReferenceDuplicate($e)) {
                        throw new JournalException(
                            "Jurnal sudah ada untuk referensi {$referenceType} (id {$referenceId}).",
                            0,
                            $e
                        );
                    }

                    throw $e;
                }
            }
        });
    }

    /**
     * Selesaikan akun dari sebuah baris: lewat account_code (diselesaikan
     * per entitas atau company-level) atau account_id (divalidasi kepemilikan).
     *
     * @param  int|null  $entityId  Opsional; hanya dipakai sebagai hint
     *                              filter untuk akun per-entitas.
     */
    protected function resolveAccount(array $line, ?int $entityId = null): ChartOfAccount
    {
        if (isset($line['account_code'])) {
            $account = $this->findAccount($line['account_code'], $entityId);
        } elseif (isset($line['account_id'])) {
            $account = ChartOfAccount::find($line['account_id']);
        } else {
            throw new JournalException(
                'Setiap baris jurnal membutuhkan account_code atau account_id.'
            );
        }

        if (! $account) {
            $code = $line['account_code'] ?? ('account_id ' . $line['account_id']);
            $entityPart = $entityId !== null
                ? " untuk entitas {$entityId}"
                : ' untuk perusahaan (entity_id = NULL)';
            throw new JournalException(
                "Akun '{$code}' tidak ditemukan{$entityPart}."
            );
        }

        // Validasi kepemilikan entitas (atau akun shared/null).
        if ($account->entity_id !== null && $account->entity_id !== $entityId) {
            throw new JournalException(
                "Akun '{$account->code}' adalah milik entitas {$account->entity_id}, "
                . "bukan entitas {$entityId}."
            );
        }

        return $account;
    }

    /**
     * Buat entry_number unik berurutan per periode: JRN-{period}-{seq}.
     */
    protected function generateEntryNumber(?string $period, $date): string
    {
        $basePeriod = $period ?? now()->format('Y-m');
        $prefix     = 'JRN-' . $basePeriod . '-';

        $latest = JournalEntry::where('entry_number', 'like', $prefix . '%')
            ->orderByRaw('LENGTH(entry_number) DESC') // urut string salah di 10000 (9999 > 10000)
            ->orderBy('entry_number', 'desc')
            ->value('entry_number');

        $seq = 1;
        if ($latest) {
            $parts = explode('-', $latest);
            $seq   = (int) end($parts) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Deteksi pelanggaran unik entry_number (SQLite/MySQL).
     */
    protected function isEntryNumberViolation(QueryException $e): bool
    {
        $msg = $e->getMessage();
        return str_contains($msg, 'entry_number')
            || str_contains($msg, 'entry_number_unique');
    }

    /**
     * Deteksi pelanggaran unik reference_type/reference_id (SQLite/MySQL).
     */
    protected function isReferenceDuplicate(QueryException $e): bool
    {
        $msg = $e->getMessage();
        return str_contains($msg, 'reference_type, reference_id')
            || str_contains($msg, 'reference_type_reference_id');
    }
}