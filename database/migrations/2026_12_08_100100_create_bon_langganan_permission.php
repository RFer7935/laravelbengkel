<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * saklar Tambah ke Bon Langganan Aktif. Idempotent dan tidak pernah melempar * (seeder tidak jalan di DB live). Bawaan: kasir ON (sesuai alur bon langganan),
 * gudang/pegawai tidak.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perm = Permission::firstOrCreate(
            ['name' => 'bon_langganan'],
            ['label' => 'Tambah Item ke Bon Langganan Aktif', 'group' => 'Akses Tambahan Kasir']
        );

        if ($perm->wasRecentlyCreated && Schema::hasTable('roles') && Schema::hasTable('role_permission')) {
            $roleIds = Role::whereIn('name', ['super_admin', 'kasir'])->pluck('id');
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

        $ids = Permission::where('name', 'bon_langganan')->pluck('id');
        if (Schema::hasTable('role_permission')) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        }
        Permission::whereIn('id', $ids)->delete();
    }
};
