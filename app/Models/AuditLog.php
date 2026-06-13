<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id', 'action', 'module', 'subject_type', 'subject_id',
        'old_values', 'new_values', 'ip_address', 'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    protected $appends = ['details', 'formatted_timestamp', 'actor_name'];

    public function getDetailsAttribute()
    {
        if ($this->action === 'login') {
            return 'Berhasil masuk ke dalam sistem';
        }
        if ($this->action === 'logout') {
            return 'Keluar dari sistem';
        }
        if ($this->action === 'create') {
            return 'Berhasil menambahkan data ' . $this->module . ' baru';
        }
        if ($this->action === 'update') {
            return 'Mengubah data ' . $this->module;
        }
        if ($this->action === 'delete') {
            return 'Menghapus data ' . $this->module;
        }
        return 'Aktivitas sistem';
    }

    public function getFormattedTimestampAttribute()
    {
        return $this->created_at ? $this->created_at->timezone('Asia/Jakarta')->format('d/m/Y, H.i.s') : '';
    }

    public function getActorNameAttribute()
    {
        return $this->user ? $this->user->username : 'system';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
