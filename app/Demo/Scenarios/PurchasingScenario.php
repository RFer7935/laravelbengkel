<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Scenario: Purchasing — receivings, supplier payments, purchase returns.
 *
 * Through Warehouse API as 'gudang':
 * (a) Opening stock: first 3 days buy every sellable non-service product to 3 warehouses
 * (b) Restock: later days buy product whose quantity_remaining < min_threshold or < 5
 *     Target ±40 receivings (large), ±6 (small)
 * (c) Lines: ~30% with discount_percent, ~10% with stacked second_discount_percent;
 *     some in purchase unit with conversion. pot_faktur=0, biaya_lain=0 always.
 * (d) Track unpaid receivings on instance; pay 7-30 days later from 1-1120 (bank)
 *     only if bank ledger balance covers it; leave last 10 days unpaid.
 * (e) ±4 purchase returns (±1 small) from earlier receiving's stock_batch with quantity.
 */
class PurchasingScenario implements Scenario
{
    /** @var array<int, array{receiving_id:int, created_at:Carbon, amount:float}> */
    protected array $unpaidReceivings = [];

    /** @var int */
    protected int $returnCount = 0;

    /** @var int */
    protected int $receivingCount = 0;

    public function setup(DemoContext $ctx): void
    {
        // No setup needed — everything happens in day().
    }

    public function day(Carbon $date, DemoContext $ctx): void
    {
        $this->receivingCount = DB::table('goods_receivings')->count();

        // (a) Opening stock — first 3 days buy every sellable non-service product
        if ($date->lt('2026-07-04')) {
            $this->openingStock($date, $ctx);
        }

        // (b) Restock on later days
        if ($date->gte('2026-07-04')) {
            $this->restock($date, $ctx);
        }

        // (d) Process supplier payments (7-30 days after receiving)
        $this->processSupplierPayments($date, $ctx);

        // (e) Process purchase returns
        $this->processPurchaseReturns($date, $ctx);
    }

    // ── (a) Opening stock ──

    protected function openingStock(Carbon $date, DemoContext $ctx): void
    {
        $targetReceivings = $ctx->scale === 'small' ? 6 : 40;
        if ($this->receivingCount >= $targetReceivings) {
            return;
        }

        $products = $this->sellableProducts($ctx);
        if ($products->isEmpty()) {
            return;
        }

        $entityId   = DB::table('entities')->value('id');
        $warehouses = DB::table('warehouses')->pluck('id')->toArray();
        $warehouses = empty($warehouses) ? [$entityId] : $warehouses;
        $pcsUnitId  = DB::table('units')->where('name', 'Pcs')->value('id');
        $dusUnitId  = DB::table('units')->where('name', 'Dus')->value('id');
        $supplierId = DB::table('suppliers')->value('id');

        // Split products across 3 days, 3 warehouses
        $remaining = $products;
        $whIdx = 0;

        while ($remaining->isNotEmpty() && $this->receivingCount < $targetReceivings) {
            // Take a batch of products for one receiving
            $batchSize  = $ctx->scale === 'small' ? 2 : mt_rand(3, 6);
            $batch      = $remaining->take($batchSize);
            $remaining    = $remaining->skip($batchSize);

            $warehouseId = $warehouses[$whIdx % count($warehouses)];
            ++$whIdx;

            $items = [];
            $sort  = 0;
            foreach ($batch as $product) {
                $items[] = $this->buildItem($product, $pcsUnitId, $dusUnitId, $ctx);
                $sort++;
            }

            $this->sendReceiving(
                $date, $ctx, $entityId, $warehouseId, $supplierId, $items
            );

            ++$this->receivingCount;
        }
    }

    // ── (b) Restock ──

