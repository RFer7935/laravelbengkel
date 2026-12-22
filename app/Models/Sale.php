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

    /** Status bon yang masih punya sisa tagihan. NULL/lunas = sudah lunas (jurnal juga menganggap NULL = lunas). */
    public const OPEN_BON_STATUSES = ['pending', 'hutang', 'dp'];

    /** Bon pelanggan yang masih terbuka (belum lunas) dan boleh ditambah item (bon langganan). */
    public function scopeOpenBon($query)
    {
        return $query->where('status', self::STATUS_COMPLETED)
            ->where('mode', self::MODE_PURCHASE)
            ->whereIn('bon_status', self::OPEN_BON_STATUSES);
    }

    /** Alasan bon ini tidak boleh ditambah item: [pesan, error_code], atau null bila boleh. */
    public function appendBlock(): ?array
    {
        if ($this->status === self::STATUS_VOIDED || $this->status === self::STATUS_CANCELLED) {
            return ['Bon ini sudah dibatalkan/void, tidak bisa ditambah barang.', 'sale_voided'];
        }
        // Bon pengerjaan: terbuka selama masih dikerjakan (in_progress); tempo: selesai tapi belum lunas.
        if ($this->mode === self::MODE_INSTALL) {
            if ($this->status !== self::STATUS_IN_PROGRESS) {
                return ['Bon pengerjaan sudah ditutup, tidak bisa ditambah barang.', 'bon_not_open'];
            }
        } elseif ($this->status !== self::STATUS_COMPLETED || $this->mode !== self::MODE_PURCHASE) {
            return ['Hanya bon penjualan beli langsung yang sudah selesai yang bisa ditambah barang.', 'sale_not_appendable'];
        }
        if ($this->payment_method === 'kredit'
            || collect($this->split_payments)->contains(fn ($p) => ($p['method'] ?? null) === 'kredit')) {
            return ['Bon kartu kredit tidak bisa diubah.', 'sale_kredit_not_editable'];
        }
        if (! in_array($this->bon_status, self::OPEN_BON_STATUSES, true)) {
            return ['Hanya bon yang belum lunas (Pending/Hutang/DP) yang bisa ditambah barang. Buat bon baru untuk transaksi ini.', 'bon_not_open'];
        }
        if (($this->discount_type ?? 'fixed') === 'percentage' && (float) $this->discount_amount > 0) {
            return ['Bon dengan diskon persen tidak bisa ditambah barang. Buat bon baru.', 'bon_percentage_discount'];
        }

        return null;
    }

    /**
     * K122: alasan bon ini tidak boleh diubah (Ubah Bon): [pesan, error_code], atau null bila boleh.
     * Boleh: bon beli langsung selesai, bon pengerjaan yang masih dikerjakan, dan bon pengerjaan yang sudah ditutup.
     * Kembarannya di JS: saleEditBlock() di pos-transaction.blade.php.
     */
    public function editBlock(): ?array
    {
        if ($this->status === self::STATUS_VOIDED || $this->status === self::STATUS_CANCELLED) {
            return ['Bon yang sudah dibatalkan tidak bisa diubah.', 'sale_voided'];
        }
        $open = $this->mode === self::MODE_INSTALL && $this->status === self::STATUS_IN_PROGRESS;
        if ($this->status !== self::STATUS_COMPLETED && ! $open) {
            return ['Hanya bon yang sudah selesai atau bon pengerjaan yang masih dikerjakan yang bisa diubah.', 'sale_not_editable'];
        }
        if ($this->returns()->exists()) {
            return ['Bon ini sudah diretur. Gunakan Retur untuk barang yang dikembalikan.', 'sale_has_returns'];
        }
        if ($this->payment_method === 'kredit'
            || collect($this->split_payments)->contains(fn ($p) => ($p['method'] ?? null) === 'kredit')) {
            return ['Bon kartu kredit tidak bisa diubah.', 'sale_kredit_not_editable'];
        }

        return null;
    }

    /**
     * K211: bon Include tanpa nominal PPN (entitas non-PKP) padahal ada baris yang tidak bebas PPN = harga sudah termasuk PPN.
     * sale_items.tax_rate = 0 untuk baris bebas PPN / jasa dengan saklar PPN mati, jadi tak perlu memuat produk.
     */
    public function priceIncludesPpn(): bool
    {
        return $this->tax_mode === 'include' && (float) $this->tax_amount <= 0
            && ($this->items->contains(fn ($i) => (float) $i->tax_rate > 0) || ($this->service_taxable && (float) $this->service_fee > 0));
    }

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

    /**
     * K162/K178: catatan retur untuk detail/nota bon: "Diretur: 1 × NAMA (dd/mm/yyyy, Retur #12, Alasan: ...)". Kosong bila tak ada retur aktif.
     *
     * @return array<int,array{return_id:int,date:?string,reason:?string,text:string}>
     */
    public function returnNotes(): array
    {
        $this->loadMissing('returns.items.saleItem.product:id,name');

        return $this->returns->sortBy('id')->map(function ($r) {
            $items = $r->items->map(fn ($i) => rtrim(rtrim(number_format((float) $i->quantity_returned, 4, '.', ''), '0'), '.')
                . ' × ' . ($i->saleItem?->product?->name ?? $i->saleItem?->custom_print_name ?? 'Produk'))->implode(', ');
            $date = ($r->refunded_at ?? $r->created_at)?->format('d/m/Y');
            $reason = trim((string) ($r->reason ?? ''));
            $meta = array_filter([$date, "Retur #{$r->id}", $reason !== '' ? "Alasan: {$reason}" : null]);

            return [
                'return_id' => $r->id,
                'date' => $date,
                'reason' => $reason !== '' ? $reason : null,
                'text' => "Diretur: {$items} (" . implode(', ', $meta) . ')',
            ];
        })->values()->all();
    }
}
