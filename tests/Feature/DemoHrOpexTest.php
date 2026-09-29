<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Kasbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Tests for the W3 HrOpexScenario: attendance, kasbon, debt, OPEX, payroll.
 */
class DemoHrOpexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        mt_srand(20260701);
        
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        \Carbon\Carbon::setTestNow(null);
    }

    protected function tearDown(): void
    {
        \Carbon\Carbon::setTestNow(null);
        parent::tearDown();
    }

    public function test_demo_generate_populates_hr_opex_and_passes_verify(): void
    {
        $exitCode = Artisan::call('demo:generate', ['--scale' => 'small']);
        $this->assertEquals(0, $exitCode, 'demo:generate should succeed. Output: ' . Artisan::output());

        $output = Artisan::output();

        // — Attendance: every Mon–Sat, one bulk for all active employees
        $this->assertGreaterThan(0, Attendance::count(),
            'attendances should be > 0. Output: ' . $output);

        // — Expenses: approved > 0 and each has a journal via reference_type Expense
        $approved = Expense::where('status', 'approved')->get();
        $this->assertGreaterThan(0, $approved->count(),
            'approved expenses should be > 0. Output: ' . $output);

        foreach ($approved as $exp) {
            $hasJournal = JournalEntry::where('reference_type', Expense::class)
                ->where('reference_id', $exp->id)
                ->exists();
            $this->assertTrue($hasJournal, "approved expense #{$exp->id} should have a journal");
        }

        // — Kasbon: approved has a journal via reference_type Kasbon
        $approvedKasbons = Kasbon::where('status', 'approved')->get();
        $this->assertGreaterThan(0, $approvedKasbons->count(),
            'approved kasbons should be > 0 (small scale). Output: ' . $output);

        foreach ($approvedKasbons as $kasbon) {
            $hasJournal = JournalEntry::where('reference_type', Kasbon::class)
                ->where('reference_id', $kasbon->id)
                ->exists();
            $this->assertTrue($hasJournal, "approved kasbon #{$kasbon->id} should have a journal");
        }

        // — Rejected expenses have NO journal
        $rejected = Expense::where('status', 'rejected')->get();
        foreach ($rejected as $exp) {
            $hasJournal = JournalEntry::where('reference_type', Expense::class)
                ->where('reference_id', $exp->id)
                ->exists();
            $this->assertFalse($hasJournal, "rejected expense #{$exp->id} should NOT have a journal");
        }

        // — demo:verify: exit 0 (all 6 invariant checks pass)
        $verifyExit = Artisan::call('demo:verify');
        $verifyOutput = Artisan::output();
        $this->assertEquals(0, $verifyExit,
            'demo:verify must pass on small run. Output: ' . $verifyOutput);
    }
}
