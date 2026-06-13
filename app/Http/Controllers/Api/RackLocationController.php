<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RackLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RackLocationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(RackLocation::orderBy('code')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:255|unique:rack_locations,code',
            'description' => 'nullable|string|max:500',
        ]);

        $rack = RackLocation::create($validated);

        return response()->json($rack, 201);
    }

    public function update(Request $request, RackLocation $rackLocation): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:255|unique:rack_locations,code,' . $rackLocation->id,
            'description' => 'nullable|string|max:500',
        ]);

        $rackLocation->update($validated);

        return response()->json($rackLocation);
    }

    public function destroy(RackLocation $rackLocation): JsonResponse
    {
        $rackLocation->delete();

        return response()->json(['message' => 'Lokasi rak berhasil dihapus.']);
    }
}
