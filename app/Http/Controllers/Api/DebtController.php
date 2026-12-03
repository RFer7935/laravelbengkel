<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Services\PayrollJournalService;
use App\Exceptions\JournalException;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DebtController extends Controller
{
    public function __construct(
        protected PayrollJournalService $journalService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Debt::with('employee', 'installments');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        return response()->json($query->latest()->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id'       => 'required|exists:employees,id',
            'total_amount'      => 'required|numeric|min:0',
            'installment_count' => 'required|integer|min:1',
            'description'       => 'nullable|string|max:500',
            'start_date'        => 'required|date|date_format:Y-m-d',
        ]);

        $installmentAmount = round($validated['total_amount'] / $validated['installment_count'], 2);
        $startDate = Carbon::parse($validated['start_date']);

        $validated['remaining_amount'] = $validated['total_amount'];
        $validated['installment_amount'] = $installmentAmount;
        $validated['status'] = 'active';
        $validated['end_date'] = $startDate->copy()->addMonths($validated['installment_count'])->format('Y-m-d');
        $validated['created_by'] = auth()->id();

        try {
            $debt = DB::transaction(function () use ($validated) {
                $debt = Debt::create($validated);

                $this->generateInstallments($debt);

                // Post journal: Dr 1-1230 / Cr 1-1110 = total_amount
                $this->journalService->forDebt($debt);

                return $debt;
            });

            return response()->json($debt->load(['employee', 'installments']), 201);
        } catch (JournalException $e) {
            return response()->json([
                'message'    => 'Pembuatan hutang dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        }
    }

    public function show(Debt $debt): JsonResponse
    {
        return response()->json($debt->load(['employee', 'installments']));
    }

    /** Jadwal cicilan bulanan dari start_date; cicilan terakhir menampung sisa pembulatan. */
    private function generateInstallments(Debt $debt): void
    {
        $startDate = Carbon::parse($debt->start_date);
        $count = (int) $debt->installment_count;
        $each = (float) $debt->installment_amount;
        for ($i = 1; $i <= $count; $i++) {
            DebtInstallment::create([
                'debt_id'            => $debt->id,
                'installment_number' => $i,
                'amount'             => $i < $count ? $each : round((float) $debt->total_amount - ($each * ($count - 1)), 2),
                'due_date'           => $startDate->copy()->addMonths($i - 1)->format('Y-m-d'),
                'status'             => 'pending',
            ]);
        }
    }

    /** K96c: utang yang cicilannya sudah dibayar/dipotong gaji tidak boleh diubah jadwalnya atau dihapus. */
    private function paidInstallmentMessage(Debt $debt, string $aksi): ?string
    {
        $paid = $debt->installments()->where(fn ($q) => $q->where('status', 'paid')->orWhereNotNull('payroll_id'))
            ->orderBy('installment_number')->first();

        return $paid ? "Utang tidak bisa {$aksi}: cicilan ke-{$paid->installment_number} sudah dibayar/dipotong dari gaji." : null;
    }

    public function update(Request $request, Debt $debt): JsonResponse
    {
        $validated = $request->validate([
            'description'       => 'nullable|string|max:500',
            'status'            => 'in:active,paid,written_off',
            'total_amount'      => 'sometimes|numeric|min:1',
            'installment_count' => 'sometimes|integer|min:1|max:120',
            'start_date'        => 'sometimes|date|date_format:Y-m-d',
        ]);

        $schedule = array_intersect_key($validated, array_flip(['total_amount', 'installment_count', 'start_date']));

        if ($schedule) {
            try {
                return DB::transaction(function () use ($debt, $validated, $schedule) {
                    $debt = Debt::lockForUpdate()->findOrFail($debt->id);
                    if ($msg = $this->paidInstallmentMessage($debt, 'diubah')) {
                        return response()->json(['message' => $msg], 422);
                    }
                    if ($debt->status !== 'active') {
                        return response()->json(['message' => 'Hanya utang berstatus active yang bisa diubah nominal/jadwalnya.'], 422);
                    }

                    $total = (float) ($schedule['total_amount'] ?? $debt->total_amount);
                    $count = (int) ($schedule['installment_count'] ?? $debt->installment_count);
                    $start = Carbon::parse($schedule['start_date'] ?? $debt->start_date);

                    $this->journalService->reverseFor(Debt::class, $debt->id, 'ubah utang pegawai ID ' . $debt->id);
                    $debt->installments()->delete();
                    $debt->update([
                        'total_amount'       => $total,
                        'remaining_amount'   => $total,
                        'installment_count'  => $count,
                        'installment_amount' => round($total / $count, 2),
                        'start_date'         => $start->format('Y-m-d'),
                        'end_date'           => $start->copy()->addMonths($count)->format('Y-m-d'),
                        'description'        => array_key_exists('description', $validated) ? $validated['description'] : $debt->description,
                    ]);
                    $this->generateInstallments($debt);
                    $this->journalService->forDebt($debt);

                    return response()->json($debt->load(['employee', 'installments']));
                });
            } catch (JournalException $e) {
                return response()->json([
                    'message'    => 'Perubahan utang dibatalkan karena pembukuan gagal. Hubungi admin.',
                    'error_code' => 'journal_failed',
                    'details'    => $e->getMessage(),
                ], 500);
            }
        }

        if (isset($validated['status']) && $validated['status'] === 'paid') {
            $validated['remaining_amount'] = 0;
            $debt->installments()->update(['status' => 'paid', 'paid_date' => now()]);
        }

        $debt->update($validated);

        return response()->json($debt->load(['employee', 'installments']));
    }

    public function destroy(Debt $debt): JsonResponse
    {
        try {
            return DB::transaction(function () use ($debt) {
                $debt = Debt::lockForUpdate()->findOrFail($debt->id);
                if ($msg = $this->paidInstallmentMessage($debt, 'dihapus')) {
                    return response()->json(['message' => $msg], 422);
                }

                $this->journalService->reverseFor(Debt::class, $debt->id, 'hapus utang pegawai ID ' . $debt->id);
                $debt->installments()->delete();
                $debt->delete();

                return response()->json(['message' => 'Hutang berhasil dihapus.']);
            });
        } catch (JournalException $e) {
            return response()->json([
                'message'    => 'Penghapusan utang dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        }
    }
}
