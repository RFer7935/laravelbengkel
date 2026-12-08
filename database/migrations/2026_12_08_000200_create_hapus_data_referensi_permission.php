<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K110: izin Hapus Data Referensi (lookup & rak). Idempotent dan tidak pernah melempar (seeder tidak jalan di DB live).
 * Bawaan: hanya super_admin yang mendapat (saat izin BARU dibuat); Ko menyalakan per peran di Hak Akses.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perm = Permission::firstOrCreate(
            ['name' => 'hapus_data_referensi'],
            ['label' => 'Hapus Data Referensi (Lookup & Rak)', 'group' => 'Hak Ubah & Batal']
        );

        if ($perm->wasRecentlyCreated && Schema::hasTable('roles') && Schema::hasTable('role_permission')) {
            $roleIds = Role::where('name', 'super_admin')->pluck('id');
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

        $id = Permission::where('name', 'hapus_data_referensi')->value('id');
        if ($id && Schema::hasTable('role_permission')) {
            DB::table('role_permission')->where('permission_id', $id)->delete();
        }
        Permission::where('id', $id)->delete();
    }
};
