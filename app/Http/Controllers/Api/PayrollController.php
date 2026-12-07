<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
use Illuminate\Support\Facades\DB;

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

        return response()->json($query->orderBy('created_at', 'desc')->get());
    }

    public function show(Payroll $payroll): JsonResponse
    {
        return response()->json($payroll->load('employee'));
    }

    /**
     * Komponen payroll: komisi bulan itu, kasbon approved (belum pernah dibayar),
     * cicilan hutang jatuh tempo bulan itu. Dipakai preview() + store().
     * Kasbon 'paid' = sudah dipotong di payroll sebelumnya — tidak dipotong ulang.
     * ponytail: kasbon tanpa kolom periode — semua approved terpotong sekaligus di payroll ini;
     * cicilan kasbon per bulan: tambah kolom payroll_id di kasbons + whereNull('payroll_id')
     */
    private function calculateComponents(Employee $employee, string $month): array
    {
        $commissionTotal = $this->commissionService->forMonth($employee, $month);

        $kasbonTotal = Kasbon::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->sum('amount');

        $debtDeduction = 0;
        $activeDebts = $employee->debts()->where('status', 'active')->get();
        $monthNum = substr($month, 5, 2);
        $year = substr($month, 0, 4);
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

        // K105d: pegawai harian: gaji pokok = upah hari hadir bulan itu, uang makan yang diambil dipotong. Bulanan: null.
        $daily = $employee->isHarian() ? $this->attendancePay->monthSummary($employee, $month) : null;

        return [$commissionTotal, $kasbonTotal, $debtDeduction, $activeDebts, $monthNum, $year, $daily];
    }

    /**
     * Calculate payroll preview for an employee in a given month.
     *
     * If a saved payroll (status = 'paid') already exists for this employee+period,
     * the preview returns the SAVED values instead of recomputing, plus
     * `already_paid: true`.
     */
    public function preview(Request $request): JsonResponse
    {
        \App\Services\ModalAwalService::normalizePayer($request); // K97a: "auto" = Modal Awal otomatis
        \App\Services\ModalAwalService::takeWarning();
        $validated = $request->validate([
            'employee_id'  => 'required|exists:employees,id',
            'month'        => 'required|date_format:Y-m',
            'pph21_amount' => 'nullable|numeric|min:0',
            'bonus'        => 'nullable|numeric|min:0',
            'payer_entity_id' => 'nullable|integer|exists:entities,id', // K95h: dibayar dari (default ABC)
            'payer_auto_pool' => 'nullable|boolean',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        $month = $validated['month'];

        $existing = Payroll::where('employee_id', $employee->id)
            ->where('period_month', $month)
            ->where('status', 'paid')
            ->first();

        if ($existing) {
            return response()->json([
                'employee'           => $employee->only(['id', 'name', 'position', 'base_salary', 'commission_percent', 'salary_scheme']),
                'period_month'       => $month,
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

        [$commissionTotal, $kasbonTotal, $debtDeduction, , , , $daily] = $this->calculateComponents($employee, $month);

        $pph21Amount = (float) ($validated['pph21_amount'] ?? 0);

        $bonus = (float) ($validated['bonus'] ?? 0);

        $baseSalary = $daily ? $daily['gross'] : (float) $employee->base_salary;
        $mealDeduction = (float) ($daily['meal_deduction'] ?? 0);
        $netSalary = $baseSalary + $commissionTotal + $bonus - $kasbonTotal - $debtDeduction - $mealDeduction - $pph21Amount;

        return response()->json([
            'employee'           => $employee->only(['id', 'name', 'position', 'base_salary', 'commission_percent', 'salary_scheme']),
            'period_month'       => $month,
            'base_salary'        => $baseSalary,
            'commission_amount'  => (float) $commissionTotal,
            'kasbon_deduction'   => (float) $kasbonTotal,
            'debt_deduction'     => (float) $debtDeduction,
            'meal_deduction'     => $mealDeduction,
            'daily_breakdown'    => $daily,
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
        \App\Services\ModalAwalService::normalizePayer($request); // K97a: "auto" = Modal Awal otomatis
        \App\Services\ModalAwalService::takeWarning();
        $validated = $request->validate([
            'employee_id'  => 'required|exists:employees,id',
            'month'        => 'required|date_format:Y-m',
            'pph21_amount' => 'nullable|numeric|min:0',
            'bonus'        => 'nullable|numeric|min:0',
            'payer_entity_id' => 'nullable|integer|exists:entities,id', // K95h: dibayar dari (default ABC)
            'payer_auto_pool' => 'nullable|boolean',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        $month = $validated['month'];

        // Check if already exists
        $existing = Payroll::where('employee_id', $employee->id)
            ->where('period_month', $month)
            ->first();

        if ($existing && $existing->status === 'paid') {
            return response()->json(['message' => 'Payroll bulan ini sudah dibayar.', 'data' => $existing->load('employee')], 409);
        }

        // K105d: pegawai nonaktif masih boleh digaji untuk bulan berjalan/lalu (gaji terakhir), tidak untuk bulan depan.
        if (! $employee->is_active && $month > now()->format('Y-m')) {
            return response()->json(['message' => "{$employee->name} sudah dinonaktifkan, gaji bulan depan tidak bisa dibuat."], 422);
        }

        try {
            return DB::transaction(function () use ($employee, $month, $existing, $validated) {
                [$commissionTotal, $kasbonTotal, $debtDeduction, $activeDebts, $monthNum, $year, $daily] =
                    $this->calculateComponents($employee, $month);

                $pph21Amount = (float) ($validated['pph21_amount'] ?? 0);

                $bonus = (float) ($validated['bonus'] ?? 0);

                $baseSalary = $daily ? $daily['gross'] : $employee->base_salary;
                $mealDeduction = (float) ($daily['meal_deduction'] ?? 0);
                $netSalary = $baseSalary + $commissionTotal + $bonus - $kasbonTotal - $debtDeduction - $mealDeduction - $pph21Amount;

                // Reject if deductions exceed gross — return 422 with clear message
                if ($netSalary < 0) {
                    return response()->json([
                        'message' => 'Total potongan (kasbon + cicilan + uang makan + PPh 21) melebihi gaji bruto (termasuk bonus).',
                    ], 422);
                }

                $payload = [
                    'base_salary'       => $baseSalary,
                    'commission_amount' => $commissionTotal,
                    'kasbon_deduction'  => $kasbonTotal,
                    'debt_deduction'    => $debtDeduction,
                    'meal_deduction'    => $mealDeduction,
                    'daily_breakdown'   => $daily,
                    'pph21_amount'      => $pph21Amount,
                    'bonus'             => $bonus,
                    'net_salary'        => $netSalary,
                    'status'            => 'paid',
                    'paid_at'           => now(),
                    'paid_by'           => auth()->id(),
                    'payer_entity_id'   => $validated['payer_entity_id'] ?? null,
                    'payer_auto_pool'   => (bool) ($validated['payer_auto_pool'] ?? false),
                ];

                if ($existing) {
                    // Update existing draft
                    $existing->update($payload);
                    $payroll = $existing;
                } else {
                    $payroll = Payroll::create($payload + [
                        'employee_id'  => $employee->id,
                        'period_month' => $month,
                    ]);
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
                            'status'    => 'paid',
                            'paid_date' => now(),
                            'payroll_id'=> $payroll->id,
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
