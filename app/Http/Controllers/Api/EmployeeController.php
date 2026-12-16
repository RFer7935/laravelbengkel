<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Payroll;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
                $emp->makeHidden(['base_salary', 'commission_percent', 'total_kasbon', 'total_debt', 'daily_rate', 'sunday_rate', 'meal_allowance']);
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
            'base_salary'       => [Rule::requiredIf(fn () => $request->input('salary_scheme') !== 'harian'), 'nullable', 'numeric', 'min:0'],
            'commission_percent'=> 'required|numeric|min:0|max:100',
            'is_active'         => 'boolean',
            'user_id'           => $this->userIdRule(),
        ] + $this->schemeRules($request), $this->messages());
        $validated['base_salary'] ??= 0;
        $validated['salary_scheme'] ??= 'bulanan';
        foreach (['daily_rate', 'sunday_rate', 'meal_allowance'] as $k) {
            $validated[$k] ??= 0;
        }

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
        return [
            'user_id.unique' => 'Akun login ini sudah terhubung ke pegawai lain.',
            'daily_rate.required' => 'Tarif harian Senin-Sabtu wajib diisi untuk pegawai harian.',
            'sunday_rate.required' => 'Tarif Minggu wajib diisi untuk pegawai harian.',
        ];
    }

    // K105d: skema gaji. Tarif wajib hanya untuk 'harian'; pegawai bulanan tidak berubah.
    private function schemeRules(Request $request, bool $partial = false): array
    {
        $harian = $request->input('salary_scheme') === 'harian';
        $need = $partial ? 'sometimes' : ($harian ? 'required' : 'nullable');

        return [
            'salary_scheme'  => ($partial ? 'sometimes' : 'nullable') . '|in:bulanan,harian',
            'daily_rate'     => $need . '|numeric|min:0',
            'sunday_rate'    => $need . '|numeric|min:0',
            'meal_allowance' => ($partial ? 'sometimes' : 'nullable') . '|numeric|min:0',
        ];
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
        ] + $this->schemeRules($request, true), $this->messages());

        // Pegawai harian wajib punya tarif: nilai akhir (kiriman atau yang tersimpan) tidak boleh kosong.
        $scheme = $validated['salary_scheme'] ?? $employee->salary_scheme;
        if ($scheme === 'harian' && ((float) ($validated['daily_rate'] ?? $employee->daily_rate) <= 0 || (float) ($validated['sunday_rate'] ?? $employee->sunday_rate) <= 0)) {
            return response()->json(['message' => 'Tarif harian Senin-Sabtu dan tarif Minggu wajib diisi untuk pegawai harian.'], 422);
        }

        $switch = array_key_exists('is_active', $validated) && (bool) $validated['is_active'] !== (bool) $employee->is_active;
        if ($switch && ! $validated['is_active'] && $employee->user_id && $employee->user_id === $request->user()?->id) {
            return response()->json(['message' => 'Anda tidak bisa menonaktifkan pegawai yang terhubung ke akun Anda sendiri.'], 422);
        }

        Employee::releaseTrashedUser($validated['user_id'] ?? null);
        DB::transaction(function () use ($employee, $validated, $switch) {
            $employee->update($validated);
            // K105d: nonaktif/aktif ikut ke akun login; akun dan pegawai tidak pernah dihapus.
            if ($switch && $employee->user_id) {
                User::whereKey($employee->user_id)->update(['is_active' => (bool) $validated['is_active']]);
            }
        });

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
            'status' => 'in:aktif,nonaktif,semua',
        ]);
        $period = $validated['period'] ?? 'monthly';

        $now = Carbon::now();
        $dateFrom = match ($period) {
            'weekly' => $now->copy()->startOfWeek(),
            'monthly' => $now->copy()->startOfMonth(),
            'yearly' => $now->copy()->startOfYear(),
        };

        // K105d: bawaan hanya pegawai aktif; 'nonaktif' / 'semua' untuk melihat yang sudah keluar.
        $status = $validated['status'] ?? 'aktif';
        $employees = Employee::with('user:id,username')
            ->when($status !== 'semua', fn ($q) => $q->where('is_active', $status === 'aktif'))
            ->orderBy('name')->get();

        $result = $employees->map(function ($emp) use ($dateFrom, $period) {
            $attendances = $emp->attendances()
                ->where('date', '>=', $dateFrom->toDateString())
                ->selectRaw("status, COUNT(*) as total")
                ->groupBy('status')
                ->pluck('total', 'status');

            $lastPayroll = Payroll::where('employee_id', $emp->id)
                ->where('status', 'paid')
                ->latest('paid_at')
                ->latest('id')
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
                'salary_scheme'     => $emp->salary_scheme,
                'daily_rate'        => (float) $emp->daily_rate,
                'sunday_rate'       => (float) $emp->sunday_rate,
                'meal_allowance'    => (float) $emp->meal_allowance,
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
                    'id'           => $lastPayroll->id,
                    'period_month' => $lastPayroll->period_month,
                    'period_start' => $lastPayroll->period_start?->format('Y-m-d'),
                    'period_end'   => $lastPayroll->period_end?->format('Y-m-d'),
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
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($p) => [
                'type'         => 'payroll',
                'id'           => $p->id,
                'period'       => $p->period_month,
                'period_start' => $p->period_start?->format('Y-m-d'),
                'period_end'   => $p->period_end?->format('Y-m-d'),
                'amount'       => (float) $p->net_salary,
                'status'       => $p->status,
                'paid_at'      => $p->paid_at?->toIso8601String(),
                'created_at'   => $p->created_at->toIso8601String(),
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
