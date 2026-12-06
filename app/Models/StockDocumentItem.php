<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockDocumentItem extends Model
{
    protected $fillable = ['stock_document_id', 'product_id', 'qty', 'unit_price', 'opening_mode', 'note', 'sort_order'];

    protected $casts = ['qty' => 'float', 'unit_price' => 'float'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(StockDocument::class, 'stock_document_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
