<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use Auditable;

    protected $fillable = [
        'employee_id',
        'date',
        'status',
        'check_in_time',
        'check_out_time',
        'notes',
        'recorded_by',
        'day_rate',
        'meal_taken',
        'meal_amount',
        'sunday_pay_mode',
        'payroll_id',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'check_in_time' => 'datetime:H:i',
        'check_out_time' => 'datetime:H:i',
        'day_rate' => 'decimal:2',
        'meal_taken' => 'boolean',
        'meal_amount' => 'decimal:2',
    ];

    public const STATUSES = ['Hadir', 'Izin', 'Sakit', 'Alfa'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }
}
