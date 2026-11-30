<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        if (str_contains($request->headers->get('Accept', ''), 'text/html')) {
            return redirect('/admin/settings#akun');
        }

        return response()->json(User::with(['role', 'warehouse', 'employee:id,name,user_id'])->get()->map(fn ($u) => $this->withLocation($u)));
    }

    private function withLocation(User $user): User
    {
        $user->setAttribute('warehouse_name', $user->warehouse?->name);
        $user->loadMissing('employee:id,name,user_id');
        $user->setAttribute('employee_id', $user->employee?->id);
        $user->setAttribute('employee_name', $user->employee?->name);

        return $user;
    }

    // Pindahkan tautan akun ini ke pegawai $employeeId (null = lepas). Pegawai itu tak boleh dipakai akun lain.
    private function linkEmployee(User $user, ?int $employeeId): void
    {
        if ($employeeId) {
            $taken = Employee::whereKey($employeeId)->whereNotNull('user_id')->where('user_id', '!=', $user->id)->exists();
            if ($taken) {
                throw ValidationException::withMessages(['employee_id' => 'Pegawai ini sudah terhubung ke akun lain.']);
            }
        }
        Employee::releaseTrashedUser($user->id);
        Employee::where('user_id', $user->id)->when($employeeId, fn ($q) => $q->where('id', '!=', $employeeId))
            ->get()->each->update(['user_id' => null]);
        if ($employeeId) {
            Employee::whereKey($employeeId)->update(['user_id' => $user->id]);
        }
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users',
            'password' => 'required|string|min:6',
            'role' => 'required|string|exists:roles,name',
            'current_password' => 'nullable|string|max:255',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'employee_id' => 'nullable|exists:employees,id',
        ]);

        $role = Role::where('name', $validated['role'])->firstOrFail();

        // D10 guard: assigning super_admin role requires password confirmation
        if ($role->name === 'super_admin') {
            $currentPassword = $request->input('current_password');
            if (!$currentPassword || !Hash::check($currentPassword, $request->user()->password)) {
                return response()->json(['message' => 'Kata sandi saat ini tidak sesuai.'], 422);
            }
        }

        $user = DB::transaction(function () use ($validated, $role) {
            $user = User::create([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['username'] . '@bengkelpro.local',
                'password' => Hash::make($validated['password']),
                'role_id' => $role->id,
                'is_active' => true,
                'warehouse_id' => $validated['warehouse_id'] ?? null,
            ]);
            $this->linkEmployee($user, $validated['employee_id'] ?? null);

            return $user;
        });

        return response()->json($this->withLocation($user->load(['role', 'warehouse'])), 201);
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'sometimes|required|string|max:255|unique:users,username,' . $user->id,
            'password' => 'nullable|string|min:6',
            'role' => 'required|string|exists:roles,name',
            'is_active' => 'boolean',
            'current_password' => 'nullable|string|max:255',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'employee_id' => 'nullable|exists:employees,id',
        ]);

        $currentUser = $request->user();
        $isSelfChange = $currentUser->id === $user->id;

        // Guard: cannot change own role
        if ($isSelfChange && isset($validated['role'])) {
            $roleName = $validated['role'];
            $currentRoleName = $user->role->name;
            if ($roleName !== $currentRoleName) {
                return response()->json(['message' => 'Anda tidak dapat mengubah peran akun Anda sendiri.'], 422);
            }
        }

        // Guard: cannot deactivate self
        if ($isSelfChange && isset($validated['is_active']) && !$validated['is_active']) {
            return response()->json(['message' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.'], 422);
        }

        // Guard: cannot delete self - handled in destroy()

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

        // D10 guard: changing to super_admin role requires password confirmation
        if ($role->name === 'super_admin' && !$isSelfChange) {
            $currentPassword = $request->input('current_password');
            if (!$currentPassword || !Hash::check($currentPassword, $currentUser->password)) {
                return response()->json(['message' => 'Kata sandi saat ini tidak sesuai.'], 422);
            }
        }

        $user->name = $validated['name'];
        if (isset($validated['username'])) {
            $user->username = $validated['username'];
            $user->email = $validated['username'] . '@bengkelpro.local';
        }
        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        $user->role_id = $role->id;
        if (isset($validated['is_active'])) {
            $user->is_active = $validated['is_active'];
        }
        // Edit sebaris hanya kirim name+role: lokasi tidak boleh terhapus bila kunci tidak dikirim.
        if ($request->exists('warehouse_id')) {
            $user->warehouse_id = $validated['warehouse_id'] ?? null;
        }
        DB::transaction(function () use ($user, $request, $validated) {
            $user->save();
            // Edit sebaris tidak mengirim employee_id: tautan pegawai jangan terhapus.
            if ($request->exists('employee_id')) {
                $this->linkEmployee($user, $validated['employee_id'] ?? null);
            }
        });

        return response()->json($this->withLocation($user->load(['role', 'warehouse'])));
    }

    // Hapus permanen. Akun yang sudah punya riwayat (penjualan, jurnal, dll) ditolak oleh FK.
    public function destroy(User $user)
    {
        if (auth()->id() === $user->id) {
            return response()->json(['message' => 'Anda tidak dapat menghapus akun Anda sendiri.'], 422);
        }

        if ($user->isSuperAdmin() && User::whereHas('role', fn ($q) => $q->where('name', 'super_admin'))->count() <= 1) {
            return response()->json(['message' => 'Tidak dapat menghapus satu-satunya akun Super Admin.'], 422);
        }

        try {
            $user->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            return response()->json(['message' => 'Akun ini sudah memiliki riwayat transaksi (penjualan, jurnal, absensi, dll) sehingga tidak bisa dihapus permanen. Nonaktifkan lewat menu Ubah.'], 422);
        }

        return response()->json(['message' => 'Akun berhasil dihapus permanen.']);
    }
}
