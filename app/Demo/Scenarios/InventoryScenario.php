<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Scenario: Inventory (stock opnames, moves, adjustments).
 *
 * - Stock opnames: 2 for large (2026-08-15, 2026-09-20), 1 for small (2026-07-08)
 *   Each with ~6 lines, at least 1 surplus and 1 shortage.
 * - Stock moves: ±8 (large), 1 (small) between warehouses.
 * - Stock adjustments: ±3 (large), 1 (small) for damaged goods.
 */
class InventoryScenario implements Scenario
{
    protected int $moveCount = 0;
    protected int $adjustCount = 0;
    /** @var array<string, bool> */
    protected array $opnameDatesDone = [];

    public function setup(DemoContext $ctx): void
    {
        // No setup needed - master data and purchases already created stock
    }

    public function day(Carbon $date, DemoContext $ctx): void
    {
        $this->reopenSessionIfNeeded($ctx);

        // Stock opnames on specific dates
        $this->processOpnames($date, $ctx);

        // Stock moves between warehouses (spread across run)
        $this->processStockMove($date, $ctx);

        // Stock adjustments for damaged goods (spread across run)
        $this->processStockAdjust($date, $ctx);
    }

    protected function reopenSessionIfNeeded(DemoContext $ctx): void
    {
        $ctx->as('gudang');
    }

    /**
     * Process stock opnames on specific dates.
     */
    protected function processOpnames(Carbon $date, DemoContext $ctx): void
    {
        $isSmall = $ctx->scale === 'small';
        $opnameDates = $isSmall ? ['2026-07-08'] : ['2026-08-15', '2026-09-20'];

        if (!in_array($date->format('Y-m-d'), $opnameDates)) {
            return;
        }

        // Skip if already processed for this date
        $dateKey = $date->format('Y-m-d');
        if (isset($this->opnameDatesDone[$dateKey])) {
            return;
        }

        $warehouses = DB::table('warehouses')->pluck('id')->toArray();
        if (empty($warehouses)) {
            return;
        }

        $warehouseId = $warehouses[array_rand($warehouses)];
        $entityId = DB::table('warehouses')->where('id', $warehouseId)->value('entity_id');

        // Ask for exactly 6 adjustment lines
        $products = $this->productsWithStockInWarehouse($warehouseId, 6);
        if (empty($products)) {
            return;
        }

        $adjustments = [];
        for ($i = 0; $i < count($products); $i++) {
            $prod = $products[$i];
            $currentStock = (float) $prod->available;
            if ($currentStock < 0.0001) {
                continue;
            }

            // Ensure at least one surplus and one shortage
            if ($i === 0) {
                // First: surplus
                $newStock = $currentStock + mt_rand(1, 3);
            } elseif ($i === 1) {
                // Second: shortage (damaged/lost)
                $reduce = min(2, (int) $currentStock);
                $newStock = $currentStock - $reduce;
            } else {
                // Remaining: random
                if (mt_rand(1, 100) <= 60) {
                    $newStock = $currentStock + mt_rand(1, 2);
                } else {
                    $reduce = min(2, (int) $currentStock);
                    $newStock = $currentStock - $reduce;
                }
            }

            // Skip if no actual change
            if (abs($newStock - $currentStock) < 0.0001) {
                continue;
            }

            $adjustments[] = [
                'product_id'   => $prod->id,
                'actual_stock' => (float) $newStock,
                'entity_id'    => $entityId,
                'notes'        => $newStock > $currentStock ? 'Opname surplus' : 'Opname shortage (kasus/dus)',
            ];
        }

        // Ensure at least one surplus and one shortage line
        $hasSurplus = collect($adjustments)->contains(fn($a) => $a['actual_stock'] > DB::table('stock_batches')->where('product_id', $a['product_id'])->where('warehouse_id', $warehouseId)->sum('quantity_remaining'));
        $hasShortage = collect($adjustments)->contains(fn($a) => $a['actual_stock'] < DB::table('stock_batches')->where('product_id', $a['product_id'])->where('warehouse_id', $warehouseId)->sum('quantity_remaining'));

        if (!$hasSurplus && count($adjustments) > 0) {
            // Force first adjustment to be surplus
            $adjustments[0]['actual_stock'] += 1;
        }
        if (!$hasShortage && count($adjustments) > 1) {
            // Force second adjustment to be shortage
            $prod = $products[1] ?? null;
            if ($prod) {
                $current = (float) DB::table('stock_batches')->where('product_id', $prod->id)->sum('quantity_remaining');
                $adjustments[1]['actual_stock'] = max(0, $current - 1);
            }
        }

        if (empty($adjustments)) {
            return;
        }

        $time = sprintf('%02d:%02d', mt_rand(8, 15), mt_rand(0, 59));
        $ctx->at($time);

        $ctx->post('/warehouse/stock-opname', [
            'warehouse_id' => $warehouseId,
            'entity_id'    => $entityId,
            'notes'        => 'Opname fisik demo - ' . $date->format('Y-m-d'),
            'adjustments'  => $adjustments,
        ]);

        $this->opnameDatesDone[$dateKey] = true;
    }

