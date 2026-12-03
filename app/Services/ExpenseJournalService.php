<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Expense;
use App\Models\ExpenseAllocation;
use App\Models\JournalEntry;
use App\Exceptions\JournalException;
use Illuminate\Support\Carbon;

/**
 * Menghubungkan dokumen pengeluaran operasional (Expense) ke jurnal akuntansi.
 *
 * Basis akrual (PSAK 14 / PSAK 214): beban diakui saat TERJADI pada expense_date,
 * BUKAN pada tanggal approve. entry_date & posting_period mengikut expense_date.
 * Persetujuan adalah kontrol internal, bukan peristiwa akuntansi.
 *
 * Bentuk jurnal (double-entry seimbang):
 *   Dr  6-xxxx  (akun beban sesuai kategori)    sebesar expenses.amount
 *       Cr  1-1110 KAS KECIL                   sebesar expenses.amount
 *
 * Hanya pengeluaran yang `approved` yang dijurnal; pending/rejected tidak.
 * Idempoten: satu pengeluaran hanya boleh punya SATU jurnal.
 *
 * PPN tidak dipisahkan (keputusan pemilik): amount seluruhnya netto sebagai beban kas kecil.
 */
class ExpenseJournalService
{
    protected JournalService $journalService;

    /**
     * Pemetaan kategori UI -> kode akun beban (PSAK 14, penomoran baru PSAK 214).
     * SATU sumber kebenaran di sini; jangan sebar string ke kode akun.
     */
    public const CATEGORY_ACCOUNT = [
        'Alat Tulis'         => '6-1102', // BIAYA ATK
        'Utilitas'           => '6-1100', // BIAYA LISTRIK/AIR/TELEPON
        'Kebersihan'         => '6-4002', // BIAYA OVERHEAD
        'Konsumsi'           => '6-4002', // BIAYA OVERHEAD
        'Lainnya'            => '6-4002', // BIAYA OVERHEAD (6-1000 hanyalah header, tidak postable)
        'Suku Cadang Urgent' => '6-9001', // BIAYA BELANJA NON INVENTORY
    ];

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /**
     * Buat jurnal untuk pengeluaran yang sudah disetujui.
     *
     * @throws JournalException jika status bukan approved, kategori tak dikenal,
     *         akun tidak valid, duplikat, atau jurnal tidak seimbang.
     */
    public function createForApproval(Expense $expense): ?JournalEntry
    {
        // Invarian: hanya yang approved yang buat jurnal.
        if ($expense->status !== 'approved') {
            throw new JournalException(
                "Pengeluaran #{$expense->id} status '{$expense->status}' — hanya 'approved' yang dijurnal."
            );
        }

        $accountCode = $this->resolveAccountCode($expense->category);

        // K95c: satu jurnal PER baris alokasi (entitas). Pengeluaran tanpa alokasi (data lama) dibuatkan dulu.
        $allocations = app(ExpenseAllocationService::class)->ensure($expense);

        // Pre-check seluruh entitas sebelum menulis apa pun.
        foreach ($allocations as $alloc) {
            // Pre-check: akun tujuan harus akun detail (postable), bukan header.
            // Mencegah kesalahan pemetaan yang menunjuk ke akun header seperti 6-1000.
            $this->assertAccountPostable($accountCode, (int) $alloc->entity_id, $expense->category);
        }

        // entry_date = expense_date (basis akrual), bukan tanggal approve.
        // expense_date di-cast 'date:Y-m-d' → string 'Y-m-d'; tangani secara aman.
        $entryDate = $this->formatExpenseDate($expense->expense_date);
        $postingPeriod = $this->postingPeriodFrom($expense->expense_date);

        $first = null;
        foreach ($allocations as $alloc) {
            $amount = (float) $alloc->amount;
            // Jurnal pertama selalu mereferensi Expense (invarian "tiap pengeluaran disetujui punya jurnal",
            // dipakai demo:verify); jurnal alokasi berikutnya mereferensi baris alokasinya (unik per referensi).
            $isFirst = $first === null;
            $refType = $isFirst ? Expense::class : ExpenseAllocation::class;
            $refId = $isFirst ? $expense->id : $alloc->id;
            $createdBy = $expense->approved_by ?? $expense->created_by;
            $label = $this->expenseLabel($expense);

            // K95d/K95h: kas keluar dari penalang (`payer_entity_id`, default ABC). Beban entitas lain ditalangi
            // lewat piutang/utang antar entitas; beban entitas yang membayar sendiri = Dr beban / Cr kas di entitasnya.
            // Entitas lama (legacy) tetap satu buku seperti dulu.
            $payer = $expense->payer_entity_id ? Entity::find($expense->payer_entity_id) : null;
            $payer ??= Entity::abc();
            $beneficiary = $alloc->entity_id ? Entity::find($alloc->entity_id) : null;
            // K97a: "MODAL AWAL otomatis": kantong terlama dulu, kurang saldo = peringatan (kantong terbaru minus).
            if ($expense->payer_auto_pool && $beneficiary
                && in_array($beneficiary->kind, [Entity::KIND_OWNER, Entity::KIND_SHARED], true)) {
                $created = app(ModalAwalService::class)->settle(
                    $beneficiary, $amount, $refType, (int) $refId,
                    Carbon::parse($entryDate), 'Pengeluaran ' . $label, $accountCode, '1-1110', $createdBy
                );
                $first ??= $created;
                continue;
            }
            if ($beneficiary && $beneficiary->id !== $payer->id
                && in_array($beneficiary->kind, [Entity::KIND_OWNER, Entity::KIND_SHARED], true)) {
                $created = app(IntercompanyService::class)->settle(
                    $payer, $beneficiary, $amount, $refType, (int) $refId,
                    Carbon::parse($entryDate), 'Pengeluaran ' . $label, $accountCode, '1-1110', $createdBy
                );
                $first ??= $created;
                continue;
            }

            $entry = [
                'entity_id'      => (int) $alloc->entity_id,
                'reference_type' => $refType,
                'reference_id'   => $refId,
                'entry_date'     => $entryDate,
                'posting_period' => $postingPeriod,
                'description'    => 'Pengeluaran ' . $label,
                'created_by'     => $createdBy,
            ];

            $lines = [
                $this->dLine($accountCode, $amount, 'Beban ' . $expense->category . ' ' . $label, 1),
                $this->cLine('1-1110', $amount, 'Kas kecil keluar ' . $label, 2),
            ];

            $created = $this->journalService->createEntry($entry, $lines);
            $first ??= $created;
        }

        return $first;
    }

