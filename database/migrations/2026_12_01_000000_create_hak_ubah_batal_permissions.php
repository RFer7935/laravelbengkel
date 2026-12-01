<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K92e: hak "Ubah & Batal" (ubah bon, ubah item keluar, batal opname).
 * Idempotent dan tidak pernah melempar; seeder tidak jalan di DB live.
 * Hanya super_admin yang otomatis dapat; admin mencentang kasir/gudang di Hak Akses.
 */
return new class extends Migration
{
    private array $permissions = [
        ['name' => 'ubah_bon_penjualan', 'label' => 'Ubah Bon Penjualan (lunas & pending)', 'group' => 'Hak Ubah & Batal'],
        ['name' => 'ubah_bon_masuk',     'label' => 'Ubah Bon Masuk / Faktur Penerimaan',   'group' => 'Hak Ubah & Batal'],
        ['name' => 'ubah_item_keluar',   'label' => 'Ubah Item Keluar',                     'group' => 'Hak Ubah & Batal'],
        ['name' => 'batal_opname',       'label' => 'Batalkan / Koreksi Stok Opname',       'group' => 'Hak Ubah & Batal'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $ids = [];
        foreach ($this->permissions as $perm) {
            $ids[] = Permission::firstOrCreate(['name' => $perm['name']], $perm)->id;
        }

        if (!Schema::hasTable('roles') || !Schema::hasTable('role_permission')) {
            return;
        }

        $superAdmin = Role::where('name', 'super_admin')->first();
        if ($superAdmin) {
            DB::table('role_permission')->insertOrIgnore(
                array_map(fn ($id) => ['role_id' => $superAdmin->id, 'permission_id' => $id], $ids)
            );
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $ids = Permission::whereIn('name', array_column($this->permissions, 'name'))->pluck('id')->all();
        if ($ids && Schema::hasTable('role_permission')) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        }
        Permission::whereIn('id', $ids)->delete();
    }
};
