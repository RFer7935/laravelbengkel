<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

        $entities = Entity::orderBy('name')->get();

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

        $entity = Entity::create([
            'name'        => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active'   => true,
        ]);

        return response()->json($entity, 201);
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

        $entity->update($validated);

        return response()->json($entity);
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

        return response()->json(['message' => 'Entitas berhasil dinonaktifkan.']);
    }
}
