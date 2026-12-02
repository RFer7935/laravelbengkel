<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Entity;
use App\Models\Role;
use App\Services\JournalService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Regression test: Neraca Saldo (trial balance) must show the CLOSING BALANCE
 * (cumulative from beginning of ledger to end of period), not just the period's
 * movement. Also: abnormal balances must be reported as positive numbers in the
 * opposite column (never negative), per the trial-balance presentation rule.
 * tests/Feature/ is in .gitignore; git add -f required after commit.
 */
class TrialBalanceClosingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    /** @var JournalService */
    protected $journalService;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed company-level chart of accounts (1-1110, 1-1120, 2-1101, 2-4110, etc.)
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->user = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);
        $this->actingAs($this->user);

        // Create entities so Entity::all() is non-empty in trialBalance()
        Entity::create(['name' => 'Gudang A', 'is_active' => true, 'kind' => 'owner']);

        $this->journalService = app(JournalService::class);
    }

    /**
     * Test: Trial balance must show the cumulative closing balance as at the
     * end of the selected period (everything from beginning up to end of period),
     * NOT just the movement within that single month.
     *
     * Entries are posted in July (earlier month) and October (selected month).
     * With the bug (balances called with $startDate = period start), only October's
     * movement is shown. After the fix, the cumulative balance is shown.
     */
    public function test_trial_balance_shows_cumulative_closing_balance_not_period_movement(): void
    {
        // Journal entry in July (earlier month)
        $this->journalService->createEntry(
            [
                'entry_date' => '2026-07-15',
                'posting_period' => '2026-07',
                'description' => 'Kas masuk Juli',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 500000, 'credit' => 0, 'memo' => 'Kas'],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 500000, 'memo' => 'Pendapatan'],
            ]
        );

        // Journal entry in October (selected month)
        $this->journalService->createEntry(
            [
                'entry_date' => '2026-10-20',
                'posting_period' => '2026-10',
                'description' => 'Kas masuk Oktober',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 300000, 'credit' => 0, 'memo' => 'Kas'],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 300000, 'memo' => 'Pendapatan'],
            ]
        );

        // Request trial balance for October 2026
        $response = $this->getJson('/api/accounting/trial-balance?month=10&year=2026');
        $response->assertStatus(200);

        $accounts = collect($response->json('consolidated.accounts'))->keyBy('code');

        // 1-1110 KAS KECIL: debit-normal, cumulative = 500,000 (July) + 300,000 (Oct) = 800,000
        $kas = $accounts['1-1110'];
        $this->assertNotNull($kas, '1-1110 should exist in trial balance.');
        $this->assertEqualsWithDelta(800000, $kas['balance'], 0.01,
            'Kas should show cumulative balance (800000), not just October movement (300000).');
        $this->assertEqualsWithDelta(800000, $kas['debit_total'], 0.01,
            'Kas debit_total should be 800000 (cumulative, in normal column).');
        $this->assertEqualsWithDelta(0, $kas['credit_total'], 0.01,
            'Kas credit_total should be 0 (no credit balance).');

        // 4-1100 PENDAPATAN JUAL: credit-normal, cumulative = 500,000 + 300,000 = 800,000
        $pendapatan = $accounts['4-1100'];
        $this->assertNotNull($pendapatan, '4-1100 should exist in trial balance.');
        $this->assertEqualsWithDelta(800000, $pendapatan['balance'], 0.01,
            'Pendapatan should show cumulative balance (800000), not just October movement (300000).');
        $this->assertEqualsWithDelta(0, $pendapatan['debit_total'], 0.01,
            'Pendapatan debit_total should be 0.');
        $this->assertEqualsWithDelta(800000, $pendapatan['credit_total'], 0.01,
            'Pendapatan credit_total should be 800000 (cumulative, in normal column).');
    }

    /**
     * Test: An account with an abnormal balance (opposite of normal) must appear
     * as a positive number in the OPPOSITE column, and never as a negative number
     * in any column.
     *
     * Scenario: BCA (1-1120, debit-normal asset) is credited to pay a supplier.
     * Credits span July and October, so the cumulative credit balance is 1,000,000.
     * After the fix, BCA should have:
     *   balance = -1,000,000 (signed credit balance)
     *   debit_total  = 0
     *   credit_total = 1,000,000 (positive, in opposite column)
     */
    public function test_trial_balance_abnormal_balance_in_opposite_column(): void
    {
        // July: Credit BCA 500,000 (paying supplier from bank)
        $this->journalService->createEntry(
            [
                'entry_date' => '2026-07-15',
                'posting_period' => '2026-07',
                'description' => 'Pembayaran dari BCA Juli',
            ],
            [
                ['account_code' => '2-1101', 'debit' => 500000, 'credit' => 0, 'memo' => 'Hutang usaha'],
                ['account_code' => '1-1120', 'debit' => 0, 'credit' => 500000, 'memo' => 'BCA kredit'],
            ]
        );

        // October: Credit BCA another 500,000
        $this->journalService->createEntry(
            [
                'entry_date' => '2026-10-20',
                'posting_period' => '2026-10',
                'description' => 'Pembayaran dari BCA Oktober',
            ],
            [
                ['account_code' => '2-1101', 'debit' => 500000, 'credit' => 0, 'memo' => 'Hutang usaha'],
                ['account_code' => '1-1120', 'debit' => 0, 'credit' => 500000, 'memo' => 'BCA kredit'],
            ]
        );

        $response = $this->getJson('/api/accounting/trial-balance?month=10&year=2026');
        $response->assertStatus(200);

        $accounts = collect($response->json('consolidated.accounts'))->keyBy('code');
        $bca = $accounts['1-1120'];

        $this->assertNotNull($bca, '1-1120 BCA should exist in trial balance.');
        $this->assertEquals('debit', $bca['normal_balance'], 'BCA is asset, debit-normal.');

        // Signed balance: -1,000,000 (credit balance, abnormal for debit-normal)
        $this->assertEqualsWithDelta(-1000000, $bca['balance'], 0.01,
            'BCA signed balance should be -1,000,000 (cumulative credit balance).');

        // Opposite-column rule: positive number in credit column, zero in debit column
        $this->assertEqualsWithDelta(0, $bca['debit_total'], 0.01,
            'BCA debit_total must be 0 (no normal debit balance).');
        $this->assertEqualsWithDelta(1000000, $bca['credit_total'], 0.01,
            'BCA credit_total must be 1,000,000 (positive, in opposite column).');

        // NEVER a negative number in either column
        $this->assertGreaterThanOrEqual(0, $bca['debit_total'],
            'Debit column must never show a negative number.');
        $this->assertGreaterThanOrEqual(0, $bca['credit_total'],
            'Credit column must never show a negative number.');
    }
}
