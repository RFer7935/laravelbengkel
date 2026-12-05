<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

use App\Traits\Auditable;

#[Fillable(['name', 'username', 'email', 'password', 'role_id', 'is_active', 'last_activity_at', 'void_pin', 'warehouse_id'])]
#[Hidden(['password', 'remember_token', 'void_pin'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, Auditable;

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function hasRole(string|array $roles): bool
    {
        $roles = is_array($roles) ? $roles : [$roles];

        return $this->role && in_array($this->role->name, $roles, true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    public function isKasir(): bool
    {
        return $this->hasRole('kasir');
    }

    public function isGudang(): bool
    {
        return $this->hasRole('gudang');
    }

    /**
     * Check if user has a specific module permission via their role.
     * super_admin always has all permissions.
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (!$this->role) {
            return false;
        }

        return $this->role->permissions()
            ->where('name', $permission)
            ->exists();
    }

    /** K99c: satu query untuk beberapa izin sekaligus (middleware `role:permission:a,permission:b,...`). */
    public function hasAnyPermission(array $permissions): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->role && $this->role->permissions()->whereIn('name', $permissions)->exists();
    }

    /** K100c: saklar "Lihat Kartu Stok"; pakai cache moduleNames() agar tak ada query per tombol. */
    public function canViewStockCard(): bool
    {
        return $this->isSuperAdmin() || in_array('lihat_kartu_stok', $this->moduleNames(), true);
    }

    /**
     * Get all permission names for this user's role.
     */
    public function getPermissionNames(): array
    {
        if ($this->isSuperAdmin()) {
            return \App\Models\Permission::pluck('name')->toArray();
        }

        if (!$this->role) {
            return [];
        }

        return $this->role->permissions()->pluck('name')->toArray();
    }

    /**
     * K99a: nama modul (hak akses) peran ini, satu query per request untuk semua sidebar.
     * Kunci cache di objek Request (bukan di instance User) agar tes/permintaan berikutnya tidak basi.
     */
    public function moduleNames(): array
    {
        $attrs = request()->attributes;
        $key = 'module_names.'.$this->getKey();
        if (! $attrs->has($key)) {
            $attrs->set($key, $this->getPermissionNames());
        }

        return $attrs->get($key);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'password' => 'hashed',
            'void_pin' => 'hashed',
        ];
    }

    /**
     * Scope: users active within the last N minutes.
     */
    public function scopeOnline($query, int $minutes = 5)
    {
        return $query->where('last_activity_at', '>=', now()->subMinutes($minutes));
    }

    /**
     * Accessor: is the user currently online?
     */
    public function getIsOnlineAttribute(): bool
    {
        return $this->last_activity_at && $this->last_activity_at >= now()->subMinutes(5);
    }
}