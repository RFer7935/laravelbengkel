<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashDeposit;
use App\Services\CashDepositService;
use App\Services\OwnerSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** K161: Saldo Kas Awal. Hanya super_admin (middleware di rute). */
class CashDepositController extends Controller
{
    public function __construct(private CashDepositService $service)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'entities' => $this->service->overview(),
            'history' => CashDeposit::with('entity:id,code,name,kind', 'user:id,name')
                ->orderByDesc('deposit_date')->orderByDesc('id')->limit(100)->get()->map(fn ($d) => [
                    'id' => $d->id, 'date' => $d->deposit_date->toDateString(), 'entity' => OwnerSettlementService::label($d->entity),
                    'account' => $d->cash_account_code, 'type' => $d->type, 'amount' => (float) $d->amount, 'note' => $d->note,
                    'user' => $d->user?->name, 'voided' => (bool) $d->voided_at,
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate([
            'date'              => 'required|date_format:Y-m-d',
            'entity_id'         => 'required|integer',
            'cash_account_code' => 'required|in:1-1110,1-1120',
            'type'              => 'required|in:opening,topup',
            'amount'            => 'required|numeric|min:0.01',
            'note'              => 'nullable|string|max:255',
        ]);
        $d = $this->service->post((int) $v['entity_id'], $v['cash_account_code'], $v['type'], (float) $v['amount'], $v['date'], $v['note'] ?? null, $request->user()->id);

        return response()->json(['message' => 'Saldo kas disimpan.', 'id' => $d->id], 201);
    }

    public function void(Request $request, CashDeposit $deposit): JsonResponse
    {
        $this->service->void($deposit, $request->user()->id);

        return response()->json(['message' => 'Catatan saldo kas dibatalkan.']);
    }
}
