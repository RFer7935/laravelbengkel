<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** K132: satu baris barang rusak hasil void bon (per produk/gudang/pemilik/supplier). */
class DamagedItem extends Model
{
    public const PENDING = 'menunggu_retur';
    public const RETURNED = 'diretur';
    public const DISCARDED = 'dibuang';

    protected $fillable = [
        'product_id', 'warehouse_id', 'entity_id', 'owner_id', 'supplier_id', 'receiving_id', 'sale_id', 'sale_item_id', 'invoice_number',
        'quantity', 'unit_cost', 'total_cost', 'status', 'resolved_at', 'resolved_by', 'resolved_supplier_id', 'note',
    ];

    protected $casts = [
        'quantity' => 'float', 'unit_cost' => 'float', 'total_cost' => 'float', 'resolved_at' => 'date:Y-m-d',
    ];

    /** Tanggal ke JSON dalam zona waktu aplikasi (bukan UTC) supaya layar tak mundur sehari. */
    protected function serializeDate(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function product(): BelongsTo { return $this->belongsTo(Product::class)->withTrashed(); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class)->withTrashed(); }
    public function receiving(): BelongsTo { return $this->belongsTo(GoodsReceiving::class, 'receiving_id'); }
    public function resolvedSupplier(): BelongsTo { return $this->belongsTo(Supplier::class, 'resolved_supplier_id')->withTrashed(); }
    public function resolver(): BelongsTo { return $this->belongsTo(User::class, 'resolved_by'); }
}
