<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Attendance::with('employee');

        // K2-Fix: pegawai may only see their own attendance rows.        $query = Attendance::with('employee');
        // Resolve the caller's employee_id (via employees.user_id = auth user id).
        // super_admin and kasir see everything.
        $user = $request->user();
        $isPegawai = $user && $user->hasRole('pegawai');
        $pegawaiEmployeeId = $isPegawai ? $user->employee?->id : null;

        // If pegawai supplies their own employee_id, allow it (validate match).
        // If pegawai supplies a different employee_id, deny.
        if ($isPegawai && $request->filled('employee_id')) {
            $requestedEmpId = (int) $request->input('employee_id');
            if ($pegawaiEmployeeId === null || $pegawaiEmployeeId !== $requestedEmpId) {
                return response()->json(['message' => 'Akses ditolak. Hanya bisa melihat absensi diri sendiri.'], 403);
            }
        }

        // pegawai: scope to own employee_id. If no employee row resolves,
        // the filter matches nothing → empty array (not all rows).
        if ($isPegawai) {
            $query->where('employee_id', $pegawaiEmployeeId ?? -1);
        }

        // non-pegawai: honor explicit employee_id filter from request
        if ($request->filled('employee_id') && !$isPegawai) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('date')) {
            $query->whereDate('date', $request->input('date'));
        } elseif (! $request->filled('month')) {
            $query->whereDate('date', Carbon::today());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('month')) {
            $query->whereYear('date', substr($request->input('month'), 0, 4))
                ->whereMonth('date', substr($request->input('month'), 5, 2));
        }

        $attendances = $query->orderBy('employee_id')->get();

        // Dashboard-pegawai helper: when summary=1, also return present-type counts
        // (present-type = 'Hadir') so the counters have a server-tested source.
        // Old shape (plain array) is preserved for all other callers (cashier/attendance,
        // pos-transaction, admin/employee, dashboard-cashier) which expect Array.isArray().
        if ($request->boolean('summary') && $request->filled('employee_id')) {
            $now = Carbon::now();
            $n = (int) $now->format('N'); // 1=Mon .. 7=Sun
            $weekStart = $now->copy()->subDays($n - 1)->startOfDay();
            $weekEnd = $weekStart->copy()->addDay(7);

            $month = $request->filled('month')
                ? $request->input('month')
                : $now->format('Y-m');
            $year = substr($month, 0, 4);
            $mon = substr($month, 5, 2);

            $base = Attendance::where('employee_id', $request->input('employee_id'));

            $weekly = (clone $base)
                ->whereDate('date', '>=', $weekStart->toDateString())
                ->whereDate('date', '<', $weekEnd->toDateString())
                ->where('status', 'Hadir')
                ->count();

            $monthly = (clone $base)
                ->whereYear('date', $year)
                ->whereMonth('date', $mon)
                ->where('status', 'Hadir')
                ->count();

            return response()->json([
                'data'    => $attendances,
                'summary' => [
                    'weekly'      => $weekly,
                    'monthly'     => $monthly,
                    'week_start'  => $weekStart->toDateString(),
                    'month'       => $month,
                ],
            ]);
        }

        return response()->json($attendances);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id'   => 'required|exists:employees,id',
            'date'          => 'required|date|date_format:Y-m-d',
            'status'        => 'required|in:Hadir,Izin,Sakit,Alfa',
            'check_in_time' => 'nullable|date_format:H:i',
            'check_out_time'=> 'nullable|date_format:H:i',
            'notes'         => 'nullable|string|max:500',
        ]);

        $validated['recorded_by'] = auth()->id();

        $attendance = Attendance::updateOrCreate(
            ['employee_id' => $validated['employee_id'], 'date' => $validated['date']],
            $validated
        );

        return response()->json($attendance->load('employee'), 201);
    }

    public function storeBulk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date'   => 'required|date|date_format:Y-m-d',
            'records' => 'required|array|min:1',
            'records.*.employee_id' => 'required|exists:employees,id',
            'records.*.status'      => 'required|in:Hadir,Izin,Sakit,Alfa',
            'records.*.notes'       => 'nullable|string|max:500',
        ]);

        $userId = auth()->id();
        $attendances = [];

        foreach ($validated['records'] as $record) {
            $att = Attendance::updateOrCreate(
                ['employee_id' => $record['employee_id'], 'date' => $validated['date']],
                [
                    'status'      => $record['status'],
                    'notes'       => $record['notes'] ?? null,
                    'recorded_by' => $userId,
                ]
            );
            $attendances[] = $att;
        }

        return response()->json([
            'message' => 'Absensi berhasil disimpan.',
            'data'    => Attendance::with('employee')
                ->whereDate('date', $validated['date'])
                ->orderBy('employee_id')
                ->get(),
        ]);
    }

    public function show(Attendance $attendance): JsonResponse
    {
        // K2-Fix: pegawai may only see their own attendance.
        $user = auth()->user();
        $isPegawai = $user && $user->hasRole('pegawai');
        $pegawaiEmployeeId = $isPegawai ? $user->employee?->id : null;

        // pegawai: must have an employee row AND the attendance must belong to them
        if ($isPegawai) {
            if ($pegawaiEmployeeId === null || $attendance->employee_id !== $pegawaiEmployeeId) {
                return response()->json(['message' => 'Akses ditolak. Anda hanya bisa melihat absensi diri sendiri.'], 403);
            }
        }

        return response()->json($attendance->load('employee'));
    }

    public function update(Request $request, Attendance $attendance): JsonResponse
    {
        $validated = $request->validate([
            'status'        => 'in:Hadir,Izin,Sakit,Alfa',
            'check_in_time' => 'nullable|date_format:H:i',
            'check_out_time'=> 'nullable|date_format:H:i',
            'notes'         => 'nullable|string|max:500',
        ]);

        $attendance->update($validated);

        return response()->json($attendance->load('employee'));
    }

    public function destroy(Attendance $attendance): JsonResponse
    {
        $attendance->delete();

        return response()->json(['message' => 'Absensi berhasil dihapus.']);
    }

    public function employeeCount(): JsonResponse
    {
        $count = Employee::where('is_active', true)->count();

        return response()->json(['count' => $count]);
    }
}
