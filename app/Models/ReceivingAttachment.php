<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceivingAttachment extends Model
{
    protected $fillable = ['goods_receiving_id', 'path', 'original_name', 'size', 'uploaded_by'];

    public function receiving(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiving::class, 'goods_receiving_id');
    }

    /** Disajikan lewat MediaController (auth), folder `receipts` sudah diizinkan. */
    public function getUrlAttribute(): string
    {
        return '/media/' . $this->path;
    }
}
