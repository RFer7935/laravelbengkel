<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TutupBukuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** K97a: Tutup Buku akhir tahun. Hanya super_admin (middleware di rute). */
class TutupBukuController extends Controller
{
    public function __construct(private TutupBukuService $service)
    {
    }

    public function preview(Request $request): JsonResponse
    {
        $year = (int) ($request->validate(['year' => 'nullable|integer|min:2000|max:2100'])['year'] ?? now()->year - 1);

        return response()->json($this->service->preview($year));
    }

    /** Body: {year, amounts: {<ownerEntityId>: jumlah}}. */
    public function store(Request $request): JsonResponse
    {
        $v = $request->validate([
            'year'      => 'required|integer|min:2000|max:2100',
            'amounts'   => 'nullable|array',
            'amounts.*' => 'nullable|numeric|min:0',
        ]);
        $amounts = collect($v['amounts'] ?? [])->filter(fn ($x) => $x !== null && $x !== '')->map(fn ($x) => (float) $x)->all();
        $p = $this->service->close((int) $v['year'], $amounts, $request->user()->id, $request->ip());

        return response()->json(['message' => "Periode {$p->year} ditutup.", 'details' => $p->details, 'preview' => $this->service->preview($p->year)], 201);
    }

    public function reopen(Request $request): JsonResponse
    {
        $v = $request->validate(['year' => 'required|integer|min:2000|max:2100']);
        $this->service->reopen((int) $v['year'], $request->user()->id, $request->ip());

        return response()->json(['message' => "Periode {$v['year']} dibuka kembali.", 'preview' => $this->service->preview((int) $v['year'])]);
    }
}
