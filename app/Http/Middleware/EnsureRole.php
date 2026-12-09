<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * K99c: modul yang boleh MEMBACA data gudang/master (halaman-halamannya memanggil API baca yang sama).
     * Menulis/mengubah tetap dijaga izin masing-masing; bacaan jangan 403 untuk peran yang diberi modul halamannya.
     */
    public const READ_GUDANG = 'role:permission:module_gudang,permission:module_laporan_stok,permission:module_stok_opname,'
        . 'permission:module_rak,permission:module_penerimaan,permission:module_dashboard_gudang,permission:module_master_data';

    /** K109: READ_GUDANG + izin Item Masuk/Keluar (kasir) untuk bacaan yang dipakai formulir Item Masuk/Keluar saja. */
    public const READ_STOK_ITEM = self::READ_GUDANG . ',permission:item_masuk,permission:item_keluar,permission:transfer_stok';

    /**
     * Handle role and/or permission checks.
     *
     * Usage in routes:
     *   role:super_admin,gudang          — check user has one of these roles (existing behavior)
     *   role:permission:module_gudang    — check user has this module permission
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Anda tidak memiliki akses ke modul ini.');
        }

        // Check if any parameter is a permission check (starts with "permission:")
        $permissionChecks = [];
        $roleChecks = [];

        foreach ($roles as $role) {
            if (str_starts_with($role, 'permission:')) {
                $permissionChecks[] = substr($role, 11); // strip "permission:" prefix
            } else {
                $roleChecks[] = $role;
            }
        }

        // If permission checks exist, user must have at least one
        if (!empty($permissionChecks)) {
            if ($user->hasAnyPermission($permissionChecks)) {
                return $next($request);
            }
        }

        // If role checks exist, user must have at least one role
        if (!empty($roleChecks)) {
            if ($user->hasRole($roleChecks)) {
                return $next($request);
            }
        }

        // If only permissions were specified and none matched, deny
        // If only roles were specified and none matched, deny
        // If both were specified and neither matched, deny
        abort(403, 'Anda tidak memiliki akses ke modul ini.');
    }
}

