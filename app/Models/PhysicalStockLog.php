<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhysicalStockLog extends Model
{
    protected $fillable = [
        'product_id',
        'entity_id',
        'warehouse_id',
        'rack_id',
        'reference_type',
        'reference_id',
        'event_type',
        'qty_before',
        'qty_change',
        'qty_after',
        'notes',
        'user_id',
        'stock_document_id',
    ];

    protected $casts = [
        'qty_before' => 'float',
        'qty_change' => 'float',
        'qty_after'  => 'float',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(RackLocation::class, 'rack_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Helper method to quickly record physical stock movements
    public static function record(array $data): self
    {
        // Auto-resolve warehouse_id from rack if not provided
        $warehouseId = $data['warehouse_id'] ?? null;
        if (!$warehouseId && !empty($data['rack_id'])) {
            $warehouseId = \App\Models\RackLocation::where('id', $data['rack_id'])->value('warehouse_id');
        }

        return self::create(array_filter([
            'stock_document_id' => $data['stock_document_id'] ?? null, // K103b: tanda dokumen stok (dibalik saat dokumen diubah)
        ]) + [
            'product_id'     => $data['product_id'],
            'entity_id'      => $data['entity_id'] ?? null,
            'warehouse_id'   => $warehouseId,
            'rack_id'        => $data['rack_id'] ?? null,
            'reference_type' => $data['reference_type'] ?? null,
            'reference_id'   => $data['reference_id'] ?? null,
            'event_type'     => $data['event_type'],
            'qty_before'     => $data['qty_before'] ?? 0,
            'qty_change'     => $data['qty_change'] ?? 0,
            'qty_after'      => $data['qty_after'] ?? 0,
            'notes'          => $data['notes'] ?? null,
            'user_id'        => $data['user_id'] ?? auth()->id(),
        ]);
    }
}
