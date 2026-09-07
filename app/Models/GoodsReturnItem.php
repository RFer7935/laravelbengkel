<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReturnItem extends Model
{
    use Auditable;

    protected $fillable = [
        'goods_return_id',
        'receiving_item_id',
        'stock_batch_id',
        'product_id',
        'quantity',
        'unit_cost',
        'reason',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_cost' => 'decimal:2',
    ];

    public function goodsReturn(): BelongsTo
    {
        return $this->belongsTo(GoodsReturn::class, 'goods_return_id');
    }

    public function receivingItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivingItem::class, 'receiving_item_id');
    }

    public function stockBatch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}