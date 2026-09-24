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

        if ($request->filled('date')) {
            $query->whereDate('date', $request->input('date'));
        } elseif (! $request->filled('month')) {
            $query->whereDate('date', Carbon::today());
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('month')) {
            $query->whereYear('date', substr($request->input('month'), 0, 4))
                  ->whereMonth('date', substr($request->input('month'), 5, 2));
        }

        return response()->json($query->orderBy('employee_id')->get());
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
}
