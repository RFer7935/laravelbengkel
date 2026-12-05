<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseCrudController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // ?active=1: dipakai semua pemilih lokasi; daftar penuh hanya untuk Pengaturan -> Gudang.
        return response()->json(
            Warehouse::with('entity:id,name') // K99c: tanpa memuat ribuan rak per gudang (tak ada layar yang memakainya)
                ->when($request->boolean('active'), fn($q) => $q->where('is_active', true))
                ->orderBy('code')->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'       => 'required|string|max:255',
            'code'       => 'required|string|max:50|unique:warehouses,code',
            'entity_id'  => 'nullable|exists:entities,id',
            'address'    => 'nullable|string|max:500',
            'is_active'  => 'boolean',
        ]);

        $warehouse = Warehouse::create($validated);
        return response()->json($warehouse->load('entity'), 201);
    }

    public function show(Warehouse $warehouse): JsonResponse
    {
        return response()->json($warehouse->load(['entity', 'rackLocations']));
    }

    public function update(Request $request, Warehouse $warehouse): JsonResponse
    {
        $validated = $request->validate([
            'name'       => 'sometimes|string|max:255',
            'code'       => 'sometimes|string|max:50|unique:warehouses,code,' . $warehouse->id,
            'entity_id'  => 'nullable|exists:entities,id',
            'address'    => 'nullable|string|max:500',
            'is_active'  => 'boolean',
        ]);

        $warehouse->update($validated);
        return response()->json($warehouse->load('entity'));
    }

    public function destroy(Warehouse $warehouse): JsonResponse
    {
        $warehouse->delete();
        return response()->json(['message' => 'Gudang berhasil dihapus.']);
    }
}
