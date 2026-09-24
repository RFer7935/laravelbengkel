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

    /**
     * Balance Sheet (Neraca).
     * Uses 'to' as asOf date.
     */
    public function balanceSheet(Request $request)
    {
        $asOf = $request->input('to', now()->format('Y-m-d'));

        return response()->json($this->service->balanceSheet($asOf));
    }

    /**
     * Income Statement (Laporan Laba Rugi).
     */
    public function incomeStatement(Request $request)
    {
        $from = $request->input('from');
        $to = $request->input('to', now()->format('Y-m-d'));

        return response()->json($this->service->incomeStatement($from, $to));
    }

    /**
     * Equity Changes (Laporan Perubahan Ekuitas).
     */
    public function equityChanges(Request $request)
    {
        $from = $request->input('from');
        $to = $request->input('to', now()->format('Y-m-d'));

        return response()->json($this->service->equityChanges($from, $to));
    }

    /**
     * Cash Flow (Laporan Arus Kas) - DIRECT method.
     */
    public function cashFlow(Request $request)
    {
        $from = $request->input('from');
        $to = $request->input('to', now()->format('Y-m-d'));

        return response()->json($this->service->cashFlow($from, $to));
    }
}
