<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** K95c: alokasi OPEX per entitas (100% / persen) + laporan keuangan per entitas. */
class K95cExpenseAllocationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Entity $msy;
    protected Entity $blm;
    protected Entity $dnl;
    protected Entity $abc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        Auth::login($this->admin);

        $this->msy = Entity::where('code', 'MSY')->firstOrFail();
        $this->blm = Entity::where('code', 'BLM')->firstOrFail();
        $this->dnl = Entity::where('code', 'DNL')->firstOrFail();
        $this->abc = Entity::abc();
    }

    private function submit(array $extra, int $amount = 300000)
    {
        return $this->actingAs($this->admin)->postJson('/api/expenses', $extra + [
            'description'  => 'Listrik toko',
            'category'     => 'Kebersihan',
            'amount'       => $amount,
            'expense_date' => now()->subDays(2)->toDateString(),
        ]);
    }

    private function approve(int $id)
    {
        return $this->actingAs($this->admin)->postJson("/api/expenses/{$id}/approve")->assertOk();
    }

    public function test_single_entity_abc_creates_one_entry_for_abc(): void
    {
        $id = $this->submit(['allocation_mode' => 'single', 'entity_id' => $this->abc->id])->assertCreated()->json('id');
        $this->approve($id);

        $entries = JournalEntry::where('description', 'like', 'Pengeluaran%')->get();
        $this->assertCount(1, $entries);
        $this->assertEquals($this->abc->id, $entries[0]->entity_id);
        $this->assertDatabaseHas('expense_allocations', ['expense_id' => $id, 'entity_id' => $this->abc->id, 'amount' => 300000, 'percent' => 100]);
    }

    public function test_single_rejects_saldo_awal_entity(): void
    {
        $this->submit(['allocation_mode' => 'single', 'entity_id' => Entity::opening()->id])->assertStatus(422);
    }

    public function test_percent_split_creates_one_entry_per_entity(): void
    {
        $id = $this->submit([
            'allocation_mode' => 'percent',
            'allocations' => [
                ['entity_id' => $this->msy->id, 'percent' => 50],
                ['entity_id' => $this->blm->id, 'percent' => 30],
                ['entity_id' => $this->dnl->id, 'percent' => 20],
            ],
        ])->assertCreated()->json('id');
        $this->approve($id);

        // K95g: sisi pemilik saja (jurnal talangan ABC bereferensi ic_payer:*)
        $entries = JournalEntry::with('lines')->where('description', 'like', 'Pengeluaran%')->where('reference_type', 'not like', 'ic_payer:%')->get()->keyBy('entity_id');
        $this->assertCount(3, $entries);
        $this->assertEquals(150000, $entries[$this->msy->id]->lines->sum('debit'));
        $this->assertEquals(90000, $entries[$this->blm->id]->lines->sum('debit'));
        $this->assertEquals(60000, $entries[$this->dnl->id]->lines->sum('debit'));
        $this->assertNull(Expense::find($id)->entity_id);
    }

    public function test_percent_not_100_is_rejected(): void
    {
        $res = $this->submit([
            'allocation_mode' => 'percent',
            'allocations' => [
                ['entity_id' => $this->msy->id, 'percent' => 50],
                ['entity_id' => $this->blm->id, 'percent' => 30],
                ['entity_id' => $this->dnl->id, 'percent' => 10],
            ],
        ]);

        $res->assertStatus(422);
        $this->assertStringContainsString('Total persentase harus 100%', json_encode($res->json(), JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, Expense::count());
    }

    public function test_rounding_remainder_goes_to_last_row_and_sums_exactly(): void
    {
        $id = $this->submit([
            'allocation_mode' => 'percent',
            'allocations' => [
                ['entity_id' => $this->msy->id, 'percent' => 33.33],
                ['entity_id' => $this->blm->id, 'percent' => 33.33],
                ['entity_id' => $this->dnl->id, 'percent' => 33.34],
            ],
        ], 100000)->assertCreated()->json('id');

        $amounts = Expense::find($id)->allocations()->orderBy('id')->pluck('amount')->map(fn ($a) => (float) $a)->all();
        $this->assertEquals([33330.0, 33330.0, 33340.0], $amounts);
        $this->assertEquals(100000, array_sum($amounts));
    }

    public function test_balance_sheet_and_income_statement_filter_by_entity(): void
    {
        $id = $this->submit([
            'allocation_mode' => 'percent',
            'allocations' => [
                ['entity_id' => $this->msy->id, 'percent' => 60],
                ['entity_id' => $this->blm->id, 'percent' => 40],
            ],
        ])->assertCreated()->json('id');
        $this->approve($id);

        // pengeluaran 2 hari lalu jatuh ke tahun lalu pada 1-2 Januari, jadi rentang dihitung dari tanggal itu
        $from = now()->subDays(2)->startOfYear()->toDateString();
        $to = now()->toDateString();

        $is = fn (?int $eid) => $this->actingAs($this->admin)
            ->getJson("/api/financial-statements/income-statement?from={$from}&to={$to}" . ($eid ? "&entity_id={$eid}" : ''))
            ->assertOk()->json('beban_usaha');

        $this->assertEquals(300000, $is(null));
        $this->assertEquals(180000, $is($this->msy->id));
        $this->assertEquals(120000, $is($this->blm->id));
        $this->assertEquals(0, $is($this->dnl->id));

        $bs = $this->actingAs($this->admin)
            ->getJson("/api/financial-statements/balance-sheet?to={$to}&entity_id={$this->msy->id}")
            ->assertOk()->json();
        // K95g: kas keluar dari ABC; MSY hanya berutang antar-entitas ke ABC (2-1400)
        $this->assertEqualsWithDelta(0, $bs['total_assets'], 0.01);
        $this->assertEqualsWithDelta(180000, $bs['total_liabilities'], 0.01);
    }

    public function test_profit_loss_per_entity_opex_uses_allocations(): void
    {
        $id = $this->submit([
            'allocation_mode' => 'percent',
            'allocations' => [
                ['entity_id' => $this->msy->id, 'percent' => 70],
                ['entity_id' => $this->abc->id, 'percent' => 30],
            ],
        ])->assertCreated()->json('id');
        $this->approve($id);

        // K95: rentang eksplisit; default = bulan berjalan, dan pengeluaran 2 hari lalu jatuh ke bulan lalu di awal bulan
        $range = '?from=' . now()->subDays(2)->startOfYear()->toDateString() . '&to=' . now()->toDateString();
        $rows = collect($this->actingAs($this->admin)->getJson('/api/reports/profit-loss' . $range)->assertOk()->json('internal_breakdown'));
        $this->assertEquals(210000, $rows->firstWhere('entity_id', $this->msy->id)['opex']);
        $this->assertEquals(90000, $rows->firstWhere('entity_id', $this->abc->id)['opex']);
        $this->assertEquals(0, $rows->firstWhere('entity_id', $this->dnl->id)['opex']);
    }

    public function test_legacy_payload_without_mode_still_works(): void
    {
        $id = $this->submit(['allocation_type' => 'Dibagi Rata'])->assertCreated()->json('id');
        $this->assertSame(3, Expense::find($id)->allocations()->count());
        $this->assertEquals(300000, (float) Expense::find($id)->allocations()->sum('amount'));
    }
}
