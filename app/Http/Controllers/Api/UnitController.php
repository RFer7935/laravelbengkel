<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\Unit;
use App\Models\UnitConversion;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Unit::orderBy('name')->get());
    }

    public function show(Unit $unit): JsonResponse
    {
        return response()->json($unit);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:units,name',
            'abbreviation' => 'required|string|max:50',
        ]);

        $unit = Unit::create($validated);

        return response()->json($unit, 201);
    }

    public function update(Request $request, Unit $unit): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:units,name,' . $unit->id,
            'abbreviation' => 'required|string|max:50',
        ]);

        $unit->update($validated);

        return response()->json($unit);
    }

    public function destroy(Unit $unit): JsonResponse
    {
        $activeCount = Product::where('base_unit_id', $unit->id)->count();
        if ($activeCount > 0) {
            return response()->json([
                'message' => "Satuan \"{$unit->name}\" tidak dapat dihapus karena masih digunakan oleh {$activeCount} produk.",
            ], 422);
        }

        if (Product::onlyTrashed()->where('base_unit_id', $unit->id)->exists()) {
            return response()->json([
                'message' => "Satuan \"{$unit->name}\" tidak dapat dihapus karena masih dirujuk data produk.",
            ], 422);
        }

        $usedInConversions = ProductUnitConversion::where('from_unit_id', $unit->id)
            ->orWhere('to_unit_id', $unit->id)
            ->exists()
            || UnitConversion::where('from_unit_id', $unit->id)
                ->orWhere('to_unit_id', $unit->id)
                ->exists();
        if ($usedInConversions) {
            return response()->json([
                'message' => "Satuan \"{$unit->name}\" tidak dapat dihapus karena masih digunakan pada konversi satuan.",
            ], 422);
        }

        try {
            $unit->delete();
        } catch (QueryException) {
            return response()->json([
                'message' => "Satuan \"{$unit->name}\" tidak dapat dihapus karena masih digunakan.",
            ], 422);
        }

        return response()->json(['message' => 'Satuan berhasil dihapus.']);
    }
}
