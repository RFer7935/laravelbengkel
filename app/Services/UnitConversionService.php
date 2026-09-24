<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\Unit;
use App\Models\UnitConversion;

class UnitConversionService
{
    /**
     * Resolve how many BASE units equal 1 of $unitId, for a given product.
     *
     * Rule (product_unit_conversions): 1 from_unit = conversion_factor × to_unit.
     *   - Direct rule (from_unit=$unitId, to_unit=base): factor = conversion_factor
     *   - Reverse rule (from_unit=base, to_unit=$unitId): factor = 1 / conversion_factor
     *   - base unit itself: 1.0
     *   - otherwise throws InvalidArgumentException
     *
     * Uses product-specific rules first, falling back to global unit_conversions
     * (mirrors Product::resolveBreakdownConversions resolution order).
     */
    public function factorToBase(Product $product, int $unitId): float
    {
        if ($unitId === (int) $product->base_unit_id) {
            return 1.0;
        }

        if ((int) $product->base_unit_id <= 0) {
            $unitName = Unit::find($unitId)->name ?? "id:$unitId";
            $productName = $product->name ?? "id:{$product->id}";
            throw new \InvalidArgumentException(
                "Satuan {$unitName} belum punya aturan konversi ke satuan dasar untuk produk {$productName}"
            );
        }

        $baseUnitId = (int) $product->base_unit_id;

        // Product-specific rules (priority)
        $rules = $product->relationLoaded('unitConversions')
            ? $product->unitConversions
            : $product->unitConversions()->get();

        // Global fallback
        if ($rules->isEmpty()) {
            $rules = UnitConversion::query()->get();
        }

        foreach ($rules as $rule) {
            $factor = (float) $rule->conversion_factor;
            if ($factor <= 0) {
                continue;
            }
            // Direct: 1 unitId = factor × base
            if ((int) $rule->from_unit_id === $unitId && (int) $rule->to_unit_id === $baseUnitId) {
                return $factor;
            }
            // Reverse: 1 base = factor × unitId  =>  1 unitId = (1/factor) × base
            if ((int) $rule->from_unit_id === $baseUnitId && (int) $rule->to_unit_id === $unitId) {
                return 1.0 / $factor;
            }
        }

        $unitName = Unit::find($unitId)->name ?? "id:$unitId";
        $baseName = Unit::find($baseUnitId)->name ?? "id:$baseUnitId";
        $productName = $product->name ?? "id:{$product->id}";
        throw new \InvalidArgumentException(
            "Satuan {$unitName} belum punya aturan konversi ke satuan dasar {$baseName} untuk produk {$productName}"
        );
    }
}
