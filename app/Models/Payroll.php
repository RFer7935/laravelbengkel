<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payroll extends Model
{
    use Auditable;

    protected $fillable = [
        'employee_id',
        'period_month',
        'period_start',
        'period_end',
        'base_salary',
        'commission_amount',
        'kasbon_deduction',
        'debt_deduction',
        'net_salary',
        'pph21_amount',
        'bonus',
        'status',
        'paid_at',
        'paid_by',
        'payer_entity_id',
        'payer_auto_pool',
        'meal_deduction',
        'daily_breakdown',
    ];

    protected $casts = [
        'base_salary' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'kasbon_deduction' => 'decimal:2',
        'debt_deduction' => 'decimal:2',
        'net_salary' => 'decimal:2',
        'pph21_amount' => 'decimal:2',
        'bonus' => 'decimal:2',
        'paid_at' => 'datetime',
        'period_start' => 'date:Y-m-d',
        'period_end' => 'date:Y-m-d',
        'meal_deduction' => 'decimal:2',
        'daily_breakdown' => 'array',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function debtInstallments(): HasMany
    {
        return $this->hasMany(DebtInstallment::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}
