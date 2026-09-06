<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MotorcycleType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MotorcycleTypeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(MotorcycleType::orderBy('name')->get());
    }

    public function show(MotorcycleType $motorcycleType): JsonResponse
    {
        return response()->json($motorcycleType);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'brand' => 'nullable|string|max:255',
        ]);

        $type = MotorcycleType::create($validated);

        return response()->json($type, 201);
    }

    public function update(Request $request, MotorcycleType $motorcycleType): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'brand' => 'nullable|string|max:255',
        ]);

        $motorcycleType->update($validated);

        return response()->json($motorcycleType);
    }

    public function destroy(MotorcycleType $motorcycleType): JsonResponse
    {
        $motorcycleType->delete();

        return response()->json(['message' => 'Tipe motor berhasil dihapus.']);
    }
}
