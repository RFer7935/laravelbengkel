<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** K95c: bagian sebuah pengeluaran yang dibebankan ke satu entitas. */
class ExpenseAllocation extends Model
{
    protected $fillable = ['expense_id', 'entity_id', 'percent', 'amount'];

    protected $casts = [
        'percent' => 'decimal:4',
        'amount'  => 'decimal:2',
    ];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }
}
