<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class HppAccessController extends Controller
{
    public const SESSION_KEY = 'hpp_unlocked_until';
    public const TTL_MINUTES = 15;

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'can_unlock' => Product::hppRequiresAdminUnlock($user),
            'unlocked' => Product::hppRevealedTo($user),
            'unlocked_until' => session(self::SESSION_KEY),
        ]);
    }

    public function unlock(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperAdmin() && ! Product::hppRequiresAdminUnlock($user))) {
            abort(403, 'Anda tidak memiliki akses ke Harga Modal.');
        }

        if ($user->isSuperAdmin()) {
            return response()->json([
                'success' => true,
                'unlocked' => true,
                'expires_in_minutes' => null,
            ]);
        }

        $validated = $request->validate([
            'password' => 'required|string|max:255',
        ]);

        $password = (string) $validated['password'];
        $admins = User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('name', 'super_admin'))
            ->get(['id', 'password']);

        $matched = $admins->contains(fn ($admin) => Hash::check($password, (string) $admin->password));
        if (! $matched) {
            return response()->json([
                'success' => false,
                'message' => 'Password admin tidak sesuai.',
            ], 422);
        }

        session([self::SESSION_KEY => now()->addMinutes(self::TTL_MINUTES)->timestamp]);

        return response()->json([
            'success' => true,
            'unlocked' => true,
            'expires_in_minutes' => self::TTL_MINUTES,
        ]);
    }

    public function lock(Request $request): JsonResponse
    {
        session()->forget(self::SESSION_KEY);

        return response()->json([
            'success' => true,
            'unlocked' => false,
        ]);
    }
}
