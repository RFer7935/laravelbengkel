<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OwnerSettlement;
use App\Services\OwnerSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** K95h: Setoran Tutup Toko. Lihat: super_admin + kasir; posting/batal: super_admin. */
class OwnerSettlementController extends Controller
{
    public function __construct(private OwnerSettlementService $service)
    {
    }

    public function overview(Request $request): JsonResponse
    {
        $date = $request->validate(['date' => 'nullable|date_format:Y-m-d'])['date'] ?? now()->toDateString();

        return response()->json($this->service->overview($date));
    }

    /** K145: sumber angka sel tabel Setoran (hanya baca). */
    public function breakdown(Request $request): JsonResponse
    {
        $v = $request->validate([
            'entity_id' => 'required|integer', 'date' => 'required|date_format:Y-m-d', 'column' => 'required|in:modal,omzet,jasa,total',
        ]);

        return response()->json($this->service->breakdown((int) $v['entity_id'], $v['date'], $v['column']));
    }

    public function index(): JsonResponse
    {
        return response()->json(
            OwnerSettlement::with('toEntity:id,code,name,kind', 'user:id,name')
                ->orderByDesc('settlement_date')->orderByDesc('id')->limit(100)->get()
                ->map(fn ($s) => [
                    'id' => $s->id, 'date' => $s->settlement_date->toDateString(), 'to' => OwnerSettlementService::label($s->toEntity),
                    'amount' => (float) $s->amount, 'cash_account_code' => $s->cash_account_code, 'note' => $s->note,
                    'user' => $s->user?->name, 'voided' => (bool) $s->voided_at,
                ])
        );
    }

    /** Body: {date?, cash_account_code?, note?, rows: [{to_entity_id, amount}]}; satu transaksi untuk semua baris. */
    public function store(Request $request): JsonResponse
    {
        $v = $request->validate([
            'date'              => 'nullable|date_format:Y-m-d',
            'cash_account_code' => 'nullable|in:1-1110,1-1120',
            'note'              => 'nullable|string|max:255',
            'rows'              => 'required|array|min:1',
            'rows.*.to_entity_id' => 'required|integer',
            'rows.*.amount'     => 'required|numeric|min:0.01',
        ]);

        $made = DB::transaction(function () use ($v, $request) {
            $out = [];
            foreach ($v['rows'] as $r) {
                $out[] = $this->service->post(
                    (int) $r['to_entity_id'], (float) $r['amount'], $v['date'] ?? now()->toDateString(),
                    $v['cash_account_code'] ?? '1-1110', $v['note'] ?? null, $request->user()->id
                );
            }

            return $out;
        });

        return response()->json(['settlements' => collect($made)->map(fn ($s) => ['id' => $s->id, 'to_entity_id' => $s->to_entity_id, 'amount' => (float) $s->amount])], 201);
    }

    public function void(Request $request, OwnerSettlement $settlement): JsonResponse
    {
        $this->service->void($settlement, $request->user()->id);

        return response()->json(['message' => 'Setoran dibatalkan.']);
    }

    /** Slip cetak "Setoran Tutup Toko". */
    public function slip(OwnerSettlement $settlement)
    {
        $settlement->load('toEntity', 'fromEntity', 'user');

        return view('admin.setoran-slip', ['s' => $settlement, 'toLabel' => OwnerSettlementService::label($settlement->toEntity)]);
    }
}
