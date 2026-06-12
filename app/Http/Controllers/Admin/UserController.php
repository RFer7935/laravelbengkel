<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index()
    {
        return response()->json(User::with('role')->get());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users',
            'password' => 'required|string|min:6',
            'role' => 'required|string|exists:roles,name',
        ]);

        $role = Role::where('name', $validated['role'])->firstOrFail();

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['username'] . '@bengkelpro.local',
            'password' => Hash::make($validated['password']),
            'role_id' => $role->id,
            'is_active' => true,
        ]);

        return response()->json($user->load('role'), 201);
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'password' => 'nullable|string|min:6',
            'role' => 'required|string|exists:roles,name',
            'is_active' => 'boolean',
        ]);

        // Lockout protection: prevent deactivating the last active super_admin
        if (isset($validated['is_active']) && !$validated['is_active'] && $user->isSuperAdmin()) {
            $superAdminCount = User::whereHas('role', function ($q) {
                $q->where('name', 'super_admin');
            })->where('is_active', true)->count();

            if ($superAdminCount <= 1) {
                return response()->json(['message' => 'Tidak dapat menonaktifkan satu-satunya akun Super Admin yang aktif.'], 422);
            }
        }

        // Lockout protection: prevent changing role of the last active super_admin
        $role = Role::where('name', $validated['role'])->firstOrFail();
        if ($user->isSuperAdmin() && $role->name !== 'super_admin') {
            $superAdminCount = User::whereHas('role', function ($q) {
                $q->where('name', 'super_admin');
            })->where('is_active', true)->count();

            if ($superAdminCount <= 1) {
                return response()->json(['message' => 'Tidak dapat mengubah peran satu-satunya akun Super Admin yang aktif.'], 422);
            }
        }

        $user->name = $validated['name'];
        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        $user->role_id = $role->id;
        if (isset($validated['is_active'])) {
            $user->is_active = $validated['is_active'];
        }
        $user->save();

        return response()->json($user->load('role'));
    }

    public function destroy(User $user)
    {
        // Prevent deleting/deactivating the last active super admin
        if ($user->isSuperAdmin()) {
            $superAdminCount = User::whereHas('role', function ($q) {
                $q->where('name', 'super_admin');
            })->where('is_active', true)->count();

            if ($superAdminCount <= 1) {
                return response()->json(['message' => 'Tidak dapat menonaktifkan satu-satunya akun Super Admin yang aktif.'], 422);
            }
        }

        $user->is_active = false;
        $user->save();

        return response()->json(['message' => 'User deactivated successfully.']);
    }
}
