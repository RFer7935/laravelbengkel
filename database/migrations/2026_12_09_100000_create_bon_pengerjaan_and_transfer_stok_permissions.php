<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dua izin baru untuk saklar Hak Akses:
 * - bon_pengerjaan: tambah/edit item bon pengerjaan (mode install) yang masih dikerjakan. Bawaan: kasir ON.
 * - transfer_stok: transfer item antar gudang untuk kasir. Bawaan: MATI.
 * Idempotent dan tidak pernah melempar (seeder tidak jalan di DB live).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perms = [
            'bon_pengerjaan' => ['label' => 'Tambah/Edit Item Bon Pengerjaan', 'roles' => ['kasir']],
            'transfer_stok'  => ['label' => 'Transfer Item Antar Gudang',      'roles' => []],
        ];

        foreach ($perms as $name => $meta) {
            $perm = Permission::firstOrCreate(
                ['name' => $name],
                ['label' => $meta['label'], 'group' => 'Akses Tambahan Kasir']
            );

            if ($perm->wasRecentlyCreated && $meta['roles'] && Schema::hasTable('roles') && Schema::hasTable('role_permission')) {
                $roleIds = Role::whereIn('name', $meta['roles'])->pluck('id');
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

        $ids = Permission::whereIn('name', ['bon_pengerjaan', 'transfer_stok'])->pluck('id');
        if (Schema::hasTable('role_permission')) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        }
        Permission::whereIn('id', $ids)->delete();
    }
};
