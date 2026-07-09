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
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'check_in_time' => 'datetime:H:i',
        'check_out_time' => 'datetime:H:i',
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
}
