<?php

namespace App\Http\Controllers;

use App\Exceptions\JournalException;
use App\Exceptions\PeriodClosedException;
use App\Exceptions\StockDocumentException;
use App\Models\BatchMovement;
use App\Models\Entity;
use App\Models\StockBatch;
use App\Models\StockDocument;
use App\Models\StockDocumentItem;
use App\Models\Warehouse;
use App\Services\StockDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/** K103b: dokumen Item Masuk / Item Keluar / Pindah Gudang (banyak barang, riwayat, ubah, batal). */
class StockDocumentController extends Controller
{
    public function __construct(protected StockDocumentService $service)
    {
    }

    private function rules(bool $creating): array
    {
        return [
            'type' => $creating ? 'required|in:in,out,transfer' : 'nullable',
            'doc_date' => 'required|date',
            'warehouse_id' => 'required|exists:warehouses,id',
            'to_warehouse_id' => 'nullable|exists:warehouses,id',
            'entity_id' => 'nullable|exists:entities,id',
            'note' => 'nullable|string|max:500',
            'items' => 'required|array|min:1|max:1000',
            // product_id/qty dicek per baris oleh service agar baris yang salah bisa ditandai
            'items.*.product_id' => 'required|integer',
            'items.*.qty' => 'required|numeric',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.opening_mode' => 'nullable|in:auto,opening_first,skip_opening',
            'items.*.note' => 'nullable|string|max:300',
        ];
    }

    /**
     * K109: jenis dokumen yang boleh disentuh pengguna. module_gudang (dan super_admin) = semua;
     * kasir hanya jenis yang izinnya dinyalakan admin (item_masuk -> in, item_keluar -> out). Pindah gudang tidak pernah.
     */
    private function allowedTypes(): array
    {
        $names = Auth::user()->moduleNames();
        if (in_array('module_gudang', $names, true)) {
            return array_keys(StockDocument::TYPES);
        }

        $types = array_values(array_filter(['in', 'out'], fn ($t) => in_array('item_' . ($t === 'in' ? 'masuk' : 'keluar'), $names, true)));

        // saklar transfer_stok: kasir/admin non-gudang boleh Pindah Gudang.
        if (Auth::user()->hasPermission('transfer_stok')) {
            $types[] = 'transfer';
        }

        return $types;
    }

    /** $edit: ubah/batal Item Keluar oleh non-gudang tetap butuh izin ubah_item_keluar. */
    private function authorizeType(?string $type, bool $edit = false): void
    {
        abort_unless(in_array($type, $this->allowedTypes(), true), 403, 'Anda tidak memiliki akses ke jenis dokumen ini.');
        if ($edit && $type === 'out' && !in_array('module_gudang', Auth::user()->moduleNames(), true)) {
            abort_unless(Auth::user()->hasPermission('ubah_item_keluar'), 403, 'Anda tidak boleh mengubah atau membatalkan Item Keluar.');
        }
    }

