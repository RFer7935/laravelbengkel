<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Commission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommissionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Commission::with('employee');

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('month')) {
            $query->where('period_month', $request->input('month'));
        }

        return response()->json($query->latest()->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id'      => 'required|exists:employees,id',
            'sale_id'          => 'nullable|exists:sales,id',
            'service_count'    => 'required|integer|min:0',
            'commission_amount'=> 'required|numeric|min:0',
            'period_month'     => 'required|date_format:Y-m',
        ]);

        $commission = Commission::create($validated);

        return response()->json($commission->load('employee'), 201);
    }

    public function show(Commission $commission): JsonResponse
    {
        return response()->json($commission->load('employee'));
    }

    public function destroy(Commission $commission): JsonResponse
    {
        $commission->delete();

        return response()->json(['message' => 'Komisi berhasil dihapus.']);
    }
}
