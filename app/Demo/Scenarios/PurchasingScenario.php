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
 * (a) Opening stock: ONE pass over every sellable non-service product, split
 *     across the first 3 days (by product-index % 3). Does NOT count toward
 *     the restock quota.
 * (b) Restock: later days buy product whose quantity_remaining <
 *     min_stock_threshold or < 5. Target ±30 receivings (large), ±3 (small).
 * (c) Lines: ~30% discount_percent, ~10% second_discount_percent; some in
 *     purchase unit with conversion (only if product has unit_conversions).
 *     pot_faktur=0, biaya_lain=0 always.
 * (d) Track unpaid receivings; pay from 1-1120 (bank) if it covers the amount,
 *     else from 1-1110 (cash) if cash minus 2,000,000 float covers it.
 *     Small scale: 3-5 days, leave last 2 days unpaid.
 *     Large scale: 7-30 days, leave last 10 days unpaid.
 * (e) ±4 purchase returns (±1 small) spread over the whole run, from a random
 *     batch received ≥2 days earlier.
 *
 * purchase_price derives from product price_tier_1 (60-75%).
 * Receipt numbers use per-instance counters to avoid collisions.
 */
class PurchasingScenario implements Scenario
{
    /** @var array<int, array{receiving_id:int, created_at:Carbon}>|array<int,object> */
    protected array $unpaidReceivings = [];

    protected int $returnCount = 0;
    protected int $receivingSeq = 1;
    protected int $returnSeq = 1;

    public function setup(DemoContext $ctx): void
    {
        // One-time opening stock on day 1 already covered in day().
    }

    public function day(Carbon $date, DemoContext $ctx): void
    {
        $this->reopenSessionIfNeeded($ctx);

        // (a) Opening stock — first 3 days, ONE pass over all products split by index % 3
        if ($date->lt('2026-07-04')) {
            $this->openingStock($date, $ctx);
        }

        // (b) Restock — later days, ±30 (large) / ±3 (small)
        if ($date->gte('2026-07-04')) {
            $this->restock($date, $ctx);
        }

        // (d) Supplier payments (bank-first, cash fallback)
        $this->processSupplierPayments($date, $ctx);

        // (e) Purchase returns spread over whole run
        $this->processPurchaseReturns($date, $ctx);
    }

    protected function reopenSessionIfNeeded(DemoContext $ctx): void
    {
        $ctx->as('gudang');
    }

    // ── (a) Opening stock ──

    protected function openingStock(Carbon $date, DemoContext $ctx): void
    {
        $products    = $this->sellableProducts($ctx);
        $totalCount  = $products->count();

        $entityId   = DB::table('entities')->value('id');
        $warehouses = DB::table('warehouses')->pluck('id')->toArray();
        $warehouses = empty($warehouses) ? [$entityId] : $warehouses;

        // ONE pass: partition products across 3 days by index % 3
        $partitioned = [[], [], []];
        foreach ($products as $i => $product) {
            $partitioned[$i % 3][] = $product;
        }

        $dayOffset = (int) \Carbon\Carbon::parse('2026-07-01')->startOfDay()->diffInDays($date->copy()->startOfDay());
        $dayOffset = min($dayOffset, 2);
        $toReceive = $partitioned[$dayOffset];

        if (empty($toReceive)) {
            return;
        }

        $batchSize    = min(5, count($toReceive));
        $chunks       = array_chunk($toReceive, $batchSize);
        $whIdx        = 0;

        foreach ($chunks as $chunk) {
            $warehouseId = $warehouses[$whIdx % count($warehouses)];
            ++$whIdx;

            $items = [];
            $sort  = 0;
            foreach ($chunk as $product) {
                $items[] = $this->buildItem($product, $ctx, true); // opening: full bands
                $sort++;
            }

            $this->sendReceiving($date, $ctx, $warehouseId, $items);
        }
    }

    // ── (b) Restock ──

    protected function restock(Carbon $date, DemoContext $ctx): void
    {
        // Skip Sundays
        if ($date->isSunday()) {
            return;
        }

        $lowStock = $this->lowStockProducts($ctx);
        if ($lowStock->isEmpty()) {
            return;
        }

        // Sort by quantity_remaining ascending (lowest stock first)
        $lowStock = $lowStock->sortBy(function ($product) {
            return (float) DB::table('stock_batches')
                ->where('product_id', $product->id)
                ->sum('quantity_remaining');
        })->values();

        if ($lowStock->isEmpty()) {
            return;
        }

        // Take AT MOST 6 lowest stock products for ONE receiving
        $productsToReceive = $lowStock->take(6)->all();

        $warehouses = DB::table('warehouses')->pluck('id')->toArray();
        $warehouses = empty($warehouses) ? [DB::table('entities')->value('id')] : $warehouses;
        $warehouseId = $warehouses[mt_rand(0, count($warehouses) - 1)];

        $items = [];
        foreach ($productsToReceive as $product) {
            $items[] = $this->buildItem($product, $ctx, false); // restock: half bands
        }

        if (!empty($items)) {
            $this->sendReceiving($date, $ctx, $warehouseId, $items);
        }
    }

