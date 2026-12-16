<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\CustomerPayment;
use App\Services\CustomerPaymentJournalService;
use App\Exceptions\JournalException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CustomerPaymentController extends Controller
{
    protected CustomerPaymentJournalService $paymentJournalService;

    /** Akun kas/bank yang diperbolehkan untuk membayar piutang. */
    protected array $allowedAccounts = ['1-1110', '1-1120', '1-1121', '1-1122', '1-1130'];

    public function __construct(CustomerPaymentJournalService $paymentJournalService)
    {
        $this->paymentJournalService = $paymentJournalService;
    }

    /**
     * Daftar piutang terbuka (open receivables).
     * Untuk kasir dan admin: semua piutang terbuka dengan aging.
     * 
     * Termasuk penjualan kartu kredit (kredit) yang masih memiliki piutang
     * dari perusahaan penerima (1-1220 Piutang Kartu Kredit).
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user->isSuperAdmin();

        $query = Sale::query()
            ->where('status', 'completed')
            ->where('grand_total', '>', 0)
            ->where(function ($q) {
                $q->whereIn('bon_status', ['hutang', 'dp', 'pending'])
                  ->orWhere('payment_method', 'kredit')
                  ->orWhereNotNull('split_payments');
            });

        // Filter by bon_status (hutang, dp, pending, kredit)
        $kreditFilter = false;
        if ($bonStatus = $request->query('bon_status')) {
            $allowed = ['hutang', 'dp', 'pending', 'kredit'];
            if (in_array($bonStatus, $allowed)) {
                if ($bonStatus === 'kredit') {
                    $kreditFilter = true;
                } else {
                    $query->where('bon_status', $bonStatus);
                }
            }
        }

        // Filter by payment method (cash, debit, kredit)
        $kreditMethodFilter = false;
        if ($method = $request->query('method')) {
            $allowedMethods = ['cash', 'debit', 'kredit'];
            if (in_array($method, $allowedMethods)) {
                if ($method === 'kredit') {
                    $kreditMethodFilter = true;
                } else {
                    $query->where('payment_method', $method);
                }
            }
        }

        // Search by invoice
        if ($invoice = $request->query('invoice')) {
            $query->where('invoice_number', 'like', "%{$invoice}%");
        }

        // Search by customer name or phone
        if ($search = $request->query('customer')) {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        // saring daftar tagihan per tanggal jatuh tempo bon langganan.
        if ($due = $request->query('due_date')) {
            $query->whereDate('due_date', $due);
        }
        if ($dueFrom = $request->query('due_from')) {
            $query->whereDate('due_date', '>=', $dueFrom);
        }
        if ($dueTo = $request->query('due_to')) {
            $query->whereDate('due_date', '<=', $dueTo);
        }

        // K118: cashier_id=me | <id kasir> | all (default), sama seperti /api/sales.
        $cashierFilter = (string) $request->query('cashier_id', 'all');
        if ($cashierFilter === 'me') {
            $query->where('cashier_id', $user->id);
        } elseif (ctype_digit($cashierFilter)) {
            $query->where('cashier_id', (int) $cashierFilter);
        }

        $sales = $query->with(['customer', 'returns.items.saleItem.product:id,name'])->orderBy('created_at', 'desc')->get(); // K162: catatan retur

        // K99b: pembayaran semua bon dimuat dengan satu query (dulu 3 query per bon).
        $paymentsBySale = \App\Models\CustomerPayment::whereIn('sale_id', $sales->pluck('id'))
            ->whereNull('voided_at')->get()->groupBy('sale_id');

        $returnedSaleIds = \App\Models\SalesReturn::whereIn('sale_id', $sales->pluck('id'))->pluck('sale_id')->flip(); // K122: tombol Ubah dinonaktifkan untuk bon yang sudah diretur

        $data = $sales->map(function ($sale) use ($kreditFilter, $kreditMethodFilter, $paymentsBySale, $returnedSaleIds) {
            $os = $this->paymentJournalService->outstandingFor($sale, $paymentsBySale->get($sale->id, collect()));
            return [
                'sale_id'             => $sale->id,
                'invoice_number'      => $sale->invoice_number,
                'customer_name'       => $sale->customer_name ?? $sale->customer?->name ?? 'Umum',
                'customer_phone'      => $sale->customer_phone ?? $sale->customer?->phone ?? '',
                'grand_total'         => (float) $sale->grand_total,
                'down_payment'        => (float) ($sale->down_payment ?? 0),
                'receivable'          => $os['receivable'],
                'ar_receivable'       => $os['ar_receivable'],
                'card_receivable'     => $os['card_receivable'],
                'outstanding'         => $os['outstanding'],
                'ar_outstanding'      => $os['ar_outstanding'],
                'card_outstanding'    => $os['card_outstanding'],
                'bon_status'          => $sale->bon_status,
                'payment_method'      => $sale->payment_method,
                'split_payments'      => $sale->split_payments,
                'has_card_outstanding'=> $os['card_outstanding'] > 0.01,
                'has_returns'         => $returnedSaleIds->has($sale->id),
                'return_notes'        => $sale->returnNotes(), // K162
                'remaining'           => (float) $os['outstanding'],
                'created_at'          => $sale->created_at?->format('d/m/Y H:i'),
                'due_date'            => $sale->due_date?->format('Y-m-d'),
                'age_days'            => \Carbon\Carbon::parse($sale->created_at)->diffInDays(now()),
            ];
        })->filter(function ($item) {
            // Only show open receivables (outstanding > 0).
            // Kredit sales that have been fully settled (outstanding = 0) are excluded.
            return $item['outstanding'] > 0.01;
        });

        // R2: Both method=kredit and bon_status=kredit mean "has open card amount"
        if ($kreditFilter || $kreditMethodFilter) {
            $data = $data->filter(function ($item) {
                return $item['has_card_outstanding'];
            });
        }

        $data = $data->values()->toArray(); // Re-index after filtering

        return response()->json([
            'success' => true,
            'data'   => $data,
        ]);
    }

    /**
     * Outstanding per sale.
     */
    public function outstanding(Sale $sale)
    {
        $os = $this->paymentJournalService->outstandingFor($sale);

        return response()->json([
            'success' => true,
            'data'   => $os,
        ]);
    }

    /**
     * POST payment — settle a receivable (cash/bank).
     * Rejects overpayment (422), journal failure rolls back (500).
     */
    public function store(Request $request)
    {
        $request->validate([
            'sale_id'      => 'required|exists:sales,id',
            'amount'       => 'required|numeric|min:0.01',
            'paid_at'      => 'required|date',
            'account_code' => 'required|string|in:' . implode(',', $this->allowedAccounts),
            'notes'        => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $sale = Sale::lockForUpdate()->findOrFail($request->sale_id);

            // Hitung outstanding - ordinary payments only affect AR pool (1-1210)
            $os = $this->paymentJournalService->outstandingFor($sale);
            $arOutstanding = (float) $os['ar_outstanding'];

            $amount = (float) $request->amount;

            // Reject if no AR receivable available to pay
            if ($arOutstanding <= 0) {
                DB::rollBack();
                return response()->json([
                    'success'     => false,
                    'message'     => 'Tidak ada piutang usaha yang dapat dibayar.',
                    'ar_outstanding' => $arOutstanding,
                ], 422);
            }

            // K144: total bon bisa berpecahan rupiah dan layar membulatkan sisa; terima < 1 rupiah di atas sisa, catat sisa persis.
            // Reject overpayment of AR amount
            if (round($amount - $arOutstanding, 2) >= 1) {
                DB::rollBack();
                return response()->json([
                    'success'      => false,
                    'message'      => 'Pembayaran melebihi sisa piutang usaha yang tersedia.',
                    'ar_outstanding' => $arOutstanding,
                ], 422);
            }

            // K156: selisih < 1 rupiah dari sisa dicatat sisa persis supaya tidak tertinggal pecahan.
            $amount = round($arOutstanding - $amount, 2) < 1 ? round($arOutstanding, 2) : $amount;

             // Buat payment record (ordinary AR payment, NOT a card settlement)
            $payment = CustomerPayment::create([
                'sale_id'            => $sale->id,
                'amount'             => $amount,
                'outstanding_before' => $arOutstanding,
                'paid_at'            => $request->paid_at,
                'account_code'       => $request->account_code,
                'is_card_settlement' => false,
                'notes'              => $request->notes,
                'created_by'         => Auth::id(),
            ]);

            // Posting jurnal; bila gagal, rollback + 500
            $this->paymentJournalService->createForPayment($payment);

            // Jika lunas, update bon_status
            $osAfter = $this->paymentJournalService->outstandingFor($sale);
            if ($osAfter['outstanding'] <= 0.01) {
                $sale->update(['bon_status' => 'lunas']);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pembayaran piutang berhasil disimpan.',
                'data'   => [
                    'payment_id'     => $payment->id,
                    'outstanding'    => (float) $osAfter['outstanding'],
                    'ar_outstanding' => (float) $osAfter['ar_outstanding'],
                    'card_outstanding' => (float) $osAfter['card_outstanding'],
                    'bon_status'     => $sale->fresh()->bon_status,
                ],
            ], 201);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('customer payment journal failed: ' . $e->getMessage());
            return response()->json([
                'success'     => false,
                'message'     => 'Pembayaran dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code'  => 'journal_failed',
                'details'     => $e->getMessage(),
            ], 500);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('customer payment: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST card settlement — settle credit-card receivable (1-1220).
     * Supports partial settlement; reject over-settlement with 422.
     */
    public function settleCard(Request $request)
    {
        $request->validate([
            'sale_id'            => 'required|exists:sales,id',
            'amount_received'    => 'required|numeric|min:0.01',
            'bank_account_code'  => 'required|string|in:' . implode(',', $this->allowedAccounts),
            'fee_amount'         => 'nullable|numeric|min:0',
            'settled_at'         => 'required|date',
            'notes'              => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $sale = Sale::lockForUpdate()->findOrFail($request->sale_id);

            // F-33: Settlement only applies to card receivable pool (1-1220).
            // Ordinary payments cannot settle card amounts, and card settlements
            // cannot exceed the card-outstanding amount.
            $os = $this->paymentJournalService->outstandingFor($sale);
            $cardOutstanding = (float) $os['card_outstanding'];

            if ($cardOutstanding <= 0) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada piutang kartu kredit yang perlu disettlement.',
                ], 422);
            }

            $fee = (float) ($request->fee_amount ?? 0);
            $amountReceived = (float) $request->amount_received;
            $bankNet = $amountReceived - $fee;

            // Validasi fee tidak boleh melebihi amount_received
            if ($fee > $amountReceived) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Fee tidak boleh melebihi jumlah yang diterima.',
                ], 422);
            }

            // F-33: Reject over-settlement
            if ($amountReceived > $cardOutstanding + 0.01) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Jumlah settlement melebihi piutang kartu kredit yang tersisa.',
                    'card_outstanding' => $cardOutstanding,
                ], 422);
            }

            // Catat settlement sebagai CustomerPayment (type = card settlement)
            $payment = CustomerPayment::create([
                'sale_id'            => $sale->id,
                'amount'             => $amountReceived,
                'outstanding_before' => $cardOutstanding,
                'paid_at'            => $request->settled_at,
                'account_code'       => $request->bank_account_code,
                'is_card_settlement' => true,
                'notes'              => $request->notes . ($fee > 0 ? " | Fee: Rp" . number_format($fee, 2, ',', '.') : ''),
                'created_by'         => Auth::id(),
            ]);

            // Posting jurnal settlement
            $this->paymentJournalService->createForCardSettlement(
                $sale,
                $amountReceived,
                $fee > 0 ? $fee : null,
                $request->bank_account_code,
                $request->notes,
                $payment->id
            );

            // Recompute outstanding after settlement
            $osAfter = $this->paymentJournalService->outstandingFor($sale);
            $bonStatus = $osAfter['outstanding'] <= 0.01 ? 'lunas' : $sale->bon_status;

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Settlement kartu kredit berhasil disimpan.',
                'data'   => [
                    'settlement_id'   => $payment->id,
                    'sale_id'         => $sale->id,
                    'bank_net'        => $bankNet,
                    'fee_amount'      => $fee,
                    'outstanding'     => (float) $osAfter['outstanding'],
                    'ar_outstanding'  => (float) $osAfter['ar_outstanding'],
                    'card_outstanding'=> (float) $osAfter['card_outstanding'],
                    'bon_status'      => $bonStatus,
                ],
            ], 201);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('card settlement journal failed: ' . $e->getMessage());
            return response()->json([
                'success'     => false,
                'message'     => 'Settlement dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code'  => 'journal_failed',
                'details'     => $e->getMessage(),
            ], 500);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('card settlement: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal: ' . $e->getMessage(),
            ], 500);
        }
    }
}
