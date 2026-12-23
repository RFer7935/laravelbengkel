<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBarcode extends Model
{
    protected $fillable = ['product_id', 'product_detail_id', 'barcode'];

    /** K213: akhiran produk terhapus tidak ditampilkan. */
    public function getBarcodeAttribute(?string $value): ?string
    {
        return Product::displayCode($value);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productDetail(): BelongsTo
    {
        return $this->belongsTo(ProductDetail::class);
    }
}
