<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Entity extends Model
{
    use Auditable;

    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Scope for active entities only.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** K38: urutan tetap menurut kode gudang (WH-A, WH-B, ...), bukan nama yang bisa diganti. */
    public function scopeByWarehouseCode($query)
    {
        return $query->orderByRaw('(SELECT MIN(w.code) FROM warehouses w WHERE w.entity_id = entities.id) IS NULL')
            ->orderByRaw('(SELECT MIN(w.code) FROM warehouses w WHERE w.entity_id = entities.id)')
            ->orderBy('name');
    }

    public function stockBatches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    /**
     * Goods receivings belonging to this entity (M6: warehouse).
     */
    public function goodsReceivings(): HasMany
    {
        return $this->hasMany(GoodsReceiving::class);
    }

    /**
     * OPEX expenses allocated to this entity (M8).
     */
    public function opexExpenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'entity_id');
    }

    /**
     * Rack locations belonging to this entity/warehouse.
     */
    public function rackLocations(): HasMany
    {
        return $this->hasMany(RackLocation::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }
}
