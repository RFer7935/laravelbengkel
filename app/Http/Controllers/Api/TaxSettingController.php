<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaxSettingController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'tax_rate' => (float) Setting::get('tax_rate', 11),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tax_rate' => 'required|numeric|min:0|max:100',
        ]);

        Setting::set('tax_rate', $validated['tax_rate']);
        Setting::flushCache();

        return response()->json([
            'success' => true,
            'message' => 'Tarif pajak berhasil disimpan.',
            'tax_rate' => (float) Setting::get('tax_rate', 11),
        ]);
    }
}
