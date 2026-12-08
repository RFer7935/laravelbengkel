<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id',
        'product_id',
        'custom_print_name',
        'note',
        'pickup_date', // tanggal pengambilan per item (bon langganan)
        'quantity',
        'unit_id',
        'unit_factor',
        'unit_name',
        'unit_price',
        'discount_amount',
        'discount_type',
        'subtotal',
        'tax_amount',
        'tax_rate',
        'price_tier_used',
        'is_damaged',
        'sort_order',
        'bundle_group',
        'bundle_product_id',
        'bundle_name',
        'bundle_qty',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_factor' => 'float',
        'unit_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'pickup_date' => 'date:Y-m-d',
        'is_damaged' => 'boolean',
    ];

    // K96b: tampilan satuan jual (struk/riwayat) tanpa mengubah quantity dasar.
    protected $appends = ['display_quantity', 'display_unit_price'];

    public function getDisplayQuantityAttribute(): float
    {
        $f = (float) ($this->attributes['unit_factor'] ?? 1);

        return $f > 1 ? round((float) $this->quantity / $f, 4) : (float) $this->quantity;
    }

    public function getDisplayUnitPriceAttribute(): float
    {
        $dq = $this->display_quantity;
        $f = (float) ($this->attributes['unit_factor'] ?? 1);

        // Harga per satuan jual dari total baris (harga dasar dibulatkan 2 desimal) agar "2 DUS x Rp1.200.000" tepat.
        return $f > 1 && $dq > 0 ? round(((float) $this->subtotal + (float) $this->discount_amount) / $dq, 2) : (float) $this->unit_price;
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function itemBatches(): HasMany
    {
        return $this->hasMany(SaleItemBatch::class, 'sale_item_id');
    }
}
