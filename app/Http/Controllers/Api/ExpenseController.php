<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\JournalException;
use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Expense;
use App\Services\ExpenseAllocationService;
use App\Services\ExpenseJournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    protected ExpenseJournalService $expenseJournalService;

    protected ExpenseAllocationService $allocationService;

    public function __construct(ExpenseJournalService $expenseJournalService, ExpenseAllocationService $allocationService)
    {
        $this->expenseJournalService = $expenseJournalService;
        $this->allocationService = $allocationService;
    }

    /**
     * K95c: aturan validasi alokasi. `single` = satu entitas 100% (pemilik/ABC);
     * `percent` = >=2 entitas dengan persen > 0 (total 100% dicek di ExpenseAllocationService).
     * Tanpa allocation_mode (klien lama): entity_id opsional, perilaku lama.
     */
    private function allocationRules(Request $request): array
    {
        $bookable = fn () => Rule::exists('entities', 'id')->whereIn('kind', [Entity::KIND_OWNER, Entity::KIND_SHARED]);
        $mode = $request->input('allocation_mode');

        return [
            'allocation_mode'          => 'nullable|in:single,percent',
            'entity_id'                => $mode === 'single' ? ['required', $bookable()] : 'nullable|exists:entities,id',
            'allocations'              => $mode === 'percent' ? 'required|array|min:2' : 'nullable|array',
            'allocations.*.entity_id'  => ['required', 'distinct', $bookable()],
            'allocations.*.percent'    => 'required|numeric|gt:0',
        ];
    }

    /** Terapkan alokasi sesuai mode; tanpa mode, baris data lama dilengkapi dari entity_id / Dibagi Rata. */
    private function applyAllocations(Expense $expense, ?string $mode, array $data): void
    {
        if ($mode === 'percent') {
            $this->allocationService->sync($expense, $data['allocations']);
        } elseif ($mode === 'single') {
            $this->allocationService->sync($expense, [['entity_id' => $data['entity_id'], 'percent' => 100]]);
        } else {
            $expense->allocations()->delete();
            $this->allocationService->ensure($expense);
        }
    }

    public function index(Request $request): JsonResponse
    {
        $query = Expense::with(['entity', 'creator', 'allocations.entity']);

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
        \App\Services\ModalAwalService::normalizePayer($request); // K97a
        $validated = $request->validate([
            'description'     => 'required|string|max:255',
            'category'        => ['required', 'string', 'max:100', function ($attribute, $value, $fail) {
                // C24: Validate category against ExpenseJournalService::CATEGORY_ACCOUNT at store time.
                if (!array_key_exists($value, \App\Services\ExpenseJournalService::CATEGORY_ACCOUNT)) {
                    $fail("Kategori '{$value}' tidak valid — pilih dari kategori yang tersedia.");
                }
            }],
            'amount'          => 'required|numeric|min:0',
            'allocation_type' => 'nullable|string|max:50',
            'expense_date'    => 'required|date',
            'receipt'         => 'nullable|image|max:5120',
            'receipt_image'   => 'nullable|string',
            'notes'           => 'nullable|string',
            'payer_entity_id' => ['nullable', Rule::exists('entities', 'id')->whereIn('kind', [Entity::KIND_OWNER, Entity::KIND_SHARED, Entity::KIND_OPENING])], // K95h
            'payer_auto_pool' => 'nullable|boolean', // K97a
        ] + $this->allocationRules($request));

        $mode = $validated['allocation_mode'] ?? null;
        $allocationData = $validated;
        unset($validated['allocation_mode'], $validated['allocations']);
        $validated['allocation_type'] ??= $mode === 'percent' ? 'percent' : 'entity';
        $validated['created_by'] = $request->user()->id;
        $validated['status'] = 'pending';

        if ($request->hasFile('receipt')) {
            $validated['receipt_image'] = \App\Services\ImageUploadService::uploadAsWebp($request->file('receipt'), 'receipts');
        }

        $expense = DB::transaction(function () use ($validated, $mode, $allocationData) {
            $expense = Expense::create($validated);
            $this->applyAllocations($expense, $mode, $allocationData);

            return $expense;
        });
        $expense->load(['entity', 'creator', 'allocations.entity']);

        return response()->json($expense, 201);
    }

    public function show(Expense $expense): JsonResponse
    {
        $expense->load(['entity', 'creator', 'approver', 'allocations.entity']);
        return response()->json($expense);
    }

    public function update(Request $request, Expense $expense): JsonResponse
    {
        if ($expense->status !== 'pending') {
            return response()->json(['message' => 'Pengeluaran yang sudah diproses (disetujui/ditolak) tidak bisa diedit.'], 422);
        }

        \App\Services\ModalAwalService::normalizePayer($request); // K97a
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
            'receipt_image'   => 'nullable|string',
            'notes'           => 'nullable|string',
            'payer_entity_id' => ['nullable', Rule::exists('entities', 'id')->whereIn('kind', [Entity::KIND_OWNER, Entity::KIND_SHARED, Entity::KIND_OPENING])], // K95h
            'payer_auto_pool' => 'nullable|boolean', // K97a
        ] + $this->allocationRules($request));

        $mode = $validated['allocation_mode'] ?? null;
        $allocationData = $validated;
        unset($validated['allocation_mode'], $validated['allocations']);
        if ($mode) {
            $validated['allocation_type'] = $mode === 'percent' ? 'percent' : 'entity';
        }

        DB::transaction(function () use ($expense, $validated, $mode, $allocationData) {
            $expense->update($validated);
            if ($mode) {
                $this->applyAllocations($expense, $mode, $allocationData);
            } elseif (array_key_exists('amount', $validated) || array_key_exists('entity_id', $validated)) {
                // Nominal / entitas lama berubah tanpa mode baru: hitung ulang dari persentase tersimpan.
                if (array_key_exists('entity_id', $validated)) {
                    $this->applyAllocations($expense, null, $allocationData);
                } else {
                    $this->allocationService->resync($expense);
                }
            }
        });
        $expense->load(['entity', 'creator', 'allocations.entity']);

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

        \App\Services\ModalAwalService::takeWarning();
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

            $expense->load(['entity', 'creator', 'approver', 'allocations.entity']);
            $warning = \App\Services\ModalAwalService::takeWarning(); // K97a: saldo Modal Awal kurang
            return response()->json($warning ? $expense->toArray() + ['warning' => $warning] : $expense);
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
     * role-gated /api/warehouse/entities route). K95c: pemilik + ABC (bukan SALDO AWAL / legacy).
     */
    public function entities(Request $request): JsonResponse
    {
        if ($request->boolean('payer')) { // K95h: pilihan "Dibayar dari" (termasuk Modal Awal)
            return response()->json(app(\App\Services\OwnerSettlementService::class)->payerOptions());
        }

        return response()->json(Entity::active()->bookable()->whereIn('kind', [Entity::KIND_OWNER, Entity::KIND_SHARED])->get(['id', 'name', 'code', 'kind']));
    }

    /**
     * Get allocation breakdown stats for dashboard (K95c).
     * Per-entity totals = sum of expense_allocations.amount of approved expenses in the month;
     * `shared` = total of expenses split across more than one entity.
     */
    public function stats(Request $request): JsonResponse
    {
        $month = (int) $request->input('month', now()->month);
        $year = (int) $request->input('year', now()->year);

        $startOfMonth = \Carbon\Carbon::create($year, $month, 1)->startOfMonth();
        $endOfMonth = \Carbon\Carbon::create($year, $month, 1)->endOfMonth();

        $expenses = Expense::with('allocations')->where('status', 'approved')
            ->whereBetween('expense_date', [$startOfMonth, $endOfMonth])
            ->get();
        $entities = Entity::active()->bookable()->whereIn('kind', [Entity::KIND_OWNER, Entity::KIND_SHARED])->get(['id', 'name']);

        $perEntity = [];
        foreach ($entities as $e) {
            $perEntity[$e->id] = ['id' => $e->id, 'name' => $e->name, 'total' => 0.0];
        }

        $sharedTotal = 0.0;
        $grandTotal = 0.0;

        foreach ($expenses as $exp) {
            foreach ($exp->allocations as $alloc) {
                if (isset($perEntity[$alloc->entity_id])) {
                    $perEntity[$alloc->entity_id]['total'] += (float) $alloc->amount;
                }
            }
            if ($exp->allocations->count() > 1) {
                $sharedTotal += (float) $exp->amount;
            }
            $grandTotal += (float) $exp->amount;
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

        return response()->json([
            'total'        => round($grandTotal),
            'pending'      => Expense::where('status', 'pending')->count(),
            'allocations'  => $allocData,
            'shared'       => round($sharedTotal),
            'month_name'   => \Carbon\Carbon::create($year, $month, 1)->format('F'),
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
