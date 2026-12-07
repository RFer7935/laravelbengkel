<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Debt;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Kasbon;
use App\Models\Payroll;
use App\Models\Employee;
use App\Exceptions\JournalException;

/**
 * Menghubungkan dokumen payroll/kasbon/hutang pegawai ke jurnal akuntansi (SAK EP).
 *
 * Basis akrual: entry_date & posting_period diambil dari tanggal transaksi/paid_at.
 *
 * - Kasbon disetujui: dana dicairkan ke pegawai →
 *     Dr 1-1230 PIUTANG KARYAWAN = amount
 *     Cr 1-1110 KAS KECIL        = amount
 *
 * - Hutang pegawai dibuat (DebtController::store): perusahaan meminjam untuk pegawai →
 *     Dr 1-1230 PIUTANG KARYAWAN = total_amount
 *     Cr 1-1110 KAS KECIL        = total_amount
 *
 * - Payroll dibayar (PayrollController::store, status=paid):
 *     Dr 6-3001 BIAYA GAJI PEGAWAI = base_salary
 *     Dr 6-3020 BIAYA KOMISI       = commission (if > 0)
 *     Dr 6-3001 BIAYA GAJI PEGAWAI = bonus (if > 0; belum ada akun Beban Bonus)
 *         Cr 1-1110 KAS KECIL      = net_salary
 *         Cr 1-1230 PIUTANG KARYAWAN = kasbon_deduction + debt_deduction (if > 0)
 *         Cr 2-4130 HUTANG PPh 21   = pph21_amount (if > 0)
 *
 * - K105d: payroll pegawai harian: base_salary = upah harian (Sen-Sab + Minggu rekap); uang makan yang sudah diambil
 *   (meal_deduction) ikut melunasi 1-1230 seperti kasbon.
 *
 * - K105d: absensi pegawai harian (AttendancePayService):
 *     Minggu dibayar tunai : Dr 6-3001 BIAYA GAJI / Cr 1-1110 KAS KECIL   (reference_type attendance_sunday)
 *     uang makan diambil   : Dr 1-1230 PIUTANG KARYAWAN / Cr 1-1110 KAS KECIL (reference_type attendance_meal)
 *
 * Invarian: base + commission + bonus = net + (kasbon_deduction + debt_deduction + meal_deduction + pph21_amount).
 * Idempoten: satu referensi hanya boleh punya SATU jurnal.
 *
 * @package App\Services
 */