    protected function buildItem($product, DemoContext $ctx, bool $isOpening = true): array
    {
        $hasDisc1 = mt_rand(1, 100) <= 30;  // ~30% with first discount
        $hasDisc2 = mt_rand(1, 100) <= 10;  // ~10% with second discount

        // purchase_price per BASE unit derives from product's price_tier_1 (60-75%)
        $tier1 = (float) ($product->price_tier_1 ?? 0);
        $pricePerBase = max(1, (int) ($tier1 * (mt_rand(60, 75) / 100)));

        $baseUnitId = (int) $product->base_unit_id;

        // Quantity by price band (base units): >200k→5–15, 50k–200k→15–40, <50k→30–80; restock half.
        if ($tier1 > 200000) {
            $baseQty = $isOpening ? mt_rand(5, 15) : mt_rand(3, 8);
        } elseif ($tier1 >= 50000) {
            $baseQty = $isOpening ? mt_rand(15, 40) : mt_rand(8, 20);
        } else {
            $baseQty = $isOpening ? mt_rand(30, 80) : mt_rand(15, 40);
        }

        // Use purchase unit only ~30% of the time when a conversion exists.
        $unitId = $baseUnitId;
        $factor = 1.0;
        $convUnitId = $this->conversionUnit($product);
        if ($convUnitId !== null && mt_rand(1, 100) <= 30) {
            $unitId = $convUnitId;
            $factor = $this->conversionFactor($product, $unitId);
        }

        if ($unitId === $baseUnitId) {
            $qty   = $baseQty;
            $price = $pricePerBase;
        } else {
            // Receiving interprets purchase_price as price PER PURCHASE UNIT
            // and quantity in that unit (see UnitConversionService::factorToBase:
            // baseQty = qty * factor; unit_cost per base = net / baseQty).
            // So: price per unit = base price × f, qty = ceil(baseQty / f).
            $qty   = max(1, (int) ceil($baseQty / $factor));
            $price = (int) round($pricePerBase * $factor);
        }

        return [
            'product_id'              => $product->id,
            'quantity'              => $qty,
            'unit_id'               => $unitId,
            'purchase_price'        => $price,
            'discount_percent'      => $hasDisc1 ? mt_rand(5, 15) : 0,
            'second_discount_percent' => $hasDisc2 ? mt_rand(5, 10) : 0,
            'sort_order'            => 0,
        ];
    }

    /**
     * Return a non-base purchase unit id for this product, or null.
     * Read-only query on product_unit_conversions (product-specific rules).
     */
    protected function conversionUnit($product): ?int
    {
        $conv = DB::table('product_unit_conversions')
            ->where('product_id', $product->id)
            ->where('from_unit_id', '!=', $product->base_unit_id)
            ->first();

        return $conv && $conv->from_unit_id ? (int) $conv->from_unit_id : null;
    }

    /**
     * Get the conversion factor (base units per 1 purchase unit) using
     * UnitConversionService, confirming the service's resolution logic.
     */
    protected function conversionFactor($product, int $unitId): float
    {
        /** @var \App\Services\UnitConversionService $ucs */
        $ucs = app(\App\Services\UnitConversionService::class);
        $productModel = \App\Models\Product::find($product->id);

        return $ucs->factorToBase($productModel, $unitId);
    }

