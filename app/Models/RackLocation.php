<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RackLocation extends Model
{
    use Auditable;

    protected $fillable = ['code', 'description', 'image_path', 'entity_id'];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
