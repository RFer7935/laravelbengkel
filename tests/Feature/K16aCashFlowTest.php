<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Role;
use App\Models\ChartOfAccount;
use App\Services\JournalService;
use App\Services\FinancialStatementService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class K16aCashFlowTest extends TestCase
{
    use RefreshDatabase;

    protected FinancialStatementService $fsService;
    protected JournalService $journalService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);
        $this->actingAs($user);

        $this->journalService = app(JournalService::class);
        $this->fsService = app(FinancialStatementService::class);
    }

    public function test_capital_deposit_classified_as_financing(): void
    {
        // Capital deposit: Dr 1-1110 + Dr 1-1120 (two cash accounts) / Cr 3-1000 (equity)
        // Counter account for each cash line should be 3-1000 (equity), NOT another cash account
        $this->journalService->createEntry(
            ['entry_date' => '2026-10-01', 'posting_period' => '2026-10', 'description' => 'Capital deposit'],
            [
                ['account_code' => '1-1110', 'debit' => 250000000, 'credit' => 0, 'memo' => 'Cash', 'sort_order' => 1],
                ['account_code' => '1-1120', 'debit' => 250000000, 'credit' => 0, 'memo' => 'Bank BCA', 'sort_order' => 2],
                ['account_code' => '3-1000', 'debit' => 0, 'credit' => 500000000, 'memo' => 'Modal', 'sort_order' => 3],
            ]
        );

        $cf = $this->fsService->cashFlow('2026-10-01', '2026-10-31');

        // Capital deposit must be Financing, not Operating
        $this->assertGreaterThan(0, $cf['financing'], 'Financing must include capital deposit');
        $this->assertEqualsWithDelta(500000000, $cf['financing'], 1,
            'Capital deposit (500M) must be fully in Financing');

        // Closing cash = opening + net = 0 + 500M = 500M (unchanged logic)
        $this->assertEqualsWithDelta(500000000, $cf['closing_cash'], 1,
            'Closing cash must reflect the 500M deposit');

        // Total must balance: operating + investing + financing = closing - opening
        $this->assertTrue($cf['balanced'], 'Cash flow must be balanced');

        // The deposit must NOT appear in operating
        $this->assertEqualsWithDelta(0, $cf['operating'], 1,
            'Capital deposit must not be classified as Operating');
    }

    public function test_operating_cash_flow_unchanged_for_normal_sale(): void
    {
        // Normal sale: Dr 1-1110 (Kas) / Cr 4-1100 (Pendapatan) → Operating
        $this->journalService->createEntry(
            ['entry_date' => '2026-10-01', 'posting_period' => '2026-10', 'description' => 'Sale'],
            [
                ['account_code' => '1-1110', 'debit' => 100000, 'credit' => 0, 'memo' => 'Kas', 'sort_order' => 1],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 100000, 'memo' => 'Pendapatan', 'sort_order' => 2],
            ]
        );

        $cf = $this->fsService->cashFlow('2026-10-01', '2026-10-31');

        $this->assertEqualsWithDelta(100000, $cf['operating'], 1,
            'Normal sale cash must be Operating');
        $this->assertEqualsWithDelta(100000, $cf['closing_cash'], 1,
            'Closing cash must reflect the sale');
        $this->assertTrue($cf['balanced'], 'Cash flow must be balanced');
    }
}
