<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Scenario: Sales (POS sales, voids, sale returns).
 *
 * Creates ~300 sales (large) or ~10-20 (small), with ~35% service sales.
 * - Cash sales: ~70%
 * - Bank transfer: ~30% (debit)
 * - Tax modes: 70% exclude, 20% include, 10% none
 * - ~60% walk-in, ~40% registered customers
 * - ~1% same-day voids
 * - ~10 sale returns for sales 1-10 days earlier
 */
class SalesScenario implements Scenario
{
    /** @var array<int, array{sale_id:int, date:Carbon, has_service:bool, payment_method:string}> */
    protected array $sales = [];

    /** @var int count of voids processed today */
    protected int $voidsToday = 0;

    public function setup(DemoContext $ctx): void
    {
        // Master data (products, customers, employees, services) created by MasterDataScenario
    }

    public function day(Carbon $date, DemoContext $ctx): void
    {
        $isSunday = $date->dayOfWeek === Carbon::SUNDAY;
        $isSmall = $ctx->scale === 'small';

        // Sale count per day
        if ($isSmall) {
            $count = $isSunday ? 1 : mt_rand(1, 2);
        } else {
            $count = $isSunday ? mt_rand(1, 2) : mt_rand(2, 6);
        }

        for ($i = 0; $i < $count; $i++) {
            $this->createSale($date, $ctx);
        }

        // Process voids: ~1% of today's sales
        $this->processVoids($date, $ctx);

        // Process returns: for sales 1-10 days earlier
        $this->processReturns($date, $ctx);
    }

    /**
     * Create a single sale.
     */
    protected function createSale(Carbon $date, DemoContext $ctx): void
    {
        $ctx->as('kasir');

        // Pick 1-4 products with available stock
        $products = $this->pickProductsWithStock(mt_rand(1, 4));
        if (empty($products)) {
            return;
        }

        $items = [];
        foreach ($products as $p) {
            $items[] = ['product_id' => $p['id'], 'quantity' => $p['quantity']];
        }

        // ~35% get a service component
        $hasService = mt_rand(1, 100) <= 35;
        $serviceFee = 0;
        $mechanicId = null;

        if ($hasService && $ctx->idCount('services') > 0) {
            $serviceId = $ctx->randomId('services');
            $items[] = ['product_id' => $serviceId, 'quantity' => 1];

            $serviceFee = (int) (mt_rand(40, 300) * 500); // 20k-150k

            $mechanicId = $ctx->idCount('employees') > 0 ? $ctx->randomId('employees') : null;
        }

        // Tax mode distribution: 70% exclude, 20% include, 10% none
        $roll = mt_rand(1, 100);
        $taxMode = $roll <= 70 ? 'exclude' : ($roll <= 90 ? 'include' : 'none');

        // Payment: 70% cash, 30% debit (qris rejected per contract)
        $paymentMethod = mt_rand(1, 100) <= 70 ? 'cash' : 'debit';

        // Customer: ~40% registered, ~60% walk-in
        $customerId = mt_rand(1, 100) <= 40 && $ctx->idCount('customers') > 0
            ? $ctx->randomId('customers') : null;

        $serviceNames = ['Service Ganti Oli', 'Service Ganti Busi', 'Service Rutin', 'Tune Up', 'Servis Ringkas', 'Pemasangan Aksesoris'];
        $motorTypes = ['Honda Beat', 'Yamaha NMAX', 'Honda PCX', 'Yamaha Aerox', 'Suzuki Address', 'Honda Vario'];

        $payload = [
            'items'            => $items,
            'tax_mode'         => $taxMode,
            'payment_method'   => $paymentMethod,
            'mode'             => $hasService ? 'install' : 'purchase',
            'service_fee'      => $serviceFee,
            'service_name'     => $hasService ? $serviceNames[mt_rand(0, count($serviceNames) - 1)] : null,
            'mechanic_id'      => $mechanicId,
            'plate_number'     => $hasService ? 'B ' . mt_rand(1000, 9999) . ' ' . strtoupper(chr(mt_rand(65, 75)) . chr(mt_rand(65, 75))) : null,
            'motorcycle_type'  => $hasService ? $motorTypes[mt_rand(0, count($motorTypes) - 1)] : null,
            'customer_id'      => $customerId,
            'notes'            => null,
        ];

        // Estimate cash_received for cash payments (cash received must be >= grand_total mentally)
        if ($paymentMethod === 'cash') {
            $payload['cash_received'] = $this->estimateCashReceived($items, $customerId, $serviceFee, $taxMode);
        }

        // Random time between 09:00-17:00
        $hour = mt_rand(9, 16);
        $minute = mt_rand(0, 59);
        $ctx->at(sprintf('%02d:%02d', $hour, $minute));

        $resp = $ctx->post('/sales', $payload);

        $saleId = (int) ($resp['data']['id'] ?? $resp['id'] ?? 0);
        if (!$saleId) {
            throw new \RuntimeException("SalesScenario: POST /api/sales failed — no sale ID. Response: " . json_encode($resp));
        }

        // If install mode sale, complete it immediately (so it gets a journal and can be voided/returned)
        if ($hasService) {
            $ctx->as('kasir');
            $ctx->at(sprintf('%02d:%02d', mt_rand(9, 16), mt_rand(0, 59)));
            $ctx->put('/sales/' . $saleId . '/status', ['status' => 'completed']);
        }

        // Track for voids and returns
        $this->sales[] = [
            'sale_id'         => $saleId,
            'date'            => $date->copy(),
            'has_service'     => $hasService,
            'payment_method'  => $paymentMethod,
        ];
    }

