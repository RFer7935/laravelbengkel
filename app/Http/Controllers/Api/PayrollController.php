<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Debt;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Payroll;
use App\Models\Setting;
use App\Services\AttendancePayService;
use App\Services\CommissionService;
use App\Services\PayrollJournalService;
use App\Exceptions\JournalException;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollController extends Controller
{
    public function __construct(
        protected CommissionService $commissionService,
        protected PayrollJournalService $journalService,
        protected AttendancePayService $attendancePay,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Payroll::with('employee');

        if ($request->filled('month')) {
            $query->where('period_month', $request->input('month'));
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->get());
    }

    public function show(Payroll $payroll): JsonResponse
    {
        return response()->json($payroll->load('employee'));
    }

    private function validatePayrollRequest(Request $request): array
    {
        \App\Services\ModalAwalService::normalizePayer($request); // K97a: "auto" = Modal Awal otomatis
        \App\Services\ModalAwalService::takeWarning();
        $validated = $request->validate([
            'employee_id'     => 'required|exists:employees,id',
            'month'           => 'nullable|date_format:Y-m',
            'cutoff_date'     => 'nullable|date|date_format:Y-m-d',
            'pph21_amount'    => 'nullable|numeric|min:0',
            'bonus'           => 'nullable|numeric|min:0',
            'payer_entity_id' => 'nullable|integer|exists:entities,id', // K95h: dibayar dari (default ABC)
            'payer_auto_pool' => 'nullable|boolean',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        if (! $employee->isHarian() && empty($validated['month'])) {
            throw ValidationException::withMessages([
                'month' => ['Periode bulan wajib diisi untuk pegawai bulanan.'],
            ]);
        }

        return [$validated, $employee];
    }

    private function resolveHarianCutoff(array $validated): string
    {
        if (! empty($validated['cutoff_date'])) {
            return $validated['cutoff_date'];
        }
        if (! empty($validated['month'])) {
            return Carbon::parse($validated['month'] . '-01')->endOfMonth()->toDateString();
        }

        return Carbon::today()->toDateString();
    }

    private function lastPaidPayroll(Employee $employee): ?Payroll
    {
        return Payroll::where('employee_id', $employee->id)
            ->where('status', 'paid')
            ->latest('paid_at')
            ->latest('id')
            ->first();
    }

    private function rollingCommissionAfter(?Payroll $lastPaid): ?Carbon
    {
        if (! $lastPaid) {
            return null;
        }
        if ($lastPaid->period_end && $lastPaid->paid_at) {
            $endOfPeriod = $lastPaid->period_end->copy()->endOfDay();

            return $lastPaid->paid_at->lt($endOfPeriod) ? $lastPaid->paid_at->copy() : $endOfPeriod;
        }
        if ($lastPaid->period_end) {
            return $lastPaid->period_end->copy()->endOfDay();
        }

        return $lastPaid->paid_at?->copy();
    }

    /**
     * Komponen payroll: komisi, kasbon approved (belum pernah dibayar),
     * cicilan hutang jatuh tempo, serta rekap upah harian unpaid untuk skema harian.
     */
    private function calculateComponents(Employee $employee, string $month, ?string $cutoffDate = null, ?Payroll $lastPaid = null): array
    {
        $daily = null;
        if ($employee->isHarian()) {
            $cutoff = $cutoffDate ?? Carbon::parse($month . '-01')->endOfMonth()->toDateString();
            $daily = $this->attendancePay->unpaidSummary($employee, $cutoff);
            $afterAt = $this->rollingCommissionAfter($lastPaid);
            $upToAt = Carbon::parse($cutoff)->endOfDay();
            $commissionTotal = $this->commissionService->forRollingPeriod($employee, $afterAt, $upToAt);
            $periodMonth = substr($daily['period_end'] ?? $cutoff, 0, 7);
        } else {
            $commissionTotal = $this->commissionService->forMonth($employee, $month);
            $periodMonth = $month;
        }

        $kasbonTotal = Kasbon::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->sum('amount');

        $debtDeduction = 0;
        $activeDebts = $employee->debts()->where('status', 'active')->get();
        $monthNum = substr($periodMonth, 5, 2);
        $year = substr($periodMonth, 0, 4);
        foreach ($activeDebts as $debt) {
            $pendingInstallment = $debt->installments()
                ->whereMonth('due_date', $monthNum)
                ->whereYear('due_date', $year)
                ->where('status', 'pending')
                ->first();

            if ($pendingInstallment) {
                $debtDeduction += $pendingInstallment->amount;
            }
        }

        return [$commissionTotal, $kasbonTotal, $debtDeduction, $activeDebts, $monthNum, $year, $daily, $periodMonth];
    }

    /**
     * Calculate payroll preview for an employee.
     *
     * Bulanan: returns saved values + `already_paid: true` if paid payroll exists for `month`.
     * Harian: calculates unpaid attendances/commissions since last payroll up to `cutoff_date`.
     */
    public function preview(Request $request): JsonResponse
    {
        [$validated, $employee] = $this->validatePayrollRequest($request);

        $pph21Amount = (float) ($validated['pph21_amount'] ?? 0);
        $bonus = (float) ($validated['bonus'] ?? 0);

        if ($employee->isHarian()) {
            $cutoffDate = $this->resolveHarianCutoff($validated);
            $lastPaid = $this->lastPaidPayroll($employee);
            [$commissionTotal, $kasbonTotal, $debtDeduction, , , , $daily, $periodMonth] =
                $this->calculateComponents($employee, substr($cutoffDate, 0, 7), $cutoffDate, $lastPaid);

            $hasUnpaidWork = ($daily['unpaid_hadir_days'] > 0) || ($commissionTotal > 0) || ($bonus > 0);
            $cleanDaily = Arr::except($daily, ['attendance_ids']);
            $baseSalary = (float) $daily['gross'];
            $mealDeduction = (float) ($daily['meal_deduction'] ?? 0);
            $netSalary = $baseSalary + $commissionTotal + $bonus - $kasbonTotal - $debtDeduction - $mealDeduction - $pph21Amount;

            return response()->json([
                'employee'          => $employee->only(['id', 'name', 'position', 'base_salary', 'commission_percent', 'salary_scheme']),
                'period_month'      => $periodMonth,
                'period_start'      => $daily['period_start'],
                'period_end'        => $daily['period_end'],
                'cutoff_date'       => $cutoffDate,
                'has_unpaid_work'   => $hasUnpaidWork,
                'base_salary'       => $baseSalary,
                'commission_amount' => (float) $commissionTotal,
                'kasbon_deduction'  => (float) $kasbonTotal,
                'debt_deduction'    => (float) $debtDeduction,
                'meal_deduction'    => $mealDeduction,
                'daily_breakdown'   => $cleanDaily,
                'pph21_amount'      => $pph21Amount,
                'bonus'             => $bonus,
                'net_salary'        => max(0, (float) $netSalary),
                'already_paid'      => false,
                'last_payroll'      => $lastPaid ? [
                    'id'           => $lastPaid->id,
                    'period_month' => $lastPaid->period_month,
                    'period_start' => $lastPaid->period_start?->format('Y-m-d'),
                    'period_end'   => $lastPaid->period_end?->format('Y-m-d'),
                    'paid_at'      => $lastPaid->paid_at?->toIso8601String(),
                    'net_salary'   => (float) $lastPaid->net_salary,
                ] : null,
            ]);
        }

        $month = $validated['month'];
        $existing = Payroll::where('employee_id', $employee->id)
            ->where('period_month', $month)
            ->where('status', 'paid')
            ->first();

        if ($existing) {
            return response()->json([
                'employee'           => $employee->only(['id', 'name', 'position', 'base_salary', 'commission_percent', 'salary_scheme']),
                'period_month'       => $month,
                'period_start'       => $existing->period_start?->format('Y-m-d'),
                'period_end'         => $existing->period_end?->format('Y-m-d'),
                'base_salary'        => (float) $existing->base_salary,
                'commission_amount'  => (float) $existing->commission_amount,
                'kasbon_deduction'   => (float) $existing->kasbon_deduction,
                'debt_deduction'     => (float) $existing->debt_deduction,
                'meal_deduction'     => (float) $existing->meal_deduction,
                'daily_breakdown'    => $existing->daily_breakdown,
                'pph21_amount'       => (float) $existing->pph21_amount,
                'bonus'              => (float) $existing->bonus,
                'net_salary'         => (float) $existing->net_salary,
                'already_paid'       => true,
                'payroll_id'         => $existing->id,
                'paid_at'            => $existing->paid_at,
            ]);
        }

        [$commissionTotal, $kasbonTotal, $debtDeduction] = $this->calculateComponents($employee, $month);

        $baseSalary = (float) $employee->base_salary;
        $netSalary = $baseSalary + $commissionTotal + $bonus - $kasbonTotal - $debtDeduction - $pph21Amount;

        return response()->json([
            'employee'           => $employee->only(['id', 'name', 'position', 'base_salary', 'commission_percent', 'salary_scheme']),
            'period_month'       => $month,
            'base_salary'        => $baseSalary,
            'commission_amount'  => (float) $commissionTotal,
            'kasbon_deduction'   => (float) $kasbonTotal,
            'debt_deduction'     => (float) $debtDeduction,
            'meal_deduction'     => 0.0,
            'daily_breakdown'    => null,
            'pph21_amount'       => $pph21Amount,
            'bonus'              => $bonus,
            'net_salary'         => max(0, (float) $netSalary),
            'already_paid'       => false,
        ]);
    }

    /**
     * Generate (or confirm) a payroll record. Sets status to "paid".
     */
    public function store(Request $request): JsonResponse
    {
        [$validated, $employee] = $this->validatePayrollRequest($request);

        $isHarian = $employee->isHarian();
        $cutoffDate = $isHarian ? $this->resolveHarianCutoff($validated) : null;
        $month = $isHarian ? substr($cutoffDate, 0, 7) : $validated['month'];

        if (! $isHarian) {
            $existing = Payroll::where('employee_id', $employee->id)
                ->where('period_month', $month)
                ->first();

            if ($existing && $existing->status === 'paid') {
                return response()->json(['message' => 'Payroll bulan ini sudah dibayar.', 'data' => $existing->load('employee')], 409);
            }
        }

        // K105d: pegawai nonaktif masih boleh digaji untuk periode berjalan/lalu (gaji terakhir), tidak untuk masa depan.
        if (! $employee->is_active) {
            if ($isHarian && $cutoffDate > now()->toDateString()) {
                return response()->json(['message' => "{$employee->name} sudah dinonaktifkan, gaji untuk tanggal ke depan tidak bisa dibuat."], 422);
            }
            if (! $isHarian && $month > now()->format('Y-m')) {
                return response()->json(['message' => "{$employee->name} sudah dinonaktifkan, gaji bulan depan tidak bisa dibuat."], 422);
            }
        }

        try {
            return DB::transaction(function () use ($employee, $isHarian, $month, $cutoffDate, $validated) {
                $employee = Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();

                $existing = null;
                $lastPaid = null;
                if ($isHarian) {
                    $lastPaid = $this->lastPaidPayroll($employee);
                } else {
                    $existing = Payroll::where('employee_id', $employee->id)
                        ->where('period_month', $month)
                        ->first();
                    if ($existing && $existing->status === 'paid') {
                        return response()->json(['message' => 'Payroll bulan ini sudah dibayar.', 'data' => $existing->load('employee')], 409);
                    }
                }

                [$commissionTotal, $kasbonTotal, $debtDeduction, $activeDebts, $monthNum, $year, $daily, $periodMonth] =
                    $this->calculateComponents($employee, $month, $cutoffDate, $lastPaid);

                $pph21Amount = (float) ($validated['pph21_amount'] ?? 0);
                $bonus = (float) ($validated['bonus'] ?? 0);

                if ($isHarian) {
                    $hasUnpaidWork = ($daily['unpaid_hadir_days'] > 0) || ($commissionTotal > 0) || ($bonus > 0);
                    if (! $hasUnpaidWork) {
                        return response()->json([
                            'message' => 'Belum ada absensi masuk yang belum dibayar sampai tanggal ' . \App\Support\Tanggal::fmt($cutoffDate) . '.',
                        ], 422);
                    }
                }

                $baseSalary = $daily ? $daily['gross'] : (float) $employee->base_salary;
                $mealDeduction = (float) ($daily['meal_deduction'] ?? 0);
                $netSalary = $baseSalary + $commissionTotal + $bonus - $kasbonTotal - $debtDeduction - $mealDeduction - $pph21Amount;

                // Reject if deductions exceed gross — return 422 with clear message
                if ($netSalary < 0) {
                    return response()->json([
                        'message' => 'Total potongan (kasbon + cicilan + uang makan + PPh 21) melebihi gaji bruto (termasuk bonus).',
                    ], 422);
                }

                $attendanceIds = $daily['attendance_ids'] ?? [];
                $cleanDaily = $daily ? Arr::except($daily, ['attendance_ids']) : null;

                if ($isHarian) {
                    $periodEnd = $daily['period_end'] ?? $cutoffDate;
                    $periodStart = $daily['period_start'] ?? $periodEnd;
                } else {
                    $periodStart = Carbon::parse($month . '-01')->startOfMonth()->toDateString();
                    $periodEnd = Carbon::parse($month . '-01')->endOfMonth()->toDateString();
                }

                $payload = [
                    'base_salary'       => $baseSalary,
                    'commission_amount' => $commissionTotal,
                    'kasbon_deduction'  => $kasbonTotal,
                    'debt_deduction'    => $debtDeduction,
                    'meal_deduction'    => $mealDeduction,
                    'daily_breakdown'   => $cleanDaily,
                    'pph21_amount'      => $pph21Amount,
                    'bonus'             => $bonus,
                    'net_salary'        => $netSalary,
                    'period_start'      => $periodStart,
                    'period_end'        => $periodEnd,
                    'status'            => 'paid',
                    'paid_at'           => now(),
                    'paid_by'           => auth()->id(),
                    'payer_entity_id'   => $validated['payer_entity_id'] ?? null,
                    'payer_auto_pool'   => (bool) ($validated['payer_auto_pool'] ?? false),
                ];

                if ($existing) {
                    // Update existing draft (bulanan)
                    $existing->update($payload);
                    $payroll = $existing;
                } else {
                    $payroll = Payroll::create($payload + [
                        'employee_id'  => $employee->id,
                        'period_month' => $periodMonth,
                    ]);
                }

                // Tautkan semua absensi unpaid <= cutoff_date ke slip gaji ini agar terkunci & tidak terhitung ulang.
                if ($isHarian && ! empty($attendanceIds)) {
                    Attendance::whereIn('id', $attendanceIds)
                        ->whereNull('payroll_id')
                        ->update(['payroll_id' => $payroll->id]);
                }

                // Tandai hanya kasbon yang benar-benar dipotong di payroll ini (approved).
                Kasbon::where('employee_id', $employee->id)
                    ->where('status', 'approved')
                    ->update(['status' => 'paid']);

                // Mark debt installments as paid
                foreach ($activeDebts as $debt) {
                    $installment = $debt->installments()
                        ->whereMonth('due_date', $monthNum)
                        ->whereYear('due_date', $year)
                        ->where('status', 'pending')
                        ->first();

                    if ($installment) {
                        $installment->update([
                            'status'     => 'paid',
                            'paid_date'  => now(),
                            'payroll_id' => $payroll->id,
                        ]);

                        // Update remaining debt amount
                        $debt->decrement('remaining_amount', $installment->amount);
                        if ($debt->remaining_amount <= 0) {
                            $debt->update(['status' => 'paid']);
                        }
                    }
                }

                // Post journal: Dr 6-3001 + Dr 6-3020 / Cr 1-1110 + Cr 1-1230
                $this->journalService->forPayroll($payroll);

                return response()->json([
                    'message' => 'Payroll berhasil dibayar.',
                    'warning' => \App\Services\ModalAwalService::takeWarning(), // K97a
                    'data'    => $payroll->load('employee'),
                ], 201);
            });
        } catch (JournalException $e) {
            return response()->json([
                'message'    => 'Pembayaran payroll dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        }
    }

    public const PAYDAY_KEY = 'payroll_day';

    /** K96c: tanggal gajian tetap tiap bulan (1-31); null = belum diatur, penanda jatuh di akhir bulan. */
    public static function paydayDay(): ?int
    {
        $v = (int) Setting::get(self::PAYDAY_KEY, 0);

        return $v >= 1 && $v <= 31 ? $v : null;
    }

    /** Tanggal gajian di bulan $month (hari dipotong ke hari terakhir bulan pendek, mis. 31 jadi 28 Feb). */
    public static function paydayFor(Carbon $month): string
    {
        $last = $month->daysInMonth;

        return $month->copy()->day(min(self::paydayDay() ?? $last, $last))->format('Y-m-d');
    }

    public function setPayday(Request $request): JsonResponse
    {
        $v = $request->validate(['payroll_day' => 'nullable|integer|min:1|max:31']);
        Setting::set(self::PAYDAY_KEY, $v['payroll_day'] ?? '');

        return response()->json(['payroll_day' => self::paydayDay()]);
    }

    public function destroy(Payroll $payroll): JsonResponse
    {
        if ($payroll->status === 'paid') {
            return response()->json(['message' => 'Gaji yang sudah dibayar tidak bisa dihapus.'], 422);
        }

        $payroll->delete();

        return response()->json(['message' => 'Payroll berhasil dihapus.']);
    }
}
