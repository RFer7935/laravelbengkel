<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kasbon;
use App\Services\PayrollJournalService;
use App\Exceptions\JournalException;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
     * - amount: only while status=pending or approved (belum dipotong gaji / belum lunas), AND only by
     *   super_admin -- amount feeds PayrollController's live kasbon_deduction sum and, once approved,
     *   the books (K96c: jurnal lama dibalik, jurnal baru diposting dengan nominal baru).
     * - employee_id: never accepted here, moving a debt to a different employee must go
     *   through delete+recreate, not a field edit.
     */
    public function update(Request $request, Kasbon $kasbon): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'sometimes|nullable|string|max:500',
            'amount' => 'sometimes|numeric|min:1000',
        ]);

        if (array_key_exists('amount', $validated)) {
            if (!$request->user() || !$request->user()->isSuperAdmin()) {
                return response()->json(['message' => 'Hanya Super Admin yang dapat mengubah nominal kasbon.'], 403);
            }
        }

        try {
            return DB::transaction(function () use ($kasbon, $validated) {
                $kasbon = Kasbon::lockForUpdate()->findOrFail($kasbon->id);

                if (array_key_exists('amount', $validated)) {
                    if (!in_array($kasbon->status, ['pending', 'approved'], true)) {
                        return response()->json(['message' => 'Nominal kasbon yang sudah dipotong gaji, lunas, atau ditolak tidak bisa diubah.'], 400);
                    }
                    if ($kasbon->status === 'approved' && (float) $validated['amount'] !== (float) $kasbon->amount) {
                        $this->journalService->reverseFor(Kasbon::class, $kasbon->id, 'ubah kasbon ID ' . $kasbon->id);
                        $kasbon->update($validated);
                        $this->journalService->forKasbon($kasbon);

                        return response()->json($kasbon->load('employee'));
                    }
                }

                $kasbon->update($validated);

                return response()->json($kasbon->load('employee'));
            });
        } catch (JournalException $e) {
            return response()->json([
                'message'    => 'Perubahan kasbon dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * K96c: pegawai melunasi kasbon sebelum gajian. Hanya kasbon approved (belum dipotong gaji).
     * Jurnal Dr kas/bank pilihan / Cr 1-1230; kasbon lunas tidak ikut dipotong di payroll berikutnya.
     */
    public function lunas(Request $request, Kasbon $kasbon): JsonResponse
    {
        $validated = $request->validate([
            'paid_date'    => 'required|date|date_format:Y-m-d|before_or_equal:today',
            'account_code' => ['required', 'string', Rule::exists('chart_of_accounts', 'code')->where('is_cash_bank', true)],
        ]);

        try {
            return DB::transaction(function () use ($kasbon, $validated) {
                $kasbon = Kasbon::lockForUpdate()->findOrFail($kasbon->id);
                if ($kasbon->status !== 'approved') {
                    return response()->json(['message' => 'Hanya kasbon yang sudah disetujui dan belum dipotong gaji yang bisa dilunasi.'], 422);
                }

                $kasbon->update([
                    'status'              => 'lunas',
                    'repaid_at'           => $validated['paid_date'],
                    'repaid_account_code' => $validated['account_code'],
                    'repaid_by'           => auth()->id(),
                ]);
                $this->journalService->forKasbonLunas($kasbon);

                return response()->json($kasbon->load('employee'));
            });
        } catch (JournalException $e) {
            return response()->json([
                'message'    => 'Pelunasan kasbon dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * K96c: kasbon + tanggal gajian untuk kalender absensi (per bulan, opsional per pegawai).
     * Tanggal kasbon = tanggal disetujui (jurnal), atau tanggal diajukan bila belum disetujui. Ditolak tidak tampil.
     */
    public function calendar(Request $request): JsonResponse
    {
        $request->validate([
            'month'       => 'required|date_format:Y-m',
            'employee_id' => 'nullable|integer',
        ]);

        // '-01' wajib: tanpa hari, Carbon memakai tanggal hari ini, sehingga Februari jadi Maret pada tanggal 29-31.
        $start = Carbon::parse($request->input('month') . '-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $query = Kasbon::with('employee:id,name')
            ->where('status', '!=', 'rejected')
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('approved_at', [$start, $end])
                  ->orWhere(fn ($w) => $w->whereNull('approved_at')->whereBetween('created_at', [$start, $end]));
            });

        $user = $request->user();
        if ($user && $user->hasRole('pegawai')) {
            $query->where('employee_id', $user->employee?->id ?? -1);
        } elseif ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        $kasbons = $query->orderBy('id')->get()->map(fn (Kasbon $k) => [
            'id'       => $k->id,
            'date'     => ($k->approved_at ?? $k->created_at)->format('Y-m-d'),
            'amount'   => (float) $k->amount,
            'status'   => $k->status,
            'reason'   => $k->reason,
            'employee' => $k->employee?->name,
        ])->values();

        return response()->json([
            'kasbons'     => $kasbons,
            'payday'      => PayrollController::paydayFor($start),
            'payday_day'  => PayrollController::paydayDay(),
        ]);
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

    /**
     * K96c: pending/ditolak boleh dihapus kasir atau admin. Kasbon approved (belum dipotong gaji) hanya Super Admin,
     * dan jurnalnya dibalik. Sudah dipotong gaji atau lunas: ditolak.
     */
    public function destroy(Kasbon $kasbon): JsonResponse
    {
        try {
            return DB::transaction(function () use ($kasbon) {
                $kasbon = Kasbon::lockForUpdate()->findOrFail($kasbon->id);

                if (in_array($kasbon->status, ['paid', 'lunas'], true)) {
                    return response()->json(['message' => $kasbon->status === 'paid'
                        ? 'Kasbon yang sudah disetujui tidak bisa dihapus setelah dipotong dari gaji.'
                        : 'Kasbon yang sudah lunas tidak bisa dihapus.'], 422);
                }
                if ($kasbon->status === 'approved') {
                    if (! auth()->user()?->isSuperAdmin()) {
                        return response()->json(['message' => 'Hanya Super Admin yang dapat menghapus kasbon yang sudah disetujui.'], 403);
                    }
                    $this->journalService->reverseFor(Kasbon::class, $kasbon->id, 'hapus kasbon ID ' . $kasbon->id);
                }

                $kasbon->delete();

                return response()->json(['message' => 'Kasbon berhasil dihapus.']);
            });
        } catch (JournalException $e) {
            return response()->json([
                'message'    => 'Penghapusan kasbon dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        }
    }
}