    // ── GET: riwayat dokumen (paginasi server) ──
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->input('per_page', 10)));
        $q = StockDocument::query()
            ->with(['warehouse:id,name', 'toWarehouse:id,name', 'creator:id,name', 'updater:id,name'])
            ->withCount('items')->withSum('items', 'qty')
            ->whereIn('type', $this->allowedTypes())
            ->when($request->filled('type'), fn ($w) => $w->where('type', $request->input('type')))
            ->when($request->filled('date_from'), fn ($w) => $w->where('doc_date', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn ($w) => $w->where('doc_date', '<=', $request->input('date_to')))
            ->when($request->filled('warehouse_id'), fn ($w) => $w->where(fn ($x) => $x
                ->where('warehouse_id', (int) $request->input('warehouse_id'))->orWhere('to_warehouse_id', (int) $request->input('warehouse_id'))))
            ->when($request->filled('q'), function ($w) use ($request) {
                $kw = trim((string) $request->input('q'));
                $like = '%' . $kw . '%';
                $w->where(fn ($x) => $x->where('number', 'like', $like)->orWhere('note', 'like', $like)
                    ->orWhereHas('items.product', fn ($p) => $p->where('name', 'like', $like)->orWhere('sku', 'like', $like)));
            })
            ->orderByDesc('doc_date')->orderByDesc('id');

        $page = $q->paginate($perPage);
        $page->getCollection()->transform(fn (StockDocument $d) => [
            'id' => $d->id, 'type' => $d->type, 'type_label' => StockDocument::TYPES[$d->type],
            'number' => $d->number, 'doc_date' => $d->doc_date->format('Y-m-d'), 'status' => $d->status,
            'warehouse' => $d->warehouse?->name, 'to_warehouse' => $d->toWarehouse?->name,
            'note' => $d->note, 'items_count' => (int) $d->items_count, 'total_qty' => (float) $d->items_sum_qty,
            'created_by' => $d->creator?->name, 'updated_by' => $d->updater?->name,
            'edited' => $d->updated_at && $d->created_at && $d->updated_at->gt($d->created_at->copy()->addSecond()),
        ]);

        return response()->json($page);
    }

    // ── GET: detail dokumen + riwayat batch ──
    public function show(StockDocument $stockDocument): JsonResponse
    {
        $this->authorizeType($stockDocument->type);
        $d = $stockDocument->load(['warehouse:id,name', 'toWarehouse:id,name', 'entity:id,name', 'creator:id,name', 'updater:id,name', 'canceller']);
        $items = StockDocumentItem::where('stock_document_id', $d->id)->orderBy('sort_order')->orderBy('id')
            ->with(['product:id,name,sku,base_unit_id', 'product.baseUnit:id,name,abbreviation', 'product.barcodes:id,product_id,barcode'])->get();

        $moves = BatchMovement::where('reference_type', StockDocumentItem::class)->whereIn('reference_id', $items->pluck('id'))->orderBy('id')->get();
        $remaining = StockBatch::whereIn('id', $moves->pluck('stock_batch_id')->unique())->pluck('quantity_remaining', 'id');
        $received = StockBatch::whereIn('id', $moves->pluck('stock_batch_id')->unique())->pluck('quantity_received', 'id');
        $entities = Entity::whereIn('id', $moves->pluck('entity_id')->unique())->pluck('name', 'id');
        $whs = Warehouse::whereIn('id', $moves->pluck('warehouse_id')->unique())->pluck('name', 'id');
        $names = $items->mapWithKeys(fn ($i) => [$i->id => $i->product?->name]);

        return response()->json([
            'id' => $d->id, 'type' => $d->type, 'type_label' => StockDocument::TYPES[$d->type], 'number' => $d->number,
            'doc_date' => $d->doc_date->format('Y-m-d'), 'status' => $d->status, 'note' => $d->note,
            'warehouse_id' => $d->warehouse_id, 'warehouse' => $d->warehouse?->name,
            'to_warehouse_id' => $d->to_warehouse_id, 'to_warehouse' => $d->toWarehouse?->name,
            'entity_id' => $d->entity_id, 'entity' => $d->entity?->name,
            'created_by' => $d->creator?->name, 'created_at' => $d->created_at?->format('Y-m-d H:i'),
            'updated_by' => $d->updater?->name, 'updated_at' => $d->updated_at?->format('Y-m-d H:i'),
            'blocked_reason' => $this->service->blockedReason($d),
            'items' => $items->map(fn ($i) => [
                'id' => $i->id, 'product_id' => $i->product_id, 'name' => $i->product?->name, 'sku' => $i->product?->sku,
                'barcode' => $i->product?->barcodes->first()?->barcode, // K140: barcode utama di detail dokumen
                'unit' => $i->product?->baseUnit?->abbreviation ?? $i->product?->baseUnit?->name, 'qty' => $i->qty,
                'unit_price' => $i->unit_price, 'opening_mode' => $i->opening_mode, 'note' => $i->note,
            ])->values(),
            'batches' => $moves->map(fn ($m) => [
                'batch_id' => $m->stock_batch_id, 'product' => $names[$m->reference_id] ?? null, 'type' => $m->type,
                'qty' => $m->qty] + (\App\Models\Product::hppVisibleTo(Auth::user()) ? ['unit_cost' => $m->unit_cost] : []) + [ // K214
                'owner' => $entities[$m->entity_id] ?? null,
                'warehouse' => $whs[$m->warehouse_id] ?? null, 'batch_received' => isset($received[$m->stock_batch_id]) ? (float) $received[$m->stock_batch_id] : null,
                'batch_remaining' => isset($remaining[$m->stock_batch_id]) ? (float) $remaining[$m->stock_batch_id] : null,
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeType($request->input('type'));
        $data = $request->validate($this->rules(true));

        return $this->run(fn () => $this->service->create($data, Auth::id()), 'Dokumen stok disimpan.');
    }

    public function update(Request $request, StockDocument $stockDocument): JsonResponse
    {
        $this->authorizeType($stockDocument->type, true);
        $data = $request->validate($this->rules(false));

        return $this->run(fn () => $this->service->update($stockDocument, $data, Auth::id()), 'Dokumen stok diubah.');
    }

    public function cancel(StockDocument $stockDocument): JsonResponse
    {
        $this->authorizeType($stockDocument->type, true);

        return $this->run(fn () => $this->service->cancel($stockDocument, Auth::id()), 'Dokumen stok dibatalkan.');
    }

    private function run(callable $fn, string $okMessage): JsonResponse
    {
        try {
            $doc = $fn();

            return response()->json(['success' => true, 'message' => $okMessage, 'id' => $doc->id, 'number' => $doc->number]);
        } catch (StockDocumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'rows' => $e->rows], 422);
        } catch (PeriodClosedException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'error_code' => 'period_closed'], 422);
        } catch (JournalException $e) {
            Log::error('StockDocument journal failed: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Dokumen stok dibatalkan karena pembukuan gagal. Hubungi admin.', 'error_code' => 'journal_failed', 'details' => $e->getMessage()], 500);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
