<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bundle extends Model
{
    use Auditable;

    protected $fillable = ['product_id', 'name'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(BundleComponent::class);
    }

    /**
     * Calculate the bundle price for each pricing tier.
     * Sums up component product prices at each tier.
     */
    public function calculatePrice(): array
    {
        $tiers = ['price_tier_1' => 0, 'price_tier_2' => 0, 'price_tier_3' => 0, 'price_tier_4' => 0];

        foreach ($this->components as $component) {
            $product = $component->componentProduct;
            if ($product) {
                $tiers['price_tier_1'] += (float) $product->price_tier_1 * (float) $component->quantity;
                $tiers['price_tier_2'] += (float) $product->price_tier_2 * (float) $component->quantity;
                $tiers['price_tier_3'] += (float) $product->price_tier_3 * (float) $component->quantity;
                $tiers['price_tier_4'] += (float) $product->price_tier_4 * (float) $component->quantity;
            }
        }

        return $tiers;
    }
}
