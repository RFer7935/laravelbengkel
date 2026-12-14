<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /**
     * List all customers with optional search.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Customer::query();

        if ($request->filled('search')) {
            $query->search($request->input('search'));
        }

        if ($request->filled('tier')) {
            $query->tier((int) $request->input('tier'));
        }

        return response()->json($query->orderBy('name')->get());
    }

    /**
     * Create a new customer.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'phone'         => 'nullable|string|max:20',
            'address'       => 'nullable|string|max:500',
            'business_type' => 'required|in:retail,bengkel,langganan,dealer',
            'price_tier'    => 'required|integer|between:1,4',
        ]);

        if (!empty(trim($validated['phone'] ?? ''))) {
            $existing = Customer::where('phone', $validated['phone'])->first();
            if ($existing) {
                return response()->json([
                    'message' => 'Nomor telepon sudah dipakai pelanggan lain.',
                    'errors' => ['phone' => ['Nomor telepon sudah dipakai pelanggan lain.']],
                ], 422);
            }
        }

        $customer = Customer::create($validated);

        return response()->json($customer, 201);
    }

    /**
     * Show a single customer.
     */
    public function show(Customer $customer): JsonResponse
    {
        return response()->json($customer);
    }

    /**
     * Update an existing customer.
     */
    public function update(Request $request, Customer $customer): JsonResponse
    {
        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'phone'         => 'nullable|string|max:20',
            'address'       => 'nullable|string|max:500',
            'business_type' => 'required|in:retail,bengkel,langganan,dealer',
            'price_tier'    => 'required|integer|between:1,4',
        ]);

        if (!empty(trim($validated['phone'] ?? '')) &&
            $validated['phone'] !== $customer->getOriginal('phone')) {
            $existing = Customer::where('phone', $validated['phone'])->first();
            if ($existing) {
                return response()->json([
                    'message' => 'Nomor telepon sudah dipakai pelanggan lain.',
                    'errors' => ['phone' => ['Nomor telepon sudah dipakai pelanggan lain.']],
                ], 422);
            }
        }

        $customer->update($validated);

        return response()->json($customer);
    }

    /**
     * Soft delete a customer.
     */
    public function destroy(Customer $customer): JsonResponse
    {
        // K152: pelanggan yang sudah punya bon (termasuk piutang) tidak boleh dihapus; hanya duplikat kosong.
        if ($customer->sales()->exists()) {
            return response()->json([
                'message' => 'Pelanggan ini sudah punya transaksi/piutang sehingga tidak bisa dihapus. Hanya pelanggan tanpa transaksi (duplikat kosong) yang boleh dihapus.',
            ], 422);
        }

        $customer->delete();

        return response()->json(['message' => 'Pelanggan berhasil dihapus.']);
    }

    /**
     * Get transaction history for a customer.
     */
    public function history(Customer $customer): JsonResponse
    {
        $history = $customer->sales()
            ->with('items')
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        return response()->json([
            'customer' => $customer,
            'history'  => $history,
        ]);
    }
}
