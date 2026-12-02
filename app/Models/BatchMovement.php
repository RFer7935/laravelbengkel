<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Buku mutasi batch (K95b): qty bertanda (+ masuk / - keluar), pemilik batch saat itu.
 */
class BatchMovement extends Model
{
    protected $fillable = [
        'stock_batch_id', 'product_id', 'entity_id', 'warehouse_id', 'qty', 'unit_cost',
        'type', 'reference_type', 'reference_id', 'user_id', 'moved_at',
    ];

    protected $casts = [
        'qty' => 'float',
        'unit_cost' => 'float',
        'moved_at' => 'datetime',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    /**
     * Catat satu mutasi. $qty bertanda. entity/gudang/produk/unit_cost diambil dari batch;
     * $ref = model (reference_type + id) atau null.
     */
    public static function record(StockBatch $b, float $qty, string $type, $ref = null, ?Carbon $at = null): self
    {
        return self::create([
            'stock_batch_id' => $b->id,
            'product_id' => $b->product_id,
            'entity_id' => $b->entity_id,
            'warehouse_id' => $b->warehouse_id,
            'qty' => $qty,
            'unit_cost' => ($b->unit_cost ?? 0) > 0 ? $b->unit_cost : ($b->purchase_price ?? 0),
            'type' => $type,
            'reference_type' => $ref ? $ref::class : null,
            'reference_id' => $ref?->getKey(),
            'user_id' => auth()->id(),
            'moved_at' => $at ?? now(),
        ]);
    }
}
