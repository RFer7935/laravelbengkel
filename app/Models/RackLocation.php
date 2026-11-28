<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RackLocation extends Model
{
    use Auditable;

    protected $fillable = ['code', 'description', 'image_path', 'entity_id', 'warehouse_id'];

    protected $appends = ['image_url'];

    // K42: entity_id dan warehouse_id selalu sinkron; isi yang kosong dari pasangannya.
    protected static function booted(): void
    {
        static::saving(function (self $rack) {
            if ($rack->entity_id && !$rack->warehouse_id) {
                $rack->warehouse_id = Warehouse::where('entity_id', $rack->entity_id)->orderBy('id')->value('id');
            } elseif ($rack->warehouse_id && !$rack->entity_id) {
                $rack->entity_id = Warehouse::where('id', $rack->warehouse_id)->value('entity_id');
            }
        });
    }

    public function getImageUrlAttribute(): ?string
    {
        if (!$this->image_path) {
            return null;
        }
        if (str_starts_with($this->image_path, 'http://') || str_starts_with($this->image_path, 'https://')) {
            return $this->image_path;
        }
        $path = $this->image_path;
        $path = ltrim($path, '/');
        $path = preg_replace('#^storage/#', '', $path);

        return url('/media/' . $path);
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
