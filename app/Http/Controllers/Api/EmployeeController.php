<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Payroll;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Employee::query();

        if ($request->filled('search')) {
            $q = $request->input('search');
            $query->where(function ($qb) use ($q) {
                $qb->where('name', 'like', "%{$q}%")
                    ->orWhere('position', 'like', "%{$q}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $employees = $query->orderBy('name')->get();

        // C11 privacy: pegawai may NOT see other employees' base_salary.
        // For non-super_admin/non-kasir roles, strip base_salary and commission_percent.
        // admin/kasir views still get full data since they need it.
        if (auth()->check() && auth()->user()->hasRole('pegawai')) {
            $employees = $employees->map(function ($emp) {
                // Hide sensitive salary fields - use makeHidden which works for appended attrs too
                $emp->makeHidden(['base_salary', 'commission_percent', 'total_kasbon', 'total_debt']);
                return $emp;
            });
        }

        return response()->json($employees);
    }

    /**
     * Get the Employee record linked to the currently logged-in User,
     * or null when unlinked. Hides salary/commission fields on purpose.
     */
    public function me(Request $request): JsonResponse
    {
        $employee = $request->user()?->employee;

        if (! $employee) {
            return response()->json(null);
        }

        return response()->json([
            'id'         => $employee->id,
            'name'       => $employee->name,
            'position'   => $employee->position,
            'is_active'  => $employee->is_active,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'position'          => 'required|string|max:255',
            'base_salary'       => 'required|numeric|min:0',
            'commission_percent'=> 'required|numeric|min:0|max:100',
            'is_active'         => 'boolean',
            'user_id'           => $this->userIdRule(),
        ], $this->messages());

        Employee::releaseTrashedUser($validated['user_id'] ?? null);
        $employee = Employee::create($validated);

        return response()->json($employee, 201);
    }

    // Satu akun login hanya boleh dipakai satu pegawai (pegawai terhapus tidak dihitung).
    private function userIdRule(?int $ignoreId = null): array
    {
        return ['nullable', 'exists:users,id', \Illuminate\Validation\Rule::unique('employees', 'user_id')->whereNull('deleted_at')->ignore($ignoreId)];
    }

    private function messages(): array
    {
        return ['user_id.unique' => 'Akun login ini sudah terhubung ke pegawai lain.'];
    }

    public function show(Employee $employee): JsonResponse
    {
        $employee->load(['attendances' => function ($q) {
            $q->latest('date')->limit(30);
        }]);

        return response()->json($employee);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'name'              => 'string|max:255',
            'position'          => 'string|max:255',
            'base_salary'       => 'numeric|min:0',
            'commission_percent'=> 'numeric|min:0|max:100',
            'is_active'         => 'boolean',
            'user_id'           => $this->userIdRule($employee->id),
        ], $this->messages());

        Employee::releaseTrashedUser($validated['user_id'] ?? null);
        $employee->update($validated);

        return response()->json($employee);
    }

    public function destroy(Employee $employee): JsonResponse
    {
        $hasPaidPayroll = \App\Models\Payroll::where('employee_id', $employee->id)
            ->where('status', 'paid')
            ->exists();

        if ($hasPaidPayroll) {
            return response()->json([
                'message' => 'Pegawai ini sudah punya slip gaji. Nonaktifkan saja, jangan dihapus.',
            ], 422);
        }

        // Lepas akun login agar bisa dihubungkan ke pegawai lain.
        $employee->update(['user_id' => null]);
        $employee->delete();

        return response()->json(['message' => 'Pegawai berhasil dihapus.']);
    }

    /**
     * Employee summary with attendance stats per period.
     */
    public function summary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'period' => 'in:weekly,monthly,yearly',
        ]);
        $period = $validated['period'] ?? 'monthly';

        $now = Carbon::now();
        $dateFrom = match ($period) {
            'weekly' => $now->copy()->startOfWeek(),
            'monthly' => $now->copy()->startOfMonth(),
            'yearly' => $now->copy()->startOfYear(),
        };

        $employees = Employee::with('user:id,username')->where('is_active', true)->orderBy('name')->get();

        $result = $employees->map(function ($emp) use ($dateFrom, $period) {
            $attendances = $emp->attendances()
                ->where('date', '>=', $dateFrom->toDateString())
                ->selectRaw("status, COUNT(*) as total")
                ->groupBy('status')
                ->pluck('total', 'status');

            $lastPayroll = Payroll::where('employee_id', $emp->id)
                ->where('status', 'paid')
                ->latest('paid_at')
                ->first();

            $lastKasbon = Kasbon::where('employee_id', $emp->id)
                ->latest('created_at')
                ->first();

            $lastCuti = Attendance::where('employee_id', $emp->id)
                ->whereIn('status', ['Izin', 'Sakit'])
                ->latest('date')
                ->first();

            return [
                'id'                => $emp->id,
                'name'              => $emp->name,
                'position'          => $emp->position,
                'base_salary'       => (float) $emp->base_salary,
                'commission_percent'=> (float) $emp->commission_percent,
                'is_active'         => $emp->is_active,
                'user_id'           => $emp->user_id,
                'username'          => $emp->user?->username,
                'total_kasbon'      => $emp->total_kasbon,
                'total_debt'        => $emp->total_debt,
                'attendance'        => [
                    'Hadir'  => (int) ($attendances['Hadir'] ?? 0),
                    'Izin'   => (int) ($attendances['Izin'] ?? 0),
                    'Sakit'  => (int) ($attendances['Sakit'] ?? 0),
                    'Alfa'   => (int) ($attendances['Alfa'] ?? 0),
                    'total'  => array_sum($attendances->toArray()),
                ],
                'last_payroll'      => $lastPayroll ? [
                    'period_month' => $lastPayroll->period_month,
                    'net_salary'   => (float) $lastPayroll->net_salary,
                    'paid_at'      => $lastPayroll->paid_at?->toIso8601String(),
                ] : null,
                'last_kasbon'       => $lastKasbon ? [
                    'amount'   => (float) $lastKasbon->amount,
                    'status'   => $lastKasbon->status,
                    'reason'   => $lastKasbon->reason,
                    'date'     => $lastKasbon->created_at->toIso8601String(),
                ] : null,
                'last_cuti'         => $lastCuti ? [
                    'status' => $lastCuti->status,
                    'date'   => $lastCuti->date,
                    'notes'  => $lastCuti->notes,
                ] : null,
            ];
        });

        return response()->json([
            'period'   => $period,
            'date_from'=> $dateFrom->toDateString(),
            'employees'=> $result,
        ]);
    }

    /**
     * Employee timeline — payrolls, kasbons, cuti.
     */
    public function timeline(Employee $employee): JsonResponse
    {
        $payrolls = Payroll::where('employee_id', $employee->id)
            ->orderBy('period_month', 'desc')
            ->get()
            ->map(fn ($p) => [
                'type'       => 'payroll',
                'period'     => $p->period_month,
                'amount'     => (float) $p->net_salary,
                'status'     => $p->status,
                'paid_at'    => $p->paid_at?->toIso8601String(),
                'created_at' => $p->created_at->toIso8601String(),
            ]);

        $kasbons = Kasbon::where('employee_id', $employee->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn ($k) => [
                'type'       => 'kasbon',
                'amount'     => (float) $k->amount,
                'status'     => $k->status,
                'reason'     => $k->reason,
                'created_at' => $k->created_at->toIso8601String(),
            ]);

        $cuti = Attendance::where('employee_id', $employee->id)
            ->whereIn('status', ['Izin', 'Sakit'])
            ->orderBy('date', 'desc')
            ->get()
            ->map(fn ($a) => [
                'type'   => 'cuti',
                'status' => $a->status,
                'date'   => $a->date,
                'notes'  => $a->notes,
            ]);

        $timeline = collect([...$payrolls, ...$kasbons, ...$cuti])
            ->sortByDesc('created_at')
            ->values();

        return response()->json([
            'employee' => $employee->only(['id', 'name', 'position']),
            'timeline' => $timeline,
        ]);
    }
}
