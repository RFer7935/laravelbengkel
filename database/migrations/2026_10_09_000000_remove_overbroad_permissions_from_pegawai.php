<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('role_permission')) {
            return;
        }

        $pegawai = Role::where('name', 'pegawai')->first();
        if (!$pegawai) {
            return;
        }

        $module_gudang = Permission::where('name', 'module_gudang')->first();
        $module_karyawan = Permission::where('name', 'module_karyawan')->first();

        if ($module_gudang) {
            DB::table('role_permission')
                ->where('role_id', $pegawai->id)
                ->where('permission_id', $module_gudang->id)
                ->delete();
        }

        if ($module_karyawan) {
            DB::table('role_permission')
                ->where('role_id', $pegawai->id)
                ->where('permission_id', $module_karyawan->id)
                ->delete();
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('role_permission')) {
            return;
        }

        $pegawai = Role::where('name', 'pegawai')->first();
        if (!$pegawai) {
            return;
        }

        $module_gudang = Permission::where('name', 'module_gudang')->first();
        $module_karyawan = Permission::where('name', 'module_karyawan')->first();

        if ($module_gudang) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $pegawai->id,
                'permission_id' => $module_gudang->id,
            ]);
        }

        if ($module_karyawan) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $pegawai->id,
                'permission_id' => $module_karyawan->id,
            ]);
        }
    }
};
