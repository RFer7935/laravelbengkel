<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Services\SaleReturnService;
use App\Exceptions\JournalException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaleReturnController extends Controller
{
    protected SaleReturnService $returnService;

    public function __construct(SaleReturnService $returnService)
    {
        $this->returnService = $returnService;
    }

    /**
     * Cari invoice penjualan (pencarian untuk retur).
     */
    public function searchSales(Request $request): JsonResponse
    {
        $request->validate([
            'invoice_number' => 'sometimes|string|min:3',
            'date' => 'sometimes|date',
        ]);

        $query = Sale::with(['items.product', 'items.itemBatches.stockBatch.entity'])
            ->orderByDesc('created_at');

        if ($request->filled('invoice_number')) {
            $query->where('invoice_number', 'LIKE', '%' . $request->input('invoice_number') . '%');
        }

        if ($request->filled('date')) {
            $query->whereDate('created_at', $request->input('date'));
        }

        $query->whereIn('status', [Sale::STATUS_COMPLETED, Sale::STATUS_VOIDED]);

        $sales = $query->limit(50)->get();

        return response()->json($sales->map(function ($sale) {
            return [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'customer_name' => $sale->customer_name ?? $sale->customer?->name ?? 'Umum',
                'grand_total' => (float) $sale->grand_total,
                'tax_amount' => (float) $sale->tax_amount,
                'tax_rate' => (float) $sale->tax_rate,
                'tax_mode' => $sale->tax_mode,
                'payment_method' => $sale->payment_method,
                'created_at' => $sale->created_at->format('Y-m-d H:i:s'),
                'items' => $sale->items->map(function ($item) {
                    $alreadyReturned = $this->returnService->getAlreadyReturnedQuantity($item->id);
                    $remainReturnable = $this->returnService->getRemainReturnable($item);
                    return [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product?->name ?? $item->custom_print_name ?? 'Produk',
                        'quantity' => (float) $item->quantity,
                        'unit_price' => (float) $item->unit_price,
                        'subtotal' => (float) $item->subtotal,
                        'tax_amount' => (float) $item->tax_amount,
                        'tax_rate' => (float) $item->tax_rate,
                        'already_returned' => $alreadyReturned,
                        'remain_returnable' => $remainReturnable,
                    ];
                }),
            ];
        }));
    }

    /**
     * Tampilkan detail penjualan untuk dipilih item diretur.
     */
    public function showSaleForReturn(Sale $sale): JsonResponse
    {
        if (!in_array($sale->status, [Sale::STATUS_COMPLETED, Sale::STATUS_VOIDED])) {
            return response()->json([
                'message' => 'Transaksi tidak dapat diretur.',
            ], 422);
        }

        $sale->load(['customer', 'cashier', 'items.product', 'items.itemBatches']);

        return response()->json([
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'customer_id' => $sale->customer_id,
            'customer_name' => $sale->customer_name ?? $sale->customer?->name ?? 'Umum',
            'customer_phone' => $sale->customer_phone,
            'cashier_id' => $sale->cashier_id,
            'cashier_name' => $sale->cashier?->name,
            'plate_number' => $sale->plate_number,
            'motorcycle_type' => $sale->motorcycle_type,
            'subtotal' => (float) $sale->subtotal,
            'discount_amount' => (float) $sale->discount_amount,
            'discount_type' => $sale->discount_type,
            'tax_amount' => (float) $sale->tax_amount,
            'tax_rate' => (float) $sale->tax_rate,
            'tax_mode' => $sale->tax_mode,
            'grand_total' => (float) $sale->grand_total,
            'payment_method' => $sale->payment_method,
            'cash_received' => (float) $sale->cash_received,
            'change_amount' => (float) $sale->change_amount,
            'bon_status' => $sale->bon_status,
            'down_payment' => (float) $sale->down_payment,
            'notes' => $sale->notes,
            'created_at' => $sale->created_at->format('Y-m-d H:i:s'),
            'items' => $sale->items->map(function ($item) {
                $alreadyReturned = $this->returnService->getAlreadyReturnedQuantity($item->id);
                $remainReturnable = $this->returnService->getRemainReturnable($item);
                $itemHpp = $this->returnService->calculateItemHpp($item);

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product?->name ?? $item->custom_print_name ?? 'Produk',
                    'quantity' => (float) $item->quantity,
                    'unit_name' => $item->unit_name, // K96b: bon dijual per DUS/SET; retur tetap dalam satuan dasar
                    'unit_factor' => (float) ($item->unit_factor ?: 1),
                    'display_quantity' => $item->display_quantity,
                    'unit_price' => (float) $item->unit_price,
                    'discount_amount' => (float) $item->discount_amount,
                    'discount_type' => $item->discount_type,
                    'subtotal' => (float) $item->subtotal,
                    'tax_amount' => (float) $item->tax_amount,
                    'tax_rate' => (float) $item->tax_rate,
                    'hpp' => $itemHpp,
                    'already_returned' => $alreadyReturned,
                    'remain_returnable' => $remainReturnable,
                    'itemBatches' => $item->itemBatches->map(function ($batch) {
                        return [
                            'id' => $batch->id,
                            'stock_batch_id' => $batch->stock_batch_id,
                            'quantity_deducted' => (float) $batch->quantity_deducted,
                            'hpp_at_sale' => (float) $batch->hpp_at_sale,
                            'batch_code' => $batch->stockBatch?->batch_code,
                        ];
                    }),
                ];
            }),
        ]);
    }

    /**
     * Proses retur penjualan.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'sale_id' => 'required|exists:sales,id',
            'returns' => 'required|array|min:1',
            'returns.*.sale_item_id' => 'required|exists:sale_items,id',
            'returns.*.quantity' => 'required|numeric|min:0.0001',
            'reason' => 'nullable|string|max:1000',
        ]);

        try {
            $result = $this->returnService->processReturn(
                $request->sale_id,
                $request->returns,
                $request->reason
            );

            return response()->json([
                'message' => 'Retur berhasil diproses.',
                'data' => [
                    'return' => $result['return'],
                    'journal_entry_id' => $result['journal']->id,
                    'total_returned_hpp' => $result['total_returned_hpp'],
                    'total_returned_sales_value' => $result['total_returned_sales_value'],
                    'total_returned_tax' => $result['total_returned_tax'],
                ],
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        } catch (JournalException $e) {
            return response()->json([
                'message' => 'Retur dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Daftar retur penjualan.
     */
    public function index(Request $request): JsonResponse
    {
        $query = SalesReturn::with(['sale', 'sale.customer'])
            ->orderByDesc('refunded_at');

        if ($request->filled('sale_id')) {
            $query->where('sale_id', $request->input('sale_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $returns = $query->get();

        return response()->json($returns->map(function ($r) {
            return [
                'id' => $r->id,
                'sale_id' => $r->sale_id,
                'invoice_number' => $r->sale?->invoice_number,
                'customer_name' => $r->sale?->customer_name ?? $r->customer?->name,
                'status' => $r->status,
                'refunded_at' => $r->refunded_at?->format('Y-m-d H:i:s'),
                'total_items' => $r->items->sum(function ($i) {
                    return (float) $i->quantity_returned;
                }),
                'reason' => $r->reason,
            ];
        }));
    }

    /**
     * Detail retur.
     */
    public function show(SalesReturn $return): JsonResponse
    {
        $return->load([
            'sale', 'sale.customer', 'items.saleItem.product',
            'items.batches.stockBatch.entity'
        ]);

        return response()->json($return);
    }
}
