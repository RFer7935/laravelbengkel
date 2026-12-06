<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\BundleComponent;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BundleController extends Controller
{
    public function index(): JsonResponse
    {
        $bundles = Bundle::with(['product', 'components.componentProduct.barcodes', 'components.componentProduct.brand'])->get();

        return response()->json($bundles);
    }

    public function show(Bundle $bundle): JsonResponse
    {
        return response()->json($bundle->load(['product', 'components.componentProduct.barcodes', 'components.componentProduct.brand']));
    }

    /** K102a: paket tidak boleh berisi paket lain (stok turunan berantai tak terdefinisi). */
    private function rejectBundleComponents(array $components, ?int $selfProductId = null): void
    {
        $ids = array_map(fn ($c) => (int) $c['product_id'], $components);
        if (($selfProductId && in_array($selfProductId, $ids, true)) || Bundle::whereIn('product_id', $ids)->exists()) {
            throw ValidationException::withMessages(['components' => 'Komponen tidak boleh berupa paket bundling.']);
        }
    }

    /**
     * Create a bundle — creates the virtual product + bundle + components in one transaction.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:100|unique:products,sku',
            'category_id' => 'required|exists:categories,id',
            'components' => 'required|array|min:1',
            'components.*.product_id' => 'required|exists:products,id',
            'components.*.quantity' => 'required|numeric|min:0.01',
        ]);

        $this->rejectBundleComponents($validated['components']);

        return DB::transaction(function () use ($validated) {
            // Create the virtual product for this bundle
            $product = Product::create([
                'sku' => $validated['sku'] ?? 'BNDL-' . strtoupper(uniqid()),
                'name' => $validated['name'],
                'category_id' => $validated['category_id'],
                'base_unit_id' => 1, // Default to Pcs, can be overridden
                'product_type' => 'product',
                'price_tier_1' => 0,
                'price_tier_2' => 0,
                'price_tier_3' => 0,
                'price_tier_4' => 0,
                'notes' => 'Paket bundling virtual — lihat komponen penyusun.',
            ]);

            // Create the bundle
            $bundle = Bundle::create([
                'product_id' => $product->id,
                'name' => $validated['name'],
            ]);

            // Create components
            foreach ($validated['components'] as $comp) {
                BundleComponent::create([
                    'bundle_id' => $bundle->id,
                    'component_product_id' => $comp['product_id'],
                    'quantity' => $comp['quantity'],
                ]);
            }

            // Calculate and set bundle prices
            $bundle->load(['components.componentProduct.barcodes', 'components.componentProduct.brand']);
            $tiers = $bundle->calculatePrice();

            $product->update([
                'price_tier_1' => $tiers['price_tier_1'],
                'price_tier_2' => $tiers['price_tier_2'],
                'price_tier_3' => $tiers['price_tier_3'],
                'price_tier_4' => $tiers['price_tier_4'],
            ]);
            $product->rebuildSearchText();
            $product->save();

            return response()->json($bundle->load(['product', 'components.componentProduct.barcodes', 'components.componentProduct.brand']), 201);
        });
    }

    /**
     * Update bundle — sync components, recalculate prices.
     */
    public function update(Request $request, Bundle $bundle): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'sku' => ['sometimes', 'string', 'max:100', \Illuminate\Validation\Rule::unique('products', 'sku')->ignore($bundle->product_id)],
            'category_id' => 'sometimes|exists:categories,id',
            'components' => 'sometimes|array|min:1',
            'components.*.product_id' => 'required|exists:products,id',
            'components.*.quantity' => 'required|numeric|min:0.01',
        ]);

        if (isset($validated['components'])) {
            $this->rejectBundleComponents($validated['components'], (int) $bundle->product_id);
        }

        return DB::transaction(function () use ($validated, $bundle) {
            if (isset($validated['name'])) {
                $bundle->update(['name' => $validated['name']]);
                $bundle->product->update(['name' => $validated['name']]);
            }
            // K102a: tombol Ubah juga menyimpan SKU dan kategori paket
            $bundle->product->update(array_intersect_key($validated, array_flip(['sku', 'category_id'])));
            $bundle->product->rebuildSearchText();
            $bundle->product->save();

            // Sync components
            if (isset($validated['components'])) {
                $bundle->components()->delete();
                foreach ($validated['components'] as $comp) {
                    BundleComponent::create([
                        'bundle_id' => $bundle->id,
                        'component_product_id' => $comp['product_id'],
                        'quantity' => $comp['quantity'],
                    ]);
                }

                // Recalculate prices
                $bundle->load(['components.componentProduct.barcodes', 'components.componentProduct.brand']);
                $tiers = $bundle->calculatePrice();

                $bundle->product->update([
                    'price_tier_1' => $tiers['price_tier_1'],
                    'price_tier_2' => $tiers['price_tier_2'],
                    'price_tier_3' => $tiers['price_tier_3'],
                    'price_tier_4' => $tiers['price_tier_4'],
                ]);
                $bundle->product->rebuildSearchText();
                $bundle->product->save();
            }

            return response()->json($bundle->load(['product', 'components.componentProduct.barcodes', 'components.componentProduct.brand']));
        });
    }

    /**
     * Destroy bundle and its virtual product.
     */
    public function destroy(Bundle $bundle): JsonResponse
    {
        DB::transaction(function () use ($bundle) {
            $bundle->components()->delete();
            $bundle->product()->delete(); // soft delete
            $bundle->delete();
        });

        return response()->json(['message' => 'Paket bundling berhasil dihapus.']);
    }
}
