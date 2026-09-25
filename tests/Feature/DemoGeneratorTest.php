<?php

namespace Tests\Feature;

use App\Models\GoodsReceiving;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PhysicalStockLog;
use App\Models\StockBatch;
use App\Models\SupplierPayment;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Tests for the demo:generate command.
 *
 * Generates demo data through real application flows and verifies integrity.
 */
class DemoGeneratorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed DatabaseSeeder (includes ChartOfAccountsPdfSeeder)
        $this->seed(DatabaseSeeder::class);

        // Reset Carbon test time to prevent interference from demo:generate's Carbon::setTestNow()
        \Carbon\Carbon::setTestNow(null);
    }

    protected function tearDown(): void
    {
        // Reset Carbon after test
        \Carbon\Carbon::setTestNow(null);

        parent::tearDown();
    }

    /**
     * Run demo:generate --scale=small and verify the output.
     */
    public function test_demo_generate_creates_valid_data(): void
    {
        // Verify tables are empty before demo:generate
        $this->assertEquals(0, GoodsReceiving::count());
        $this->assertEquals(0, SupplierPayment::count());
        $this->assertEquals(0, JournalEntry::where('reference_type', 'capital_deposit')->count());

        // Run demo:generate with small scale (fresh migrate:fresh --seed DB
        // must pass the empty-DB guard without --force)
        $exitCode = Artisan::call('demo:generate', ['--scale' => 'small']);
        $this->assertEquals(0, $exitCode);

        // Get command output for debugging
        $output = Artisan::output();
        \Log::info('demo:generate output: ' . $output);

        // Verify goods_receivings > 0
        $this->assertGreaterThan(0, GoodsReceiving::count(),
            'goods_receivings should be > 0. Output: ' . $output);

        // Verify supplier_payments > 0
        $this->assertGreaterThan(0, SupplierPayment::count(),
            'supplier_payments should be > 0. Output: ' . $output);

        // Provenance assertion: every batch with receiving_id NULL must be either
        // an opname-surplus batch (PhysicalStockLog opname_surplus for same product+warehouse)
        // or a transfer destination (another batch of same product+unit_cost with receiving_id in different warehouse)

        $nullReceivingBatches = StockBatch::whereNull('receiving_id')->get(['id', 'product_id', 'warehouse_id', 'unit_cost']);

        $unexplainedIds = [];
        foreach ($nullReceivingBatches as $batch) {
            $isOpnameSurplus = PhysicalStockLog::where('product_id', $batch->product_id)
                ->where('warehouse_id', $batch->warehouse_id)
                ->where('event_type', 'opname_surplus')
                ->exists();

            $isTransferDest = StockBatch::where('product_id', $batch->product_id)
                ->where('unit_cost', $batch->unit_cost)
                ->whereNotNull('receiving_id')
                ->where('warehouse_id', '!=', $batch->warehouse_id)
                ->exists();

            if (! $isOpnameSurplus && ! $isTransferDest) {
                $unexplainedIds[] = $batch->id;
            }
        }

        $this->assertEmpty($unexplainedIds,
            'All stock_batches with receiving_id NULL must have provenance. Unexplained batch ids: '
            . implode(',', $unexplainedIds));

        // Verify journal_entries with reference_type capital_deposit = 1
        $capitalJournals = JournalEntry::where('reference_type', 'capital_deposit')->count();
        $this->assertEquals(1, $capitalJournals,
            'Should have exactly 1 journal with reference_type capital_deposit');

        // Verify NO journal line on account 3-9000
        $has39000Line = JournalLine::query()
            ->join('journal_entries as je', 'journal_lines.journal_entry_id', '=', 'je.id')
            ->join('chart_of_accounts as coa', 'journal_lines.account_id', '=', 'coa.id')
            ->where('coa.code', '3-9000')
            ->exists();
        $this->assertFalse($has39000Line, 'NO journal line should be on account 3-9000');

        // Second run WITHOUT --force should fail (business tables have data)
        $exitCode2 = Artisan::call('demo:generate', ['--scale' => 'small']);
        $this->assertEquals(1, $exitCode2);
    }
}
