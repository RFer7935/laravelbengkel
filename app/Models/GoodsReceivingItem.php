<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceivingItem extends Model
{
    use Auditable;

    protected $fillable = [
        'receiving_id',
        'product_id',
        'product_detail_id',
        'quantity',
        'unit_id',
        'quantity_in_base_unit',
        'purchase_price',
        'discount_percent',
        'second_discount_percent',
        'third_discount_percent',
        'fourth_discount_percent',
        'discount_amount',
        'total_price',
        'description',
        'order_qty',
        'type',
        'sort_order',
        'unit_cost',
        'rack_location_id',
    ];

    protected $casts = [
        'quantity'              => 'decimal:4',
        'quantity_in_base_unit'   => 'decimal:4',
        'purchase_price'          => 'decimal:2',
        'discount_percent'        => 'decimal:2',
        'second_discount_percent' => 'decimal:2',
        'third_discount_percent'  => 'decimal:2',
        'fourth_discount_percent' => 'decimal:2',
        'discount_amount'         => 'decimal:2',
        'total_price'             => 'decimal:2',
        'order_qty'               => 'decimal:4',
    ];

    public function receiving(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiving::class, 'receiving_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productDetail(): BelongsTo
    {
        return $this->belongsTo(ProductDetail::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
