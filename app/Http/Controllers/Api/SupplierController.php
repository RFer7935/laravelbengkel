<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Supplier::orderBy('name')->get());
    }

    public function show(Supplier $supplier): JsonResponse
    {
        return response()->json($supplier);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:suppliers,name',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:1000',
            'default_tax_mode' => 'nullable|in:non,include,exclude',
        ], ['name.unique' => 'Nama supplier sudah ada.']);

        $duplicate = Supplier::whereRaw('LOWER(name) = ?', [strtolower($validated['name'])])->first();
        if ($duplicate) {
            return response()->json([
                'message' => 'Nama supplier sudah ada.',
                'errors' => ['name' => ['Nama supplier sudah ada.']],
            ], 422);
        }

        $supplier = Supplier::create($validated);

        return response()->json($supplier, 201);
    }

    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:1000',
            'default_tax_mode' => 'nullable|in:non,include,exclude',
        ]);

        if (isset($validated['name']) && strtolower($validated['name']) !== strtolower($supplier->name)) {
            $duplicate = Supplier::whereRaw('LOWER(name) = ?', [strtolower($validated['name'])])
                ->where('id', '!=', $supplier->id)
                ->first();
            if ($duplicate) {
                return response()->json([
                    'message' => 'Nama supplier sudah ada.',
                    'errors' => ['name' => ['Nama supplier sudah ada.']],
                ], 422);
            }
        }

        $supplier->update($validated);

        return response()->json($supplier);
    }

    public function destroy(Supplier $supplier): JsonResponse
    {
        $supplier->delete();

        return response()->json(['message' => 'Supplier berhasil dihapus.']);
    }
}
