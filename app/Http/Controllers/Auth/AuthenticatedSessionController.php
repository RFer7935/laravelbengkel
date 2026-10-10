<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        $peran = request()->get('peran', 'admin');

        $roleName = match ($peran) {
            'kasir'   => 'kasir',
            'pegawai' => 'pegawai',
            'gudang'  => 'gudang',
            default   => 'super_admin',
        };

        $users = User::whereHas('role', function ($q) use ($roleName) {
            $q->where('name', $roleName);
        })->where('is_active', true)->get(['id', 'username', 'name']);

        return view('login', compact('users'));
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();

        // Audit log
        AuditLog::create([
            'user_id'    => $user->id,
            'action'     => 'login',
            'module'     => 'auth',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return match($user->role->name) {
            'super_admin' => redirect()->route('dashboard.admin'),
            'kasir'       => redirect()->route('dashboard.cashier'),
            'gudang'      => redirect()->route('dashboard.warehouse'),
            'pegawai'     => redirect()->route('dashboard.pegawai'),
        };
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()) {
            AuditLog::create([
                'user_id'    => $request->user()->id,
                'action'     => 'logout',
                'module'     => 'auth',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            ]);

            $user = $request->user();
            $user->last_activity_at = null;
            $user->save();
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('choose-role');
    }
}
