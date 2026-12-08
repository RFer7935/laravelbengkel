<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * saklar Tambah Item Baru (duplikasi item) untuk kasir; gudang sudah punya * module_master_data. Idempotent dan tidak pernah melempar (seeder tidak jalan di DB live).
 * Bawaan: kasir ON + gudang ON. super_admin selalu lewat.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perm = Permission::firstOrCreate(
            ['name' => 'tambah_item_baru'],
            ['label' => 'Tambah Item Baru (Duplikasi Item)', 'group' => 'Akses Tambahan Kasir']
        );

        if ($perm->wasRecentlyCreated && Schema::hasTable('roles') && Schema::hasTable('role_permission')) {
            $roleIds = Role::whereIn('name', ['super_admin', 'kasir', 'gudang'])->pluck('id');
            DB::table('role_permission')->insertOrIgnore(
                $roleIds->map(fn ($id) => ['role_id' => $id, 'permission_id' => $perm->id])->all()
            );
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $ids = Permission::where('name', 'tambah_item_baru')->pluck('id');
        if (Schema::hasTable('role_permission')) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        }
        Permission::whereIn('id', $ids)->delete();
    }
};
