<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleReturnItem extends Model
{
    protected $table = 'return_items';
    protected $fillable = [
        'return_id',
        'sale_item_id',
        'quantity_returned',
    ];

    protected $casts = [
        'quantity_returned' => 'decimal:4',
    ];

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class, 'return_id');
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'sale_item_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(SaleReturnItemBatch::class, 'return_item_id');
    }
}