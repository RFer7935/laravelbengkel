<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kasbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KasbonController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Kasbon::with('employee');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        return response()->json($query->latest()->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'amount'      => 'required|numeric|min:0',
            'reason'      => 'nullable|string|max:500',
        ]);

        $validated['requested_by'] = auth()->id();

        $kasbon = Kasbon::create($validated);

        return response()->json($kasbon->load('employee'), 201);
    }

    public function show(Kasbon $kasbon): JsonResponse
    {
        return response()->json($kasbon->load('employee'));
    }

    public function approve(Kasbon $kasbon): JsonResponse
    {
        if ($kasbon->status !== 'pending') {
            return response()->json(['message' => 'Kasbon sudah diproses.'], 400);
        }

        $kasbon->update([
            'status'      => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        return response()->json($kasbon->load('employee'));
    }

    public function reject(Request $request, Kasbon $kasbon): JsonResponse
    {
        if ($kasbon->status !== 'pending') {
            return response()->json(['message' => 'Kasbon sudah diproses.'], 400);
        }

        $kasbon->update([
            'status'      => 'rejected',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        return response()->json($kasbon->load('employee'));
    }

    public function destroy(Kasbon $kasbon): JsonResponse
    {
        $kasbon->delete();

        return response()->json(['message' => 'Kasbon berhasil dihapus.']);
    }
}
