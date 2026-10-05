<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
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
            // Handle comma-separated permissions within a single parameter
            // e.g., "permission:module_pos,permission:module_antrean" should check both
            if (str_contains($role, 'permission:') && str_contains($role, ',')) {
                foreach (explode(',', $role) as $part) {
                    if (str_starts_with($part, 'permission:')) {
                        $permissionChecks[] = substr($part, 11);
                    }
                }
            } elseif (str_starts_with($role, 'permission:')) {
                $permissionChecks[] = substr($role, 11);
            } elseif (str_contains($role, ',')) {
                // Handle comma-separated roles within a single parameter
                // e.g., "super_admin,kasir,pegawai" should check all three
                foreach (explode(',', $role) as $part) {
                    $roleChecks[] = $part;
                }
            } else {
                $roleChecks[] = $role;
            }
        }

        // If permission checks exist, user must have at least one
        if (!empty($permissionChecks)) {
            foreach ($permissionChecks as $perm) {
                if ($user->hasPermission($perm)) {
                    return $next($request);
                }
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