    protected function restock(Carbon $date, DemoContext $ctx): void
    {
        $targetReceivings = $ctx->scale === 'small' ? 6 : 40;
        if ($this->receivingCount >= $targetReceivings) {
            return;
        }

        $lowStock = $this->lowStockProducts($ctx);
        if ($lowStock->isEmpty()) {
            return;
        }

        $entityId   = DB::table('entities')->value('id');
        $warehouses = DB::table('warehouses')->pluck('id')->toArray();
        $warehouses = empty($warehouses) ? [$entityId] : $warehouses;
        $pcsUnitId  = DB::table('units')->where('name', 'Pcs')->value('id');
        $dusUnitId  = DB::table('units')->where('name', 'Dus')->value('id');
        $supplierId = DB::table('suppliers')->value('id');

        // Restock a few products per receiving
        $perReceiving = $ctx->scale === 'small' ? 2 : 3;
        $chunks = $lowStock->chunk($perReceiving);

        foreach ($chunks as $chunk) {
            if ($this->receivingCount >= $targetReceivings) {
                break;
            }

            $warehouseId = $warehouses[mt_rand(0, count($warehouses) - 1)];
            $items = [];
            foreach ($chunk as $product) {
                $items[] = $this->buildItem($product, $pcsUnitId, $dusUnitId, $ctx);
            }

            $this->sendReceiving(
                $date, $ctx, $entityId, $warehouseId, $supplierId, $items
            );
            ++$this->receivingCount;
        }
    }

    protected function buildItem($product, int $pcsUnitId, ?int $dusUnitId, DemoContext $ctx): array
    {
        $hasDisc1 = mt_rand(1, 100) <= 30;  // ~30% with first discount
        $hasDisc2 = mt_rand(1, 100) <= 10;  // ~10% with second discount

        $qty   = (int) mt_rand(5, 20);
        $price = (int) mt_rand(50000, 300000);

        // Some products received in purchase unit (Dus) with conversion
        $useDus = $dusUnitId
            && $product->base_unit_id != $dusUnitId
            && mt_rand(0, 4) === 0; // ~20% in Dus

        $unitId = $useDus ? $dusUnitId : $pcsUnitId;

        return [
            'product_id'             => $product->id,
            'quantity'               => $qty,
            'unit_id'                => $unitId,
            'purchase_price'         => $price,
            'discount_percent'       => $hasDisc1 ? (float) mt_rand(5, 15) : 0,
            'second_discount_percent'=> $hasDisc2 ? (float) mt_rand(5, 10) : 0,
            'sort_order'             => 0,
        ];
    }

