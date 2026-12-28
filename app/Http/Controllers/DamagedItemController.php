<?php

namespace App\Http\Controllers;

use App\Exceptions\JournalException;
use App\Models\DamagedItem;
use App\Models\GoodsReturnItem;
use App\Models\Supplier;
use App\Services\DamagedItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/** K132: halaman Barang Rusak (Retur). Rute dijaga izin module_barang_rusak. */
class DamagedItemController extends Controller
{
    public function __construct(protected DamagedItemService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => 'nullable|in:menunggu_retur,diretur,dibuang',
            'from' => 'nullable|date', 'to' => 'nullable|date',
            'supplier_id' => 'nullable|integer', 'q' => 'nullable|string|max:100',
        ]);

        $base = DamagedItem::query()
            ->when($request->from, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->to, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($request->supplier_id, fn ($q, $v) => $q->where('supplier_id', $v))
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%' . $request->q . '%';
                $q->where(fn ($w) => $w->where('invoice_number', 'like', $like)
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like)->orWhere('sku', 'like', $like)));
            });

        // Ringkasan per status mengikuti filter lain (bukan filter status), supaya ketiga kartu selalu terisi.
        $totals = [DamagedItem::PENDING => ['count' => 0, 'qty' => 0.0, 'value' => 0.0], DamagedItem::RETURNED => ['count' => 0, 'qty' => 0.0, 'value' => 0.0], DamagedItem::DISCARDED => ['count' => 0, 'qty' => 0.0, 'value' => 0.0]];
        foreach ((clone $base)->selectRaw('status, COUNT(*) c, SUM(quantity) q, SUM(total_cost) v')->groupBy('status')->get() as $r) {
            $totals[$r->status] = ['count' => (int) $r->c, 'qty' => (float) $r->q, 'value' => (float) $r->v];
        }

        $page = $base->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->with(['product:id,name,sku', 'warehouse:id,name', 'supplier:id,name', 'resolvedSupplier:id,name', 'resolver:id,name'])
            ->orderByRaw("status = 'menunggu_retur' desc")->orderByDesc('id')
            ->paginate(50);

        $items = collect($page->items());
        if (! \App\Models\Product::hppVisibleTo($request->user())) { // K214
            $items->each->makeHidden(['unit_cost', 'total_cost']);
            $totals = array_map(fn ($t) => \Illuminate\Support\Arr::except($t, ['value']), $totals);
        }

        return response()->json([
            'data' => $items,
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'totals' => $totals,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** K225: daftar retur dari bon penerimaan (hanya baca); terpisah dari barang rusak dan kartu totalnya. */
    public function returBon(Request $request): JsonResponse
    {
        $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date',
            'supplier_id' => 'nullable|integer', 'q' => 'nullable|string|max:100',
        ]);

        $page = GoodsReturnItem::returnRows()
            ->when($request->from, fn ($q, $v) => $q->whereDate('r.return_date', '>=', $v))
            ->when($request->to, fn ($q, $v) => $q->whereDate('r.return_date', '<=', $v))
            ->when($request->supplier_id, fn ($q, $v) => $q->where('r.supplier_id', $v))
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%' . $request->q . '%';
                $q->where(fn ($w) => $w->where('p.name', 'like', $like)
                    ->orWhere('p.sku', 'like', $like)
                    ->orWhere('gr.receipt_number', 'like', $like));
            })
            ->paginate(50);
        $seesCost = \App\Models\Product::hppVisibleTo($request->user()); // K214

        return response()->json([
            'data' => collect($page->items())->map(fn ($r) => GoodsReturnItem::toReturnRow($r, $seesCost)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function retur(Request $request): JsonResponse
    {
        $v = $request->validate([
            'ids' => 'required|array|min:1', 'ids.*' => 'integer',
            'supplier_id' => 'required|exists:suppliers,id',
            'date' => 'nullable|date', 'note' => 'nullable|string|max:500',
        ]);

        return $this->run($v['ids'], 'retur', (int) $v['supplier_id'], $v['date'] ?? null, $v['note'] ?? null, 'diretur ke supplier');
    }

    public function buang(Request $request): JsonResponse
    {
        $v = $request->validate([
            'ids' => 'required|array|min:1', 'ids.*' => 'integer',
            'date' => 'nullable|date', 'note' => 'nullable|string|max:500',
        ]);

        return $this->run($v['ids'], 'buang', null, $v['date'] ?? null, $v['note'] ?? null, 'dibuang');
    }

    private function run(array $ids, string $action, ?int $supplierId, ?string $date, ?string $note, string $verb): JsonResponse
    {
        try {
            $n = $this->service->resolve($ids, $action, $supplierId, $date, $note, Auth::id());
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (JournalException $e) {
            Log::error('damaged-items ' . $action . ' journal failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Dibatalkan karena pembukuan gagal: ' . $e->getMessage(), 'error_code' => 'journal_failed'], 422);
        }

        return response()->json(['success' => true, 'message' => "{$n} barang rusak {$verb}."]);
    }
}
