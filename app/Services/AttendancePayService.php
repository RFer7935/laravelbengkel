<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\Payroll;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * K105d: absensi pegawai bergaji harian.
 *
 * - Hadir menyimpan snapshot tarif hari itu (day_rate: tarif Senin-Sabtu atau Minggu saat dicatat).
 * - Minggu 'tunai': kas keluar hari itu (Dr 6-3001 / Cr 1-1110), tidak ikut rekap gaji.
 * - Uang makan diambil: kas keluar seperti kasbon (Dr 1-1230 / Cr 1-1110), dipotong saat gajian.
 * - Jurnal selalu dihitung ulang dari baris absensi: beda nominal = jurnal lama dibalik, lalu jurnal baru diposting.
 */
class AttendancePayService
{
    public const REF_SUNDAY = 'attendance_sunday';
    public const REF_MEAL = 'attendance_meal';

    public function __construct(protected PayrollJournalService $journal) {}

    /** Absensi pegawai harian yang sudah masuk slip gaji (payroll_id != null) tidak boleh diubah atau dihapus. */
    public function assertEditable(Employee $emp, string $date, ?Attendance $existing = null): void
    {
        if (! $emp->isHarian()) {
            return;
        }
        $att = $existing ?? Attendance::where('employee_id', $emp->id)->whereDate('date', $date)->first();
        if ($att && $att->payroll_id !== null) {
            throw ValidationException::withMessages(['date' => [
                "Absensi {$emp->name} tanggal " . \App\Support\Tanggal::fmt($date) . " sudah masuk slip gaji #{$att->payroll_id} yang sudah dibayar, jadi tidak bisa diubah atau dihapus.",
            ]]);
        }
    }

    /**
     * Simpan (buat atau ubah) absensi satu pegawai pada satu tanggal, lengkap dengan snapshot tarif dan jurnal kas.
     *
     * @param  array  $fill   kolom absensi biasa (status, notes, check_in_time, ..., recorded_by)
     * @param  array  $extra  masukan harian: meal_taken, sunday_pay_mode (kunci yang tak ada = pertahankan nilai lama)
     */
    public function save(Employee $emp, string $date, array $fill, array $extra = []): Attendance
    {
        return DB::transaction(function () use ($emp, $date, $fill, $extra) {
            $old = Attendance::where('employee_id', $emp->id)->whereDate('date', $date)->lockForUpdate()->first();
            $fill['status'] ??= $old?->status ?? 'Hadir';
            $new = $fill + $this->harianFields($emp, $date, $fill['status'], $extra, $old);

            // Simpan ulang tanpa perubahan (mis. kasir menyimpan seluruh daftar) tidak boleh ditolak oleh gaji yang sudah dibayar.
            $keys = ['status', 'notes', 'day_rate', 'meal_taken', 'meal_amount', 'sunday_pay_mode'];
            if ($old && ! array_diff_key($new, array_flip([...$keys, 'recorded_by']))
                && collect($keys)->every(fn ($k) => ! array_key_exists($k, $new) || $old->{$k} == $new[$k])) {
                return $old;
            }

            $this->assertEditable($emp, $date, $old);
            $att = Attendance::updateOrCreate(['employee_id' => $emp->id, 'date' => $date], $new);
            $this->syncJournals($att);

            return $att;
        });
    }

    public function delete(Attendance $att): void
    {
        $this->assertEditable($att->employee, $att->date->format('Y-m-d'), $att);

        DB::transaction(function () use ($att) {
            $this->syncJournals($att, true);
            $att->delete();
        });
    }

    private function harianFields(Employee $emp, string $date, string $status, array $in, ?Attendance $old): array
    {
        if (! $emp->isHarian()) {
            return [];
        }
        $hadir = $status === 'Hadir';
        $sunday = Carbon::parse($date)->isSunday();
        $meal = $hadir && (array_key_exists('meal_taken', $in) ? (bool) $in['meal_taken'] : (bool) $old?->meal_taken);

        return [
            // snapshot tarif dipertahankan selama baris tetap Hadir; ganti tarif pegawai tidak mengubah hari lama
            'day_rate' => $hadir ? ($old && $old->status === 'Hadir' && $old->day_rate !== null ? $old->day_rate : ($sunday ? $emp->sunday_rate : $emp->daily_rate)) : null,
            'meal_taken' => $meal,
            'meal_amount' => $meal ? ($old?->meal_taken ? $old->meal_amount : $emp->meal_allowance) : 0,
            'sunday_pay_mode' => $hadir && $sunday ? ($in['sunday_pay_mode'] ?? $old?->sunday_pay_mode ?? 'rekap') : null,
        ];
    }

    /** Samakan jurnal kas dengan isi baris absensi (atau hapus semuanya bila $remove). */
    public function syncJournals(Attendance $att, bool $remove = false): void
    {
        $hadir = ! $remove && $att->status === 'Hadir';
        $sunday = $hadir && $att->date->isSunday() && $att->sunday_pay_mode === 'tunai' ? (float) $att->day_rate : 0.0;
        $meal = $hadir && $att->meal_taken ? (float) $att->meal_amount : 0.0;

        $this->syncOne($att, self::REF_SUNDAY, $sunday, '6-3001', 'Gaji Minggu tunai');
        $this->syncOne($att, self::REF_MEAL, $meal, '1-1230', 'Uang makan diambil');
    }

