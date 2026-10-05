<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Services\JournalService;
use App\Models\Role;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class InitialBalanceNetWorthTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $journalService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(RoleSeeder::class);

        $superRole = Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $superRole->id]);
        $this->actingAs($this->user);

        $this->journalService = app(JournalService::class);
    }

    public function test_consolidated_net_worth_equals_assets_minus_liabilities()
    {
        $journalService = $this->journalService;

        $journalService->createEntry(
            [
                'entry_date' => '2024-01-15',
                'posting_period' => '2024-01',
                'description' => 'Cash deposit',
                'entry_number' => 'JRN-2024-01-0001',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 1000000, 'credit' => 0],
                ['account_code' => '3-1000', 'debit' => 0, 'credit' => 1000000],
            ]
        );

        $journalService->createEntry(
            [
                'entry_date' => '2024-01-16',
                'posting_period' => '2024-01',
                'description' => 'Inventory purchase on account',
                'entry_number' => 'JRN-2024-01-0002',
            ],
            [
                ['account_code' => '1-2010', 'debit' => 500000, 'credit' => 0],
                ['account_code' => '2-1101', 'debit' => 0, 'credit' => 500000],
            ]
        );

        $journalService->createEntry(
            [
                'entry_date' => '2024-01-17',
                'posting_period' => '2024-01',
                'description' => 'Accounts receivable from sale',
                'entry_number' => 'JRN-2024-01-0003',
            ],
            [
                ['account_code' => '1-1210', 'debit' => 200000, 'credit' => 0],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 200000],
            ]
        );

        $journalService->createEntry(
            [
                'entry_date' => '2024-01-18',
                'posting_period' => '2024-01',
                'description' => 'Equity withdrawal',
                'entry_number' => 'JRN-2024-01-0004',
            ],
            [
                ['account_code' => '3-1000', 'debit' => 300000, 'credit' => 0],
                ['account_code' => '1-1110', 'debit' => 0, 'credit' => 300000],
            ]
        );

        $response = $this->getJson('/api/accounting/initial-balance');
        $response->assertStatus(200);

        $data = $response->json();

        $this->assertEquals('consolidated', $data['scope']);

        $service = app(\App\Services\LedgerBalanceService::class);
        $balances = $service->balances(null, null, null);

        $totalAssets = 0.0;
        $totalLiabilities = 0.0;
        $cashBankSum = 0.0;
        $cashBankCodes = ['1-1110', '1-1120', '1-1121', '1-1122', '1-1130'];

        foreach ($balances['accounts'] as $account) {
            if ($account['type'] === 'asset') {
                $totalAssets += (float) $account['balance'];
            }
            if ($account['type'] === 'liability') {
                $totalLiabilities += (float) $account['balance'];
            }
            if (in_array($account['code'], $cashBankCodes)) {
                $cashBankSum += (float) $account['balance'];
            }
        }

        $expectedNetWorth = $totalAssets - $totalLiabilities;

        $this->assertEqualsWithDelta(
            $expectedNetWorth, $data['estimated_net_worth'], 1,
            'estimated_net_worth must equal total assets minus total liabilities (not assets + equity)'
        );

        $this->assertEqualsWithDelta(
            $cashBankSum, $data['cash_bank_balance'], 1,
            'cash_bank_balance must equal the sum of cash/bank account balances from the ledger'
        );

        $this->assertNotEquals(
            $totalAssets + ($data['modal_balance'] ?? 0),
            $data['estimated_net_worth'],
            'estimated_net_worth must NOT equal assets + equity (the double-count bug)'
        );
    }
}