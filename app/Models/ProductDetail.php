<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class ProductDetail extends Model
{
    protected $fillable = [
        'product_id', 'is_default', 'title',
        'price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4',
        'hpp_encrypted', 'supplier_id', 'kemasan',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'price_tier_1' => 'decimal:2',
        'price_tier_2' => 'decimal:2',
        'price_tier_3' => 'decimal:2',
        'price_tier_4' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        // K217: varian default menyimpan harga produknya, bukan harga sendiri (varian lain tetap bebas).
        static::saving(function (ProductDetail $detail) {
            if ($detail->is_default && (!$detail->exists || $detail->isDirty(['is_default', ...Product::PRICE_TIERS]))
                && ($product = $detail->product()->first())) {
                $detail->forceFill(array_intersect_key($product->getAttributes(), array_flip(Product::PRICE_TIERS)));
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    /**
     * Primary barcode (first barcode) for this detail variant.
     */
    public function barcode(): HasOne
    {
        return $this->hasOne(ProductBarcode::class, 'product_detail_id');
    }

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
}