    /**
     * Process stock moves (transfers) between warehouses.
     */
    protected function processStockMove(Carbon $date, DemoContext $ctx): void
    {
        $target = $ctx->scale === 'small' ? 1 : 8;
        if ($this->moveCount >= $target) {
            return;
        }

        // ~10% chance per day for large (spread), ~15% for small
        $prob = $ctx->scale === 'small' ? 15 : 10;
        if (mt_rand(1, 100) > $prob) {
            return;
        }

        // Pick a warehouse pair
        $warehouses = DB::table('warehouses')->pluck('id')->toArray();
        if (count($warehouses) < 2) {
            return;
        }

        $fromWh = $warehouses[array_rand($warehouses)];
        $toWh = $warehouses[array_rand($warehouses)];
        if ($fromWh === $toWh) {
            $toWh = $warehouses[array_rand($warehouses) === 0 ? 1 : 0];
        }

        // Find a product with stock in warehouse
        $product = $this->pickProductWithStockInWarehouse($fromWh);
        if (!$product) {
            return;
        }

        $quantity = min(mt_rand(1, 3), (int) floor($product->available));
        if ($quantity < 1) {
            return;
        }

        $entityId = DB::table('warehouses')->where('id', $fromWh)->value('entity_id');
        $time = sprintf('%02d:%02d', mt_rand(8, 15), mt_rand(0, 59));
        $ctx->at($time);

        $ctx->post('/warehouse/stock-move', [
            'type'           => 'transfer',
            'product_id'     => $product->id,
            'quantity'       => $quantity,
            'from_warehouse_id' => $fromWh,
            'to_warehouse_id'   => $toWh,
            'entity_id'      => $entityId,
            'notes'          => 'Transfer stok demo ' . $date->format('Y-m-d'),
        ]);

        $this->moveCount++;
    }

    /**
     * Process stock adjustments for damaged goods.
     */
    protected function processStockAdjust(Carbon $date, DemoContext $ctx): void
    {
        $target = $ctx->scale === 'small' ? 1 : 3;
        if ($this->adjustCount >= $target) {
            return;
        }

        // ~5% chance per day for large, ~10% for small
        $prob = $ctx->scale === 'small' ? 10 : 5;
        if (mt_rand(1, 100) > $prob) {
            return;
        }

        // Pick a warehouse and product with stock
        $warehouses = DB::table('warehouses')->pluck('id')->toArray();
        $warehouseId = $warehouses[array_rand($warehouses)];

        $product = $this->pickProductWithStockInWarehouse($warehouseId);
        if (!$product) {
            return;
        }

        $currentStock = (float) $product->available;
        $reduce = min(2, (int) $currentStock);
        $newStock = max(0, $currentStock - $reduce);

        if ($newStock < 0.0001) {
            return;
        }

        $entityId = DB::table('warehouses')->where('id', $warehouseId)->value('entity_id');
        $time = sprintf('%02d:%02d', mt_rand(8, 15), mt_rand(0, 59));
        $ctx->at($time);

        $ctx->post('/warehouse/stock-adjust', [
            'product_id' => $product->id,
            'stock'      => $newStock,
            'warehouse_id' => $warehouseId,
            'entity_id'    => $entityId,
            'reason'       => 'Barang rusak/cacat - penyesuaian demo ' . $date->format('Y-m-d'),
        ]);

        $this->adjustCount++;
    }

    /**
     * Get products with stock in a specific warehouse.
     */
    protected function productsWithStockInWarehouse(int $warehouseId, int $count): \Illuminate\Support\Collection
    {
        return DB::table('products as p')
            ->join('stock_batches as sb', 'p.id', '=', 'sb.product_id')
            ->where('p.product_type', 'product')
            ->where('sb.warehouse_id', $warehouseId)
            ->where('sb.quantity_remaining', '>', 0)
            ->select('p.id', DB::raw('SUM(sb.quantity_remaining) as available'))
            ->groupBy('p.id')
            ->orderByRaw('RAND()')
            ->limit($count)
            ->get();
    }

    /**
     * Pick a single product with stock in a warehouse.
     */
    protected function pickProductWithStockInWarehouse(int $warehouseId): ?object
    {
        return DB::table('products as p')
            ->join('stock_batches as sb', 'p.id', '=', 'sb.product_id')
            ->where('p.product_type', 'product')
            ->where('sb.warehouse_id', $warehouseId)
            ->where('sb.quantity_remaining', '>', 0)
            ->select('p.id', DB::raw('SUM(sb.quantity_remaining) as available'))
            ->groupBy('p.id')
            ->inRandomOrder()
            ->limit(1)
            ->first();
    }
}