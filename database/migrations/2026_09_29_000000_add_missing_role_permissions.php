<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Only proceed if roles and permissions tables exist
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions')) {
            return;
        }

        // Get roles (silently skip if empty)
        $kasir = Role::where('name', 'kasir')->first();
        $pegawai = Role::where('name', 'pegawai')->first();
        $gudang = Role::where('name', 'gudang')->first();

        // Get permissions (silently skip if empty)
        $module_karyawan = Permission::where('name', 'module_karyawan')->first();
        $module_master_data = Permission::where('name', 'module_master_data')->first();
        $module_pos = Permission::where('name', 'module_pos')->first();
        $module_gudang = Permission::where('name', 'module_gudang')->first();

        // Insert missing role_permission rows with insertOrIgnore pattern
        // kasir: needs module_karyawan (attendance/kasbon), module_master_data (products)
        if ($kasir && $module_karyawan) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $kasir->id,
                'permission_id' => $module_karyawan->id,
            ]);
        }
        if ($kasir && $module_master_data) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $kasir->id,
                'permission_id' => $module_master_data->id,
            ]);
        }

        // pegawai: needs module_pos (antrean/riwayat), module_gudang (stok), module_karyawan (attendance/kasbon)
        if ($pegawai && $module_pos) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $pegawai->id,
                'permission_id' => $module_pos->id,
            ]);
        }
        if ($pegawai && $module_gudang) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $pegawai->id,
                'permission_id' => $module_gudang->id,
            ]);
        }
        if ($pegawai && $module_karyawan) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $pegawai->id,
                'permission_id' => $module_karyawan->id,
            ]);
        }

        // Note: gudang does NOT get module_audit_log (audit log is admin-only per B1 decision)
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove the new role_permission rows if we can identify them
        $kasir = Role::where('name', 'kasir')->first();
        $pegawai = Role::where('name', 'pegawai')->first();
        $module_karyawan = Permission::where('name', 'module_karyawan')->first();
        $module_master_data = Permission::where('name', 'module_master_data')->first();
        $module_pos = Permission::where('name', 'module_pos')->first();
        $module_gudang = Permission::where('name', 'module_gudang')->first();

        if ($kasir && $module_karyawan) {
            DB::table('role_permission')->where('role_id', $kasir->id)
                ->where('permission_id', $module_karyawan->id)->delete();
        }
        if ($kasir && $module_master_data) {
            DB::table('role_permission')->where('role_id', $kasir->id)
                ->where('permission_id', $module_master_data->id)->delete();
        }
        if ($pegawai && $module_pos) {
            DB::table('role_permission')->where('role_id', $pegawai->id)
                ->where('permission_id', $module_pos->id)->delete();
        }
        if ($pegawai && $module_gudang) {
            DB::table('role_permission')->where('role_id', $pegawai->id)
                ->where('permission_id', $module_gudang->id)->delete();
        }
        if ($pegawai && $module_karyawan) {
            DB::table('role_permission')->where('role_id', $pegawai->id)
                ->where('permission_id', $module_karyawan->id)->delete();
        }
    }
};