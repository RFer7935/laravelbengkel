<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FinancialStatementService;
use Illuminate\Http\Request;

class FinancialStatementController extends Controller
{
    protected FinancialStatementService $service;

    public function __construct(FinancialStatementService $service)
    {
        $this->service = $service;
    }

    /** K95c: filter opsional per entitas (journal_entries.entity_id); kosong = konsolidasi. */
    private function entityId(Request $request): ?int
    {
        $id = $request->validate(['entity_id' => 'nullable|integer|exists:entities,id'])['entity_id'] ?? null;

        return $id ? (int) $id : null;
    }

    /**
     * Balance Sheet (Neraca).
     * Uses 'to' as asOf date.
     */
    public function balanceSheet(Request $request)
    {
        $asOf = $request->input('to', now()->format('Y-m-d'));

        return response()->json($this->service->balanceSheet($asOf, $this->entityId($request)));
    }

    /**
     * Income Statement (Laporan Laba Rugi).
     */
    public function incomeStatement(Request $request)
    {
        // C32: Default from = 1 Jan of current year, to = today (Asia/Jakarta)
        $from = $request->input('from') ?? now()->startOfYear()->format('Y-m-d');
        $to = $request->input('to') ?? now()->format('Y-m-d');

        return response()->json($this->service->incomeStatement($from, $to, $this->entityId($request)));
    }

    /**
     * Equity Changes (Laporan Perubahan Ekuitas).
     */
    public function equityChanges(Request $request)
    {
        // C32: Default from = 1 Jan of current year, to = today (Asia/Jakarta)
        $from = $request->input('from') ?? now()->startOfYear()->format('Y-m-d');
        $to = $request->input('to') ?? now()->format('Y-m-d');

        return response()->json($this->service->equityChanges($from, $to, $this->entityId($request)));
    }

    /**
     * Cash Flow (Laporan Arus Kas) - DIRECT method.
     */
    public function cashFlow(Request $request)
    {
        // C32: Default from = 1 Jan of current year, to = today (Asia/Jakarta)
        $from = $request->input('from') ?? now()->startOfYear()->format('Y-m-d');
        $to = $request->input('to') ?? now()->format('Y-m-d');

        return response()->json($this->service->cashFlow($from, $to, $this->entityId($request)));
    }
}
