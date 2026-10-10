<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

/**
 * C10: Void PIN controller for super_admin to set their own authorization PIN.
 * PIN harus 4-8 digit, disimpan hashed.
 */
class VoidPinController extends Controller
{
    /**
     * Check whether the authenticated super_admin has a void PIN set.
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->isSuperAdmin()) {
            return response()->json(['has_pin' => false, 'status' => 'belum diatur'], 403);
        }
        $hasPin = !empty($user->void_pin);
        return response()->json([
            'has_pin' => $hasPin,
            'status' => $hasPin ? 'PIN sudah diatur' : 'PIN belum diatur',
        ]);
    }

    /**
     * Set or update the authenticated super_admin's void PIN.
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => 'required|string|digits_between:4,8',
        ]);

        $user = Auth::user();

        if (!$user || !$user->isSuperAdmin()) {
            return response()->json([
                'message' => 'Hanya super_admin yang dapat mengatur PIN otorisasi.',
            ], 403);
        }

        $user->void_pin = Hash::make($validated['pin']);
        $user->save();

        return response()->json([
            'message' => 'PIN otorisasi berhasil diatur.',
        ]);
    }
}