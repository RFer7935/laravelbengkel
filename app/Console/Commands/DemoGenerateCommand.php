<?php

namespace App\Console\Commands;

use App\Demo\DemoContext;
use App\Models\GoodsReceiving;
use App\Models\JournalEntry;
use App\Models\Sale;
use App\Models\StockBatch;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Command: demo:generate {--scale=large|small} {--force}
 *
 * Generates a large, realistic demo dataset by sending internal HTTP requests
 * through the real application stack.
 *
 * Contract:
 *   - Day loop: 2026-07-01 .. 2026-09-24 (small: ..2026-07-10)
 *   - Clock frozen per day via Carbon::setTestNow()
 *   - Scenarios run in contract order each day
 *   - Summary table of counts printed at the end
 */
class DemoGenerateCommand extends Command
{
    protected $signature = 'demo:generate {--scale= : large|small} {--force : Bypass empty-DB guard}';

    protected $description = 'Generate demo data through real application flows';

    public function handle(): int
    {
        $scale = ($this->option('scale') ?? 'large') === 'small' ? 'small' : 'large';
        $force = (bool) $this->option('force');
        $seed  = 20260701;

        // Guard: refuse if business tables already have data (unless --force).
        if (! $force && $this->tablesHaveData()) {
            $this->error('Business tables already have data. Run --force or migrate:fresh first.');
            return self::FAILURE;
        }

        $this->info("Generating {$scale} demo dataset (seed {$seed})...");

        $ctx = new DemoContext($seed);

        // One-time setup: create master data before the day loop.
        $this->info('Running MasterDataScenario::setup ...');
        $this->callScenario('MasterData', 'setup', [$ctx]);

        // Day loop
        $startDate = Carbon::parse('2026-07-01');
        $endDate   = $scale === 'small' ? Carbon::parse('2026-07-10') : Carbon::parse('2026-09-24');
        $dayCount  = $startDate->diffInDays($endDate) + 1;
        $day       = 0;

        while ($startDate->lte($endDate)) {
            $day++;
            $this->line("  Day {$day}/{$dayCount}: {$startDate->format('Y-m-d')}");

            // Realistic time: weekday mornings earlier, afternoons later.
            $hour    = 9 + ($day % 8); // 09:00 .. 16:00 cycling
            $testNow = $startDate->copy()->setTime($hour, mt_rand(0, 59), mt_rand(0, 59));
            Carbon::setTestNow($testNow);
            $ctx->date = $testNow;

            // Run scenarios in contract order per day.
            foreach (['Capital', 'Purchasing', 'Inventory', 'Sales', 'HrOpex'] as $name) {
                $this->callScenario($name, 'day', [$startDate, $ctx]);
            }

            $startDate->addDay();
        }

        $this->printSummary($ctx);

        return self::SUCCESS;
    }

    /**
     * Instantiate and invoke a scenario method by short name.
     * If the scenario class doesn't exist yet (WIP), skip with a warning.
     *
     * @param string $name   Short name e.g. 'MasterData', 'Purchasing'
     * @param string $method 'setup' or 'day'
     * @param array  $args   Arguments to pass to the method.
     */
    protected function callScenario(string $name, string $method, array $args): void
    {
        $class = "App\\Demo\\Scenarios\\{$name}Scenario";

        if (! class_exists($class)) {
            $this->warn("  {$name}Scenario not yet implemented (stub)");
            return;
        }

        $scenario = new $class();
        $scenario->$method(...$args);
    }

    /**
     * Check whether any business table already has rows.
     */
    protected function tablesHaveData(): bool
    {
        return JournalEntry::exists()
            || StockBatch::exists()
            || Sale::exists()
            || GoodsReceiving::exists();
    }

    /**
     * Print a summary of counts per table + cash / stock value.
     */
    protected function printSummary(DemoContext $ctx): void
    {
        $rows = [
            ['Table', 'Count'],
            ['stock_batches',        StockBatch::count()],
            ['journal_entries',      JournalEntry::count()],
            ['sales',                Sale::count()],
            ['goods_receivings',     GoodsReceiving::count()],
            ['registered product ids',  $ctx->idCount('products')],
            ['registered customer ids', $ctx->idCount('customers')],
        ];

        $this->newLine();
        $this->table($rows);
        $this->info('Demo data generation complete.');
    }
}
