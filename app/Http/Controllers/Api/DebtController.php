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
            $debt = DB::transaction(function () use ($validated, $startDate, $installmentAmount) {
                $debt = Debt::create($validated);

                // Generate installments
                for ($i = 1; $i <= $validated['installment_count']; $i++) {
                    $dueDate = $startDate->copy()->addMonths($i - 1);
                    DebtInstallment::create([
                        'debt_id'            => $debt->id,
                        'installment_number' => $i,
                        'amount'             => $i < $validated['installment_count'] ? $installmentAmount : round($validated['total_amount'] - ($installmentAmount * ($validated['installment_count'] - 1)), 2),
                        'due_date'           => $dueDate->format('Y-m-d'),
                        'status'             => 'pending',
                    ]);
                }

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

    public function update(Request $request, Debt $debt): JsonResponse
    {
        $validated = $request->validate([
            'description' => 'nullable|string|max:500',
            'status'      => 'in:active,paid,written_off',
        ]);

        if (isset($validated['status']) && $validated['status'] === 'paid') {
            $validated['remaining_amount'] = 0;
            $debt->installments()->update(['status' => 'paid', 'paid_date' => now()]);
        }

        $debt->update($validated);

        return response()->json($debt->load(['employee', 'installments']));
    }

    public function destroy(Debt $debt): JsonResponse
    {
        $debt->delete();

        return response()->json(['message' => 'Hutang berhasil dihapus.']);
    }
}
