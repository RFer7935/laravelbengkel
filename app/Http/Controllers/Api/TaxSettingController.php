<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\IntercompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaxSettingController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'tax_rate' => (float) Setting::get('tax_rate', 11),
            'intercompany_basis' => IntercompanyService::basis(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tax_rate' => 'required|numeric|min:0|max:100',
            'intercompany_basis' => 'nullable|in:sale_price,hpp', // K95d: hanya berlaku untuk transaksi baru
        ]);

        Setting::set('tax_rate', $validated['tax_rate']);
        if (! empty($validated['intercompany_basis'])) {
            Setting::set(IntercompanyService::SETTING_KEY, $validated['intercompany_basis']);
        }
        Setting::flushCache();

        return response()->json([
            'success' => true,
            'message' => 'Tarif pajak berhasil disimpan.',
            'tax_rate' => (float) Setting::get('tax_rate', 11),
            'intercompany_basis' => IntercompanyService::basis(),
        ]);
    }
}
