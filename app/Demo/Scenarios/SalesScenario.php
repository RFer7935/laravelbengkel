<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Scenario: Sales (POS sales, voids, sale returns).
 *
 * Creates ~300 sales (large) or ~10-20 (small), with ~35% service sales.
 * - Cash sales: ~70%
 * - Bank transfer: ~30% (debit)
 * - Tax modes: 70% exclude, 20% include, 10% none
 * - ~60% walk-in, ~40% registered customers
 * - ~1% same-day voids (deterministic: 50th, 150th, 250th sale on large scale)
 * - ~10 sale returns total (small: 1) for sales 1-10 days earlier
 */
class SalesScenario implements Scenario
{
    /** @var array<int, array{sale_id:int, date:Carbon, has_service:bool}> */
    protected array $sales = [];

    /** @var int total count of sales created */
    protected int $totalSalesCount = 0;

    /** @var int total count of returns processed */
    protected int $returnCount = 0;

    /** @var array<int> sale IDs that have already been returned */
    protected array $returnedSaleIds = [];

    public function setup(DemoContext $ctx): void
    {
        // Master data created by MasterDataScenario
        // C10: Set void PIN for demo super_admin (only if null, avoid overwriting existing)
        $superAdmin = User::where('username', 'admin_bengkel')->first();
        if ($superAdmin && is_null($superAdmin->void_pin)) {
            $superAdmin->void_pin = Hash::make('1234');
            $superAdmin->save();
        }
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

        // Process returns: 15% chance per day, pick one eligible sale to return
        // Total returns: large=10, small=1
        $this->processReturns($date, $ctx);
    }

    /**
     * Create a single sale.
     */
    protected function createSale(Carbon $date, DemoContext $ctx): void
    {
        $ctx->as('kasir');
        $this->totalSalesCount++;

        // Deterministic voids on large scale: 50th, 150th, 250th sale
        $isVoidCandidate = $ctx->scale === 'large' && in_array($this->totalSalesCount, [50, 150, 250]);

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
                    $hasService = false;
                    $serviceFee = 0;
                }
            } else {
                $hasService = false;
            }
        }

        $taxMode = $this->pickTaxMode();
        $paymentMethod = mt_rand(1, 100) <= 70 ? 'cash' : 'debit';
        $customerId = mt_rand(1, 100) <= 40 && $ctx->idCount('customers') > 0
            ? $ctx->randomId('customers') : null;

        $payload = [
            'items'          => $items,
            'tax_mode'       => $taxMode,
            'payment_method' => $paymentMethod,
            'mode'           => $hasService ? 'install' : 'purchase',
            'service_fee'    => $serviceFee,
            'service_name'   => $hasService ? $this->lastServiceName : null,
            'mechanic_id'    => $mechanicId,
            'plate_number'   => $hasService ? $this->plateNumber() : null,
            'motorcycle_type'=> $hasService ? $this->motorcycleTypes() : null,
            'customer_id'    => $customerId,
            'notes'          => null,
        ];

        if ($paymentMethod === 'cash') {
            $payload['cash_received'] = $this->estimateCashReceived($items, $customerId, $serviceFee, $taxMode);
        }

        $hour = mt_rand(9, 16);
        $minute = mt_rand(0, 59);
        $ctx->at(sprintf('%02d:%02d', $hour, $minute));

        $resp = $ctx->post('/sales', $payload);
        $saleId = (int) ($resp['data']['id'] ?? $resp['id'] ?? 0);
        if (!$saleId) {
            throw new \RuntimeException("SalesScenario: POST /api/sales failed — no sale ID. Response: " . json_encode($resp));
        }

        // Complete install-mode sales immediately (journal needed for void/return)
        if ($hasService) {
            $ctx->as('kasir');
            $ctx->at(sprintf('%02d:%02d', mt_rand(9, 16), mt_rand(0, 59)));
            $ctx->put('/sales/' . $saleId . '/status', ['status' => 'completed']);
        }

        $this->sales[] = [
            'sale_id'   => $saleId,
            'date'      => $date->copy(),
            'has_service'=> $hasService,
        ];

        // Deterministic void: 50th, 150th, 250th sale (same day, only if not already returned)
        if ($isVoidCandidate && !in_array($saleId, $this->returnedSaleIds)) {
            $ctx->as('kasir');
            $ctx->at(sprintf('%02d:%02d', mt_rand(11, 17), mt_rand(0, 59)));
            $ctx->post('/sales/' . $saleId . '/void', [
                'reason' => 'Pembatalan transaksi demo',
                'pin'    => '1234',
            ]);
        }
    }

    /**
     * Process returns: 15% daily chance, total limit (large=10, small=1).
     */
    protected function processReturns(Carbon $date, DemoContext $ctx): void
    {
        $target = $ctx->scale === 'small' ? 1 : 10;
        if ($this->returnCount >= $target) {
            return;
        }

        // 15% chance per day
        if (mt_rand(1, 100) > 15) {
            return;
        }

        // Find an eligible sale from 1-10 days ago that hasn't been returned yet
        $eligibleSales = [];
        foreach ($this->sales as $sale) {
            $age = $sale['date']->diffInDays($date);
            if ($age >= 1 && $age <= 10 && !in_array($sale['sale_id'], $this->returnedSaleIds)) {
                $eligibleSales[] = $sale;
            }
        }

        if (empty($eligibleSales)) {
            return;
        }

        // Pick a random eligible sale
        $sale = $eligibleSales[array_rand($eligibleSales)];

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
            return;
        }

        $ctx->at(sprintf('%02d:%02d', mt_rand(10, 17), mt_rand(0, 59)));

        $ctx->post('/returns', [
            'sale_id' => $sale['sale_id'],
            'returns' => [['sale_item_id' => $returnableItem['id'], 'quantity' => 1.0]],
            'reason'  => 'Retur demo - barang cacat',
        ]);

        $this->returnCount++;
        $this->returnedSaleIds[] = $sale['sale_id'];
    }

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

    /** @var string|null last picked service name */
    protected ?string $lastServiceName = null;

    /**
     * Pick a service_fee from a random service product in the catalog.
     * service_fee = service product's price_tier_1 (matches catalog price).
     */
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
        return (int) round((float) ($service->price_tier_1 ?? 0));
    }

    /**
     * Pick a mechanic with commission_percent > 0 (active only).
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

    protected function plateNumber(): string
    {
        return 'B ' . mt_rand(1000, 9999) . ' ' . strtoupper(chr(mt_rand(65, 75)) . chr(mt_rand(65, 75)));
    }

    protected function motorcycleTypes(): string
    {
        $types = ['Honda Beat', 'Yamaha NMAX', 'Honda PCX', 'Yamaha Aerox', 'Suzuki Address', 'Honda Vario'];
        return $types[mt_rand(0, count($types) - 1)];
    }

    protected function pickTaxMode(): string
    {
        $roll = mt_rand(1, 100);
        return $roll <= 70 ? 'exclude' : ($roll <= 90 ? 'include' : 'none');
    }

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
            $grandTotal *= 1.11;
        }
        $grandTotal += $serviceFee;

        return (int) (ceil($grandTotal / 10000) * 10000);
    }
}