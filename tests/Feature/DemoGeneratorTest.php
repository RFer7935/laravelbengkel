<?php

namespace Tests\Feature;

use App\Models\GoodsReceiving;
use App\Models\JournalEntry;
use App\Models\JournalLine;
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

        // Run demo:generate with small scale + force (tables are already seeded, not empty
        // because DatabaseSeeder seeds master data, but business tables are empty)
        $exitCode = Artisan::call('demo:generate', ['--scale' => 'small', '--force' => true]);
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

        // Verify every stock_batch has a receiving_id (capital deposits don't create stocks)
        $this->assertEquals(0, StockBatch::whereNull('receiving_id')->count(),
            'All stock_batches must have a receiving_id');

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
