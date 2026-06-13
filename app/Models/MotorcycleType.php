<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MotorcycleType extends Model
{
    use Auditable;

    protected $fillable = ['name', 'brand'];

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_motorcycle_types');
    }
}
