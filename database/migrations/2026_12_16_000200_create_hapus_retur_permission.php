<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K162: hak "Hapus Riwayat Retur". Idempotent dan tidak pernah melempar.
 * Bawaan: hanya super_admin (dan peran bernama admin bila ada); peran lain diberi lewat Pengaturan > Hak Akses.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perm = Permission::firstOrCreate(
            ['name' => 'hapus_retur'],
            ['label' => 'Hapus Riwayat Retur', 'group' => 'Hak Ubah & Batal']
        );

        if (!Schema::hasTable('roles') || !Schema::hasTable('role_permission')) {
            return;
        }

        $roleIds = DB::table('roles')->whereIn('name', ['super_admin', 'admin'])->pluck('id');
        DB::table('role_permission')->insertOrIgnore(
            $roleIds->map(fn ($id) => ['role_id' => $id, 'permission_id' => $perm->id])->all()
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $ids = Permission::where('name', 'hapus_retur')->pluck('id')->all();
        if ($ids && Schema::hasTable('role_permission')) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        }
        Permission::whereIn('id', $ids)->delete();
    }
};
