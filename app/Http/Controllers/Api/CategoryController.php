<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Category::orderBy('name')->get());
    }

    public function show(Category $category): JsonResponse
    {
        return response()->json($category);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories,name',
            'description' => 'nullable|string|max:500',
        ]);

        $category = Category::create($validated);

        return response()->json($category, 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255|unique:categories,name,' . $category->id,
            'description' => 'nullable|string|max:500',
        ]);

        $category->update($validated);

        return response()->json($category);
    }

    public function destroy(Category $category): JsonResponse
    {
        $activeCount = Product::where('category_id', $category->id)->count();
        if ($activeCount > 0) {
            return response()->json([
                'message' => "Kategori \"{$category->name}\" tidak dapat dihapus karena masih digunakan oleh {$activeCount} produk.",
            ], 422);
        }

        if (Product::onlyTrashed()->where('category_id', $category->id)->exists()) {
            return response()->json([
                'message' => "Kategori \"{$category->name}\" tidak dapat dihapus karena masih dirujuk data produk.",
            ], 422);
        }

        try {
            $category->delete();
        } catch (QueryException) {
            return response()->json([
                'message' => "Kategori \"{$category->name}\" tidak dapat dihapus karena masih digunakan.",
            ], 422);
        }

        return response()->json(['message' => 'Kategori berhasil dihapus.']);
    }
}
