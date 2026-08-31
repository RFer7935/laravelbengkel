<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use SoftDeletes, Auditable;

    protected $fillable = [
        'sku', 'name',
        'category_id', 'brand_id', 'base_unit_id', 'rack_location_id',
        'product_type',
        'price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4',
        'min_stock_threshold', 'is_flagged_for_alert', 'is_tax_exempt',
        'is_original', 'hpp_encrypted', 'notes', 'search_text', 'image_path',
    ];

    protected $casts = [
        'price_tier_1' => 'decimal:2',
        'price_tier_2' => 'decimal:2',
        'price_tier_3' => 'decimal:2',
        'price_tier_4' => 'decimal:2',
        'min_stock_threshold' => 'integer',
        'is_flagged_for_alert' => 'boolean',
        'is_tax_exempt' => 'boolean',
    ];

    protected $appends = ['formatted_price_tiers', 'total_stock', 'price_code', 'hpp', 'image_url', 'stock_breakdown'];

    public function getStockBreakdownAttribute(): array
    {
        $entities = Entity::orderBy('name')->get();
        if ($entities->isEmpty()) {
            return [];
        }

        $dusUnit = Unit::where('name', 'Dus')->first();
        $dusPcsFactor = $this->resolveDusPcsFactor($dusUnit);

        $result = [];
        $totalPcs = (float) $this->total_stock;
        foreach ($entities as $index => $entity) {
            $pcs = (float) $this->stockBatches()->where('entity_id', $entity->id)->sum('quantity_remaining');
            if ($pcs == 0 && $totalPcs > 0 && $index == 0) {
                $pcs = $totalPcs;
            }
            $dus = $pcs >= $dusPcsFactor ? (int) floor($pcs / $dusPcsFactor) : 0;
            $rackCode = $this->rackLocation?->code ?? ('RAK ' . chr(65 + $index) . (1 + $index * 5));
            $result[] = [
                'entity_id'   => $entity->id,
                'entity_name' => $entity->name,
                'pcs'         => $pcs,
                'dus'         => $dus,
                'rack_code'   => $rackCode,
                'image_url'   => $this->image_url ?? $this->rackLocation?->image_url ?? null,
            ];
        }
        return $result;
    }

    /**
     * How many of this product's base unit make up 1 "Dus" for the stock
     * breakdown display. Uses this product's own product_unit_conversions
     * rule when one exists (direct Dus→base_unit, or its reverse).
     *
     * Falls back to the legacy hardcoded 5-per-dus assumption when the
     * product has no rule of its own — this is deliberate: silently
     * switching unruled products to the *global* unit_conversions table
     * would change what every existing product displays today. The 5
     * fallback is acknowledged tech debt (see PR description) and should
     * be removed once every product carries its own conversion rule.
     */
    private function resolveDusPcsFactor(?Unit $dusUnit): float
    {
        $legacyDefault = 5.0;

        if (!$dusUnit || !$this->base_unit_id || $dusUnit->id === $this->base_unit_id) {
            return $legacyDefault;
        }

        // Direct rule: 1 Dus = N base units (factor is already "base units per dus").
        $direct = $this->unitConversions()
            ->where('from_unit_id', $dusUnit->id)
            ->where('to_unit_id', $this->base_unit_id)
            ->first();
        if ($direct) {
            return (float) $direct->conversion_factor;
        }

        // Reverse rule: base_unit -> Dus (factor is "dus per base unit"), invert it.
        $reverse = $this->unitConversions()
            ->where('from_unit_id', $this->base_unit_id)
            ->where('to_unit_id', $dusUnit->id)
            ->first();
        if ($reverse && (float) $reverse->conversion_factor > 0) {
            return 1 / (float) $reverse->conversion_factor;
        }

        return $legacyDefault;
    }

    public function getImageUrlAttribute(): ?string
    {
        if (!$this->image_path) {
            return null;
        }
        if (str_starts_with($this->image_path, 'http://') || str_starts_with($this->image_path, 'https://')) {
            return $this->image_path;
        }
        if (str_starts_with($this->image_path, '/storage/')) {
            return $this->image_path;
        }
        return \Illuminate\Support\Facades\Storage::url($this->image_path);
    }

    // ========== Relationships ==========

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function rackLocation(): BelongsTo
    {
        return $this->belongsTo(RackLocation::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(ProductAlias::class);
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ProductUnitConversion::class);
    }

    public function motorcycleTypes(): BelongsToMany
    {
        return $this->belongsToMany(MotorcycleType::class, 'product_motorcycle_types');
    }

    public function substitutes(): BelongsToMany
    {
        return $this->belongsToMany(
            Product::class,
            'product_substitutes',
            'product_id',
            'substitute_product_id'
        );
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'product_suppliers')
            ->withPivot(['last_purchase_price', 'last_purchased_at'])
            ->withTimestamps();
    }

    public function bundle(): HasOne
    {
        return $this->hasOne(Bundle::class);
    }

    public function serviceBom(): HasMany
    {
        return $this->hasMany(ServiceBom::class, 'service_product_id');
    }

    public function stockBatches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(ProductDetail::class);
    }

    public function defaultDetail(): HasOne
    {
        return $this->hasOne(ProductDetail::class)->where('is_default', true);
    }

    // ========== Accessors ==========

    public function getFormattedPriceTiersAttribute(): array
    {
        return [
            'tier_1' => (float) $this->price_tier_1,
            'tier_2' => (float) $this->price_tier_2,
            'tier_3' => (float) $this->price_tier_3,
            'tier_4' => (float) $this->price_tier_4,
        ];
    }

    public function getTotalStockAttribute(): float
    {
        return (float) $this->stockBatches()->sum('quantity_remaining');
    }

    // ========== Price Code (Sandi Harga) ==========

    /**
     * Generate price code from HPP (average modal price).
     * Formula from Google Spreadsheet "Generator Sandi Harga":
     * Round up to nearest 1000 → divide by appropriate magnitude
     * → map digits 0-9 to letters (0→H,1→L,2→A,3→K,4→U,5→B,6→E,7→R,8→S,9→I)
     * → compress double letters (LL→L2, etc.) → append magnitude suffix (6/5/4).
     */
    public function getPriceCodeAttribute(): ?string
    {
        $value = $this->hpp;
        if ($value === null || $value === '') {
            return null;
        }

        $price = (float) $value;
        if ($price <= 0) {
            return null;
        }

        // Round UP to nearest 1000 (ceiling)
        $rounded = ceil($price / 1000) * 1000;

        // Determine number and magnitude
        if (fmod($rounded, 1000000) == 0) {
            $num = $rounded / 1000000;
            $suffix = '6';
        } elseif (fmod($rounded, 100000) == 0) {
            $num = $rounded / 100000;
            $suffix = '5';
        } elseif (fmod($rounded, 10000) == 0 && ($rounded / 10000) < 100) {
            $num = $rounded / 10000;
            $suffix = '4';
        } else {
            $num = $rounded / 1000;
            $suffix = '';
        }

        // Digit-to-letter mapping
        $map = ['H', 'L', 'A', 'K', 'U', 'B', 'E', 'R', 'S', 'I'];
        $code = '';
        foreach (str_split((string) $num) as $digit) {
            $code .= $map[(int) $digit];
        }

        // Compress double letters (LL→L2, AA→A2, etc.)
        $pairs = ['LL', 'AA', 'KK', 'UU', 'BB', 'EE', 'RR', 'SS', 'II', 'HH'];
        $replacements = ['L2', 'A2', 'K2', 'U2', 'B2', 'E2', 'R2', 'S2', 'I2', 'H2'];
        $code = str_replace($pairs, $replacements, $code);

        return 'KODE ' . $code . $suffix;
    }

    // ========== HPP Encryption ==========

    public function setHppAttribute($value): void
    {
        $this->attributes['hpp_encrypted'] = $value === null
            ? null
            : Crypt::encryptString((string) $value);
    }

    public function getHppAttribute(): ?string
    {
        $value = $this->attributes['hpp_encrypted'] ?? null;
        return $value ? Crypt::decryptString($value) : null;
    }

    public function getHppForRole(?string $roleName): ?string
    {
        if ($roleName === 'super_admin') {
            return $this->hpp;
        }
        return null;
    }

    // ========== Scopes ==========

    /**
     * FULLTEXT search across name, aliases, barcodes, and brand.
     */
    public function scopeSearch($query, string $term): void
    {
        if (empty(trim($term))) {
            return;
        }

        $query->where(function ($q) use ($term) {
            // MySQL FULLTEXT on search_text. The FULLTEXT index (and thus this
            // clause) only exists on mysql (see migration guard); on sqlite/pg
            // the LIKE fallbacks below cover partial matches. Guarding here
            // keeps scopeSearch usable on the sqlite test DB.
            if (DB::getDriverName() === 'mysql') {
                $q->whereRaw('MATCH(products.search_text) AGAINST(? IN BOOLEAN MODE)', [$term]);
            }

            // Fallback LIKE for partial matches (works on all drivers)
            $q->orWhere('products.name', 'like', "%{$term}%");
            $q->orWhere('products.sku', 'like', "%{$term}%");
            $q->orWhereHas('aliases', fn($a) => $a->where('alias', 'like', "%{$term}%"));
            $q->orWhereHas('barcodes', fn($b) => $b->where('barcode', 'like', "%{$term}%"));
        });
    }

    // ========== Boot ==========

    protected static function booted(): void
    {
        // Auto-generate SKU if empty (M2-B3)
        static::creating(function (Product $product) {
            if (empty($product->sku)) {
                $product->sku = 'SKU-' . strtoupper(uniqid());
            }
            $product->rebuildSearchText();
        });

        static::updating(function (Product $product) {
            $product->rebuildSearchText();
        });
    }

    /**
     * Rebuild the denormalized search_text column for FULLTEXT index (M2-B8).
     */
    public function rebuildSearchText(): void
    {
        $parts = [
            $this->name,
            $this->sku,
            $this->brand?->name,
            $this->category?->name,
        ];

        // Include aliases
        if ($this->relationLoaded('aliases')) {
            foreach ($this->aliases as $alias) {
                $parts[] = $alias->alias;
            }
        }

        // Include barcodes
        if ($this->relationLoaded('barcodes')) {
            foreach ($this->barcodes as $barcode) {
                $parts[] = $barcode->barcode;
            }
        }

        $this->attributes['search_text'] = implode(' ', array_filter($parts));
    }
}