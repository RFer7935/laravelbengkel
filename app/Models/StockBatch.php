<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBatch extends Model
{
    use \App\Models\Concerns\HidesCost;

    public const COST_ATTRIBUTES = ['purchase_price', 'unit_cost'];

    use Auditable;

    protected $fillable = [
        'product_id',
        'product_detail_id',
        'entity_id',
        'warehouse_id',
        'supplier_id',
        'receiving_id',
        'purchase_price',
        'unit_cost',
        'quantity_received',
        'quantity_remaining',
        'unit_id',
        'received_at',
        'discount_amount',
        'batch_code',
        'stock_document_id',
    ];

    protected $casts = [
        'purchase_price' => 'decimal:2',
        'unit_cost' => 'decimal:6',
        'quantity_received' => 'decimal:4',
        'quantity_remaining' => 'decimal:4',
        'received_at' => 'datetime',
        'discount_amount' => 'decimal:2',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productDetail(): BelongsTo
    {
        return $this->belongsTo(ProductDetail::class);
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receiving(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiving::class, 'receiving_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
