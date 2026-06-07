<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Product extends Model
{
    protected $fillable = [
        'sku', 'name', 'selling_price', 'hpp_encrypted',
        'stock', 'min_stock', 'low_stock_alert_enabled',
    ];

    protected $casts = [
        'selling_price' => 'decimal:2',
        'stock' => 'integer',
        'min_stock' => 'integer',
        'low_stock_alert_enabled' => 'boolean',
    ];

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
}