<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrandController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Brand::orderBy('name')->get());
    }

    public function show(Brand $brand): JsonResponse
    {
        return response()->json($brand);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:brands,name',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_path' => 'nullable|url:http,https|max:500',
        ]);

        if ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'brands');
            $validated['image_path'] = '/storage/' . $path;
        }

        unset($validated['image']);

        $brand = Brand::create($validated);

        return response()->json($brand, 201);
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:brands,name,' . $brand->id,
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_path' => 'nullable|url:http,https|max:500',
            'remove_image' => 'nullable|boolean',
        ]);

        if ($request->boolean('remove_image')) {
            $validated['image_path'] = null;
        } elseif ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'brands');
            $validated['image_path'] = '/storage/' . $path;
        }

        unset($validated['image'], $validated['remove_image']);

        $brand->update($validated);

        return response()->json($brand);
    }

    public function destroy(Brand $brand): JsonResponse
    {
        $brand->delete();

        return response()->json(['message' => 'Merk berhasil dihapus.']);
    }
}
