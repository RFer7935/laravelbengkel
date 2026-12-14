<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockOpnameItem extends Model
{
    use Auditable;

    protected $fillable = [
        'stock_opname_id',
        'product_id',
        'parent_item_id',
        'system_stock',
        'physical_stock',
        'difference',
        'notes',
        'corrected_by',
        'corrected_at',
    ];

    protected $casts = [
        'system_stock'   => 'decimal:4',
        'physical_stock' => 'decimal:4',
        'difference'     => 'decimal:4',
        'corrected_at'   => 'datetime',
    ];

    public function opname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class, 'stock_opname_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(StockOpnameItem::class, 'parent_item_id');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class, 'parent_item_id');
    }
}
