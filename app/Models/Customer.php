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
        return $this->hasMany(Sale::class, 'customer_id');
    }

    // ========== Accessors ==========

    public function getTierLabelAttribute(): string
    {
        return \App\Support\PriceTiers::label((int) $this->price_tier);
    }

    public function getBusinessTypeLabelAttribute(): string
    {
        return self::BUSINESS_TYPES[$this->business_type] ?? 'Unknown';
    }

    // ========== Helpers ==========

    /** K152: nama umum/kosong ("Umum", "umum ", "-", "Pelanggan Umum") bukan pelanggan terdaftar. */
    public static function isGenericName(?string $name): bool
    {
        $n = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $name)));

        return in_array($n, ['', '-', 'umum', 'pelanggan umum'], true);
    }

    /**
     * K152: bon kredit/pending dengan nama ketikan. Pakai telepon bila ada (F-23), kalau tidak pakai nama
     * yang sama (tanpa peduli huruf besar/spasi, yang tertua), baru buat baru. Nama umum -> null.
     */
    public static function findOrCreateFromTyped(?string $name, ?string $phone, int $tier, ?string $address = null): ?self
    {
        $name = trim((string) $name);
        $phone = trim((string) $phone);
        if (self::isGenericName($name)) {
            return null;
        }

        $found = $phone !== ''
            ? self::where('phone', $phone)->first()
            : self::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])->orderBy('id')->first();
        if ($found) {
            return $found;
        }

        $tier = max(1, min(4, $tier));

        return self::create([
            'name' => $name,
            'phone' => $phone !== '' ? $phone : null,
            'address' => $address,
            'business_type' => [1 => 'retail', 2 => 'bengkel', 3 => 'langganan', 4 => 'dealer'][$tier],
            'price_tier' => $tier,
        ]);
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
