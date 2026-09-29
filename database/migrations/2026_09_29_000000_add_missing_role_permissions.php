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
        $module_antrean = Permission::where('name', 'module_antrean')->first();
        $module_stok_pegawai = Permission::where('name', 'module_stok_pegawai')->first();
        $module_produk = Permission::where('name', 'module_produk')->first();
        $module_pajak_baca = Permission::where('name', 'module_pajak_baca')->first();

        // Remove privilege escalation: 
        // - kasir: remove module_master_data (should not access /admin/master-data)
        if ($kasir && $module_master_data) {
            DB::table('role_permission')->where('role_id', $kasir->id)
                ->where('permission_id', $module_master_data->id)->delete();
        }

        // - pegawai: remove module_pos (should not access /pos-transaction)
        if ($pegawai && $module_pos) {
            DB::table('role_permission')->where('role_id', $pegawai->id)
                ->where('permission_id', $module_pos->id)->delete();
        }

        // - pegawai: remove module_gudang from route access (stok uses module_stok_pegawai now)
        // Note: pegawai still needs module_gudang for other warehouse pages per test expectations

        // Add new permissions for pegawai: module_antrean (antrean/riwayat), module_stok_pegawai (stok)
        if ($pegawai && $module_antrean) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $pegawai->id,
                'permission_id' => $module_antrean->id,
            ]);
        }
        if ($pegawai && $module_stok_pegawai) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $pegawai->id,
                'permission_id' => $module_stok_pegawai->id,
            ]);
        }

        // Add module_produk for kasir's product API access
        if ($kasir && $module_produk) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $kasir->id,
                'permission_id' => $module_produk->id,
            ]);
        }

        // Add module_produk for gudang's product API access
        if ($gudang && $module_produk) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $gudang->id,
                'permission_id' => $module_produk->id,
            ]);
        }

        // Give read-tax permission to kasir, gudang and pegawai so POS / dashboards
        // get the real VAT rate. WRITE (PUT tax-settings) stays super_admin-only
        // via the route middleware; this only grants the read permission.
        if ($kasir && $module_pajak_baca) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $kasir->id,
                'permission_id' => $module_pajak_baca->id,
            ]);
        }
        if ($gudang && $module_pajak_baca) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $gudang->id,
                'permission_id' => $module_pajak_baca->id,
            ]);
        }
        if ($pegawai && $module_pajak_baca) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $pegawai->id,
                'permission_id' => $module_pajak_baca->id,
            ]);
        }

        // Note: gudang does NOT get module_audit_log (audit log is admin-only per B1 decision)
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove the new role_permission rows
        $kasir = Role::where('name', 'kasir')->first();
        $pegawai = Role::where('name', 'pegawai')->first();
        $gudang = Role::where('name', 'gudang')->first();
        $module_karyawan = Permission::where('name', 'module_karyawan')->first();
        $module_master_data = Permission::where('name', 'module_master_data')->first();
        $module_pos = Permission::where('name', 'module_pos')->first();
        $module_gudang = Permission::where('name', 'module_gudang')->first();
        $module_antrean = Permission::where('name', 'module_antrean')->first();
        $module_stok_pegawai = Permission::where('name', 'module_stok_pegawai')->first();
        $module_produk = Permission::where('name', 'module_produk')->first();
        $module_pajak_baca = Permission::where('name', 'module_pajak_baca')->first();

        // Re-add removed permissions
        if ($kasir && $module_master_data) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $kasir->id,
                'permission_id' => $module_master_data->id,
            ]);
        }
        if ($pegawai && $module_pos) {
            DB::table('role_permission')->insertOrIgnore([
                'role_id' => $pegawai->id,
                'permission_id' => $module_pos->id,
            ]);
        }

        // Remove added permissions
        if ($pegawai && $module_antrean) {
            DB::table('role_permission')->where('role_id', $pegawai->id)
                ->where('permission_id', $module_antrean->id)->delete();
        }
        if ($pegawai && $module_stok_pegawai) {
            DB::table('role_permission')->where('role_id', $pegawai->id)
                ->where('permission_id', $module_stok_pegawai->id)->delete();
        }
        if ($kasir && $module_produk) {
            DB::table('role_permission')->where('role_id', $kasir->id)
                ->where('permission_id', $module_produk->id)->delete();
        }
        if ($gudang && $module_produk) {
            DB::table('role_permission')->where('role_id', $gudang->id)
                ->where('permission_id', $module_produk->id)->delete();
        }

        // Remove the tax read permission from all three roles
        if ($kasir && $module_pajak_baca) {
            DB::table('role_permission')->where('role_id', $kasir->id)
                ->where('permission_id', $module_pajak_baca->id)->delete();
        }
        if ($gudang && $module_pajak_baca) {
            DB::table('role_permission')->where('role_id', $gudang->id)
                ->where('permission_id', $module_pajak_baca->id)->delete();
        }
        if ($pegawai && $module_pajak_baca) {
            DB::table('role_permission')->where('role_id', $pegawai->id)
                ->where('permission_id', $module_pajak_baca->id)->delete();
        }
    }
};