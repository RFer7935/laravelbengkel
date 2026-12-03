<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Expense extends Model
{
    use SoftDeletes, Auditable;

    protected $fillable = [
        'entity_id',
        'payer_entity_id',
        'payer_auto_pool',
        'description',
        'category',
        'amount',
        'allocation_type',
        'status',
        'expense_date',
        'receipt_image',
        'notes',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expense_date' => 'date:Y-m-d',
        'approved_at' => 'datetime',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ExpenseAllocation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function getReceiptImageUrlAttribute(): ?string
    {
        if (!$this->receipt_image) {
            return null;
        }
        if (str_starts_with($this->receipt_image, 'http://') || str_starts_with($this->receipt_image, 'https://')) {
            return $this->receipt_image;
        }
        $path = $this->receipt_image;
        $path = ltrim($path, '/');
        $path = preg_replace('#^storage/#', '', $path);

        return url('/media/' . $path);
    }
}