    /**
     * Resolusi kode akun beban dari kategori.
     * Lempar JournalException untuk kategori di luar peta — jangan menebak akun.
     */
    protected function resolveAccountCode(?string $category): string
    {
        if (empty($category) || !array_key_exists($category, self::CATEGORY_ACCOUNT)) {
            throw new JournalException(
                "Kategori pengeluaran '{$category}' tidak dikenali — tidak ada pemetaan akun."
            );
        }

        return self::CATEGORY_ACCOUNT[$category];
    }

    protected function expenseLabel(Expense $expense): string
    {
        return 'ID ' . $expense->id;
    }

    /**
     * Pastikan akun beban adalah akun detail (postable), bukan header.
     *
     * @throws JournalException bila akun tidak ditemukan atau bukan detail.
     */
    protected function assertAccountPostable(string $code, ?int $entityId, string $category): void
    {
        $account = $this->journalService->findAccount($code, $entityId);

        if (!$account) {
            throw new JournalException(
                "Akun beban '{$code}' untuk kategori '{$category}' tidak ditemukan."
            );
        }

        if (!$account->isPostable()) {
            throw new JournalException(
                "Akun keuangan '{$code}' ({$account->name}) adalah akun HEADER — bukan detail, tidak dapat diposting di jurnal. " .
                "Kategori '{$category}' harus menggunakan kode akun detail."
            );
        }
    }

    /**
     * Format expense_date (bisa string 'Y-m-d' atau Carbon/DateTime) ke 'Y-m-d'.
     */
    protected function formatExpenseDate($date): string
    {
        if (! $date) {
            return now()->format('Y-m-d');
        }

        return $date instanceof \Carbon\CarbonInterface
            ? $date->format('Y-m-d')
            : \Illuminate\Support\Carbon::parse($date)->format('Y-m-d');
    }

    /**
     * Posting period = 'Y-m' dari expense_date.
     */
    protected function postingPeriodFrom($date): string
    {
        if (! $date) {
            return now()->format('Y-m');
        }

        $carbon = $date instanceof \Carbon\CarbonInterface
            ? $date
            : \Illuminate\Support\Carbon::parse($date);

        return $carbon->format('Y-m');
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