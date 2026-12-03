<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Entity extends Model
{
    use Auditable;

    public const KIND_OWNER = 'owner';
    public const KIND_SHARED = 'shared';
    public const KIND_OPENING = 'opening';
    public const KIND_LEGACY = 'legacy';

    protected $fillable = [
        'name',
        'description',
        'is_active',
        'kind',
        'vintage_year',
        'code',
        'npwp',
        'owner_name',
        'is_pkp',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_pkp' => 'boolean',
    ];

    /**
     * Scope for active entities only.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOwners($query)
    {
        return $query->where('kind', self::KIND_OWNER);
    }

    public function scopeLegacy($query)
    {
        return $query->where('kind', self::KIND_LEGACY);
    }

    /** Entitas yang boleh dipilih untuk pembukuan: pemilik (MSY,BLM,DNL), ABC, lalu SALDO-AWAL. */
    public function scopeBookable($query)
    {
        return $query->whereIn('kind', [self::KIND_OWNER, self::KIND_SHARED, self::KIND_OPENING])
            ->orderByRaw("CASE kind WHEN 'owner' THEN 0 WHEN 'shared' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE code WHEN 'MSY' THEN 0 WHEN 'BLM' THEN 1 WHEN 'DNL' THEN 2 ELSE 3 END")
            ->orderByRaw('COALESCE(vintage_year, 0)') // K97a: kantong Modal Awal terlama dulu
            ->orderBy('code');
    }

    public static function abc(): self
    {
        return self::byCodeOrFail('ABC');
    }

    public static function opening(): self
    {
        return self::byCodeOrFail('SALDO-AWAL');
    }

    /** K97a: kantong Modal Awal (kind opening), terlama dulu: SALDO-AWAL (2026), MODAL-2028, ... */
    public function scopePools($query)
    {
        return $query->where('kind', self::KIND_OPENING)->orderByRaw('COALESCE(vintage_year, 0)')->orderBy('id');
    }

    /** Label tampilan: SALDO-AWAL = "MODAL AWAL (<2027)", kantong baru = namanya ("MODAL AWAL 2028"). */
    public function modalLabel(): string
    {
        return $this->kind === self::KIND_OPENING && $this->code === 'SALDO-AWAL' ? 'MODAL AWAL (<2027)' : $this->name;
    }

    public function isOpening(): bool
    {
        return $this->kind === self::KIND_OPENING;
    }

    private static function byCodeOrFail(string $code): self
    {
        // Tanpa cache statis: cache yang bertahan antar request/tes menyembunyikan baris yang sudah dihapus.
        return self::where('code', $code)->first()
            ?? throw new \RuntimeException("Entitas dengan kode {$code} tidak ditemukan; jalankan migrasi 2026_12_02_000100.");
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
