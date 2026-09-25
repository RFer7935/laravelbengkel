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

        $dateKey = $date->format('Y-m-d');
        if (!in_array($dateKey, $opnameDates) || isset($this->opnameDatesDone[$dateKey])) {
            return;
        }

        // Find warehouses that actually have stock (try each until we get 2+ products)
        $warehouseIds = DB::table('stock_batches')
            ->where('quantity_remaining', '>', 0)
            ->distinct()
            ->pluck('warehouse_id')
            ->filter()
            ->toArray();

        if (empty($warehouseIds)) {
            return;
        }

        // Fisher-Yates shuffle warehouses
        for ($i = count($warehouseIds) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            $t = $warehouseIds[$i];
            $warehouseIds[$i] = $warehouseIds[$j];
            $warehouseIds[$j] = $t;
        }

        $warehouseId = null;
        $entityId = null;
        $products = collect();
        foreach ($warehouseIds as $wId) {
            $cands = $this->productsWithStockInWarehouse($wId, 6);
            if ($cands->count() >= 2) {
                $warehouseId = $wId;
                $entityId = DB::table('warehouses')->where('id', $wId)->value('entity_id');
                $products = $cands;
                break;
            }
        }
        if (!$warehouseId) {
            return;
        }

        $products = $products->all();
        $adjustments = [];
        $hasSurplus = false;
        $hasShortage = false;

        for ($i = 0; $i < count($products); $i++) {
            $prod = $products[$i];
            $currentStock = (float) $prod->available;
            if ($currentStock < 1) {
                continue;
            }

            // Line 0: surplus; Line 1: shortage; rest: random
            if ($i === 0) {
                $newStock = $currentStock + mt_rand(1, 3);
                $hasSurplus = true;
            } elseif ($i === 1) {
                $reduce = min(2, (int) $currentStock);
                $newStock = $currentStock - $reduce;
                $hasShortage = true;
            } else {
                if (mt_rand(1, 100) <= 60) {
                    $newStock = $currentStock + mt_rand(1, 2);
                    $hasSurplus = true;
                } else {
                    $reduce = min(2, (int) $currentStock);
                    $newStock = $currentStock - $reduce;
                    $hasShortage = true;
                }
            }

            $adjustments[] = [
                'product_id'   => $prod->id,
                'actual_stock' => (float) $newStock,
                'entity_id'    => $entityId,
                'notes'        => $newStock > $currentStock ? 'Opname surplus' : 'Opname shortage (stok fisik)',
            ];
        }

        // Ensure at least 1 surplus and 1 shortage
        if (!$hasSurplus && !empty($adjustments)) {
            $adjustments[0]['actual_stock'] = $products[0]->available + 1;
        }
        if (!$hasShortage && count($adjustments) >= 2) {
            $curr = (float) $products[1]->available;
            $adjustments[1]['actual_stock'] = max(0, $curr - 1);
        }

        if (count($adjustments) < 2) {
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

        // ~10% chance per day for large, ~15% for small
        $prob = $ctx->scale === 'small' ? 15 : 10;
        if (mt_rand(1, 100) > $prob) {
            return;
        }

        $warehouses = DB::table('warehouses')->pluck('id')->toArray();
        if (count($warehouses) < 2) {
            return;
        }

        // Find a product with stock in a source warehouse
        $product = $this->pickStockTransferCandidate();
        if (!$product) {
            return;
        }

        // Pick different target warehouse
        $toWh = $warehouses[array_rand($warehouses)];
        while ($toWh === $product->warehouse_id) {
            $toWh = $warehouses[array_rand($warehouses)];
        }

        $quantity = min(mt_rand(1, 3), (int) floor($product->available));
        if ($quantity < 1) {
            return;
        }

        $ctx->at(sprintf('%02d:%02d', mt_rand(8, 15), mt_rand(0, 59)));

        $ctx->post('/warehouse/stock-move', [
            'type'            => 'transfer',
            'product_id'      => $product->product_id,
            'quantity'        => $quantity,
            'from_warehouse_id' => $product->warehouse_id,
            'to_warehouse_id'   => $toWh,
            'notes'           => 'Transfer stok demo ' . $date->format('Y-m-d'),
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

        // Find a product with stock in a specific warehouse
        $product = $this->pickStockAdjustCandidate();
        if (!$product) {
            return;
        }

        $currentStock = (float) $product->available;
        $reduce = min(2, (int) $currentStock);
        $newStock = max(0, $currentStock - $reduce);

        if ($newStock >= $currentStock) {
            return;
        }

        $entityId = DB::table('warehouses')->where('id', $product->warehouse_id)->value('entity_id');

        $ctx->at(sprintf('%02d:%02d', mt_rand(8, 15), mt_rand(0, 59)));

        $ctx->post('/warehouse/stock-adjust', [
            'product_id'   => $product->product_id,
            'stock'        => (float) $newStock,
            'warehouse_id' => $product->warehouse_id,
            'entity_id'    => $entityId,
            'reason'       => 'Barang rusak/cacat - penyesuaian demo ' . $date->format('Y-m-d'),
        ]);

        $this->adjustCount++;
    }

    /**
     * Get products with stock in a specific warehouse, ordered randomly.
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
     * Pick a random product with stock in a known warehouse (for transfers).
     */
    protected function pickStockTransferCandidate(): ?object
    {
        return DB::table('products as p')
            ->join('stock_batches as sb', 'p.id', '=', 'sb.product_id')
            ->where('p.product_type', 'product')
            ->where('sb.quantity_remaining', '>', 1)
            ->select('p.id as product_id', 'sb.warehouse_id', DB::raw('SUM(sb.quantity_remaining) as available'))
            ->groupBy('p.id', 'sb.warehouse_id')
            ->orderByRaw('RAND()')
            ->limit(1)
            ->first();
    }

    /**
     * Pick a random product with stock in a specific warehouse (for adjustments).
     */
    protected function pickStockAdjustCandidate(): ?object
    {
        return DB::table('products as p')
            ->join('stock_batches as sb', 'p.id', '=', 'sb.product_id')
            ->where('p.product_type', 'product')
            ->where('sb.quantity_remaining', '>', 0)
            ->select('p.id as product_id', 'sb.warehouse_id', DB::raw('SUM(sb.quantity_remaining) as available'))
            ->groupBy('p.id', 'sb.warehouse_id')
            ->orderByRaw('RAND()')
            ->limit(1)
            ->first();
    }
}
