<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\BundleComponent;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BundleController extends Controller
{
    public function index(): JsonResponse
    {
        $bundles = Bundle::with(['product', 'components.componentProduct.barcodes', 'components.componentProduct.brand'])
            ->orderBy('name')
            ->get();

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

    /** K128: satuan dasar paket dicari dari data (bukan id 1 yang bisa tak ada): PCS, lalu satuan terbanyak komponen, lalu satuan pertama. */
    private function resolveBaseUnitId(array $components): int
    {
        $pcs = Unit::whereRaw('LOWER(name) = ?', ['pcs'])->orWhereRaw('LOWER(abbreviation) = ?', ['pcs'])->orderBy('id')->value('id');
        if ($pcs) {
            return (int) $pcs;
        }
        $common = Product::whereIn('id', array_column($components, 'product_id'))
            ->whereIn('base_unit_id', Unit::select('id'))
            ->selectRaw('base_unit_id, COUNT(*) as n')->groupBy('base_unit_id')->orderByDesc('n')->orderBy('base_unit_id')
            ->value('base_unit_id');
        $unitId = $common ?: Unit::orderBy('id')->value('id');
        if (! $unitId) {
            throw ValidationException::withMessages(['base_unit_id' => 'Belum ada satuan sama sekali. Tambahkan satuan (mis. PCS) di Data Master dulu.']);
        }

        return (int) $unitId;
    }

    /** K128: penyebab asli dicatat ke laravel.log dan dikembalikan ke UI, bukan "Server Error" kosong. */
    private function failed(\Throwable $e, string $what, array $context = []): JsonResponse
    {
        Log::error("Paket bundling: {$what} gagal", $context + ['exception' => $e]);

        return response()->json([
            'message' => "{$what} gagal: " . $e->getMessage() . ' (rincian ada di storage/logs/laravel.log)',
        ], 500);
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
            'components.*.product_id' => ['required', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'components.*.quantity' => 'required|numeric|min:0.01',
        ]);

        $this->rejectBundleComponents($validated['components']);

        try {
            return DB::transaction(function () use ($validated) {
            // Create the virtual product for this bundle
            $product = Product::create([
                'sku' => $validated['sku'] ?? 'BNDL-' . strtoupper(uniqid()),
                'name' => $validated['name'],
                'category_id' => $validated['category_id'],
                'base_unit_id' => $this->resolveBaseUnitId($validated['components']),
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
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, 'Menyimpan paket bundling', ['name' => $validated['name'], 'category_id' => $validated['category_id'], 'components' => $validated['components']]);
        }
    }

    /**
     * Update bundle — sync components, recalculate prices.
     */
    public function update(Request $request, Bundle $bundle): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'sku' => ['sometimes', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($bundle->product_id)],
            'category_id' => 'sometimes|exists:categories,id',
            'components' => 'sometimes|array|min:1',
            'components.*.product_id' => ['required', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'components.*.quantity' => 'required|numeric|min:0.01',
        ]);

        if (isset($validated['components'])) {
            $this->rejectBundleComponents($validated['components'], (int) $bundle->product_id);
        }

        try {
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
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, 'Mengubah paket bundling', ['bundle_id' => $bundle->id, 'input' => $validated]);
        }
    }

    /**
     * Destroy bundle and its virtual product.
     */
    public function destroy(Bundle $bundle): JsonResponse
    {
        try {
            DB::transaction(function () use ($bundle) {
                $bundle->components()->delete();
                $bundle->product?->delete(); // soft delete; lewat model agar kodenya dilepas (K213)
                $bundle->delete();
            });
        } catch (\Throwable $e) {
            return $this->failed($e, 'Menghapus paket bundling', ['bundle_id' => $bundle->id]);
        }

        return response()->json(['message' => 'Paket bundling berhasil dihapus.']);
    }
}
