<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    /**
     * List all products with relations.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Product::with(['category', 'brand', 'baseUnit', 'rackLocation.entity', 'barcodes', 'aliases', 'motorcycleTypes']);

        // Filter by product_type
        if ($request->has('product_type')) {
            $query->where('product_type', $request->input('product_type'));
        }

        // Filter by category
        if ($request->has('category_id')) {
            $query->where('category_id', $request->input('category_id'));
        }

        $products = $query->orderBy('name')->get();

        return response()->json($products);
    }

    /**
     * FULLTEXT search for products (M5-1 prep).
     */
    public function search(Request $request): JsonResponse
    {
        $term = $request->input('q', '');
        $query = Product::with(['category', 'brand', 'baseUnit', 'rackLocation.entity', 'barcodes', 'aliases', 'motorcycleTypes']);

        if (!empty(trim($term))) {
            $query->search($term);
        }

        return response()->json($query->limit(50)->get());
    }

    /**
     * Show single product with all relations.
     */
    public function show(Product $product): JsonResponse
    {
        $product->load(['category', 'brand', 'baseUnit', 'rackLocation.entity', 'barcodes', 'aliases', 'motorcycleTypes', 'suppliers', 'bundle', 'serviceBom']);

        return response()->json($product);
    }

    /**
     * Create a product with nested barcodes, aliases, and motorcycle type tags.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:100|unique:products,sku',
            'category_id' => 'required|exists:categories,id',
            'brand_id' => 'nullable|exists:brands,id',
            'base_unit_id' => 'required|exists:units,id',
            'rack_location_id' => 'nullable|exists:rack_locations,id',
            'product_type' => 'required|in:product,service',
            'price_tier_1' => 'required|numeric|min:0',
            'price_tier_2' => 'required|numeric|min:0',
            'price_tier_3' => 'required|numeric|min:0',
            'price_tier_4' => 'required|numeric|min:0',
            'min_stock_threshold' => 'integer|min:0',
            'is_flagged_for_alert' => 'boolean',
            'hpp' => 'nullable|numeric|min:0',
            'is_original' => 'boolean',
            'notes' => 'nullable|string|max:2000',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_path' => 'nullable|string|max:500',
            'barcodes' => 'nullable|array',
            'barcodes.*' => 'string|max:255',
            'aliases' => 'nullable|array',
            'aliases.*' => 'string|max:255',
            'motorcycle_type_ids' => 'nullable|array',
            'motorcycle_type_ids.*' => 'exists:motorcycle_types,id',
        ]);

        if ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'products');
            $validated['image_path'] = '/storage/' . $path;
        }

        // Extract nested data
        $barcodes = $validated['barcodes'] ?? [];
        $aliases = $validated['aliases'] ?? [];
        $motorcycleTypeIds = $validated['motorcycle_type_ids'] ?? [];
        $hpp = $validated['hpp'] ?? null;
        $isOriginal = $validated['is_original'] ?? false;

        unset($validated['barcodes'], $validated['aliases'], $validated['motorcycle_type_ids'], $validated['hpp'], $validated['is_original'], $validated['image']);

        $product = Product::create($validated);

        // Set HPP (encrypted)
        if ($hpp !== null) {
            $product->hpp_encrypted = \Illuminate\Support\Facades\Crypt::encryptString((string) $hpp);
        }
        $product->is_original = $isOriginal;
        $product->save();

        // Create barcodes
        foreach ($barcodes as $barcode) {
            $product->barcodes()->create(['barcode' => $barcode]);
        }

        // Create aliases
        foreach ($aliases as $alias) {
            $product->aliases()->create(['alias' => $alias]);
        }

        // Attach motorcycle types
        if (!empty($motorcycleTypeIds)) {
            $product->motorcycleTypes()->sync($motorcycleTypeIds);
        }

        // Rebuild search text after saving relations
        $product->load(['barcodes', 'aliases']);
        $product->rebuildSearchText();
        $product->save();

        return response()->json($product->load(['category', 'brand', 'baseUnit', 'rackLocation', 'barcodes', 'aliases', 'motorcycleTypes']), 201);
    }

    /**
     * Update product and nested relations.
     */
    public function update(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'sku' => 'sometimes|string|max:100|unique:products,sku,' . $product->id,
            'category_id' => 'sometimes|exists:categories,id',
            'brand_id' => 'nullable|exists:brands,id',
            'base_unit_id' => 'sometimes|exists:units,id',
            'rack_location_id' => 'nullable|exists:rack_locations,id',
            'product_type' => 'sometimes|in:product,service',
            'price_tier_1' => 'sometimes|numeric|min:0',
            'price_tier_2' => 'sometimes|numeric|min:0',
            'price_tier_3' => 'sometimes|numeric|min:0',
            'price_tier_4' => 'sometimes|numeric|min:0',
            'min_stock_threshold' => 'integer|min:0',
            'is_flagged_for_alert' => 'boolean',
            'hpp' => 'nullable|numeric|min:0',
            'is_original' => 'boolean',
            'notes' => 'nullable|string|max:2000',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_path' => 'nullable|string|max:500',
            'barcodes' => 'nullable|array',
            'barcodes.*' => 'string|max:255',
            'aliases' => 'nullable|array',
            'aliases.*' => 'string|max:255',
            'motorcycle_type_ids' => 'nullable|array',
            'motorcycle_type_ids.*' => 'exists:motorcycle_types,id',
        ]);

        if ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'products');
            $validated['image_path'] = '/storage/' . $path;
        }

        // Extract nested data
        $barcodes = $validated['barcodes'] ?? null;
        $aliases = $validated['aliases'] ?? null;
        $motorcycleTypeIds = $validated['motorcycle_type_ids'] ?? null;
        $hpp = $validated['hpp'] ?? null;
        $isOriginal = $validated['is_original'] ?? null;

        unset($validated['barcodes'], $validated['aliases'], $validated['motorcycle_type_ids'], $validated['hpp'], $validated['is_original'], $validated['image']);

        if (!empty($validated)) {
            $product->update($validated);
        }

        // Update HPP
        if ($hpp !== null) {
            $product->hpp_encrypted = \Illuminate\Support\Facades\Crypt::encryptString((string) $hpp);
            $product->save();
        }
        if ($isOriginal !== null) {
            $product->is_original = $isOriginal;
            $product->save();
        }

        // Sync barcodes
        if ($barcodes !== null) {
            $product->barcodes()->delete();
            foreach ($barcodes as $barcode) {
                $product->barcodes()->create(['barcode' => $barcode]);
            }
        }

        // Sync aliases
        if ($aliases !== null) {
            $product->aliases()->delete();
            foreach ($aliases as $alias) {
                $product->aliases()->create(['alias' => $alias]);
            }
        }

        // Sync motorcycle types
        if ($motorcycleTypeIds !== null) {
            $product->motorcycleTypes()->sync($motorcycleTypeIds);
        }

        // Rebuild search text
        $product->load(['barcodes', 'aliases']);
        $product->rebuildSearchText();
        $product->save();

        return response()->json($product->load(['category', 'brand', 'baseUnit', 'rackLocation', 'barcodes', 'aliases', 'motorcycleTypes']));
    }

    /**
     * Soft delete product.
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json(['message' => 'Produk berhasil dihapus (soft delete).']);
    }
}
