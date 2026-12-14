<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K143: hak "Ubah Harga Modal (HPP) Produk". Idempotent dan tidak pernah melempar.
 * Bawaan: semua peran yang hari ini bisa mengubah/menambah produk (module_master_data atau tambah_item_baru)
 * langsung dapat, jadi tidak ada yang berubah sampai pemilik mencabutnya di Hak Akses. super_admin selalu dapat.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perm = Permission::firstOrCreate(
            ['name' => 'ubah_hpp_produk'],
            ['label' => 'Ubah Harga Modal (HPP) Produk', 'group' => 'Hak Ubah & Batal']
        );

        if (!Schema::hasTable('roles') || !Schema::hasTable('role_permission')) {
            return;
        }

        $editorPermIds = Permission::whereIn('name', ['module_master_data', 'tambah_item_baru'])->pluck('id');
        $roleIds = DB::table('role_permission')->whereIn('permission_id', $editorPermIds)->pluck('role_id')
            ->merge(DB::table('roles')->where('name', 'super_admin')->pluck('id'))->unique();

        DB::table('role_permission')->insertOrIgnore(
            $roleIds->map(fn ($id) => ['role_id' => $id, 'permission_id' => $perm->id])->all()
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $ids = Permission::where('name', 'ubah_hpp_produk')->pluck('id')->all();
        if ($ids && Schema::hasTable('role_permission')) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        }
        Permission::whereIn('id', $ids)->delete();
    }
};
