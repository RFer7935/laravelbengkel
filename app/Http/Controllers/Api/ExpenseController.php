<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\JournalException;
use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Expense;
use App\Services\ExpenseJournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ExpenseController extends Controller
{
    protected ExpenseJournalService $expenseJournalService;

    public function __construct(ExpenseJournalService $expenseJournalService)
    {
        $this->expenseJournalService = $expenseJournalService;
    }

    public function index(Request $request): JsonResponse
    {
        $query = Expense::with(['entity', 'creator']);

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('expense_date', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('expense_date', '<=', $request->input('date_to'));
        }

        // Filter by date (single)
        if ($request->filled('date')) {
            $query->whereDate('expense_date', $request->input('date'));
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Filter by category
        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        // Filter by allocation_type
        if ($request->filled('allocation_type')) {
            $query->where('allocation_type', $request->input('allocation_type'));
        }

        return response()->json($query->orderByDesc('created_at')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'description'     => 'required|string|max:255',
            'category'        => 'required|string|max:100',
            'amount'          => 'required|numeric|min:0',
            'allocation_type' => 'required|string|max:50',
            'expense_date'    => 'required|date',
            'entity_id'       => 'nullable|exists:entities,id',
            'receipt_image'   => 'nullable|string',
            'notes'           => 'nullable|string',
        ]);

        $validated['created_by'] = $request->user()->id;
        $validated['status'] = 'pending';

        $expense = Expense::create($validated);
        $expense->load(['entity', 'creator']);

        return response()->json($expense, 201);
    }

    public function show(Expense $expense): JsonResponse
    {
        $expense->load(['entity', 'creator', 'approver']);
        return response()->json($expense);
    }

    public function update(Request $request, Expense $expense): JsonResponse
    {
        if ($expense->status !== 'pending') {
            return response()->json(['message' => 'Pengeluaran yang sudah diproses (disetujui/ditolak) tidak bisa diedit.'], 422);
        }

        $validated = $request->validate([
            'description'     => 'string|max:255',
            'category'        => 'string|max:100',
            'amount'          => 'numeric|min:0',
            'allocation_type' => 'string|max:50',
            'expense_date'    => 'date',
            'entity_id'       => 'nullable|exists:entities,id',
            'receipt_image'   => 'nullable|string',
            'notes'           => 'nullable|string',
        ]);

        $expense->update($validated);
        $expense->load(['entity', 'creator']);

        return response()->json($expense);
    }

    public function destroy(Expense $expense): JsonResponse
    {
        $expense->delete();
        return response()->json(['message' => 'Pengeluaran berhasil dihapus.']);
    }

    public function approve(Request $request, Expense $expense): JsonResponse
    {
        if ($expense->status !== 'pending') {
            return response()->json(['message' => 'Hanya pengeluaran dengan status Pending yang bisa disetujui.'], 422);
        }

        try {
            DB::beginTransaction();

            $expense->update([
                'status'       => 'approved',
                'approved_by'  => $request->user()->id,
                'approved_at'  => now(),
            ]);

            // Posting jurnal dalam transaksi yang sama: jika jurnal gagal
            // (JournalException), persetujuan ikut batal (rollback).
            $this->expenseJournalService->createForApproval($expense->fresh());

            DB::commit();

            $expense->load(['entity', 'creator', 'approver']);
            return response()->json($expense);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('Expense approve journal failed: ' . $e->getMessage());
            return response()->json([
                'success'     => false,
                'message'     => 'Persetujuan dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code'  => 'journal_failed',
                'details'     => $e->getMessage(),
            ], 500);
        }
    }

    public function reject(Request $request, Expense $expense): JsonResponse
    {
        if ($expense->status !== 'pending') {
            return response()->json(['message' => 'Hanya pengeluaran dengan status Pending yang bisa ditolak.'], 422);
        }

        $expense->update(['status' => 'rejected']);
        $expense->load(['entity', 'creator', 'approver']);
        return response()->json($expense);
    }

    /**
     * Get allocation breakdown stats for dashboard.
     */
    public function stats(): JsonResponse
    {
        $expenses = Expense::where('status', 'approved')->get();

        $entityNames = Entity::orderBy('id')->pluck('name');
        $entityCount = $entityNames->count();
        $allocations = array_fill_keys($entityNames->all(), 0.0);

        $total = $expenses->sum('amount');
        foreach ($expenses as $exp) {
            if ($exp->allocation_type === 'Dibagi Rata') {
                $share = $exp->amount / max(1, $entityCount);
                foreach (array_keys($allocations) as $name) {
                    $allocations[$name] += $share;
                }
            } elseif (array_key_exists($exp->allocation_type, $allocations)) {
                $allocations[$exp->allocation_type] += $exp->amount;
            }
        }

        $grandTotal = array_sum($allocations) ?: 1;

        $allocData = [];
        foreach ($allocations as $name => $val) {
            $allocData[] = [
                'entity'  => $name,
                'amount'  => round($val),
                'percent' => round(($val / $grandTotal) * 100, 1),
            ];
        }

        return response()->json([
            'total'       => round($total),
            'pending'     => Expense::where('status', 'pending')->count(),
            'allocations' => $allocData,
        ]);
    }
}
