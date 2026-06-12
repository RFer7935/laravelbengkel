<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Services\FifoStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class SaleController extends Controller
{
    protected FifoStockService $fifoService;

    public function __construct(FifoStockService $fifoService)
    {
        $this->fifoService = $fifoService;
    }

    /**
     * Record a new sale transaction and deduct stock using FIFO.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'mechanic_id' => 'nullable|integer',
            'plate_number' => 'nullable|string|max:50',
            'motorcycle_type' => 'nullable|string|max:100',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.0001',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount_amount' => 'nullable|numeric|min:0',
            'items.*.discount_type' => 'nullable|in:fixed,percentage',
            'items.*.custom_print_name' => 'nullable|string|max:255',
            'items.*.price_tier_used' => 'nullable|integer|between:1,4',
            'discount_amount' => 'nullable|numeric|min:0',
            'discount_type' => 'nullable|in:fixed,percentage',
            'payment_method' => 'required|in:cash,qris',
            'cash_received' => 'nullable|numeric|min:0',
        ]);

        return DB::transaction(function () use ($validated, $request) {
            $invoiceNumber = 'INV-' . date('Ymd') . '-' . strtoupper(uniqid());

            // Calculate totals
            $subtotal = 0;
            $itemsData = [];

            foreach ($validated['items'] as $item) {
                $itemSubtotal = $item['quantity'] * $item['unit_price'];
                $itemDiscount = 0;

                if (isset($item['discount_amount']) && $item['discount_amount'] > 0) {
                    if (($item['discount_type'] ?? 'fixed') === 'percentage') {
                        $itemDiscount = $itemSubtotal * ($item['discount_amount'] / 100);
                    } else {
                        $itemDiscount = $item['discount_amount'];
                    }
                }

                $itemSubtotal -= $itemDiscount;
                $subtotal += $itemSubtotal;

                $itemsData[] = [
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'discount_type' => $item['discount_type'] ?? 'fixed',
                    'custom_print_name' => $item['custom_print_name'] ?? null,
                    'price_tier_used' => $item['price_tier_used'] ?? null,
                    'subtotal' => $itemSubtotal,
                ];
            }

            // Apply global transaction discount
            $globalDiscount = 0;
            if (isset($validated['discount_amount']) && $validated['discount_amount'] > 0) {
                if (($validated['discount_type'] ?? 'fixed') === 'percentage') {
                    $globalDiscount = $subtotal * ($validated['discount_amount'] / 100);
                } else {
                    $globalDiscount = $validated['discount_amount'];
                }
            }

            $taxableAmount = max(0, $subtotal - $globalDiscount);
            // 11% PPN calculation
            $taxAmount = $taxableAmount * 0.11;
            $grandTotal = $taxableAmount + $taxAmount;

            $cashReceived = $validated['cash_received'] ?? 0;
            $changeAmount = 0;
            if ($validated['payment_method'] === 'cash') {
                $changeAmount = max(0, $cashReceived - $grandTotal);
            }

            // Create sale record
            $sale = Sale::create([
                'invoice_number' => $invoiceNumber,
                'customer_id' => $validated['customer_id'],
                'cashier_id' => Auth::id() ?? 1, // Fallback to 1 for tests/seeder if no auth session
                'mechanic_id' => $validated['mechanic_id'] ?? null,
                'plate_number' => $validated['plate_number'] ?? null,
                'motorcycle_type' => $validated['motorcycle_type'] ?? null,
                'subtotal' => $subtotal,
                'discount_amount' => $validated['discount_amount'] ?? 0,
                'discount_type' => $validated['discount_type'] ?? 'fixed',
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'payment_method' => $validated['payment_method'],
                'cash_received' => $cashReceived,
                'change_amount' => $changeAmount,
                'status' => 'completed',
            ]);

            // Save sale items and deduct stock using FIFO
            foreach ($itemsData as $itemData) {
                $saleItem = $sale->items()->create($itemData);

                $product = Product::findOrFail($itemData['product_id']);
                $this->fifoService->deductStock($product, $itemData['quantity'], $saleItem);
            }

            return response()->json([
                'message' => 'Transaksi berhasil disimpan.',
                'data' => $sale->load('items.product'),
            ], 201);
        });
    }

    /**
     * Void a transaction and reverse FIFO stock deductions.
     */
    public function void(Request $request, Sale $sale): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:1000',
        ]);

        if ($sale->status === 'voided') {
            return response()->json([
                'message' => 'Transaksi ini sudah dibatalkan (voided).',
            ], 422);
        }

        DB::transaction(function () use ($sale, $validated) {
            $sale->update([
                'status' => 'voided',
                'void_reason' => $validated['reason'],
                'voided_by' => Auth::id() ?? 1, // Fallback to 1 if no auth session
                'voided_at' => now(),
            ]);

            $this->fifoService->voidSale($sale);
        });

        return response()->json([
            'message' => 'Transaksi berhasil dibatalkan (voided) dan stok telah dikembalikan.',
            'data' => $sale->fresh(),
        ]);
    }
}
