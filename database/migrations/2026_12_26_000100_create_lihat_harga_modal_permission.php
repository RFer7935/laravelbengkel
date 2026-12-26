<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K214: saklar "Lihat Harga Modal & Modal Faktur". Idempotent dan tidak pernah melempar (seeder tidak jalan di DB live).
 * Default: super_admin, kasir, gudang (perilaku lama); pegawai tidak. Admin bisa mencabut di Hak Akses.
 * Hanya memberi saat izin BARU dibuat, supaya jalan ulang tidak membatalkan pilihan admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perm = Permission::firstOrCreate(
            ['name' => 'lihat_harga_modal'],
            ['label' => 'Lihat Harga Modal & Modal Faktur (buka-tutup sandi)', 'group' => 'Hak Ubah & Batal']
        );

        if (!$perm->wasRecentlyCreated || !Schema::hasTable('roles') || !Schema::hasTable('role_permission')) {
            return;
        }

        $roleIds = Role::whereIn('name', ['super_admin', 'kasir', 'gudang'])->pluck('id');
        DB::table('role_permission')->insertOrIgnore(
            $roleIds->map(fn ($id) => ['role_id' => $id, 'permission_id' => $perm->id])->all()
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $id = Permission::where('name', 'lihat_harga_modal')->value('id');
        if ($id && Schema::hasTable('role_permission')) {
            DB::table('role_permission')->where('permission_id', $id)->delete();
        }
        Permission::where('id', $id)->delete();
    }
};
