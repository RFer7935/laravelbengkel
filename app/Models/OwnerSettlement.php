<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** K95h: Setoran Tutup Toko, ABC menyerahkan uang ke pemilik barang (atau Modal Awal). */
class OwnerSettlement extends Model
{
    protected $fillable = [
        'settlement_date', 'from_entity_id', 'to_entity_id', 'amount', 'cash_account_code', 'note',
        'user_id', 'abc_journal_entry_id', 'owner_journal_entry_id', 'voided_at',
    ];

    protected $casts = [
        'amount'          => 'decimal:2',
        'settlement_date' => 'date:Y-m-d',
        'voided_at'       => 'datetime',
    ];

    public function toEntity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'to_entity_id');
    }

    public function fromEntity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'from_entity_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
