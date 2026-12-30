<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class JournalEntry extends Model
{
    protected $fillable = [
        'entry_number',
        'entry_date',
        'entity_id',
        'posting_period',
        'reference_type',
        'reference_id',
        'description',
        'created_by',
        'posted_at',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'posted_at' => 'datetime',
    ];

    /**
     * K228: jurnal Koreksi yang masih berlaku untuk item bon ini: referensi GoodsReceivingItem, ':2', ':3', ...
     * Yang sudah ':diganti' Ubah Bon tidak ikut (reference_id-nya id jurnal sendiri, bisa sama dengan id item).
     */
    public function scopeLiveCorrections($query, $itemIds)
    {
        $class = GoodsReceivingItem::class;

        return $query->whereIn('reference_id', $itemIds)
            // backslash adalah karakter escape LIKE di MySQL
            ->where(fn ($q) => $q->where('reference_type', $class)->orWhere('reference_type', 'like', addcslashes($class, '\\%_') . ':%'))
            ->where('reference_type', 'not like', '%:diganti');
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('sort_order');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}