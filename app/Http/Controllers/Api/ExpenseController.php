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
            'category'        => ['required', 'string', 'max:100', function ($attribute, $value, $fail) {
                // C24: Validate category against ExpenseJournalService::CATEGORY_ACCOUNT at store time.
                if (!array_key_exists($value, \App\Services\ExpenseJournalService::CATEGORY_ACCOUNT)) {
                    $fail("Kategori '{$value}' tidak valid — pilih dari kategori yang tersedia.");
                }
            }],
            'amount'          => 'required|numeric|min:0',
            'allocation_type' => 'required|string|max:50',
            'expense_date'    => 'required|date',
            'entity_id'       => 'nullable|exists:entities,id',
            'receipt'         => 'nullable|image|max:5120',
            'receipt_image'   => 'nullable|string',
            'notes'           => 'nullable|string',
        ]);

        $validated['created_by'] = $request->user()->id;
        $validated['status'] = 'pending';

        if ($request->hasFile('receipt')) {
            $validated['receipt_image'] = $request->file('receipt')->store('receipts', 'public');
        }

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
            'category'        => ['sometimes', 'string', 'max:100', function ($attribute, $value, $fail) {
                // C24: Validate category against ExpenseJournalService::CATEGORY_ACCOUNT at update time.
                if (!array_key_exists($value, \App\Services\ExpenseJournalService::CATEGORY_ACCOUNT)) {
                    $fail("Kategori '{$value}' tidak valid — pilih dari kategori yang tersedia.");
                }
            }],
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
        if ($expense->status === 'approved') {
            return response()->json(['message' => 'Pengeluaran yang sudah disetujui tidak bisa dihapus.'], 422);
        }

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
     * Active entities for OPEX allocation (kasir-readable; avoids the
     * role-gated /api/warehouse/entities route).
     */
    public function entities(): JsonResponse
    {
        return response()->json(Entity::active()->legacy()->byWarehouseCode()->get(['id', 'name']));
    }

    /**
     * Get allocation breakdown stats for dashboard.
     * Returns per-entity totals (read from entity_id, not the entity name
     * stored in allocation_type) plus the shared ("Dibagi Rata") total.
     */
    public function stats(Request $request): JsonResponse
    {
        $month = (int) $request->input('month', now()->month);
        $year = (int) $request->input('year', now()->year);

        $startOfMonth = \Carbon\Carbon::create($year, $month, 1)->startOfMonth();
        $endOfMonth = \Carbon\Carbon::create($year, $month, 1)->endOfMonth();

        $expenses = Expense::where('status', 'approved')
            ->whereBetween('expense_date', [$startOfMonth, $endOfMonth])
            ->get();
        $entities = Entity::active()->legacy()->byWarehouseCode()->get(['id', 'name', 'created_at']);

        $perEntity = [];
        foreach ($entities as $e) {
            $perEntity[$e->id] = ['id' => $e->id, 'name' => $e->name, 'total' => 0.0];
        }

        $nameToId = $entities->pluck('id', 'name')->all();
        $sharedTotal = 0.0;
        $grandTotal = 0.0;

        foreach ($expenses as $exp) {
            $expenseDate = $exp->expense_date ?? $exp->created_at;
            if ($exp->allocation_type === 'Dibagi Rata') {
                $eligible = $entities->filter(function ($e) use ($expenseDate) {
                    $entityCreatedAt = $e->created_at ?: \Carbon\Carbon::minDate();
                    return \Carbon\Carbon::parse($entityCreatedAt)->lte(\Carbon\Carbon::parse($expenseDate));
                });
                $entityCount = max(1, $eligible->count());
                $share = $exp->amount / $entityCount;
                foreach ($perEntity as &$pe) {
                    if (isset($eligible[$pe['id']])) {
                        $pe['total'] += $share;
                    }
                }
                unset($pe);
                $sharedTotal += $exp->amount;
            } elseif ($exp->allocation_type === 'entity' && $exp->entity_id) {
                foreach ($perEntity as &$pe) {
                    if ($pe['id'] == $exp->entity_id) {
                        $pe['total'] += $exp->amount;
                    }
                }
                unset($pe);
            } elseif (isset($nameToId[$exp->allocation_type])) {
                $eid = $nameToId[$exp->allocation_type];
                $perEntity[$eid]['total'] += $exp->amount;
            }
            $grandTotal += $exp->amount;
        }

        $allocData = [];
        foreach ($perEntity as $pe) {
            $allocData[] = [
                'id'      => $pe['id'],
                'name'    => $pe['name'],
                'total'   => round($pe['total']),
                'percent' => $grandTotal > 0 ? round(($pe['total'] / $grandTotal) * 100, 1) : 0,
            ];
        }

        $monthName = \Carbon\Carbon::create($year, $month, 1)->format('F');

        return response()->json([
            'total'        => round($grandTotal),
            'pending'      => Expense::where('status', 'pending')->count(),
            'allocations'  => $allocData,
            'shared'       => round($sharedTotal),
            'month_name'   => $monthName,
            'entity_count' => $entities->count(),
        ]);
    }

    /**
     * OPEX recap per category for a date range (approved expenses only).
     */
    public function recap(Request $request): JsonResponse
    {
        $from = $request->filled('from') ? $request->input('from') : now()->startOfMonth()->toDateString();
        $to   = $request->filled('to')   ? $request->input('to')   : now()->endOfMonth()->toDateString();

        $validated = $request->validate([
            'from' => 'nullable|date',
            'to'   => 'nullable|date',
        ]);

        $expenses = Expense::where('status', 'approved')
            ->whereDate('expense_date', '>=', $from)
            ->whereDate('expense_date', '<=', $to)
            ->get();

        $byCategory = $expenses->groupBy('category')->map(fn ($group) => round($group->sum('amount')));
        $grandTotal = $expenses->sum('amount');

        return response()->json([
            'from'        => $from,
            'to'          => $to,
            'by_category' => $byCategory,
            'total'       => round($grandTotal),
        ]);
    }
}
