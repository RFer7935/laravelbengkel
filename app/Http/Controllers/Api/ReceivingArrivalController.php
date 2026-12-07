<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\JournalException;
use App\Http\Controllers\Controller;
use App\Models\GoodsReceiving;
use App\Services\ReceivingArrivalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** K92d: tombol "Barang sudah datang" pada bon masuk CBD. */
class ReceivingArrivalController extends Controller
{
    public function arrive(Request $request, GoodsReceiving $receiving, ReceivingArrivalService $service)
    {
        $request->validate(['arrival_date' => 'nullable|date']); // K105a: Tanggal Barang Datang (bawaan hari ini)
        try {
            DB::beginTransaction();
            $service->arrive($receiving, $request->input('arrival_date'));
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Barang sudah datang, stok masuk ke master data',
                'data'    => ['receiving_id' => $receiving->id, 'arrival_status' => 'arrived'],
            ]);
        } catch (\DomainException $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('receiving arrive journal failed: ' . $e->getMessage());
            return response()->json([
                'success'    => false,
                'message'    => 'Barang datang dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('receiving arrive: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }
}
