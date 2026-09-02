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
        $query = Product::with(['category', 'brand', 'baseUnit', 'rackLocation.entity', 'barcodes', 'aliases', 'motorcycleTypes', 'unitConversions.fromUnit', 'unitConversions.toUnit']);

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
        $query = Product::with(['category', 'brand', 'baseUnit', 'rackLocation.entity', 'barcodes', 'aliases', 'motorcycleTypes', 'unitConversions.fromUnit', 'unitConversions.toUnit']);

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
        $product->load(['category', 'brand', 'baseUnit', 'rackLocation.entity', 'barcodes', 'aliases', 'motorcycleTypes', 'suppliers', 'bundle', 'serviceBom', 'unitConversions.fromUnit', 'unitConversions.toUnit']);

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
            'unit_conversions' => 'nullable|array',
            'unit_conversions.*.from_unit_id' => 'required_with:unit_conversions|exists:units,id|different:unit_conversions.*.to_unit_id',
            'unit_conversions.*.to_unit_id' => 'required_with:unit_conversions|exists:units,id',
            'unit_conversions.*.conversion_factor' => 'required_with:unit_conversions|numeric|min:0.000001',
        ]);

        if ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'products');
            $validated['image_path'] = '/storage/' . $path;
        }

        // Extract nested data
        $barcodes = $validated['barcodes'] ?? [];
        $aliases = $validated['aliases'] ?? [];
        $motorcycleTypeIds = $validated['motorcycle_type_ids'] ?? [];
        $unitConversions = $validated['unit_conversions'] ?? [];
        $hpp = $validated['hpp'] ?? null;
        $isOriginal = $validated['is_original'] ?? false;

        unset($validated['barcodes'], $validated['aliases'], $validated['motorcycle_type_ids'], $validated['unit_conversions'], $validated['hpp'], $validated['is_original'], $validated['image']);

        $this->assertNoConversionDuplicatesOrCycles($unitConversions);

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

        // Create unit conversions
        foreach ($unitConversions as $conversion) {
            $product->unitConversions()->create($conversion);
        }

        // Rebuild search text after saving relations
        $product->load(['barcodes', 'aliases']);
        $product->rebuildSearchText();
        $product->save();

        return response()->json($product->load(['category', 'brand', 'baseUnit', 'rackLocation', 'barcodes', 'aliases', 'motorcycleTypes', 'unitConversions.fromUnit', 'unitConversions.toUnit']), 201);
    }

    /**
     * Reject a batch of product unit conversion rows that contain a
     * duplicate (from_unit_id, to_unit_id) pair, a direct A→B / B→A cycle,
     * or an indirect inconsistent cycle (A→B→C→A with conflicting factors).
     */
    private function assertNoConversionDuplicatesOrCycles(array $conversions): void
    {
        $seenPairs = [];
        foreach ($conversions as $conversion) {
            $from = $conversion['from_unit_id'];
            $to = $conversion['to_unit_id'];
            $pairKey = $from . '-' . $to;
            $reverseKey = $to . '-' . $from;

            if (isset($seenPairs[$pairKey])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'unit_conversions' => "Pasangan satuan {$from}\u{2192}{$to} duplikat.",
                ]);
            }
            if (isset($seenPairs[$reverseKey])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'unit_conversions' => "Konversi {$from}\u{2192}{$to} bertentangan dengan aturan {$to}\u{2192}{$from} yang sudah ada (siklus).",
                ]);
            }

            $seenPairs[$pairKey] = true;
        }

        $this->assertNoIndirectCycle($conversions);
    }

    /**
     * Detect indirect inconsistent cycles in the conversion graph.
     *
     * Builds a bidirectional graph from the batch (each rule A→B with factor F
     * also implies edge B→A with weight 1/F) and BFS from every node. If a
     * node is reachable via two paths with different total factors, the cycle
     * is inconsistent and the validation fails.
     *
     * Consistent cycles (same factor via different paths) are allowed — they
     * are redundant but not contradictory.
     */
    private function assertNoIndirectCycle(array $conversions): void
    {
        if (count($conversions) < 2) {
            return;
        }

        $graph = [];
        foreach ($conversions as $c) {
            $from  = (int) $c['from_unit_id'];
            $to    = (int) $c['to_unit_id'];
            $f     = (float) $c['conversion_factor'];
            if ($f <= 0 || $from === $to) {
                continue;
            }
            $graph[$from][] = [$to, $f];
            $graph[$to][]   = [$from, 1.0 / $f];
        }

        if (empty($graph)) {
            return;
        }

        $factor = [];
        $stack  = [];

        foreach (array_keys($graph) as $startNode) {
            if (isset($factor[$startNode])) {
                continue;
            }

            $factor[$startNode] = 1.0;
            $stack[]            = $startNode;

            while (!empty($stack)) {
                $current = (int) array_pop($stack);
                if (!isset($graph[$current])) {
                    continue;
                }

                foreach ($graph[$current] as [$next, $edgeFactor]) {
                    $expected = $factor[$current] * $edgeFactor;
                    if (isset($factor[$next])) {
                        if (abs($factor[$next] - $expected) > 1e-9) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'unit_conversions' => 'Siklus konversi tidak konsisten terdeteksi (satuan dapat dicapai melalui jalur dengan rasio bertolak belokan).',
                            ]);
                        }
                        continue;
                    }
                    $factor[$next] = $expected;
                    $stack[]       = $next;
                }
            }
        }
    }

    /**
     * Update product and nested relations.
     */
    public function update(Request $request, Product $product): JsonResponse
    {
        // Inline-edit engine sends a single changed field per PUT as a scalar.
        // The Persamaan (aliases) column is a HasMany relation, so accept it as
        // a CSV string (e.g. "alias one, alias two") and normalize to an array
        // before validation — otherwise the array rule would reject a raw string.
        $aliasesRaw = $request->input('aliases');
        if (is_string($aliasesRaw)) {
            $normalized = array_values(array_filter(array_map('trim', explode(',', $aliasesRaw)))) ?: [];
            $request->merge(['aliases' => $normalized]);
        } elseif ($aliasesRaw === null && $request->has('aliases')) {
            $request->merge(['aliases' => []]);
        }

        // The inline-edit engine sends a single changed scalar per PUT. The Barcode
        // column maps to the multi-value `barcodes` HasMany relation, so accept it as
        // a CSV string ("b1, b2") and normalize into the `barcodes` array the
        // controller already syncs below.
        $barcodeRaw = $request->input('barcode');
        if (is_string($barcodeRaw) && $barcodeRaw !== '') {
            $request->merge(['barcodes' => array_values(array_filter(array_map('trim', explode(',', $barcodeRaw))))]);
        } elseif (is_string($barcodeRaw) && $barcodeRaw === '' && $request->has('barcode')) {
            $request->merge(['barcodes' => []]);
        }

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
            'specification' => 'sometimes|nullable|string|max:65535',
            'keywords' => 'sometimes|nullable|string|max:1000',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'image_path' => 'nullable|string|max:500',
            'barcodes' => 'nullable|array',
            'barcodes.*' => 'string|max:255',
            'aliases' => 'nullable|array',
            'aliases.*' => 'string|max:255',
            'motorcycle_type_ids' => 'nullable|array',
            'motorcycle_type_ids.*' => 'exists:motorcycle_types,id',
            'unit_conversions' => 'nullable|array',
            'unit_conversions.*.from_unit_id' => 'required_with:unit_conversions|exists:units,id|different:unit_conversions.*.to_unit_id',
            'unit_conversions.*.to_unit_id' => 'required_with:unit_conversions|exists:units,id',
            'unit_conversions.*.conversion_factor' => 'required_with:unit_conversions|numeric|min:0.000001',
        ]);

        if ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'products');
            $validated['image_path'] = '/storage/' . $path;
        }

        // Extract nested data
        $barcodes = $validated['barcodes'] ?? null;
        $aliases = $validated['aliases'] ?? null;
        $motorcycleTypeIds = $validated['motorcycle_type_ids'] ?? null;
        $unitConversions = $validated['unit_conversions'] ?? null;
        $hpp = $validated['hpp'] ?? null;
        $isOriginal = $validated['is_original'] ?? null;

        unset($validated['barcodes'], $validated['aliases'], $validated['motorcycle_type_ids'], $validated['unit_conversions'], $validated['hpp'], $validated['is_original'], $validated['image']);

        if ($unitConversions !== null) {
            $this->assertNoConversionDuplicatesOrCycles($unitConversions);
        }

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

        // Sync unit conversions
        if ($unitConversions !== null) {
            $product->unitConversions()->delete();
            foreach ($unitConversions as $conversion) {
                $product->unitConversions()->create($conversion);
            }
        }

        // Rebuild search text
        $product->load(['barcodes', 'aliases']);
        $product->rebuildSearchText();
        $product->save();

        return response()->json($product->load(['category', 'brand', 'baseUnit', 'rackLocation', 'barcodes', 'aliases', 'motorcycleTypes', 'unitConversions.fromUnit', 'unitConversions.toUnit']));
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
