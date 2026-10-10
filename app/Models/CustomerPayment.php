<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerPayment extends Model
{
    protected $fillable = [
        'sale_id',
        'amount',
        'outstanding_before',
        'paid_at',
        'account_code',
        'notes',
        'is_card_settlement',
        'created_by',
        'voided_at',
    ];

    protected $casts = [
        'amount'            => 'decimal:2',
        'outstanding_before'=> 'decimal:2',
        'paid_at'           => 'date',
        'is_card_settlement'=> 'boolean',
        'voided_at'         => 'datetime',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}