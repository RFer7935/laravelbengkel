<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    protected $fillable = ['name', 'label', 'group'];

    /**
     * K230: halaman/aksinya selalu khusus Super Admin, jadi saklarnya tidak berpengaruh
     * dan tidak ditampilkan di Hak Akses. Baris di database tetap dibiarkan.
     */
    public const KHUSUS_SUPER_ADMIN = [
        'module_pengaturan', 'module_backup', 'module_pengguna',
        'module_katalog', 'module_laporan', 'ubah_hpp_produk',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permission');
    }
}
