<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\PriceTiers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PriceTierController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => array_values(PriceTiers::all())]);
    }

    public function update(Request $request): JsonResponse
    {
        $v = $request->validate([
            'tiers'          => 'required|array|size:4',
            'tiers.*.tier'   => 'required|integer|between:1,4|distinct',
            'tiers.*.label'  => 'required|string|max:30',
            'tiers.*.active' => 'required|boolean',
        ]);

        $rows = collect($v['tiers'])->map(fn ($r) => [
            'tier'   => (int) $r['tier'],
            'label'  => trim($r['label']),
            'active' => (int) $r['tier'] === 1 ? true : (bool) $r['active'],
        ])->sortBy('tier')->all();

        PriceTiers::save($rows);

        return response()->json(['success' => true, 'message' => 'Tier harga disimpan.', 'data' => array_values(PriceTiers::all())]);
    }
}