    protected function sendReceiving(
        Carbon $date, DemoContext $ctx, int $entityId, int $warehouseId,
        int $supplierId, array $items
    ): ?int {
        $ctx->at('08:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));

        $resp = $ctx->post('/warehouse/receiving', [
            'receipt_number'    => 'RCV-' . $date->format('Ymd') . '-' . mt_rand(1000, 9999),
            'supplier_id'       => $supplierId,
            'entity_id'         => $entityId,
            'warehouse_id'      => $warehouseId,
            'received_date'     => $date->format('Y-m-d'),
            'items'             => $items,
            'notes'             => '',
            'no_faktur'         => null,
            'pot_faktur'        => 0,  // MUST be 0 per contract
            'pajak_persen'      => 0,
            'pajak_nominal'     => 0,
            'biaya_lain'        => 0,  // MUST be 0 per contract
        ]);

        $receivingId = $resp['data']['receiving_id'] ?? null;

        if ($receivingId) {
            // Track for payment: use the latest outstanding amount
            $this->unpaidReceivings[] = [
                'receiving_id' => (int) $receivingId,
                'created_at'   => $date->copy(),
            ];
        }

        return $receivingId;
    }

    // ── (d) Supplier payments ──

    protected function processSupplierPayments(Carbon $date, DemoContext $ctx): void
    {
        // Don't pay receivings from the last 10 days of the simulation
        $lastDay = $ctx->scale === 'small'
            ? Carbon::parse('2026-07-10')
            : Carbon::parse('2026-09-24');

        $recentCutoff = $lastDay->copy()->subDays(10);

        foreach ($this->unpaidReceivings as $key => $receiving) {
            $age = $date->copy()->diffInDays($receiving['created_at']);

            // Pay only if 7-30 days old
            if ($age < 7 || $age > 30) {
                continue;
            }

            // Skip if within last 10 days of simulation
            if ($receiving['created_at']->gte($recentCutoff)) {
                continue;
            }

            // Check bank balance (1-1120 BANK BCA): sum(debit - credit)
            $bankBalance = (float) DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'jl.journal_entry_id', '=', 'je.id')
                ->join('chart_of_accounts as coa', 'jl.account_id', '=', 'coa.id')
                ->where('coa.code', '1-1120')
                ->value(
                    DB::raw('COALESCE(SUM(jl.debit - jl.credit), 0)')
                );

            if ($bankBalance <= 0) {
                continue;
            }

            // Get outstanding via API endpoint
            $ctx->at('09:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));
            $osResp = $ctx->get('/warehouse/receivings/' . $receiving['receiving_id'] . '/outstanding');

            $outstanding = (float) ($osResp['data']['outstanding'] ?? 0);
            if ($outstanding <= 0) {
                unset($this->unpaidReceivings[$key]);
                continue;
            }

            $amount = min($outstanding, $bankBalance);

            $ctx->post('/warehouse/supplier-payments', [
                'goods_receiving_id' => $receiving['receiving_id'],
                'amount'             => $amount,
                'paid_at'            => $date->format('Y-m-d'),
                'account_code'       => '1-1120', // BANK BCA
                'notes'              => 'Pembayaran hutang otomatis',
            ]);

            // Remove from unpaid if fully paid
            if ($amount >= $outstanding - 0.01) {
                unset($this->unpaidReceivings[$key]);
            }
        }
    }

    // ── (e) Purchase returns ──

    protected function processPurchaseReturns(Carbon $date, DemoContext $ctx): void
    {
        $target = $ctx->scale === 'small' ? 1 : 4;
        if ($this->returnCount >= $target) {
            return;
        }

        // Only during the first part of the simulation to ensure earlier batches exist
        if ($date->gt('2026-07-15')) {
            return;
        }

        // Find a stock_batch with quantity_remaining that belongs to a receiving
        $batch = DB::table('stock_batches')
            ->where('quantity_remaining', '>', 0)
            ->whereNotNull('receiving_id')
            ->orderBy('id')
            ->first();

        if (!$batch) {
            return;
        }

        $this->returnCount += 1;

        $ctx->at('10:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));

        $returnQty = min(3, (int) $batch->quantity_remaining);

        $ctx->post('/warehouse/retur', [
            'receipt_number' => 'RET-' . $date->format('Ymd') . '-' . mt_rand(100, 999),
            'receiving_id'   => $batch->receiving_id,
            'items'          => [
                [
                    'stock_batch_id' => $batch->id,
                    'quantity'       => $returnQty,
                    'reason'         => 'Barang rusak/kembali ke supplier',
                ],
            ],
            'notes' => 'Retur pembelian - barang rusak',
        ]);
    }

    // ── Helpers ──

    protected function sellableProducts(DemoContext $ctx): \Illuminate\Support\Collection
    {
        return DB::table('products')
            ->where('is_sellable', true)
            ->where('product_type', 'product')
            ->get();
    }

    protected function lowStockProducts(DemoContext $ctx): \Illuminate\Support\Collection
    {
        $products = $this->sellableProducts($ctx);

        return $products->filter(function ($product) {
            $totalRemaining = (float) DB::table('stock_batches')
                ->where('product_id', $product->id)
                ->sum('quantity_remaining');

            $threshold = max((int) ($product->min_stock_threshold ?? 5), 5);

            return $totalRemaining < $threshold;
        });
    }
}
