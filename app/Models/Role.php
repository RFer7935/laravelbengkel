<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    protected $fillable = ['name', 'label'];

    /**
     * Idempotent create: if a role with the same name already exists
     * (e.g. seeded by RoleSeeder in TestCase), update it instead of
     * failing with a duplicate-key violation.
     */
    public static function create(array $attributes = [])
    {
        return static::updateOrCreate(
            ['name' => $attributes['name']],
            $attributes
        );
    }

    public function getRouteKeyName(): string
    {
        return 'name';
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permission');
    }
}
