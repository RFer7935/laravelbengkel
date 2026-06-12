<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RackLocation extends Model
{
    use Auditable;

    protected $fillable = ['code', 'description'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
