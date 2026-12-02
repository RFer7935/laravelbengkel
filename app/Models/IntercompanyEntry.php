<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** K95d: buku bantu tagihan antar entitas. Jumlah bertanda: negatif = pembalikan. */
class IntercompanyEntry extends Model
{
    protected $fillable = [
        'debtor_entity_id', 'creditor_entity_id', 'amount', 'basis',
        'source_type', 'source_id', 'journal_entry_id', 'entry_date', 'memo',
    ];

    protected $casts = [
        'amount'     => 'decimal:2',
        'entry_date' => 'date',
    ];
}
