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
        return response()->json(
            RackLocation::with('entity')->orderBy('code')->get()
        );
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

        $rackLocation->update($validated);
        $rackLocation->load('entity');

        return response()->json($rackLocation);
    }

    public function destroy(RackLocation $rackLocation): JsonResponse
    {
        $rackLocation->delete();

        return response()->json(['message' => 'Lokasi rak berhasil dihapus.']);
    }
}
