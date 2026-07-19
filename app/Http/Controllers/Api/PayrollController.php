<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Debt;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Payroll;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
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
     * Calculate payroll preview for an employee in a given month.
     */
    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'month'       => 'required|date_format:Y-m',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        $month = $validated['month'];

        // Commission: sum from commission records for this month
        $commissionTotal = $employee->commissions()
            ->where('period_month', $month)
            ->sum('commission_amount');

        // Kasbon: sum approved kasbons that haven't been deducted
        $kasbonTotal = Kasbon::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->sum('amount');

        // Debt: find active debts and get installment amount
        $debtDeduction = 0;
        $activeDebts = $employee->debts()->where('status', 'active')->get();
        foreach ($activeDebts as $debt) {
            // Check if there's a pending installment for this month
            $pendingInstallment = $debt->installments()
                ->whereMonth('due_date', substr($month, 5, 2))
                ->whereYear('due_date', substr($month, 0, 4))
                ->where('status', 'pending')
                ->first();

            if ($pendingInstallment) {
                $debtDeduction += $pendingInstallment->amount;
            }
        }

        $netSalary = $employee->base_salary + $commissionTotal - $kasbonTotal - $debtDeduction;

        return response()->json([
            'employee'           => $employee->only(['id', 'name', 'position', 'base_salary', 'commission_percent']),
            'period_month'       => $month,
            'base_salary'        => (float) $employee->base_salary,
            'commission_amount'  => (float) $commissionTotal,
            'kasbon_deduction'   => (float) $kasbonTotal,
            'debt_deduction'     => (float) $debtDeduction,
            'net_salary'         => max(0, (float) $netSalary),
        ]);
    }

    /**
     * Generate (or confirm) a payroll record. Sets status to "paid".
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'month'       => 'required|date_format:Y-m',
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

        // Calculate components
        $commissionTotal = $employee->commissions()
            ->where('period_month', $month)
            ->sum('commission_amount');

        $kasbonTotal = Kasbon::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->sum('amount');

        $debtDeduction = 0;
        $activeDebts = $employee->debts()->where('status', 'active')->get();
        foreach ($activeDebts as $debt) {
            $pendingInstallment = $debt->installments()
                ->whereMonth('due_date', substr($month, 5, 2))
                ->whereYear('due_date', substr($month, 0, 4))
                ->where('status', 'pending')
                ->first();

            if ($pendingInstallment) {
                $debtDeduction += $pendingInstallment->amount;
            }
        }

        $netSalary = $employee->base_salary + $commissionTotal - $kasbonTotal - $debtDeduction;

        if ($existing) {
            // Update existing draft
            $existing->update([
                'base_salary'       => $employee->base_salary,
                'commission_amount' => $commissionTotal,
                'kasbon_deduction'  => $kasbonTotal,
                'debt_deduction'    => $debtDeduction,
                'net_salary'        => max(0, $netSalary),
                'status'            => 'paid',
                'paid_at'           => now(),
                'paid_by'           => auth()->id(),
            ]);
            $payroll = $existing;
        } else {
            $payroll = Payroll::create([
                'employee_id'       => $employee->id,
                'period_month'      => $month,
                'base_salary'       => $employee->base_salary,
                'commission_amount' => $commissionTotal,
                'kasbon_deduction'  => $kasbonTotal,
                'debt_deduction'    => $debtDeduction,
                'net_salary'        => max(0, $netSalary),
                'status'            => 'paid',
                'paid_at'           => now(),
                'paid_by'           => auth()->id(),
            ]);
        }

        // Mark kasbons as paid
        Kasbon::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->update(['status' => 'paid']);

        // Mark debt installments as paid
        foreach ($activeDebts as $debt) {
            $installment = $debt->installments()
                ->whereMonth('due_date', substr($month, 5, 2))
                ->whereYear('due_date', substr($month, 0, 4))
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

        return response()->json([
            'message' => 'Payroll berhasil dibayar.',
            'data'    => $payroll->load('employee'),
        ], 201);
    }

    public function destroy(Payroll $payroll): JsonResponse
    {
        $payroll->delete();

        return response()->json(['message' => 'Payroll berhasil dihapus.']);
    }
}
