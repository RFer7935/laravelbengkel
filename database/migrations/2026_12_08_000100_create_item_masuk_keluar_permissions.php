<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K109: saklar Item Masuk / Item Keluar untuk kasir. Idempotent dan tidak pernah melempar (seeder tidak jalan di DB live).
 * Bawaan mati: hanya super_admin yang mendapat (saat izin BARU dibuat). Gudang tidak perlu: module_gudang sudah membolehkan keduanya.
 */
return new class extends Migration
{
    private const PERMS = [
        'item_masuk' => 'Item Masuk (tanpa faktur)',
        'item_keluar' => 'Item Keluar',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        foreach (self::PERMS as $name => $label) {
            $perm = Permission::firstOrCreate(['name' => $name], ['label' => $label, 'group' => 'Akses Tambahan Kasir']);

            if ($perm->wasRecentlyCreated && Schema::hasTable('roles') && Schema::hasTable('role_permission')) {
                $roleIds = Role::where('name', 'super_admin')->pluck('id');
                DB::table('role_permission')->insertOrIgnore(
                    $roleIds->map(fn ($id) => ['role_id' => $id, 'permission_id' => $perm->id])->all()
                );
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $ids = Permission::whereIn('name', array_keys(self::PERMS))->pluck('id');
        if (Schema::hasTable('role_permission')) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        }
        Permission::whereIn('id', $ids)->delete();
    }
};
