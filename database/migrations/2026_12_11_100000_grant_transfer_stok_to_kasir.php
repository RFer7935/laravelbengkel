<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K118: Ko minta kasir boleh memindahkan stok antar gudang. Izin transfer_stok (K116) dibuat tanpa peran;
 * migrasi ini memberikannya ke kasir. Idempotent dan diam bila tabel/baris belum ada (migrasi jalan sebelum seeder).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles') || !Schema::hasTable('role_permission')) {
            return;
        }

        $permId = DB::table('permissions')->where('name', 'transfer_stok')->value('id');
        $roleId = DB::table('roles')->where('name', 'kasir')->value('id');
        if ($permId && $roleId) {
            DB::table('role_permission')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permId]);
        }
    }

    public function down(): void
    {
        // Sengaja kosong: Ko bisa mencabut izin ini lewat Pengaturan > Hak Akses.
    }
};
