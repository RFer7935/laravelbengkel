<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItemBatch extends Model
{
    use \App\Models\Concerns\HidesCost;

    public const COST_ATTRIBUTES = ['hpp_at_sale'];

    protected $fillable = [
        'sale_item_id',
        'stock_batch_id',
        'quantity_deducted',
        'hpp_at_sale',
    ];

    protected $casts = [
        'quantity_deducted' => 'decimal:4',
        'hpp_at_sale' => 'decimal:2',
    ];

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'sale_item_id');
    }

    public function stockBatch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }
}
