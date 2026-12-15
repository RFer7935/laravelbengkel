<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReturn extends Model
{
    use SoftDeletes; // K162: retur yang dihapus tetap tersimpan sebagai jejak

    protected $table = 'returns';
    protected $fillable = [
        'sale_id',
        'customer_id',
        'refunded_by',
        'refunded_at',
        'reason',
        'status',
        'deleted_by',
        'delete_reason',
    ];

    protected $casts = [
        'refunded_at' => 'datetime',
    ];

    // Status constants
    public const STATUS_PENDING    = 'pending';
    public const STATUS_COMPLETED  = 'completed';
    public const STATUS_CANCELLED  = 'cancelled';

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class, 'return_id');
    }
}