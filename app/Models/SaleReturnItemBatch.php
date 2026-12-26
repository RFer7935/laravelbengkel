<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleReturnItemBatch extends Model
{
    use \App\Models\Concerns\HidesCost;

    public const COST_ATTRIBUTES = ['hpp_at_return'];

    protected $table = 'return_item_batches';
    protected $fillable = [
        'return_item_id',
        'sale_item_batch_id',
        'stock_batch_id',
        'quantity_returned',
        'hpp_at_return',
    ];

    protected $casts = [
        'quantity_returned' => 'decimal:4',
        'hpp_at_return' => 'decimal:2',
    ];

    public function saleReturnItem(): BelongsTo
    {
        return $this->belongsTo(SaleReturnItem::class, 'return_item_id');
    }

    public function stockBatch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }
}