    protected function sendReceiving(
        Carbon $date, DemoContext $ctx, int $warehouseId, array $items
    ): ?int {
        $supplierId = $ctx->idCount('suppliers') > 0
            ? $ctx->randomId('suppliers')
            : DB::table('suppliers')->value('id');

        $entityId = DB::table('warehouses')
            ->where('id', $warehouseId)
            ->value('entity_id');

        $ctx->at('08:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));

        $receiptNumber = 'GR-DEMO-' . str_pad((string) $this->receivingSeq, 4, '0', STR_PAD_LEFT);
        $this->receivingSeq++;

        $resp = $ctx->post('/warehouse/receiving', [
            'receipt_number'    => $receiptNumber,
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
        $ctx->as('gudang');

        // Payment window per scale:
        // Small (07-01 to 07-10): pay 3-5 days after receiving, leave last 2 days unpaid
        // Large (07-01 to 09-24): pay 7-30 days after receiving, leave last 10 days unpaid
        $isSmall = $ctx->scale === 'small';
        $lastDay = $isSmall
            ? Carbon::parse('2026-07-10')
            : Carbon::parse('2026-09-24');

        $recentCutoff = $lastDay->copy()->subDays($isSmall ? 2 : 10);
        $minAge = $isSmall ? 3 : 7;
        $maxAge = $isSmall ? 5 : 30;

        foreach ($this->unpaidReceivings as $key => $receiving) {
            // Fix: earlier->diffInDays(later) gives positive age (Carbon 3.11 is signed)
            $age = (int) $receiving['created_at']->diffInDays($date);

            if ($age < $minAge || $age > $maxAge) {
                continue;
            }

            // Skip if within last N days of simulation
            if ($receiving['created_at']->gte($recentCutoff)) {
                continue;
            }

            $ctx->at('09:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));
            $osResp = $ctx->get('/warehouse/receivings/' . $receiving['receiving_id'] . '/outstanding');

            $outstanding = (float) ($osResp['data']['outstanding'] ?? 0);
            if ($outstanding <= 0) {
                unset($this->unpaidReceivings[$key]);
                continue;
            }

            // Pay from 1-1120 (bank) if it covers the amount, else from
            // 1-1110 (cash) if cash minus 2,000,000 float covers it, else skip.
            $accountCode = null;
            $amount = $outstanding;

            if ($this->ledgerBalance('1-1120') >= $outstanding) {
                $accountCode = '1-1120'; // BANK BCA
            } elseif ($this->ledgerBalance('1-1110') - 2_000_000 >= $outstanding) {
                $accountCode = '1-1110'; // KAS KECIL (keep 2M float)
            } else {
                continue;
            }

            $ctx->at('09:' . str_pad((string) mt_rand(10, 30), 2, '0', STR_PAD_LEFT));

            $ctx->post('/warehouse/supplier-payments', [
                'goods_receiving_id' => $receiving['receiving_id'],
                'amount'             => $amount,
                'paid_at'            => $date->format('Y-m-d'),
                'account_code'       => $accountCode,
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

        // Spread returns over the whole run, not just first 15 days
        // Small scale: ~20% chance (1 return needed in ~7 eligible days)
        // Large scale: ~5% chance (4 returns needed in ~84 eligible days)
        $chance = ($ctx->scale === 'small') ? 20 : 5;
        if ($date->lt('2026-07-04')) {
            return;
        }

        if (mt_rand(1, 100) > $chance) {
            return;
        }

        // Find a RANDOM eligible batch received at least 2 days earlier whose
        // receiving still has outstanding > the return value. A return posted
        // after full payment would push 2-1101 into debit (supplier credit),
        // so skip fully-paid receivings.
        // Select sb.* only — `select *` with the join would overwrite `id`
        // with gr.id, so stock_batch_id would be wrong (419 "tidak ada di bon").
        $candidates = DB::table('stock_batches as sb')
            ->join('goods_receivings as gr', 'sb.receiving_id', '=', 'gr.id')
            ->where('sb.quantity_remaining', '>', 0)
            ->where('gr.received_date', '<', $date->copy()->subDays(2)->toDateString())
            ->select('sb.*')
            ->inRandomOrder()
            ->limit(10)
            ->get();

        $batch = null;
        $returnQty = 0;

        foreach ($candidates as $candidate) {
            $qty = min(3, (int) $candidate->quantity_remaining);
            $osResp = $ctx->get('/warehouse/receivings/' . $candidate->receiving_id . '/outstanding');
            $outstanding = (float) ($osResp['data']['outstanding'] ?? 0);

            if ($outstanding > $qty * (float) $candidate->unit_cost) {
                $batch = $candidate;
                $returnQty = $qty;
                break;
            }
        }

        if (!$batch) {
            return;
        }

        $this->returnCount++;

        $ctx->as('gudang');
        $ctx->at('10:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));

        $returnNumber = 'RT-DEMO-' . str_pad((string) $this->returnSeq, 3, '0', STR_PAD_LEFT);
        $this->returnSeq++;

        $ctx->post('/warehouse/retur', [
            'receipt_number' => $returnNumber,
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

    /**
     * Read-only ledger balance for a cash/bank account: Σ(debit − credit).
     */
    protected function ledgerBalance(string $code): float
    {
        return (float) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'jl.journal_entry_id', '=', 'je.id')
            ->join('chart_of_accounts as coa', 'jl.account_id', '=', 'coa.id')
            ->where('coa.code', $code)
            ->value(
                DB::raw('COALESCE(SUM(jl.debit - jl.credit), 0)')
            );
    }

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
        })->values();
    }
}
