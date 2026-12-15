<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** K161: Saldo Kas Awal / Tambah Saldo Kas satu entitas. */
class CashDeposit extends Model
{
    public const OPENING = 'opening';
    public const TOPUP = 'topup';

    protected $fillable = [
        'entity_id', 'cash_account_code', 'type', 'amount', 'deposit_date', 'note',
        'journal_entry_id', 'user_id', 'voided_at', 'voided_by',
    ];

    protected $casts = ['amount' => 'decimal:2', 'deposit_date' => 'date:Y-m-d', 'voided_at' => 'datetime'];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
