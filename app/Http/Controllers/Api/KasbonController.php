<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kasbon;
use App\Services\PayrollJournalService;
use App\Exceptions\JournalException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KasbonController extends Controller
{
    public function __construct(
        protected PayrollJournalService $journalService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Kasbon::with('employee');

        // K2-R5: pegawai may only see their own kasbon rows.
        $user = $request->user();
        $isPegawai = $user && $user->hasRole('pegawai');
        $pegawaiEmployeeId = $isPegawai ? $user->employee?->id : null;

        if ($isPegawai) {
            // pegawai: always scope to own employee. If no employee resolves,
            // ?? -1 matches nothing → empty array.
            $query->where('employee_id', $pegawaiEmployeeId ?? -1);
        } else {
            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }

            if ($request->filled('employee_id')) {
                $query->where('employee_id', $request->input('employee_id'));
            }
        }

        $kasbons = $query->latest()->get();

        // Dashboard-pegawai "Total Kasbon (Kasbon berjalan)" = approved only.
        // Paid = already deducted from payroll (not outstanding); pending/rejected
        // are not disbursed. Old callers (cashier/attendance, admin/employee) never
        // send summary=1, so the plain array shape is preserved for them.
        if ($request->boolean('summary') && $request->filled('employee_id')) {
            $totalApproved = Kasbon::where('employee_id', $request->input('employee_id'))
                ->where('status', 'approved')
                ->sum('amount');

            return response()->json([
                'data'            => $kasbons,
                'total_approved'  => (float) $totalApproved,
            ]);
        }

        return response()->json($kasbons);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'amount'      => 'required|numeric|min:1000',
            'reason'      => 'nullable|string|max:500',
        ]);

        // K15a: pegawai forces own employee_id; ignore any other value sent
        if (auth()->check() && auth()->user()->hasRole('pegawai')) {
            $ownEmployee = auth()->user()->employee;
            if (! $ownEmployee) {
                return response()->json(['message' => 'Akun Anda belum tertaut ke data pegawai.'], 422);
            }
            $validated['employee_id'] = $ownEmployee->id;
        }

        $validated['requested_by'] = auth()->id();

        $kasbon = Kasbon::create($validated);

        return response()->json($kasbon->load('employee'), 201);
    }

    public function show(Kasbon $kasbon): JsonResponse
    {
        // K2-R5: pegawai may only see their own kasbon.
        $user = auth()->user();
        $isPegawai = $user && $user->hasRole('pegawai');
        $pegawaiEmployeeId = $isPegawai ? $user->employee?->id : null;

        if ($isPegawai && ($pegawaiEmployeeId === null || $kasbon->employee_id !== $pegawaiEmployeeId)) {
            return response()->json(['message' => 'Akses ditolak. Anda hanya bisa melihat kasbon diri sendiri.'], 403);
        }

        return response()->json($kasbon->load('employee'));
    }

    /**
     * Update reason/amount on a kasbon.
     *
     * - reason: editable at any status, any role allowed by the route (super_admin, kasir).
     * - amount: only while status=pending (same 400 status-guard shape as approve()/
     *   reject() in this controller), AND only by super_admin -- amount feeds
     *   PayrollController's live kasbon_deduction sum, so this is more sensitive than a
     *   text field and needs the tighter role check on top of the route middleware.
     * - employee_id: never accepted here, moving a debt to a different employee must go
     *   through delete+recreate, not a field edit.
     */
    public function update(Request $request, Kasbon $kasbon): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'sometimes|nullable|string|max:500',
            'amount' => 'sometimes|numeric|min:0',
        ]);

        if (array_key_exists('amount', $validated)) {
            if ($kasbon->status !== 'pending') {
                return response()->json(['message' => 'Nominal kasbon yang sudah diproses tidak bisa diubah.'], 400);
            }
            if (!$request->user() || !$request->user()->isSuperAdmin()) {
                return response()->json(['message' => 'Hanya Super Admin yang dapat mengubah nominal kasbon.'], 403);
            }
        }

        $kasbon->update($validated);

        return response()->json($kasbon->load('employee'));
    }

    public function approve(Kasbon $kasbon): JsonResponse
    {
        if ($kasbon->status !== 'pending') {
            return response()->json(['message' => 'Kasbon sudah diproses.'], 400);
        }

        try {
            return DB::transaction(function () use ($kasbon) {
                $kasbon->update([
                    'status'      => 'approved',
                    'approved_by' => auth()->id(),
                    'approved_at' => now(),
                ]);

                // Post journal: Dr 1-1230 / Cr 1-1110 = kasbon amount
                $this->journalService->forKasbon($kasbon);

                return response()->json($kasbon->load('employee'));
            });
        } catch (JournalException $e) {
            return response()->json([
                'message'    => 'Persetujuan kasbon dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        }
    }

    public function reject(Request $request, Kasbon $kasbon): JsonResponse
    {
        if ($kasbon->status !== 'pending') {
            return response()->json(['message' => 'Kasbon sudah diproses.'], 400);
        }

        $kasbon->update([
            'status'      => 'rejected',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        return response()->json($kasbon->load('employee'));
    }

    public function destroy(Kasbon $kasbon): JsonResponse
    {
        if (in_array($kasbon->status, ['approved', 'paid'])) {
            return response()->json(['message' => 'Kasbon yang sudah disetujui tidak bisa dihapus.'], 422);
        }

        $kasbon->delete();

        return response()->json(['message' => 'Kasbon berhasil dihapus.']);
    }
}
