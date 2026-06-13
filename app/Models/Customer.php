<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'name',
        'phone',
        'address',
        'business_type',
        'price_tier',
    ];

    protected $casts = [
        'price_tier' => 'integer',
    ];

    // ========== Constants ==========

    public const BUSINESS_TYPES = [
        'retail'    => 'Konsumen Biasa (Eceran)',
        'bengkel'   => 'Sesama Bengkel (Grosir)',
        'langganan' => 'Langganan Bengkel (Agen)',
        'dealer'    => 'Dealer Resmi (Korporat)',
    ];

    public const PRICE_TIERS = [
        1 => 'Tier 1 - Eceran',
        2 => 'Tier 2 - Grosir',
        3 => 'Tier 3 - Agen',
        4 => 'Tier 4 - Dealer',
    ];

    // ========== Relationships ==========

    /**
     * Sales belonging to this customer (M5: POS).
     * FK placeholder — will be used when M5 is implemented.
     */
    public function sales(): HasMany
    {
        // return $this->hasMany(Sale::class, 'customer_id');
        throw new \RuntimeException('Sale relation not yet implemented (M5 POS).');
    }

    // ========== Accessors ==========

    public function getTierLabelAttribute(): string
    {
        return self::PRICE_TIERS[$this->price_tier] ?? 'Unknown';
    }

    public function getBusinessTypeLabelAttribute(): string
    {
        return self::BUSINESS_TYPES[$this->business_type] ?? 'Unknown';
    }

    // ========== Scopes ==========

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (empty(trim($term))) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
              ->orWhere('phone', 'like', "%{$term}%")
              ->orWhere('address', 'like', "%{$term}%");
        });
    }

    public function scopeTier(Builder $query, int $tier): Builder
    {
        return $query->where('price_tier', $tier);
    }
}
