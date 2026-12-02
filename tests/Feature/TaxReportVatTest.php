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
 * Regression test: Tax-report must read VAT from the consolidated journal
 * (entity_id = NULL) because sales journals in this system are written to the
 * consolidated book with entity_id = NULL.
 * tests/Feature/ is in .gitignore; git add -f required after commit.
 */
class TaxReportVatTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $gudang1;
    protected Entity $gudang2;
    /** @var JournalService */
    protected $journalService;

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

        $this->gudang1 = Entity::create(['name' => 'Gudang A', 'is_active' => true, 'kind' => 'owner']);
        $this->gudang2 = Entity::create(['name' => 'Gudang B', 'is_active' => true, 'kind' => 'owner']);

        $this->journalService = app(JournalService::class);
    }

    /**
     * Test: VAT (output and input) must be read from the consolidated journal
     * with entity_id = NULL, not filtered by entity_id.
     * This prevents the bug where output VAT shows Rp 0 because sales journals
     * have entity_id = NULL but the query filtered by entity->id.
     */
    public function test_tax_report_reads_vat_from_consolidated_journal(): void
    {
        $year = 2026;

        // Month 7: output VAT credit 7,095,872.07 (2-4110)
        // Journal entry balanced: Debit 1-1110 = Credit 2-4110
        // (represents receipt where VAT equals the amount)
        $this->journalService->createEntry(
            [
                'entry_date' => "{$year}-07-15",
                'posting_period' => "{$year}-07",
                'description' => 'PPN Keluar Juli',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 7095872.07, 'credit' => 0, 'memo' => 'Kas Kecil'],
                ['account_code' => '2-4110', 'debit' => 0, 'credit' => 7095872.07, 'memo' => 'PPN Keluar'],
            ]
        );

        // Month 8: output VAT credit 7,225,205.82 (2-4110)
        $this->journalService->createEntry(
            [
                'entry_date' => "{$year}-08-15",
                'posting_period' => "{$year}-08",
                'description' => 'PPN Keluar Agustus',
            ],
            [
                ['account_code' => '1-1110', 'debit' => 7225205.82, 'credit' => 0, 'memo' => 'Kas Kecil'],
                ['account_code' => '2-4110', 'debit' => 0, 'credit' => 7225205.82, 'memo' => 'PPN Keluar'],
            ]
        );

        // Input VAT: 1-1410 debit 44,000
        // Journal entry balanced: Debit 1-1410 + Credit 1-1110 = 44,000
        $this->journalService->createEntry(
            [
                'entry_date' => "{$year}-07-10",
                'posting_period' => "{$year}-07",
                'description' => 'PPN Masukan Juli',
            ],
            [
                ['account_code' => '1-1410', 'debit' => 44000, 'credit' => 0, 'memo' => 'PPN Masukan'],
                ['account_code' => '1-1110', 'debit' => 0, 'credit' => 44000, 'memo' => 'Kas Kecil'],
            ]
        );

        // Call tax-report endpoint (consolidated, no entity_id filter)
        $response = $this->getJson("/api/accounting/tax-report?year={$year}");
        $response->assertStatus(200);

        $data = $response->json();

        // Get monthly data from first entity
        $firstEntity = $data['entities'][0] ?? null;
        $this->assertNotNull($firstEntity, 'Response should contain at least one entity.');

        $monthly = collect($firstEntity['monthly']);

        // Assert month 7 output VAT equals seeded credit
        $month7 = $monthly->firstWhere('month', 7);
        $this->assertNotNull($month7, 'Month 7 should exist in monthly data.');
        $this->assertEqualsWithDelta(7095872.07, $month7['ppn_omzet'], 0.01,
            'Month 7 output VAT should equal seeded credit 7,095,872.07.');

        // Assert month 8 output VAT equals seeded credit
        $month8 = $monthly->firstWhere('month', 8);
        $this->assertNotNull($month8, 'Month 8 should exist in monthly data.');
        $this->assertEqualsWithDelta(7225205.82, $month8['ppn_omzet'], 0.01,
            'Month 8 output VAT should equal seeded credit 7,225,205.82.');

        // Expected yearly total (sum of monthly output VAT credits)
        $expectedPpnTerutang = 7095872.07 + 7225205.82;

        // Assert yearly ppn_terutang equals sum of monthly credits (top-level field)
        $this->assertEqualsWithDelta($expectedPpnTerutang, $data['ppn_terutang'], 0.01,
            'Yearly ppn_terutang should equal sum of monthly output VAT credits.');

        // Assert input VAT is reported (top-level field)
        $this->assertEqualsWithDelta(44000.0, $data['ppn_masukan'], 0.01,
            'Input VAT should be reported as 44,000.');

        // Assert no double counting: with 2 entities, yearly total must not be multiplied
        // (VAT counted once at company level, not once per entity)
        $doubledValue = $expectedPpnTerutang * count($data['entities']);
        $this->assertNotEqualsWithDelta($doubledValue, $data['ppn_terutang'], 0.01,
            'VAT must not be multiplied by number of entities (double-counting prevention).');

        // Monthly input VAT should also be company-level (44,000 in July)
        $month7Input = $month7['ppn_pembelian'] ?? 0;
        $this->assertEqualsWithDelta(44000.0, $month7Input, 0.01,
            'Month 7 input VAT should be 44,000 from the 1-1410 debit entry.');
    }
}