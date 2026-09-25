<?php

namespace App\Console\Commands;

use App\Demo\DemoContext;
use App\Models\GoodsReceiving;
use App\Models\JournalEntry;
use App\Models\Sale;
use App\Models\StockBatch;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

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
 *   - Summary table of counts + cash + stock value printed at the end
 */
class DemoGenerateCommand extends Command
{
    protected $signature = 'demo:generate {--scale= : large|small} {--force : Bypass empty-DB guard}';

    protected $description = 'Generate demo data through real application flows';

    /**
     * Scenario short-name → class name (without namespace prefix).
     * Instantiated ONCE before the day loop so state persists across days.
     */
    private const SCENARIO_ORDER = ['Capital', 'Purchasing', 'Inventory', 'Sales', 'HrOpex'];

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

        // One-time setup: every scenario gets setup() called in contract order.
        $this->info('Running scenario setup() ...');
        foreach (['MasterData', ...self::SCENARIO_ORDER] as $name) {
            $this->callScenario($name, 'setup', [$ctx]);
        }

        // Instantiate scenarios ONCE and keep instances (they may hold state
        // across days, e.g. unpaid receivings tracked by PurchasingScenario).
        $scenarios = [];
        foreach (self::SCENARIO_ORDER as $name) {
            $class = "App\\Demo\\Scenarios\\{$name}Scenario";
            $scenarios[$name] = class_exists($class) ? new $class() : null;
            if (! $scenarios[$name]) {
                $this->warn("  {$name}Scenario not yet implemented (stub)");
            }
        }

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
            // Pass a COPY — $startDate is mutated by addDay() at the end.
            foreach ($scenarios as $name => $scenario) {
                if ($scenario) {
                    $scenario->day($startDate->copy(), $ctx);
                }
            }

            $startDate->addDay();
        }

        $this->printSummary($ctx);

        return self::SUCCESS;
    }

    /**
     * Instantiate and invoke a scenario setup() method by short name.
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
     * Print a summary of counts per table + cash + stock value.
     */
    protected function printSummary(DemoContext $ctx): void
    {
        $stockValue = (float) StockBatch::where('quantity_remaining', '>', 0)
            ->sum(DB::raw('quantity_remaining * unit_cost'));

        $cash = (float) JournalEntry::join('journal_lines as jl', 'journal_entries.id', '=', 'jl.journal_entry_id')
            ->join('chart_of_accounts as coa', 'jl.account_id', '=', 'coa.id')
            ->whereIn('coa.code', ['1-1110', '1-1120', '1-1121', '1-1122', '1-1130'])
            ->sum(DB::raw('jl.debit - jl.credit'));

        $rows = [
            ['stock_batches',          StockBatch::count()],
            ['journal_entries',        JournalEntry::count()],
            ['sales',                  Sale::count()],
            ['goods_receivings',       GoodsReceiving::count()],
            ['total stock value',      $stockValue],
            ['cash+bank (1-11xx)',     $cash],
            ['registered product ids', $ctx->idCount('products')],
            ['registered customer ids', $ctx->idCount('customers')],
        ];

        $this->newLine();
        $this->table(['Table', 'Count'], $rows);
        $this->info('Demo data generation complete.');
    }
}
