<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RackLocation;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RackLocationController extends Controller
{
    // Tanpa page/per_page: semua rak (dipakai pemilih rak di banyak layar). K81: dengan page => paginasi + q + filter gudang.
    public function index(Request $request): JsonResponse
    {
        $query = $this->filtered($request)->with('entity')->orderBy('code')->orderBy('id');

        if ($request->filled('entity_id')) {
            $query->where('entity_id', $request->query('entity_id'));
        }

        if ($request->has('page') || $request->has('per_page')) {
            return response()->json($query->paginate(min(max((int) $request->query('per_page', 25), 1), 100)));
        }

        return response()->json($query->get());
    }

    public function show(RackLocation $rackLocation): JsonResponse
    {
        return response()->json($rackLocation->load('entity'));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:255|unique:rack_locations,code',
            'description' => 'nullable|string|max:500',
            'entity_id' => 'nullable|exists:entities,id',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_path' => 'nullable|url:http,https|max:500', // K137: link foto (unggahan menimpa)
        ]);

        if ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'racks');
            $validated['image_path'] = '/storage/' . $path;
        }

        unset($validated['image']);

        // D5: When warehouse_id not sent but entity_id is, set warehouse_id from that entity's warehouse
        if (isset($validated['entity_id']) && !isset($validated['warehouse_id'])) {
            $warehouseId = $this->resolveWarehouseForEntity($validated['entity_id']);
            if ($warehouseId) {
                $validated['warehouse_id'] = $warehouseId;
            }
        }

        $rack = RackLocation::create($validated);
        $rack->load('entity');

        return response()->json($rack, 201);
    }

    public function update(Request $request, RackLocation $rackLocation): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'sometimes|string|max:255|unique:rack_locations,code,' . $rackLocation->id,
            'description' => 'nullable|string|max:500',
            'entity_id' => 'nullable|exists:entities,id',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_path' => 'nullable|url:http,https|max:500', // K137: link foto (unggahan menimpa)
        ]);

        if ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'racks');
            $validated['image_path'] = '/storage/' . $path;
        }

        unset($validated['image']);

        // D5: When warehouse_id not sent but entity_id is, set warehouse_id from that entity's warehouse
        if (isset($validated['entity_id']) && !isset($validated['warehouse_id'])) {
            $warehouseId = $this->resolveWarehouseForEntity($validated['entity_id']);
            if ($warehouseId) {
                $validated['warehouse_id'] = $warehouseId;
            }
        }

        $rackLocation->update($validated);
        $rackLocation->load('entity');

        return response()->json($rackLocation);
    }

    public function destroy(RackLocation $rackLocation): JsonResponse
    {
        $rackLocation->delete();

        return response()->json(['message' => 'Lokasi rak berhasil dihapus.']);
    }

    // K105c: rak yang cocok dengan filter daftar (q + gudang), dipakai ringkasan dan Hapus Semua.
    private function filtered(Request $request)
    {
        $query = RackLocation::query();
        if ($q = trim((string) $request->input('q'))) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $query->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('description', 'like', $like));
        }
        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->input('warehouse_id'));
        }

        return $query;
    }

    // K110: id rak (dalam filter) yang TIDAK dipakai produk mana pun; rak terpakai dilewati.
    private function emptyIds($ids)
    {
        $used = collect();
        foreach ($ids->chunk(500) as $chunk) {
            $used = $used->merge(DB::table('products')->whereIn('rack_location_id', $chunk)->pluck('rack_location_id'))
                ->merge(DB::table('product_racks')->whereIn('rack_location_id', $chunk)->pluck('rack_location_id'));
        }

        return $ids->diff($used->unique())->values();
    }

    public function bulkSummary(Request $request): JsonResponse
    {
        $ids = $this->filtered($request)->pluck('id');
        $empty = $this->emptyIds($ids)->count();

        return response()->json(['racks' => $ids->count(), 'empty' => $empty, 'used' => $ids->count() - $empty]);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        $request->validate(['confirm' => 'required|in:HAPUS']);

        [$deleted, $skipped] = DB::transaction(function () use ($request) {
            $ids = $this->filtered($request)->pluck('id');
            $empty = $this->emptyIds($ids);
            foreach ($empty->chunk(500) as $chunk) {
                // riwayat saja (bukan penempatan barang); produk tak pernah disentuh
                DB::table('goods_receiving_items')->whereIn('rack_location_id', $chunk)->update(['rack_location_id' => null]);
                DB::table('physical_stock_logs')->whereIn('rack_id', $chunk)->update(['rack_id' => null]);
                // per model agar tiap rak tercatat di audit log seperti hapus satuan
                RackLocation::whereIn('id', $chunk)->get()->each->delete();
            }

            return [$empty->count(), $ids->count() - $empty->count()];
        });

        return response()->json([
            'deleted' => $deleted,
            'skipped' => $skipped,
            'message' => "$deleted rak kosong dihapus, $skipped rak masih dipakai barang dilewati.",
        ]);
    }

    private function resolveWarehouseForEntity(int $entityId): ?int
    {
        return Warehouse::where('entity_id', $entityId)->value('id');
    }
}
