<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K132: izin halaman Barang Rusak (Retur). Idempotent dan tidak pernah melempar.
 * Bawaan: super_admin + gudang; hanya diberikan saat izin BARU dibuat (pilihan admin tidak ditimpa).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perm = Permission::firstOrCreate(
            ['name' => 'module_barang_rusak'],
            ['label' => 'Barang Rusak (Retur)', 'group' => 'Operasional']
        );

        if (!$perm->wasRecentlyCreated || !Schema::hasTable('roles') || !Schema::hasTable('role_permission')) {
            return;
        }

        $roleIds = Role::whereIn('name', ['super_admin', 'gudang'])->pluck('id');
        DB::table('role_permission')->insertOrIgnore(
            $roleIds->map(fn ($id) => ['role_id' => $id, 'permission_id' => $perm->id])->all()
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $id = Permission::where('name', 'module_barang_rusak')->value('id');
        if ($id && Schema::hasTable('role_permission')) {
            DB::table('role_permission')->where('permission_id', $id)->delete();
        }
        Permission::where('id', $id)->delete();
    }
};
