<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * K95a: entitas = pemilik pembukuan (NPWP). Tidak lagi membuat/mengubah gudang;
 * gudang dikelola lewat WarehouseCrudController. `kind` dan `code` tidak bisa diubah dari sini.
 */
class EntityController extends Controller
{
    /**
     * List all entities (JSON API for AJAX): bookable first, legacy (gudang lama) last.
     */
    public function index(Request $request): JsonResponse|RedirectResponse
    {
        if (str_contains($request->headers->get('Accept', ''), 'text/html')) {
            return redirect('/admin/settings#entitas');
        }

        return response()->json(
            Entity::bookable()->get()->concat(Entity::legacy()->byWarehouseCode()->get())->values()
        );
    }

    /**
     * Picker lookup for later K95 workers: [{id, code, name, kind}], active bookable entities only.
     */
    public function bookable(Request $request): JsonResponse
    {
        // K95h: ?payer=1 -> pilihan "Dibayar dari" (label Modal Awal + saldo kas)
        if ($request->boolean('payer')) {
            return response()->json(app(\App\Services\OwnerSettlementService::class)->payerOptions());
        }

        return response()->json(
            Entity::active()->bookable()->get(['id', 'code', 'name', 'kind'])
        );
    }

    /**
     * Create a new owner entity (no warehouse is created).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255|unique:entities,name',
            'owner_name'  => 'nullable|string|max:100',
            'npwp'        => 'nullable|string|max:32',
            'description' => 'nullable|string|max:500',
            'is_pkp'      => 'sometimes|boolean',
        ]);

        $entity = Entity::create($validated + [
            'kind'      => Entity::KIND_OWNER,
            'is_active' => true,
        ]);

        return response()->json($entity, 201);
    }

    /**
     * Update an existing entity (name, owner_name, npwp, description, is_active only).
     */
    public function update(Request $request, Entity $entity): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255|unique:entities,name,' . $entity->id,
            'owner_name'  => 'nullable|string|max:100',
            'npwp'        => 'nullable|string|max:32',
            'description' => 'nullable|string|max:500',
            'is_active'   => 'boolean',
            'is_pkp'      => 'sometimes|boolean', // K97c: tidak dikirim = tidak berubah
        ]);

        $entity->update($validated);

        return response()->json($entity);
    }

    /**
     * Soft-toggle is_active (deactivate instead of hard delete).
     */
    public function destroy(Entity $entity): JsonResponse
    {
        if (in_array($entity->kind, [Entity::KIND_SHARED, Entity::KIND_OPENING], true)) {
            return response()->json([
                'message' => 'Entitas ABC dan SALDO AWAL tidak boleh dinonaktifkan.',
            ], 422);
        }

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
