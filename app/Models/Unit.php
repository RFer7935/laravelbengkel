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
     * Convert a quantity from this unit to the target unit.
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
}
