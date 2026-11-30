<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RackLocation;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RackLocationController extends Controller
{
    // Tanpa page/per_page: semua rak (dipakai pemilih rak di banyak layar). K81: dengan page => paginasi + q + filter gudang.
    public function index(Request $request): JsonResponse
    {
        $query = RackLocation::with('entity')->orderBy('code')->orderBy('id');

        if ($q = trim((string) $request->query('q'))) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $query->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('description', 'like', $like));
        }
        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->query('warehouse_id'));
        }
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
            'image_path' => 'nullable|string|max:500',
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
            'image_path' => 'nullable|string|max:500',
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

    private function resolveWarehouseForEntity(int $entityId): ?int
    {
        return Warehouse::where('entity_id', $entityId)->value('id');
    }
}
