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
 */
class DemoGenerateCommand extends Command
{
    protected $signature = 'demo:generate {--scale= : large|small} {--force : Bypass empty-DB guard}';

    protected $description = 'Generate demo data through real application flows';

    /**
     * All scenario short-names in contract order.
     * Instantiated ONCE before the loop and reused for state persistence.
     */
    private const SCENARIO_ORDER = ['MasterData', 'Capital', 'Purchasing', 'Inventory', 'Sales', 'HrOpex'];

    public function handle(): int
    {
        $scale = ($this->option('scale') ?? 'large') === 'small' ? 'small' : 'large';
        $force = (bool) $this->option('force');
        $seed  = 20260701;

        if (! $force && $this->tablesHaveData()) {
            $this->error('Business tables already have data. Run --force or migrate:fresh first.');
            return self::FAILURE;
        }

        $this->info("Generating {$scale} demo dataset (seed {$seed})...");

        $ctx = new DemoContext($seed);
        $ctx->scale = $scale;

        // Build ALL scenario instances ONCE (state persists across days).
        $scenarios = [];
        foreach (self::SCENARIO_ORDER as $name) {
            $class = "App\\Demo\\Scenarios\\{$name}Scenario";
            if (class_exists($class)) {
                $scenarios[$name] = new $class();
            } else {
                $this->warn("  {$name}Scenario not yet implemented (stub)");
            }
        }

        // Freeze the clock at day 1 morning BEFORE setup so master data gets
        // 2026-07-01 timestamps (not today's date).
        Carbon::setTestNow(Carbon::parse('2026-07-01 07:00:00'));
        $ctx->date = Carbon::parse('2026-07-01 07:00:00');

        // One-time setup: ALL scenarios in contract order.
        $this->info('Running scenario setup() ...');
        foreach (self::SCENARIO_ORDER as $name) {
            if (isset($scenarios[$name])) {
                $scenarios[$name]->setup($ctx);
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

            $hour    = 9 + ($day % 8);
            $testNow = $startDate->copy()->setTime($hour, mt_rand(0, 59), mt_rand(0, 59));
            Carbon::setTestNow($testNow);
            $ctx->date = $testNow;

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

    protected function tablesHaveData(): bool
    {
        return JournalEntry::exists()
            || StockBatch::exists()
            || Sale::exists()
            || GoodsReceiving::exists();
    }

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
            ['registered customer ids',  $ctx->idCount('customers')],
        ];

        $this->newLine();
        $this->table(['Table', 'Count'], $rows);
        $this->info('Demo data generation complete.');
    }
}