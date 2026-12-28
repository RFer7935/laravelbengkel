<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class GoodsReceiving extends Model
{
    use Auditable;

    protected $fillable = [
        'receipt_number',
        'entity_id',
        'warehouse_id',
        'supplier_id',
        'received_by',
        'received_date',
        'arrival_date',
        'notes',
        'no_faktur',
        'pot_faktur',
        'pajak_persen',
        'pajak_nominal',
        'biaya_lain',
        'total_akhir',
        'import_batch_id',
        'tax_mode',
        'updated_by',
        'arrival_status',
        'arrived_at',
        'arrived_by',
    ];

    protected $casts = [
        'received_date'   => 'date',
        'arrival_date'    => 'date',
        'arrived_at'      => 'datetime',
        'pot_faktur'      => 'decimal:2',
        'pajak_persen'    => 'decimal:2',
        'pajak_nominal'   => 'decimal:2',
        'biaya_lain'      => 'decimal:2',
        'total_akhir'     => 'decimal:2',
    ];

    /** Tanggal stok/jurnal persediaan: Tanggal Barang Datang, bon lama tanpa itu memakai Tanggal Faktur. */
    public function stockDate(): ?\Illuminate\Support\Carbon
    {
        return $this->arrival_date ?? $this->received_date;
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceivingItem::class, 'receiving_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ReceivingAttachment::class, 'goods_receiving_id');
    }

    public function stockBatches(): HasMany
    {
        return $this->hasMany(StockBatch::class, 'receiving_id');
    }

    /**
     * K226: pasangan item bon dan batch stoknya. Tidak ada kolom penghubung: item ke-n sebuah produk (urut id)
     * memakai batch ke-n produk itu (dibuat berurutan saat simpan). Item tanpa pasangan = null.
     *
     * @return array<int, ?StockBatch> id item => batch
     */
    public function batchesByItem(): array
    {
        $pool = $this->stockBatches()->orderBy('id')->get()->groupBy('product_id');
        $pairs = [];
        foreach ($this->items()->orderBy('id')->get(['id', 'product_id']) as $item) {
            $pairs[$item->id] = $pool->get($item->product_id)?->shift();
        }

        return $pairs;
    }

    /**
     * Jurnal akuntansi yang mereferensi penerimaan ini (poly reference).
     */
    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'reference');
    }
}
