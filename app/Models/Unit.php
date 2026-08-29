<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    use Auditable;

    protected $fillable = ['name', 'abbreviation'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'base_unit_id');
    }

    public function conversionsFrom(): HasMany
    {
        return $this->hasMany(UnitConversion::class, 'from_unit_id');
    }

    public function conversionsTo(): HasMany
    {
        return $this->hasMany(UnitConversion::class, 'to_unit_id');
    }

    /**
     * Convert a quantity from this unit to the target unit using the
     * global unit_conversions table.
     */
    public function convertTo(Unit $target, float $qty): ?float
    {
        if ($this->id === $target->id) {
            return $qty;
        }

        $conversion = UnitConversion::where('from_unit_id', $this->id)
            ->where('to_unit_id', $target->id)
            ->first();

        if ($conversion) {
            return $qty * (float) $conversion->conversion_factor;
        }

        // Try reverse
        $reverse = UnitConversion::where('from_unit_id', $target->id)
            ->where('to_unit_id', $this->id)
            ->first();

        if ($reverse) {
            return $qty / (float) $reverse->conversion_factor;
        }

        return null;
    }

    /**
     * Convert a quantity from this unit to the target unit for a given
     * product. Product-specific rules (product_unit_conversions) win when
     * present; falls back to the global unit_conversions table otherwise.
     */
    public function convertToForProduct(Unit $target, float $qty, ?Product $product): ?float
    {
        if ($this->id === $target->id) {
            return $qty;
        }

        if ($product) {
            $conversion = ProductUnitConversion::where('product_id', $product->id)
                ->where('from_unit_id', $this->id)
                ->where('to_unit_id', $target->id)
                ->first();

            if ($conversion) {
                return $qty * (float) $conversion->conversion_factor;
            }

            $reverse = ProductUnitConversion::where('product_id', $product->id)
                ->where('from_unit_id', $target->id)
                ->where('to_unit_id', $this->id)
                ->first();

            if ($reverse) {
                return $qty / (float) $reverse->conversion_factor;
            }
        }

        // Fallback to the global conversion table.
        return $this->convertTo($target, $qty);
    }
}
