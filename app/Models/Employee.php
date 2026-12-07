<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use SoftDeletes, Auditable;

    protected $fillable = [
        'name',
        'position',
        'base_salary',
        'commission_percent',
        'is_active',
        'user_id',
        'salary_scheme',
        'daily_rate',
        'sunday_rate',
        'meal_allowance',
    ];

    // Indeks unik user_id ikut menghitung baris terhapus; lepas akun dari pegawai terhapus sebelum dipakai lagi.
    public static function releaseTrashedUser(?int $userId): void
    {
        if ($userId) {
            static::onlyTrashed()->where('user_id', $userId)->update(['user_id' => null]);
        }
    }

    protected $casts = [
        'base_salary' => 'decimal:2',
        'commission_percent' => 'decimal:2',
        'is_active' => 'boolean',
        'daily_rate' => 'decimal:2',
        'sunday_rate' => 'decimal:2',
        'meal_allowance' => 'decimal:2',
    ];

    public function isHarian(): bool
    {
        return $this->salary_scheme === 'harian';
    }

    // ponytail: appends = 2 query ekstra per baris (total_kasbon, total_debt);
    // optimalkan dengan agregat + map di EmployeeController@index saat pegawai > 200
    protected $appends = ['total_kasbon', 'total_debt'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getTotalKasbonAttribute(): float
    {
        return (float) $this->kasbons()
            ->whereIn('status', ['pending', 'approved'])
            ->sum('amount');
    }

    public function getTotalDebtAttribute(): float
    {
        return (float) $this->debts()
            ->where('status', 'active')
            ->sum('remaining_amount');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    public function kasbons(): HasMany
    {
        return $this->hasMany(Kasbon::class);
    }

    public function debts(): HasMany
    {
        return $this->hasMany(Debt::class);
    }
}
