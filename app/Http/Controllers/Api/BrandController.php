<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use Illuminate\Database\QueryException;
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
        $activeCount = Product::where('brand_id', $brand->id)->count();
        if ($activeCount > 0) {
            return response()->json([
                'message' => "Merk \"{$brand->name}\" tidak dapat dihapus karena masih digunakan oleh {$activeCount} produk.",
            ], 422);
        }

        if (Product::onlyTrashed()->where('brand_id', $brand->id)->exists()) {
            return response()->json([
                'message' => "Merk \"{$brand->name}\" tidak dapat dihapus karena masih dirujuk data produk.",
            ], 422);
        }

        try {
            $brand->delete();
        } catch (QueryException) {
            return response()->json([
                'message' => "Merk \"{$brand->name}\" tidak dapat dihapus karena masih digunakan.",
            ], 422);
        }

        return response()->json(['message' => 'Merk berhasil dihapus.']);
    }
}
