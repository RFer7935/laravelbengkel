<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceBom extends Model
{
    protected $fillable = ['service_product_id', 'material_product_id', 'quantity'];

    protected $casts = [
        'quantity' => 'decimal:4',
    ];

    public function service(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'service_product_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'material_product_id');
    }
}
