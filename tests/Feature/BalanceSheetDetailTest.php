<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Services\JournalService;
use App\Models\Role;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class BalanceSheetDetailTest extends TestCase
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
        $this->user = \App\Models\User::factory()->create(['role_id' => $superRole->id]);
        $this->actingAs($this->user);

        $this->journalService = app(JournalService::class);
    }

    public function test_balance_sheet_returns_detail_arrays_for_assets_liabilities_equity()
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
                'description' => 'Equity addition',
                'entry_number' => 'JRN-2024-01-0004',
            ],
            [
                ['account_code' => '3-1000', 'debit' => 300000, 'credit' => 0],
                ['account_code' => '1-1110', 'debit' => 0, 'credit' => 300000],
            ]
        );

        $response = $this->getJson('/api/financial-statements/balance-sheet?to=2024-01-31');
        $response->assertStatus(200);

        $data = $response->json();

        $this->assertArrayHasKey('assets_detail', $data, 'Response must include assets_detail');
        $this->assertArrayHasKey('liabilities_detail', $data, 'Response must include liabilities_detail');
        $this->assertArrayHasKey('equity_detail', $data, 'Response must include equity_detail');

        $assetsDetail = $data['assets_detail'];
        $liabilitiesDetail = $data['liabilities_detail'];
        $equityDetail = $data['equity_detail'];

        $this->assertIsArray($assetsDetail, 'assets_detail must be an array');
        $this->assertIsArray($liabilitiesDetail, 'liabilities_detail must be an array');
        $this->assertIsArray($equityDetail, 'equity_detail must be an array');

        $assetsCash = collect($assetsDetail)->firstWhere('code', '1-1110');
        $assetsInv = collect($assetsDetail)->firstWhere('code', '1-2010');
        $assetsAr = collect($assetsDetail)->firstWhere('code', '1-1210');

        $this->assertNotNull($assetsCash, 'Cash 1-1110 must appear in assets_detail');
        $this->assertNotNull($assetsInv, 'Inventory 1-2010 must appear in assets_detail');
        $this->assertNotNull($assetsAr, 'Receivable 1-1210 must appear in assets_detail');

        $this->assertEqualsWithDelta(1300000, $assetsCash['balance'], 1, 'Cash balance should be 1,300,000');
        $this->assertEqualsWithDelta(500000, $assetsInv['balance'], 1, 'Inventory balance should be 500,000');
        $this->assertEqualsWithDelta(200000, $assetsAr['balance'], 1, 'Receivable balance should be 200,000');

        $totalAssetsFromDetail = 0.0;
        foreach ($assetsDetail as $item) {
            if ($item['balance'] != 0) {
                $totalAssetsFromDetail += $item['balance'];
            }
        }
        $this->assertEqualsWithDelta($data['assets_current'], $totalAssetsFromDetail, 1,
            'Sum of assets_detail balances must equal assets_current');

        $liabPayable = collect($liabilitiesDetail)->firstWhere('code', '2-1101');
        $this->assertNotNull($liabPayable, 'Payable 2-1101 must appear in liabilities_detail');
        $this->assertEqualsWithDelta(500000, $liabPayable['balance'], 1, 'Payable balance should be 500,000');

        $totalLiabFromDetail = 0.0;
        foreach ($liabilitiesDetail as $item) {
            if ($item['balance'] != 0) {
                $totalLiabFromDetail += $item['balance'];
            }
        }
        $this->assertEqualsWithDelta($data['liabilities_current'], $totalLiabFromDetail, 1,
            'Sum of liabilities_detail balances must equal liabilities_current');

        $equityModal = collect($equityDetail)->firstWhere('code', '3-1000');
        $this->assertNotNull($equityModal, 'Equity 3-1000 must appear in equity_detail');

        $totalEquityFromDetail = 0.0;
        foreach ($equityDetail as $item) {
            if ($item['balance'] != 0) {
                $totalEquityFromDetail += $item['balance'];
            }
        }
        $this->assertEqualsWithDelta($data['equity_total'], $totalEquityFromDetail, 1,
            'Sum of equity_detail balances must equal equity_total');
    }
}