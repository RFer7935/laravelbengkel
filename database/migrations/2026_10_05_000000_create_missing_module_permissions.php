<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * K2-Fix: Create the four module permissions that are missing on upgraded
 * databases and assign them to the correct roles.
 *
 * The old migration (2026_09_29) only looked these permissions up with
 * Permission::where(...)->first() — they didn't exist, so every insert was
 * a no-op. PermissionSeeder creates them but only on migrate:fresh --seed.
 *
 * This migration:
 * - Creates permissions if absent (firstOrCreate — idempotent, preserves
 *   any existing rows with matching name).
 * - Assigns role_permission rows additively (insertOrIgnore — never wipes
 *   the owner's configured permission matrix).
 * - NEVER deletes or syncs anything.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Skip if tables don't exist
        if (!DB::getSchemaBuilder()->hasTable('roles') || !DB::getSchemaBuilder()->hasTable('permissions')) {
            return;
        }

        // --- (a) Create or update the four permissions with the same
        //     name/label/group values PermissionSeeder uses.
        $permissions = [
            ['name' => 'module_produk',          'label' => 'Produk',                   'group' => 'Operasional'],
            ['name' => 'module_pajak_baca',      'label' => 'Pembacaan Pajak/PPN',      'group' => 'Sistem'],
            ['name' => 'module_antrean',         'label' => 'Antrean Servis',           'group' => 'Operasional'],
            ['name' => 'module_stok_pegawai',    'label' => 'Cek Stok Pegawai',         'group' => 'Operasional'],
        ];

        $permIds = [];
        foreach ($permissions as $perm) {
            $permission = Permission::firstOrCreate(
                ['name' => $perm['name']],
                $perm
            );
            $permIds[$perm['name']] = $permission->id;
        }

        // --- (b) Resolve roles
        $kasir   = Role::where('name', 'kasir')->first();
        $gudang  = Role::where('name', 'gudang')->first();
        $pegawai = Role::where('name', 'pegawai')->first();

        // --- (c) Assign permissions additively (insertOrIgnore — never wipes)
        // cashier -> module_produk, module_pajak_baca
        if ($kasir) {
            DB::table('role_permission')->insertOrIgnore([
                ['role_id' => $kasir->id,  'permission_id' => $permIds['module_produk']],
                ['role_id' => $kasir->id,  'permission_id' => $permIds['module_pajak_baca']],
            ]);
        }

        // warehouse -> module_produk, module_pajak_baca
        if ($gudang) {
            DB::table('role_permission')->insertOrIgnore([
                ['role_id' => $gudang->id, 'permission_id' => $permIds['module_produk']],
                ['role_id' => $gudang->id, 'permission_id' => $permIds['module_pajak_baca']],
            ]);
        }

        // employee -> module_antrean, module_stok_pegawai, module_pajak_baca
        if ($pegawai) {
            DB::table('role_permission')->insertOrIgnore([
                ['role_id' => $pegawai->id, 'permission_id' => $permIds['module_antrean']],
                ['role_id' => $pegawai->id, 'permission_id' => $permIds['module_stok_pegawai']],
                ['role_id' => $pegawai->id, 'permission_id' => $permIds['module_pajak_baca']],
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $names = ['module_produk', 'module_pajak_baca', 'module_antrean', 'module_stok_pegawai'];

        $permIds = Permission::whereIn('name', $names)->pluck('id')->toArray();

        // Remove role_permission rows for these permissions
        if (!empty($permIds)) {
            DB::table('role_permission')->whereIn('permission_id', $permIds)->delete();
        }

        // Remove the permissions themselves
        Permission::whereIn('name', $names)->delete();
    }
};
