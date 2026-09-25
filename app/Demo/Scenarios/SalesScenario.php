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

        // Process voids: ~1% per sale probability (not per day minimum)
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

        // ~35% get a service component (service_fee only — no service product line)
        $hasService = mt_rand(1, 100) <= 35;
        $serviceFee = 0;
        $mechanicId = null;

        if ($hasService) {
            $serviceFee = $this->pickServiceFee($ctx);

            if ($serviceFee > 0) {
                $mechanicId = $this->pickMechanicWithCommission();
                if ($mechanicId === null) {
                    // No mechanic with commission: downgrade to purchase mode
                    $hasService = false;
                    $serviceFee = 0;
                }
            } else {
                $hasService = false;
            }
        }

        // Tax mode distribution: 70% exclude, 20% include, 10% none
        $roll = mt_rand(1, 100);
        $taxMode = $roll <= 70 ? 'exclude' : ($roll <= 90 ? 'include' : 'none');

        // Payment: 70% cash, 30% debit (qris rejected per contract)
        $paymentMethod = mt_rand(1, 100) <= 70 ? 'cash' : 'debit';

        // Customer: ~40% registered, ~60% walk-in
        $customerId = mt_rand(1, 100) <= 40 && $ctx->idCount('customers') > 0
            ? $ctx->randomId('customers') : null;

        $payload = [
            'items'            => $items,
            'tax_mode'         => $taxMode,
            'payment_method'   => $paymentMethod,
            'mode'             => $hasService ? 'install' : 'purchase',
            'service_fee'      => $serviceFee,
            'service_name'     => $hasService ? $this->lastServiceName : null,
            'mechanic_id'      => $mechanicId,
            'plate_number'     => $hasService ? $this->plateNumber() : null,
            'motorcycle_type'  => $hasService ? $this->motorcycleTypes() : null,
            'customer_id'      => $customerId,
            'notes'            => null,
        ];

        // Estimate cash_received for cash payments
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

        // If install mode sale, complete it immediately (journal posted, enables void/return)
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

        // Same-day void with 1% probability per sale
        if (mt_rand(1, 100) <= 1) {
            $ctx->as('kasir');
            $ctx->at(sprintf('%02d:%02d', mt_rand(11, 17), mt_rand(0, 59)));
            $ctx->post('/sales/' . $saleId . '/void', [
                'reason' => 'Pembatalan transaksi demo',
            ]);
        }
    }

    /**
     * Old void method kept for compatibility — now uses per-sale probability.
     * Actual voiding is done in createSale() with 1% probability.
     */
    protected function processVoids(Carbon $date, DemoContext $ctx): void
    {
        // Voiding is now done inline in createSale() with 1% per-sale probability.
        // This ensures ~1% of ALL sales over the run are voided (not 1/day minimum).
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

            // Find first item with remain_returnable > 0
            $returnableItem = null;
            foreach ($items as $item) {
                if (isset($item['remain_returnable']) && $item['remain_returnable'] > 0) {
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
     * Pick a service_fee from a random service product in the catalog.
     * service_fee is set to the service product's price_tier_1.
     */
    protected ?string $lastServiceName = null;

    protected function pickServiceFee(DemoContext $ctx): int
    {
        if ($ctx->idCount('services') === 0) {
            return 0;
        }

        $serviceId = $ctx->randomId('services');
        $service = DB::table('products')->where('id', $serviceId)->first();

        if (!$service) {
            return 0;
        }

        $this->lastServiceName = $service->name;
        // Use the catalog price_tier_1 as service_fee (matches catalog price)
        return (int) round((float) ($service->price_tier_1 ?? 0));
    }

    /**
     * Pick a mechanic with commission_percent > 0.
     */
    protected function pickMechanicWithCommission(): ?int
    {
        $mechanic = DB::table('employees')
            ->where('commission_percent', '>', 0)
            ->where('is_active', true)
            ->inRandomOrder()
            ->limit(1)
            ->first();

        return $mechanic ? (int) $mechanic->id : null;
    }

    /**
     * Generate a random motorcycle plate number.
     */
    protected function plateNumber(): string
    {
        return 'B ' . mt_rand(1000, 9999) . ' ' . strtoupper(chr(mt_rand(65, 75)) . chr(mt_rand(65, 75)));
    }

    /**
     * Pick a random motorcycle type.
     */
    protected function motorcycleTypes(): string
    {
        $types = ['Honda Beat', 'Yamaha NMAX', 'Honda PCX', 'Yamaha Aerox', 'Suzuki Address', 'Honda Vario'];
        return $types[mt_rand(0, count($types) - 1)];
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