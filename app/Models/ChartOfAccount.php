<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChartOfAccount extends Model
{
    protected $fillable = [
        'code',
        'name',
        'type',
        'node_type',
        'parent_id',
        'currency',
        'is_cash_bank',
        'group_code',
        'normal_balance',
        'description',
        'is_active',
        'entity_id',
    ];

    protected $casts = [
        'is_active'    => 'boolean',
        'is_cash_bank' => 'boolean',
        'group_code'   => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (ChartOfAccount $account) {
            if ($account->code) {
                $account->group_code = (int) substr($account->code, 0, 1);
            }
        });
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'account_id');
    }

    public function scopeHeaders($query)
    {
        return $query->where('node_type', 'header');
    }

    public function scopeDetails($query)
    {
        return $query->where('node_type', 'detail');
    }

    /**
     * Akun yang boleh dijadikan tujuan posting jurnal.
     * Akun Header (induk) tidak boleh diposting — hanya untuk pengelompokan.
     */
    public function scopePostable($query)
    {
        return $query->where('node_type', 'detail')->where('is_active', true);
    }

    public function isPostable(): bool
    {
        return $this->node_type === 'detail';
    }

    /**
     * Guard: lempar exception kalau akun target bukan akun Detail (postable).
     * Dipakai/harus dipakai oleh fitur jurnal/posting di masa depan.
     */
    public static function assertPostable(int $id): self
    {
        $account = static::findOrFail($id);

        if (! $account->isPostable()) {
            throw new \InvalidArgumentException(
                "Akun {$account->code} - {$account->name} adalah akun Header dan tidak dapat dijadikan tujuan posting jurnal."
            );
        }

        return $account;
    }
}