class PayrollJournalService
{
    protected JournalService $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /**
     * Jurnal ketika kasbon disetujui (dana dicairkan ke pegawai).
     *
     * @throws JournalException jika akun tidak ditemukan, tidak seimbang, duplikat, dll.
     */
    public function forKasbon(Kasbon $kasbon): ?JournalEntry
    {
        $amount = (float) $kasbon->amount;
        if ($amount <= 0) {
            return null;
        }

        $entry = [
            'entity_id'      => Entity::abc()->id,
            'reference_type' => Kasbon::class,
            'reference_id'   => $kasbon->id,
            'entry_date'     => $this->formatDate($kasbon->approved_at),
            'posting_period' => $this->postingPeriodFrom($kasbon->approved_at),
            'description'    => 'Kasbon disetujui ' . $this->kasbonLabel($kasbon),
            'created_by'     => $kasbon->approved_by,
        ];

        $lines = [];
        $i = 1;

        // Dr: Piutang Karyawan (perusahaan harus mengembalikan kasbon ke pegawai)
        $lines[] = $this->dLine('1-1230', $amount,
            'Piutang kasbon ' . $this->kasbonLabel($kasbon), $i++);

        // Cr: Kas Kecil
        $lines[] = $this->cLine('1-1110', $amount,
            'Kas keluar kasbon ' . $this->kasbonLabel($kasbon), $i++);

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * K105d: kas keluar saat absensi pegawai harian (gaji Minggu tunai atau uang makan), di ABC seperti kasbon.
     *
     * @throws JournalException
     */
    public function forAttendanceCash(Attendance $att, string $referenceType, float $amount, string $debitCode, string $label): JournalEntry
    {
        $entry = [
            'entity_id'      => Entity::abc()->id,
            'reference_type' => $referenceType,
            'reference_id'   => $att->id,
            'entry_date'     => $this->formatDate($att->date),
            'posting_period' => $this->postingPeriodFrom($att->date),
            'description'    => $label . ' absensi ID ' . $att->id,
            'created_by'     => auth()->id(),
        ];

        return $this->journalService->createEntry($entry, [
            $this->dLine($debitCode, $amount, $label . ' absensi ID ' . $att->id, 1),
            $this->cLine('1-1110', $amount, 'Kas keluar ' . strtolower($label) . ' absensi ID ' . $att->id, 2),
        ]);
    }

    /**
     * K96c: pegawai melunasi kasbon sebelum gajian: Dr kas/bank pilihan / Cr 1-1230, di entitas yang sama dengan jurnal kasbon.
     *
     * @throws JournalException
     */
    public function forKasbonLunas(Kasbon $kasbon): ?JournalEntry
    {
        $amount = (float) $kasbon->amount;
        if ($amount <= 0) {
            return null;
        }

        $entityId = JournalEntry::where('reference_type', Kasbon::class)
            ->where('reference_id', $kasbon->id)->value('entity_id') ?? Entity::abc()->id;

        $entry = [
            'entity_id'      => $entityId,
            'reference_type' => 'kasbon_lunas',
            'reference_id'   => $kasbon->id,
            'entry_date'     => $this->formatDate($kasbon->repaid_at),
            'posting_period' => $this->postingPeriodFrom($kasbon->repaid_at),
            'description'    => 'Kasbon dilunasi ' . $this->kasbonLabel($kasbon),
            'created_by'     => $kasbon->repaid_by,
        ];

        return $this->journalService->createEntry($entry, [
            $this->dLine($kasbon->repaid_account_code, $amount, 'Pelunasan kasbon ' . $this->kasbonLabel($kasbon), 1),
            $this->cLine('1-1230', $amount, 'Pelunasan piutang kasbon ' . $this->kasbonLabel($kasbon), 2),
        ]);
    }

    /**
     * K96c: batalkan jurnal sebuah dokumen (kasbon dihapus/diubah nominal, utang dihapus/diubah) dengan jurnal pembalik
     * di tanggal aslinya, lalu geser referensi jurnal lama (":diganti") agar tidak ada jurnal yatim dan referensi bebas dipakai lagi.
     * Buku tetap append-only; sama dengan pola GoodsReceivingJournalService::supersedeForEdit.
     */
    public function reverseFor(string $referenceType, int $referenceId, string $label): void
    {
        $e = JournalEntry::with('lines')
            ->where('reference_type', $referenceType)->where('reference_id', $referenceId)->first();
        if (! $e) {
            return;
        }

        $lines = [];
        foreach ($e->lines as $i => $l) {
            $lines[] = [
                'account_id' => $l->account_id,
                'debit'      => $l->credit,
                'credit'     => $l->debit,
                'memo'       => 'Pembalik ' . $label,
                'sort_order' => $i + 1,
            ];
        }
        $this->journalService->createEntry([
            'entity_id'      => $e->entity_id,
            'reference_type' => JournalEntry::class,
            'reference_id'   => $e->id,
            'entry_date'     => $e->entry_date->format('Y-m-d'),
            'posting_period' => $e->posting_period,
            'description'    => 'Pembalik ' . $label,
            'created_by'     => auth()->id(),
        ], $lines);
        $e->update(['reference_type' => $referenceType . ':diganti', 'reference_id' => $e->id]);
    }

    /**
     * Jurnal ketika hutang pegawai dibuat.
     *
     * @throws JournalException
     */
    public function forDebt(Debt $debt): ?JournalEntry
    {
        $amount = (float) $debt->total_amount;
        if ($amount <= 0) {
            return null;
        }

        $entry = [
            'entity_id'      => Entity::abc()->id,
            'reference_type' => Debt::class,
            'reference_id'   => $debt->id,
            'entry_date'     => $this->formatDate($debt->start_date),
            'posting_period' => $this->postingPeriodFrom($debt->start_date),
            'description'    => 'Hutang pegawai dibuat ' . $this->debtLabel($debt),
            'created_by'     => $debt->created_by,
        ];

        $lines = [];
        $i = 1;

        // Dr: Piutang Karyawan (perusahaan meminjam uang ke pegawai)
        $lines[] = $this->dLine('1-1230', $amount,
            'Piutang hutang ' . $this->debtLabel($debt), $i++);

        // Cr: Kas Kecil
        $lines[] = $this->cLine('1-1110', $amount,
            'Kas keluar hutang ' . $this->debtLabel($debt), $i++);

        return $this->journalService->createEntry($entry, $lines);
    }

    /**
     * Jurnal ketika payroll dibayar (status = paid).
     *
     * entry_date = paid_at date (keputusan: memakai paid_at, bukan akhir bulan).
     * Idempoten: journal sudah ada untuk Payroll yang sama → langsung return null.
     *
     * @throws JournalException jika tidak seimbang, akun tidak ditemukan, duplikat, dll.
     */
    public function forPayroll(Payroll $payroll): ?JournalEntry
    {
        // Hanya payroll dengan status 'paid' yang dijurnal
        if ($payroll->status !== 'paid') {
            return null;
        }

        // Idempotent: cek dulu apakah sudah ada jurnal untuk payroll ini
        $exists = JournalEntry::where('reference_type', Payroll::class)
            ->where('reference_id', $payroll->id)
            ->exists();
        if ($exists) {
            return null;
        }

        $baseSalary    = (float) $payroll->base_salary;
        $commission    = (float) $payroll->commission_amount;
        $netSalary     = (float) $payroll->net_salary;
        $kasbonDed     = (float) $payroll->kasbon_deduction;
        $debtDed       = (float) $payroll->debt_deduction;
        $pph21Amount   = (float) $payroll->pph21_amount;
        $bonus         = (float) $payroll->bonus;
        $mealDed       = (float) $payroll->meal_deduction;

        // entry_date = paid_at date
        $paidAt = $payroll->paid_at;
        $entryDate = $paidAt ? $paidAt->format('Y-m-d') : now()->format('Y-m-d');
        $postingPeriod = $paidAt ? $paidAt->format('Y-m') : now()->format('Y-m');

        $entry = [
            'entity_id'      => Entity::abc()->id,
            'reference_type' => Payroll::class,
            'reference_id'   => $payroll->id,
            'entry_date'     => $entryDate,
            'posting_period' => $postingPeriod,
            'description'    => 'Payroll dibayar ' . $this->payrollLabel($payroll),
            'created_by'     => $payroll->paid_by,
        ];

        $lines = [];
        $i = 1;

        // Dr: Biaya Gaji Pegawai (pegawai harian tanpa hari hadir bisa bernilai 0)
        if ($baseSalary > 0) {
            $lines[] = $this->dLine('6-3001', $baseSalary,
                'Gaji pokok ' . $this->payrollLabel($payroll), $i++);
        }

        // Dr: Biaya Komisi (hanya jika > 0)
        if ($commission > 0) {
            $lines[] = $this->dLine('6-3020', $commission,
                'Komisi ' . $this->payrollLabel($payroll), $i++);
        }

        // Dr: Bonus manual (hanya jika > 0), akun gaji yang sama
        if ($bonus > 0) {
            $lines[] = $this->dLine('6-3001', $bonus,
                'Bonus ' . $this->payrollLabel($payroll), $i++);
        }

        // K95h: dibayar entitas lain (mis. Modal Awal / pemilik): ABC berutang ke penalang (Cr 2-1400), kas keluar di buku penalang.
        $payer = $payroll->payer_entity_id ? Entity::find($payroll->payer_entity_id) : null;
        $viaAuto = (bool) $payroll->payer_auto_pool && $netSalary > 0; // K97a: Modal Awal otomatis
        $viaPayer = $viaAuto || ($payer && $payer->id !== Entity::abc()->id && $netSalary > 0);

        // Cr: Kas Kecil = net_salary (kecuali jika 0)
        if ($netSalary > 0) {
            $lines[] = $this->cLine($viaPayer ? '2-1400' : '1-1110', $netSalary,
                'Net gaji ' . $this->payrollLabel($payroll), $i++);
        }

        // Cr: Piutang Karyawan = kasbon_deduction + debt_deduction + uang makan harian (hanya jika > 0)
        $totalDeduction = $kasbonDed + $debtDed + $mealDed;
        if ($totalDeduction > 0) {
            $memo = [];
            if ($kasbonDed > 0) {
                $memo[] = 'kasbon ' . $kasbonDed;
            }
            if ($debtDed > 0) {
                $memo[] = 'hutang ' . $debtDed;
            }
            if ($mealDed > 0) {
                $memo[] = 'uang makan ' . $mealDed;
            }
            $lines[] = $this->cLine('1-1230', $totalDeduction,
                'Pokok kasbon/hutang/uang makan ' . $this->payrollLabel($payroll) . ' (' . implode(', ', $memo) . ')', $i++);
        }

        // Cr: HUTANG PPh 21 (hanya jika > 0)
        if ($pph21Amount > 0) {
            $lines[] = $this->cLine('2-4130', $pph21Amount,
                'PPh 21 ' . $this->payrollLabel($payroll), $i++);
        }

        $created = $this->journalService->createEntry($entry, $lines);

        if ($viaPayer) {
            $ic = app(IntercompanyService::class);
            $date = \Illuminate\Support\Carbon::parse($entryDate);
            $memo = 'Net gaji ' . $this->payrollLabel($payroll);
            if ($viaAuto) {
                app(ModalAwalService::class)->payerLegsOnly(Entity::abc(), $netSalary, Payroll::class, $payroll->id, $date, $memo, $payroll->paid_by, $created->id);
            } else {
                $ic->postPayerLeg($payer, Entity::abc(), $netSalary, Payroll::class, $payroll->id, $date, $memo, '1-1110', $payroll->paid_by);
                $ic->record(Entity::abc()->id, $payer->id, $netSalary, 'settle', Payroll::class, $payroll->id, $date, $memo, $created->id);
            }
        }

        return $created;
    }

    protected function kasbonLabel(Kasbon $kasbon): string
    {
        return 'ID ' . $kasbon->id;
    }

    protected function debtLabel(Debt $debt): string
    {
        return 'ID ' . $debt->id;
    }

    protected function payrollLabel(Payroll $payroll): string
    {
        return 'ID ' . $payroll->id;
    }

    /**
     * Format tanggal ke 'Y-m-d' (bisa Carbon, string, atau null → now).
     */
    protected function formatDate($date): string
    {
        if (! $date) {
            return now()->format('Y-m-d');
        }

        return $date instanceof \Carbon\CarbonInterface
            ? $date->format('Y-m-d')
            : \Illuminate\Support\Carbon::parse($date)->format('Y-m-d');
    }

    /**
     * Posting period = 'Y-m' dari tanggal.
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
