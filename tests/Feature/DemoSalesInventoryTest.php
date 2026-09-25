<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\StockOpname;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Small-scale demo:generate + demo:verify for sales + inventory. */
class DemoSalesInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed DatabaseSeeder (includes master data, chart of accounts, users)
        $this->seed(DatabaseSeeder::class);

        // Reset Carbon test time to prevent interference
        \Carbon\Carbon::setTestNow(null);
    }

    protected function tearDown(): void
    {
        \Carbon\Carbon::setTestNow(null);
        parent::tearDown();
    }

    /**
     * Run demo:generate --scale=small and verify integrity.
     */
    public function test_demo_generate_small_creates_valid_sales_and_inventory(): void
    {
        // Verify tables are empty before demo:generate
        $this->assertEquals(0, JournalEntry::count());
        $this->assertEquals(0, Sale::count());
        $this->assertEquals(0, StockOpname::count());

        // Run demo:generate with small scale
        $exitCode = Artisan::call('demo:generate', ['--scale' => 'small']);
        $this->assertEquals(0, $exitCode, 'demo:generate should succeed');

        $output = Artisan::output();

        // Assert: sales with status completed > 0
        $completedSales = Sale::where('status', 'completed')->count();
        $this->assertGreaterThan(0, $completedSales, 'Should have completed sales. Output: ' . $output);

        // Every completed sale has a journal
        $ids = Sale::where('status', 'completed')->pluck('id')->toArray();
        $has = JournalEntry::where('reference_type', Sale::class)->whereIn('reference_id', $ids)->pluck('reference_id')->unique()->count();
        $this->assertEquals(count($ids), $has, 'All completed sales need journals. Missing: ' . (count($ids) - $has));

        // Assert: at least one stock opname exists
        $this->assertGreaterThan(0, StockOpname::count(), 'Should have at least one stock opname');

        // Assert: no negative quantity_remaining
        $negStock = StockBatch::where('quantity_remaining', '<', 0)->count();
        $this->assertEquals(0, $negStock, "No negative stock batches. Found: $negStock");

        // Assert: demo:verify passes
        $verifyExitCode = Artisan::call('demo:verify');
        $verifyOutput = Artisan::output();
        $this->assertEquals(0, $verifyExitCode, "demo:verify must pass. Output: " . $verifyOutput);
    }
}
