<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** K103b: dokumen Item Masuk / Item Keluar / Pindah Gudang berisi banyak baris barang. */
class StockDocument extends Model
{
    public const TYPES = ['in' => 'Item Masuk', 'out' => 'Item Keluar', 'transfer' => 'Pindah Gudang'];
    public const PREFIX = ['in' => 'MSK', 'out' => 'KLR', 'transfer' => 'TRF'];

    protected $fillable = [
        'type', 'number', 'doc_date', 'warehouse_id', 'to_warehouse_id', 'entity_id', 'status', 'note',
        'created_by', 'updated_by', 'cancelled_by', 'cancelled_at',
    ];

    protected $casts = ['doc_date' => 'date', 'cancelled_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(StockDocumentItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }
}
