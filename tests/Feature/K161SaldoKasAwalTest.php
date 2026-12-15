<?php

namespace Tests\Feature;

use App\Models\CashDeposit;
use App\Models\ClosedPeriod;
use App\Models\Entity;
use App\Models\Role;
use App\Models\User;
use App\Services\CashDepositService;
use App\Services\IntercompanyService;
use App\Services\OwnerSettlementService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * K161: halaman Saldo Kas (Saldo Kas Awal / Tambah Saldo Kas). Dr kas/bank, Cr 3-1000 MODAL per entitas.
 * tests/ di-gitignore: git add -f.
 */
class K161SaldoKasAwalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
    }

    private function cash(Entity $e, array $codes = ['1-1110', '1-1120']): float
    {
        return app(OwnerSettlementService::class)->cash($e->id, $codes);
    }

    public function test_k161_posting_makes_balanced_journal_and_lets_a_rejected_setoran_through(): void
    {
        $abc = Entity::abc();
        $blm = Entity::where('code', 'BLM')->firstOrFail();
        app(IntercompanyService::class)->record($abc->id, $blm->id, 100000, 'sale', 'sale', 1, now(), 'uji');
        $os = app(OwnerSettlementService::class);

        try {
            $os->post($blm->id, 100000, now()->toDateString(), '1-1110', null, $this->admin->id);
            $this->fail('Setoran harus ditolak saat kas ABC kosong.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $this->actingAs($this->admin)->postJson('/api/cash-deposits', [
            'date' => now()->toDateString(), 'entity_id' => $abc->id, 'cash_account_code' => '1-1110',
            'type' => 'opening', 'amount' => 500000, 'note' => 'modal awal',
        ])->assertCreated();

        $dep = CashDeposit::firstOrFail();
        $entry = \App\Models\JournalEntry::with('lines.account')->findOrFail($dep->journal_entry_id);
        $this->assertSame($abc->id, $entry->entity_id);
        $this->assertEqualsWithDelta(500000, $entry->lines->sum('debit'), 0.01);
        $this->assertEqualsWithDelta(500000, $entry->lines->sum('credit'), 0.01);
        $this->assertSame(500000.0, (float) $entry->lines->firstWhere('account.code', '1-1110')->debit);
        $this->assertSame(500000.0, (float) $entry->lines->firstWhere('account.code', '3-1000')->credit);
        $this->assertSame(500000.0, $this->cash($abc));

        $os->post($blm->id, 100000, now()->toDateString(), '1-1110', null, $this->admin->id);
        $this->assertSame(400000.0, $this->cash($abc));
    }

    public function test_k161_void_reverses_and_cannot_repeat(): void
    {
        $blm = Entity::where('code', 'BLM')->firstOrFail();
        $svc = app(CashDepositService::class);
        $dep = $svc->post($blm->id, '1-1120', 'topup', 250000, now()->toDateString(), null, $this->admin->id);
        $this->assertSame(250000.0, $this->cash($blm, ['1-1120']));

        $this->actingAs($this->admin)->postJson("/api/cash-deposits/{$dep->id}/void")->assertOk();

        $this->assertSame(0.0, $this->cash($blm, ['1-1120']));
        $this->assertNotNull($dep->fresh()->voided_at);
        $this->assertSame($this->admin->id, $dep->fresh()->voided_by);
        $this->assertSame(2, \App\Models\JournalEntry::where('entity_id', $blm->id)->count()); // asli + pembalik, tidak ada yang dihapus
        $this->actingAs($this->admin)->postJson("/api/cash-deposits/{$dep->id}/void")->assertStatus(422);
    }

    public function test_k161_closed_year_is_rejected_for_post_and_void(): void
    {
        $blm = Entity::where('code', 'BLM')->firstOrFail();
        $svc = app(CashDepositService::class);
        $dep = $svc->post($blm->id, '1-1110', 'opening', 100000, '2026-03-01', null, $this->admin->id);
        ClosedPeriod::create(['year' => 2026, 'closed_at' => now(), 'closed_by' => $this->admin->id]);

        $this->actingAs($this->admin)->postJson('/api/cash-deposits', [
            'date' => '2026-06-01', 'entity_id' => $blm->id, 'cash_account_code' => '1-1110', 'type' => 'topup', 'amount' => 1000,
        ])->assertStatus(422)->assertJsonPath('error_code', 'period_closed');
        $this->actingAs($this->admin)->postJson("/api/cash-deposits/{$dep->id}/void")->assertStatus(422);
        $this->assertSame(1, CashDeposit::count());
        $this->assertNull($dep->fresh()->voided_at);
    }

    public function test_k161_only_super_admin_and_page_and_overview_render(): void
    {
        $abc = Entity::abc();
        $body = ['date' => now()->toDateString(), 'entity_id' => $abc->id, 'cash_account_code' => '1-1110', 'type' => 'opening', 'amount' => 1000];
        $this->actingAs($this->kasir)->postJson('/api/cash-deposits', $body)->assertForbidden();
        $this->actingAs($this->kasir)->getJson('/api/cash-deposits')->assertForbidden();
        $this->actingAs($this->kasir)->get('/admin/saldo-kas')->assertForbidden();

        $this->actingAs($this->admin)->postJson('/api/cash-deposits', $body)->assertCreated();
        $this->actingAs($this->admin)->get('/admin/saldo-kas')->assertOk()->assertSee('Saldo Kas Awal')->assertSee('Tambah Saldo Kas');
        $row = collect($this->actingAs($this->admin)->getJson('/api/cash-deposits')->assertOk()->json('entities'))->firstWhere('entity_id', $abc->id);
        $this->assertEquals(1000, $row['opening']);
        $this->assertEquals(1000, $row['cash']);
        $this->assertEquals(1000, $row['total']);
    }
}