    /**
     * Process voids: ~1% of today's sales voided same day.
     */
    protected function processVoids(Carbon $date, DemoContext $ctx): void
    {
        $todaySales = [];
        foreach ($this->sales as $s) {
            if ($s['date']->format('Y-m-d') === $date->format('Y-m-d')) {
                $todaySales[] = $s;
            }
        }

        $toVoid = (int) floor(count($todaySales) * 0.01);
        if ($toVoid < 1) {
            $toVoid = 1;
        }

        // Fisher-Yates shuffle using mt_rand
        for ($i = count($todaySales) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            $temp = $todaySales[$i];
            $todaySales[$i] = $todaySales[$j];
            $todaySales[$j] = $temp;
        }
        $todaySales = array_slice($todaySales, 0, $toVoid);

        foreach ($todaySales as $sale) {
            $ctx->as('kasir');
            $ctx->at(sprintf('%02d:%02d', mt_rand(10, 17), mt_rand(0, 59)));
            $ctx->post('/sales/' . $sale['sale_id'] . '/void', [
                'reason' => 'Pembatalan transaksi demo',
            ]);
        }

        $this->voidsToday = $toVoid;
    }

    /**
     * Process returns: for sales 1-10 days earlier, ~1 unit returned.
     */
    protected function processReturns(Carbon $date, DemoContext $ctx): void
    {
        $target = $ctx->scale === 'small' ? 1 : 10;
        $processedToday = 0;

        $eligibleSales = [];
        foreach ($this->sales as $s) {
            $age = $s['date']->diffInDays($date);
            if ($age >= 1 && $age <= 10) {
                $eligibleSales[] = $s;
            }
        }

        foreach ($eligibleSales as $sale) {
            if ($processedToday >= $target) {
                break;
            }

            // ~50% chance to process a return for each eligible sale
            if (mt_rand(1, 100) > 50) {
                continue;
            }

            // Get returnable items
            $ctx->as('kasir');
            $resp = $ctx->get('/sales/' . $sale['sale_id'] . '/return');
            $items = $resp['items'] ?? [];

            // Find first item with remain_returnable > 0 (skip service items)
            $returnableItem = null;
            foreach ($items as $item) {
                if (isset($item['remain_returnable']) && $item['remain_returnable'] > 0 && (!isset($item['product']['product_type']) || $item['product']['product_type'] !== 'service')) {
                    $returnableItem = $item;
                    break;
                }
            }

            if (!$returnableItem) {
                continue;
            }

            $ctx->at(sprintf('%02d:%02d', mt_rand(10, 17), mt_rand(0, 59)));

            $ctx->post('/returns', [
                'sale_id' => $sale['sale_id'],
                'returns' => [
                    [
                        'sale_item_id' => $returnableItem['id'],
                        'quantity'     => 1.0,
                    ],
                ],
                'reason' => 'Retur demo - barang cacat',
            ]);

            $processedToday++;
        }
    }

    /**
     * Pick products that have available stock.
     */
    protected function pickProductsWithStock(int $count): array
    {
        $withStock = DB::table('products as p')
            ->join('stock_batches as sb', 'p.id', '=', 'sb.product_id')
            ->where('p.product_type', 'product')
            ->where('p.is_sellable', true)
            ->where('sb.quantity_remaining', '>', 0)
            ->select('p.id', DB::raw('SUM(sb.quantity_remaining) as available'))
            ->groupBy('p.id')
            ->distinct()
            ->get();

        if ($withStock->isEmpty()) {
            return [];
        }

        $ids = $withStock->pluck('id')->toArray();
        
        // Fisher-Yates shuffle using mt_rand for deterministic behavior
        for ($i = count($ids) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            $temp = $ids[$i];
            $ids[$i] = $ids[$j];
            $ids[$j] = $temp;
        }
        
        $ids = array_slice($ids, 0, $count);

        $result = [];
        foreach ($ids as $id) {
            $available = (float) DB::table('stock_batches')
                ->where('product_id', $id)
                ->where('quantity_remaining', '>', 0)
                ->sum('quantity_remaining');

            $qty = min(mt_rand(1, 3), (int) floor($available));
            if ($qty > 0) {
                $result[] = ['id' => (int) $id, 'quantity' => $qty];
            }
        }

        return $result;
    }

    /**
     * Estimate cash_received for cash sales.
     */
    protected function estimateCashReceived(array $items, ?int $customerId, int $serviceFee, string $taxMode): int
    {
        $customerTier = 1;
        if ($customerId) {
            $tier = DB::table('customers')->where('id', $customerId)->value('price_tier');
            $customerTier = $tier ? (int) $tier : 1;
        }

        $subtotal = 0;
        foreach ($items as $item) {
            $product = DB::table('products')->where('id', $item['product_id'])->first();
            if ($product) {
                $priceField = 'price_tier_' . $customerTier;
                $price = $product->$priceField ?? 0;
                $subtotal += (float) $price * $item['quantity'];
            }
        }

        $grandTotal = $subtotal;
        if ($taxMode === 'exclude') {
            $grandTotal *= 1.11; // 11% tax rate
        }
        $grandTotal += $serviceFee;

        // Round up to nearest 10,000
        return (int) (ceil($grandTotal / 10000) * 10000);
    }
}