    private function syncOne(Attendance $att, string $ref, float $want, string $debitCode, string $label): void
    {
        $entry = JournalEntry::with('lines')->where('reference_type', $ref)->where('reference_id', $att->id)->first();
        $have = $entry ? (float) $entry->lines->sum('debit') : 0.0;
        if (abs($have - $want) < 0.005) {
            return;
        }
        if ($entry) {
            $this->journal->reverseFor($ref, $att->id, strtolower($label) . ' absensi ID ' . $att->id);
        }
        if ($want > 0) {
            $this->journal->forAttendanceCash($att, $ref, $want, $debitCode, $label);
        }
    }

    /**
     * Rekap upah harian sebulan: hari biasa, Minggu rekap (masuk gaji), Minggu tunai (sudah dibayar, info saja), uang makan.
     * Tarif memakai snapshot di baris absensi; baris lama tanpa snapshot memakai tarif pegawai saat ini.
     */
    public function monthSummary(Employee $emp, string $month): array
    {
        $start = Carbon::parse($month . '-01')->startOfMonth();
        $rows = Attendance::where('employee_id', $emp->id)->where('status', 'Hadir')
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $start->copy()->endOfMonth()->toDateString())
            ->get();

        return $this->summarizeRows($rows, $emp);
    }

    /**
     * Rekap upah harian yang belum dibayar (payroll_id IS NULL) sampai $cutoffDate (inklusif, lintas bulan).
     * Mengembalikan seluruh ID absensi unpaid <= $cutoffDate agar tertaut ke slip saat dibayar.
     */
    public function unpaidSummary(Employee $emp, string $cutoffDate): array
    {
        $allRows = Attendance::where('employee_id', $emp->id)
            ->whereNull('payroll_id')
            ->whereDate('date', '<=', $cutoffDate)
            ->orderBy('date')
            ->get();

        $hadirRows = $allRows->where('status', 'Hadir')->values();
        $s = $this->summarizeRows($hadirRows, $emp);
        $firstDate = $hadirRows->first()?->date?->format('Y-m-d') ?? $allRows->first()?->date?->format('Y-m-d');
        $lastDate = $hadirRows->last()?->date?->format('Y-m-d') ?? $allRows->last()?->date?->format('Y-m-d') ?? $cutoffDate;

        return $s + [
            'unpaid_hadir_days' => $hadirRows->count(),
            'period_start'      => $firstDate,
            'period_end'        => $lastDate,
            'cutoff_date'       => $cutoffDate,
            'attendance_ids'    => $allRows->pluck('id')->all(),
        ];
    }

    /** Tautkan absensi lama yang sudah masuk payroll paid sebelum migrasi rolling cycle. */
    public static function backfillLegacyPayrolls(): void
    {
        $payrolls = Payroll::where('status', 'paid')
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();

        foreach ($payrolls as $p) {
            if ($p->period_start !== null && $p->period_end !== null) {
                continue;
            }

            $emp = Employee::withTrashed()->find($p->employee_id);
            $monthStart = Carbon::parse($p->period_month . '-01')->startOfMonth()->toDateString();
            $monthEnd = Carbon::parse($p->period_month . '-01')->endOfMonth()->toDateString();

            if (($emp && $emp->isHarian()) || $p->daily_breakdown !== null) {
                $cutoff = $p->paid_at
                    ? min($monthEnd, Carbon::parse($p->paid_at)->toDateString())
                    : $monthEnd;

                Attendance::where('employee_id', $p->employee_id)
                    ->whereNull('payroll_id')
                    ->whereDate('date', '>=', $monthStart)
                    ->whereDate('date', '<=', $cutoff)
                    ->update(['payroll_id' => $p->id]);

                $minDate = Attendance::where('payroll_id', $p->id)->min('date');
                $maxDate = Attendance::where('payroll_id', $p->id)->max('date');

                $p->update([
                    'period_start' => $minDate ? substr((string) $minDate, 0, 10) : $monthStart,
                    'period_end'   => $maxDate ? substr((string) $maxDate, 0, 10) : $cutoff,
                ]);
            } else {
                $p->update([
                    'period_start' => $monthStart,
                    'period_end'   => $monthEnd,
                ]);
            }
        }
    }

    private function summarizeRows($rows, Employee $emp): array
    {
        $s = ['weekday_days' => 0, 'weekday_amount' => 0.0, 'sunday_rekap_days' => 0, 'sunday_rekap_amount' => 0.0,
            'sunday_tunai_days' => 0, 'sunday_tunai_amount' => 0.0, 'meal_days' => 0, 'meal_deduction' => 0.0];

        foreach ($rows as $a) {
            $sunday = $a->date->isSunday();
            $rate = (float) ($a->day_rate ?? ($sunday ? $emp->sunday_rate : $emp->daily_rate));
            $key = ! $sunday ? 'weekday' : ($a->sunday_pay_mode === 'tunai' ? 'sunday_tunai' : 'sunday_rekap');
            $s[$key . '_days']++;
            $s[$key . '_amount'] += $rate;
            if ($a->meal_taken) {
                $s['meal_days']++;
                $s['meal_deduction'] += (float) $a->meal_amount;
            }
        }
        $s['gross'] = $s['weekday_amount'] + $s['sunday_rekap_amount'];

        return $s;
    }
}
