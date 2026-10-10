<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends Model
{
    use Auditable;

    protected $fillable = [
        'title',
        'content',
        'target_roles',
        'is_active',
        'is_pinned',
        'user_id',
    ];

    protected $casts = [
        'target_roles' => 'array',
        'is_active' => 'boolean',
        'is_pinned' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
