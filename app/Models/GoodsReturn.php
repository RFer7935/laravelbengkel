<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsReturn extends Model
{
    use Auditable;

    protected $fillable = [
        'receipt_number',
        'receiving_id',
        'supplier_id',
        'entity_id',
        'warehouse_id',
        'created_by',
        'return_date',
        'notes',
        // Nota retur fields (PMK 81/2024 Pasal 288) - optional
        'nota_return_number',
        'nota_return_date',
        'fk_code',
        'fk_no_seri',
        'fk_date',
        'buyer_name',
        'buyer_address',
        'buyer_npwp',
        'seller_name',
        'seller_address',
        'seller_npwp',
        'ppn_return',
    ];

    protected $casts = [
        'return_date' => 'date',
        'nota_return_date' => 'date',
        'fk_date' => 'date',
        'ppn_return' => 'decimal:2',
    ];

    public function receiving(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiving::class, 'receiving_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReturnItem::class, 'goods_return_id');
    }
}