<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\SalesReturn;

class Sale extends Model
{
    use Auditable;

    protected $fillable = [
        'invoice_number',
        'customer_id',
        'customer_name',
        'customer_phone',
        'cashier_id',
        'mechanic_id',
        'plate_number',
        'motorcycle_type',
        'subtotal',
        'discount_amount',
        'discount_type',
        'tax_mode',
        'tax_rate',
        'tax_amount',
        'grand_total',
        'payment_method',
        'cash_received',
        'change_amount',
        'status',
        'bon_status',
        'due_date', // bon langganan — tanggal jatuh tempo / rencana bayar
        'mode',
        'service_fee',
        'service_name',
        'service_taxable',
        'service_tax_amount',
        'down_payment',
        'notes',
        'split_payments',
        'void_reason',
        'voided_by',
        'voided_at',
        'order_label',
        'created_by',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'service_fee' => 'decimal:2',
        'service_taxable' => 'boolean',
        'service_tax_amount' => 'decimal:2',
        'cash_received' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'down_payment' => 'decimal:2',
        'split_payments' => 'array',
        'due_date' => 'date:Y-m-d',
        'voided_at' => 'datetime',
    ];

    /**
     * K100a: pendapatan jasa satu bon = Biaya Jasa manual (bon lama) + subtotal item produk Jasa (bon baru).
     * Dasar komisi montir / papan peringkat; $alias = alias tabel sales pada query pemanggil.
     */
    public static function serviceRevenueSql(string $alias = 'sales'): string
    {
        return "({$alias}.service_fee + COALESCE((SELECT SUM(si.subtotal) FROM sale_items si"
            . " JOIN products sp ON sp.id = si.product_id AND sp.product_type = 'service'"
            . " WHERE si.sale_id = {$alias}.id), 0))";
    }

    // Mode constants
    public const MODE_PURCHASE = 'purchase';
    public const MODE_INSTALL  = 'install';

    // Status constants
    public const STATUS_DRAFT       = 'draft';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED   = 'completed';
    public const STATUS_CANCELLED   = 'cancelled';
    public const STATUS_VOIDED      = 'voided';

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault([
            'name' => 'Umum',
        ]);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'mechanic_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }
}
