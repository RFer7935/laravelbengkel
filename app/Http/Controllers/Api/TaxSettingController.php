<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\IntercompanyService;
use App\Services\PkpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaxSettingController extends Controller
{
    public const POS_TAX_MODES = ['none', 'include', 'exclude'];

    private function posDefaultTaxMode(): string
    {
        $mode = (string) Setting::get('pos_default_tax_mode', 'none');

        return in_array($mode, self::POS_TAX_MODES, true) ? $mode : 'none';
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'tax_rate' => (float) Setting::get('tax_rate', 11),
            'intercompany_basis' => IntercompanyService::basis(),
            'service_revenue_split' => IntercompanyService::serviceSplit(),
            'non_inventory_revenue_split' => IntercompanyService::nonInventorySplit(),
            'all_pkp' => PkpService::allPkp(), // K97c: false = POS meminta pratinjau PPN per baris
            'pos_default_tax_mode' => $this->posDefaultTaxMode(), // K178: bawaan indikator PPN bon kasir
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tax_rate' => 'required|numeric|min:0|max:100',
            'intercompany_basis' => 'nullable|in:sale_price,hpp', // K95d: hanya berlaku untuk transaksi baru
            'service_revenue_split' => 'nullable|in:equal_owners,abc', // K95h
            'non_inventory_revenue_split' => 'nullable|in:per_product,equal_owners', // K151: hanya penjualan sesudah disimpan
            'pos_default_tax_mode' => 'nullable|in:none,include,exclude', // K178
        ]);

        Setting::set('tax_rate', $validated['tax_rate']);
        if (! empty($validated['intercompany_basis'])) {
            Setting::set(IntercompanyService::SETTING_KEY, $validated['intercompany_basis']);
        }
        if (! empty($validated['service_revenue_split'])) {
            Setting::set(IntercompanyService::SERVICE_SPLIT_KEY, $validated['service_revenue_split']);
        }
        if (! empty($validated['non_inventory_revenue_split'])) {
            if ($validated['non_inventory_revenue_split'] === 'equal_owners' && IntercompanyService::nonInventorySplit() !== 'equal_owners') {
                Setting::set(IntercompanyService::NI_SPLIT_SINCE_KEY, now()->toDateTimeString());
            }
            Setting::set(IntercompanyService::NI_SPLIT_KEY, $validated['non_inventory_revenue_split']);
        }
        if (! empty($validated['pos_default_tax_mode'])) {
            Setting::set('pos_default_tax_mode', $validated['pos_default_tax_mode']);
        }
        Setting::flushCache();

        return response()->json([
            'success' => true,
            'message' => 'Tarif pajak berhasil disimpan.',
            'tax_rate' => (float) Setting::get('tax_rate', 11),
            'intercompany_basis' => IntercompanyService::basis(),
            'service_revenue_split' => IntercompanyService::serviceSplit(),
            'non_inventory_revenue_split' => IntercompanyService::nonInventorySplit(),
            'pos_default_tax_mode' => $this->posDefaultTaxMode(),
        ]);
    }
}
