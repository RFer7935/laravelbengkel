<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Commission extends Model
{
    use Auditable;

    protected $fillable = [
        'employee_id',
        'sale_id',
        'service_count',
        'commission_amount',
        'period_month',
    ];

    protected $casts = [
        'commission_amount' => 'decimal:2',
        'service_count' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
