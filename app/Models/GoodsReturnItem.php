<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class GoodsReturnItem extends Model
{
    use Auditable;

    protected $fillable = [
        'goods_return_id',
        'receiving_item_id',
        'stock_batch_id',
        'product_id',
        'quantity',
        'unit_cost',
        'reason',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_cost' => 'decimal:2',
    ];

    /**
     * K225: baris retur siap tampil (Detail Bon dan tab "Retur dari Bon"), terbaru dulu.
     * Join biasa: produk/supplier yang sudah dihapus tetap bernama.
     */
    public static function returnRows(): \Illuminate\Database\Query\Builder
    {
        return DB::table('goods_return_items as ri')
            ->join('goods_returns as r', 'r.id', '=', 'ri.goods_return_id')
            ->join('products as p', 'p.id', '=', 'ri.product_id')
            ->leftJoin('goods_receivings as gr', 'gr.id', '=', 'r.receiving_id')
            ->leftJoin('units as bu', 'bu.id', '=', 'p.base_unit_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'r.warehouse_id')
            ->leftJoin('suppliers as sup', 'sup.id', '=', 'r.supplier_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.created_by')
            ->select(
                'ri.id', 'ri.quantity', 'ri.unit_cost', 'ri.reason', 'ri.stock_batch_id',
                'r.return_date', 'r.receipt_number as return_number', 'gr.receipt_number',
                'p.name as product_name', 'p.sku', 'bu.name as base_unit',
                'w.name as warehouse', 'sup.name as supplier', 'u.name as user_name'
            )
            ->orderByDesc('r.return_date')->orderByDesc('ri.id');
    }

    /** Nilai = qty x modal per satuan dasar (tanpa PPN), sama dengan jurnal retur; dibuang tanpa izin K214. */
    public static function toReturnRow(object $r, bool $seesCost): array
    {
        $row = [
            'id'             => (int) $r->id,
            'return_date'    => substr((string) $r->return_date, 0, 10),
            'receipt_number' => $r->receipt_number,
            'return_number'  => $r->return_number,
            'product_name'   => $r->product_name,
            'sku'            => Product::displayCode($r->sku), // K213: tanpa akhiran produk terhapus
            'non_inventory'  => $r->stock_batch_id === null,
            'warehouse'      => $r->warehouse,
            'supplier'       => $r->supplier,
            'quantity'       => (float) $r->quantity,
            'base_unit'      => $r->base_unit,
            'reason'         => trim((string) $r->reason),
            'user_name'      => $r->user_name,
        ];
        if ($seesCost) {
            $row['unit_cost'] = (float) $r->unit_cost;
            $row['value'] = round((float) $r->quantity * (float) $r->unit_cost, 2);
        }

        return $row;
    }

    public function goodsReturn(): BelongsTo
    {
        return $this->belongsTo(GoodsReturn::class, 'goods_return_id');
    }

    public function receivingItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivingItem::class, 'receiving_item_id');
    }

    public function stockBatch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}