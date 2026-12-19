<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $perm = Permission::where('name', 'ubah_hpp_produk')->first();
        if (! $perm) {
            return;
        }

        Role::where('name', '!=', 'super_admin')->get()->each(function (Role $role) use ($perm) {
            $role->permissions()->detach($perm->id);
        });
    }

    public function down(): void
    {
        // Admin-only HPP edit policy intentionally remains enforced.
    }
};
