<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\InvoiceCostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** K204: Harga Modal Faktur (popup riwayat + perhitungan) dan pratinjau kolom "Modal / pcs" di form penerimaan. */
class InvoiceCostController extends Controller
{
    /** Sama persis dengan buka-tutup Harga Modal: admin langsung, kasir/gudang setelah password admin; selain itu 403. */
    public function productHistory(Request $request, Product $product, InvoiceCostService $svc): JsonResponse
    {
        if (! Product::hppRevealedTo($request->user())) {
            return response()->json(['message' => 'Harga Modal terkunci. Masukkan password admin untuk melihatnya.', 'hpp_locked' => true], 403);
        }

        return response()->json($svc->productHistory($product->id) + ['name' => $product->name]);
    }

    /** Pratinjau live: rumus yang sama dengan penyimpanan; baris dikirim sebagai total (setelah potongan item) + pcs. */
    public function receivingPreview(Request $request): JsonResponse
    {
        $v = $request->validate([
            'lines'         => 'required|array|max:500',
            'lines.*.total' => 'required|numeric|min:0',
            'lines.*.pcs'   => 'required|numeric|min:0',
            'pot_faktur'    => 'nullable|numeric|min:0',
            'biaya_lain'    => 'nullable|numeric|min:0',
            'pajak_nominal' => 'nullable|numeric|min:0',
            'tax_mode'      => 'nullable|in:non,include,exclude',
        ]);

        $alloc = InvoiceCostService::allocate(
            array_values($v['lines']),
            (float) ($v['pot_faktur'] ?? 0),
            (float) ($v['biaya_lain'] ?? 0),
            $v['tax_mode'] ?? null,
            (float) ($v['pajak_nominal'] ?? 0)
        );

        return response()->json(['modal' => array_map(fn ($a) => $a['modal'] === null ? null : round($a['modal'], 4), $alloc)]);
    }
}
