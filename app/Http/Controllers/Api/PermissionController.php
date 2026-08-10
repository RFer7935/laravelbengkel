<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PermissionController extends Controller
{
    /**
     * List all permissions grouped by module group.
     */
    public function index(): JsonResponse
    {
        $permissions = Permission::orderBy('group')->orderBy('name')->get();
        return response()->json($permissions);
    }

    /**
     * Get permission IDs for a specific role.
     */
    public function getRolePermissions(Role $role): JsonResponse
    {
        $permissionIds = $role->permissions()->pluck('permissions.id')->toArray();
        return response()->json([
            'role_id' => $role->id,
            'role_name' => $role->name,
            'role_label' => $role->label,
            'permission_ids' => $permissionIds,
        ]);
    }

    /**
     * Update permissions for a specific role.
     */
    public function updateRolePermissions(Request $request, Role $role): JsonResponse
    {
        $validated = $request->validate([
            'permission_ids' => 'present|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);

        $role->permissions()->sync($validated['permission_ids']);

        return response()->json([
            'success' => true,
            'message' => 'Hak akses modul untuk peran ' . ($role->label ?? $role->name) . ' berhasil diperbarui.',
            'permission_ids' => $role->permissions()->pluck('permissions.id')->toArray(),
        ]);
    }
}
