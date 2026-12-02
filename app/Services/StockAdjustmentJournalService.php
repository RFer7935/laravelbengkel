<?php

namespace App\Services;

use App\Models\JournalEntry;
use App\Exceptions\JournalException;

/**
 * Menghubungkan stock opname / adjustments ke jurnal akuntansi.
 *
 * Surplus (stock masuk fisik) → Dr 1-2010 PERSEDIAAN BARANG / Cr 5-2201 ITEM MASUK
 * Shortage (stock keluar fisik) → Dr 5-2202 ITEM KELUAR / Cr 1-2010 PERSEDIAAN BARANG
 *
 * Nilai = qty × unit_cost (untuk surplus) atau Σ(deduct × unit_cost) (untuk shortage).
 */
class StockAdjustmentJournalService
{
    protected JournalService $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /**
     * Buat jurnal untuk stock adjustment (opname/access).
     *
     * @param string $referenceType Model class yang menjadi referensi (StockOpname::class, etc.)
     * @param int $referenceId ID dari record referensi
     * @param float $valueIn Nilai surplus (qty × unit_cost of batch created)
     * @param float $valueOut Nilai shortage (Σ deduct × unit_cost of batches deducted)
     * @param string $date Tanggal jurnal (Y-m-d)
     * @param int|null $entityId Entity ID untuk pencarian akun
     * @param int|null $userId User yang membuat
     * @param string $description Keterangan jurnal
     * @return JournalEntry|null, atau null bila valueIn=0 dan valueOut=0
     * @throws JournalException bila jurnal gagal (akun tidak ditemukan, tidak seimbang, dll)
     */
    public function post(
        string $referenceType,
        int $referenceId,
        float $valueIn,
        float $valueOut,
        string $date,
        ?int $entityId,
        ?int $userId,
        string $description
    ): ?JournalEntry {
        $valueIn = round($valueIn, 2);
        $valueOut = round($valueOut, 2);

        // Tidak ada jurnal bila tidak ada gerhanya
        if ($valueIn == 0 && $valueOut == 0) {
            return null;
        }

        $entry = [
            'entity_id' => $entityId,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'entry_date' => $date,
            'posting_period' => substr($date, 0, 7), // Y-m
            'description' => $description,
            'created_by' => $userId,
        ];

        $lines = [];
        $i = 1;

        // Surplus: Dr 1-2010 / Cr 5-2201
        if ($valueIn > 0) {
            $lines[] = $this->dLine('1-2010', $valueIn,
                'Persediaan barang naik (opname)' . ($description ? ' - ' . $description : ''), $i++);
            $lines[] = $this->cLine('5-2201', $valueIn,
                'Item masuk (stok fisik)' . ($description ? ' - ' . $description : ''), $i++);
        }

        // Shortage: Dr 5-2202 / Cr 1-2010
        if ($valueOut > 0) {
            $lines[] = $this->dLine('5-2202', $valueOut,
                'Item keluar (stok fisik)' . ($description ? ' - ' . $description : ''), $i++);
            $lines[] = $this->cLine('1-2010', $valueOut,
                'Persediaan barang turun (opname)' . ($description ? ' - ' . $description : ''), $i++);
        }

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * K95g: satu jurnal per PEMILIK batch (entity_id = stock_batches.entity_id), bukan entitas gudang.
     * Jurnal pemilik pertama memakai referensi asli; berikutnya "<referensi>:own<entityId>" (referensi unik).
     *
     * @param array<int,float> $inByOwner  entity_id => nilai surplus
     * @param array<int,float> $outByOwner entity_id => nilai shortage
     * @return JournalEntry|null jurnal pertama, null bila tidak ada nilai
     */
    public function postByOwner(
        string $referenceType,
        int $referenceId,
        array $inByOwner,
        array $outByOwner,
        string $date,
        ?int $userId,
        string $description
    ): ?JournalEntry {
        $owners = array_unique(array_merge(array_keys($inByOwner), array_keys($outByOwner)));
        sort($owners);
        $first = null;
        foreach ($owners as $ownerId) {
            $entry = $this->post(
                $first ? $referenceType . ':own' . $ownerId : $referenceType,
                $referenceId,
                (float) ($inByOwner[$ownerId] ?? 0),
                (float) ($outByOwner[$ownerId] ?? 0),
                $date,
                (int) $ownerId,
                $userId,
                $description
            );
            $first ??= $entry;
        }

        return $first;
    }

    protected function dLine(string $code, float $amount, string $memo, int $sort): array
    {
        return [
            'account_code' => $code,
            'debit' => $amount,
            'credit' => 0,
            'memo' => $memo,
            'sort_order' => $sort,
        ];
    }

    protected function cLine(string $code, float $amount, string $memo, int $sort): array
    {
        return [
            'account_code' => $code,
            'debit' => 0,
            'credit' => $amount,
            'memo' => $memo,
            'sort_order' => $sort,
        ];
    }
}