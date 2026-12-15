<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceiving;
use App\Models\SupplierPayment;
use App\Services\SupplierPaymentJournalService;
use App\Exceptions\JournalException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SupplierPaymentController extends Controller
{
    protected SupplierPaymentJournalService $paymentJournalService;

    public function __construct(SupplierPaymentJournalService $paymentJournalService)
    {
        $this->paymentJournalService = $paymentJournalService;
    }

    /**
     * Outstanding hutang usaha untuk sebuah bon penerimaan.
     * Dihitung dari journal_lines (sumber kebenaran), bukan kolom goods_receivings.
     */
    public function outstanding(GoodsReceiving $receiving)
    {
        try {
            return response()->json([
                'success' => true,
                'data'    => $this->paymentJournalService->outstandingFor($receiving),
            ]);
        } catch (\Exception $e) {
            Log::error('outstanding supplier: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghitung sisa utang.',
            ], 500);
        }
    }

    /**
     * Simpan pembayaran hutang supplier.
     * Membuat SupplierPayment + jurnal dalam satu transaksi DB; jika jurnal gagal
     * (JournalException) maka seluruhnya di-rollback → 500.
     */
    public function store(Request $request)
    {
        // Akun kas/bank yang diperbolehkan untuk menghapus hutang.
        $allowedAccounts = ['1-1110', '1-1120', '1-1121', '1-1122', '1-1130'];

        \App\Services\ModalAwalService::normalizePayer($request); // K97a: "auto" = Modal Awal otomatis
        \App\Services\ModalAwalService::takeWarning();
        $request->validate([
            'goods_receiving_id' => 'required|exists:goods_receivings,id',
            'amount'             => 'required|numeric|min:0.01',
            'paid_at'            => 'required|date',
            'account_code'       => 'required|string|in:' . implode(',', $allowedAccounts),
            'payer_entity_id'    => 'nullable|integer|exists:entities,id',
            'payer_auto_pool'    => 'nullable|boolean',
            'notes'              => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $receiving = GoodsReceiving::findOrFail($request->goods_receiving_id);

            // K144: total bon bisa berpecahan rupiah (diskon persen), layar menampilkan sisa dibulatkan.
            // Terima nominal sampai kurang dari 1 rupiah di atas sisa; yang dicatat tetap sisa persis (bon lunas).
            $os = $this->paymentJournalService->outstandingFor($receiving);
            $outstanding = round((float) $os['outstanding'], 2);

            $amount = (float) $request->amount;
            if ($outstanding <= 0 || round($amount - $outstanding, 2) >= 1) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Pembayaran melebihi sisa utang yang tersedia.',
                    'outstanding' => $outstanding,
                ], 422);
            }
            // K156: bayar mendekati sisa (selisih < 1 rupiah, naik atau turun) dicatat sisa persis supaya tidak tertinggal pecahan.
            $amount = round($outstanding - $amount, 2) < 1 ? $outstanding : $amount;

            // Buat payment record
            $payment = SupplierPayment::create([
                'goods_receiving_id' => $receiving->id,
                'amount'             => $amount,
                'paid_at'            => $request->paid_at,
                'account_code'       => $request->account_code,
                'payer_entity_id'    => $request->payer_entity_id ?: \App\Models\Entity::abc()->id,
                'payer_auto_pool'    => $request->boolean('payer_auto_pool'),
                'notes'              => $request->notes,
                'created_by'         => Auth::id(),
            ]);

            // Posting jurnal; bila gagal (mis. akun hilang), rollback + 500
            $this->paymentJournalService->createForPayment($payment);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pembayaran hutang berhasil disimpan',
                'warning' => \App\Services\ModalAwalService::takeWarning(), // K97a: saldo Modal Awal kurang
                'data'    => [
                    'payment_id' => $payment->id,
                    'outstanding' => (float) $this->paymentJournalService->outstandingFor($receiving)['outstanding'],
                ],
            ], 201);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('supplier payment journal failed: ' . $e->getMessage());
            return response()->json([
                'success'     => false,
                'message'     => 'Pembayaran dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code'  => 'journal_failed',
                'details'     => $e->getMessage(),
            ], 500);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('supplier payment: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal: ' . $e->getMessage(),
            ], 500);
        }
    }
}
