<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EntityController extends Controller
{
    /**
     * List all entities (JSON API for AJAX).
     */
    public function index(Request $request): JsonResponse|RedirectResponse
    {
        if (str_contains($request->headers->get('Accept', ''), 'text/html')) {
            return redirect('/admin/settings#gudang');
        }

        $entities = Entity::byWarehouseCode()->get();

        return response()->json($entities);
    }

    /**
     * Create a new entity.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255|unique:entities,name',
            'description' => 'nullable|string|max:500',
        ]);

        return DB::transaction(function () use ($validated) {
            $entity = Entity::create([
                'name'        => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_active'   => true,
            ]);

            // D4: Create matching warehouses row (same name, linked via entity_id like migration 2026_09_03_000002)
            $code = $this->nextWarehouseCode();
            Warehouse::create([
                'entity_id' => $entity->id,
                'name'      => $entity->name,
                'code'      => $code,
                'address'   => null,
                'is_active' => true,
            ]);

            return response()->json($entity, 201);
        });
    }

    /**
     * Update an existing entity.
     */
    public function update(Request $request, Entity $entity): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255|unique:entities,name,' . $entity->id,
            'description' => 'nullable|string|max:500',
            'is_active'   => 'boolean',
        ]);

        return DB::transaction(function () use ($entity, $validated) {
            $oldName = $entity->name;
            $entity->update($validated);

            // D4: Sync warehouse name when entity name changes
            if ($validated['name'] !== $oldName) {
                $entity->warehouses()->update(['name' => $validated['name']]);
            }

            return response()->json($entity);
        });
    }

    /**
     * Soft-toggle is_active (deactivate instead of hard delete).
     */
    public function destroy(Entity $entity): JsonResponse
    {
        // Prevent deactivating the last active entity
        $activeCount = Entity::where('is_active', true)->count();
        if ($entity->is_active && $activeCount <= 1) {
            return response()->json([
                'message' => 'Tidak dapat menonaktifkan entitas terakhir yang aktif.',
            ], 422);
        }

        $entity->update(['is_active' => false]);

        // D4: Deactivate linked warehouse if it has is_active flag
        $entity->warehouses()->update(['is_active' => false]);

        return response()->json(['message' => 'Entitas berhasil dinonaktifkan.']);
    }

    private function nextWarehouseCode(): string
    {
        $seq = 1;
        do {
            $code = 'WH-' . sprintf('%02d', $seq);
            $exists = Warehouse::where('code', $code)->exists();
            $seq++;
        } while ($exists);

        return $code;
    }
}
