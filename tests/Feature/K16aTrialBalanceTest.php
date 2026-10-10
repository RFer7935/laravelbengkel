<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Role;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Services\JournalService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class K16aTrialBalanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected JournalService $journalService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->user = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);
        $this->actingAs($this->user);

        $this->journalService = app(JournalService::class);
    }

    public function test_trial_balance_total_balanced_with_inactive_account_and_contra_account(): void
    {
        // Journal 1: Dr 1-1110 (Kas) 200.000 / Cr 4-1100 (Pendapatan) 200.000 — normal
        $this->journalService->createEntry(
            ['entry_date' => '2026-10-01', 'posting_period' => '2026-10', 'description' => 'Sale 1'],
            [
                ['account_code' => '1-1110', 'debit' => 200000, 'credit' => 0, 'memo' => 'Kas', 'sort_order' => 1],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 200000, 'memo' => 'Pendapatan', 'sort_order' => 2],
            ]
        );

        // Journal 2: Dr 1-1120 (Bank BCA) 100.000 / Cr 4-1100 (Pendapatan) 100.000 — normal
        $this->journalService->createEntry(
            ['entry_date' => '2026-10-05', 'posting_period' => '2026-10', 'description' => 'Sale 2'],
            [
                ['account_code' => '1-1120', 'debit' => 100000, 'credit' => 0, 'memo' => 'Bank', 'sort_order' => 1],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 100000, 'memo' => 'Pendapatan', 'sort_order' => 2],
            ]
        );

// Journal 3: Contra — Dr 1-1110 50.000 / Cr 4-1500 (Potongan Jual, debit-normal contra) 50.000
        // 4-1500 is a contra-revenue (normal_balance = debit per seed). Credit to it = negative balance.
        $this->journalService->createEntry(
            ['entry_date' => '2026-10-10', 'posting_period' => '2026-10', 'description' => 'Discount contra'],
            [
                ['account_code' => '1-1110', 'debit' => 50000, 'credit' => 0, 'memo' => 'Cash', 'sort_order' => 1],
                ['account_code' => '4-1500', 'debit' => 0, 'credit' => 50000, 'memo' => 'Discount', 'sort_order' => 2],
            ]
        );

        // Journal 4: Dr 1-1110 300.000 / Cr 1-9999 (INACTIVE account) 300.000
        // Make 1-9999 inactive so it is excluded by is_active filter
        ChartOfAccount::create([
            'code' => '1-9999', 'name' => 'Test Inactive',
            'type' => 'asset', 'normal_balance' => 'debit', 'is_active' => false,
            'entity_id' => null, 'node_type' => 'detail', 'currency' => 'IDR',
            'group_code' => 1,
        ]);

        $this->journalService->createEntry(
            ['entry_date' => '2026-10-15', 'posting_period' => '2026-10', 'description' => 'Inactive counter'],
            [
                ['account_code' => '1-1110', 'debit' => 300000, 'credit' => 0, 'memo' => 'Kas', 'sort_order' => 1],
                ['account_code' => '1-9999', 'debit' => 0, 'credit' => 300000, 'memo' => 'Inactive', 'sort_order' => 2],
            ]
        );

        // Request trial balance for Oct 2026
        $response = $this->getJson('/api/accounting/trial-balance?month=10&year=2026');
        $response->assertStatus(200);

        $data = $response->json('consolidated');

        // Total must equal sum of displayed per-account rows
        $sumDebit = collect($data['accounts'])->sum('debit_total');
        $sumCredit = collect($data['accounts'])->sum('credit_total');

        // The consolidated total must match the sum of displayed rows
        $this->assertEqualsWithDelta($sumDebit, $data['total_debit'], 0.01,
            "total_debit must equal sum of displayed debit_total columns");
        $this->assertEqualsWithDelta($sumCredit, $data['total_credit'], 0.01,
            "total_credit must equal sum of displayed credit_total columns");

        // Trial balance must be balanced: total_debit == total_credit
        $this->assertEqualsWithDelta($data['total_debit'], $data['total_credit'], 0.01,
            "Trial balance total must be balanced (debit == credit)");

        // Also verify against raw SQL: SUM(debit) == SUM(credit) over all journal lines
        $sqlDebit = (float) JournalEntry::join('journal_lines', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->sum('journal_lines.debit');
        $sqlCredit = (float) JournalEntry::join('journal_lines', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->sum('journal_lines.credit');
        $this->assertEqualsWithDelta($sqlDebit, $sqlCredit, 0.01, "Raw journal lines must balance");
        // Total must account for all journal movement (no silently omitted accounts)
        $this->assertEqualsWithDelta($sqlDebit, $data['total_debit'], 0.01,
            "Trial balance total_debit must account for all journal lines including inactive accounts");
    }

    public function test_contra_account_negative_balance_in_opposite_column(): void
    {
        // 4-1500 (contra-revenue, debit-normal) credited → negative balance → appears in credit column
        $this->journalService->createEntry(
            ['entry_date' => '2026-10-01', 'posting_period' => '2026-10', 'description' => 'Discount contra'],
            [
                ['account_code' => '4-1100', 'debit' => 50000, 'credit' => 0, 'memo' => 'Revenue offset', 'sort_order' => 1],
                ['account_code' => '4-1500', 'debit' => 0, 'credit' => 50000, 'memo' => 'Discount', 'sort_order' => 2],
            ]
        );

        $response = $this->getJson('/api/accounting/trial-balance?month=10&year=2026');
        $response->assertStatus(200);

        $accounts = collect($response->json('consolidated.accounts'))->keyBy('code');
        $contra = $accounts['4-1500'];

        $this->assertNotNull($contra, 'Contra account 4-1500 must appear in trial balance');
        $this->assertEqualsWithDelta(0, $contra['debit_total'], 0.01, '4-1500 debit_total must be 0');
        $this->assertEqualsWithDelta(50000, $contra['credit_total'], 0.01, '4-1500 credit_total must be 50000 (opposite column)');

        // Total must be balanced
        $data = $response->json('consolidated');
        $this->assertEqualsWithDelta($data['total_debit'], $data['total_credit'], 0.01,
            "Trial balance must be balanced even with contra accounts");
    }
}
