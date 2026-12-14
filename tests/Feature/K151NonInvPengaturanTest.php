<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\IntercompanyEntry;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Services\OwnerSettlementService;
use App\Services\SaleJournalService;
use App\Services\SaleReturnService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K151: saklar Pengaturan "Omzet Barang Non-Inventaris" membagi rata SEMUA Non-Inventaris (hanya penjualan sesudah dinyalakan).
 * tests/ di-gitignore: git add -f.
 */
class K151NonInvPengaturanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kasir;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
    }

    private function ni(float $price, bool $split): Product
    {
        return Product::create([
            'name' => 'Baut ' . uniqid(), 'sku' => 'NI-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'price_tier_1' => $price, 'is_tax_exempt' => false, 'product_type' => 'non_inventory',
            'owner_entity_id' => Entity::where('code', 'MSY')->firstOrFail()->id, 'owner_split' => $split,
        ]);
    }

    private function sell(Product $p, float $qty = 1): Sale
    {
        $this->actingAs($this->kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none',
            'items' => [['product_id' => $p->id, 'quantity' => $qty, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 100000000,
        ])->assertCreated();

        return Sale::latest('id')->firstOrFail();
    }

    /** @return array<string,array> kode pemilik => baris overview hari ini */
    private function today(): array
    {
        return collect(app(OwnerSettlementService::class)->overview(now()->toDateString())['creditors'])->keyBy('code')->all();
    }

    private function omzets(): array
    {
        return array_map(fn ($c) => round($c['today']['omzet'], 2), array_intersect_key($this->today(), array_flip(['MSY', 'BLM', 'DNL'])));
    }

    private function assertBalanced(): void
    {
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta($e->lines->sum('debit'), $e->lines->sum('credit'), 0.01, "Jurnal {$e->id} tidak seimbang");
        }
    }

    private function setting(string $v)
    {
        return $this->actingAs($this->admin)->putJson('/api/tax-settings', ['tax_rate' => 11, 'non_inventory_revenue_split' => $v]);
    }

    public function test_k151_setting_off_keeps_per_product_behaviour(): void
    {
        $this->sell($this->ni(62000, false));
        $o = $this->omzets();
        $this->assertEquals(62000, $o['MSY']);
        $this->assertEquals(0, $o['BLM']);
        $this->sell($this->ni(100, true)); // K147 per barang tetap jalan
        $this->assertEqualsWithDelta(62100, array_sum($this->omzets()), 0.001);
        $this->assertGreaterThan(0, $this->omzets()['BLM']);
    }

    public function test_k151_setting_on_splits_single_owner_product_with_exact_remainder(): void
    {
        $this->setting('equal_owners')->assertOk()->assertJsonPath('non_inventory_revenue_split', 'equal_owners');
        $this->sell($this->ni(100, false)); // pemilik tunggal MSY, tanpa owner_split
        $o = $this->omzets();
        $this->assertEqualsWithDelta(100, array_sum($o), 0.0001);
        $this->assertEquals(33.33, $o['MSY']);
        $this->assertEquals(33.33, $o['BLM']);
        $this->assertEquals(33.34, $o['DNL']); // sisa pembulatan ke pemilik terakhir
        $this->assertBalanced();
    }

    public function test_k151_return_reverses_and_breakdown_matches(): void
    {
        $this->setting('equal_owners')->assertOk();
        $sale = $this->sell($this->ni(62000, false));
        $date = now()->toDateString();
        foreach ($this->today() as $code => $c) {
            if (! in_array($code, ['MSY', 'BLM', 'DNL'], true)) {
                continue;
            }
            $r = $this->actingAs($this->admin)->getJson("/api/owner-settlements/breakdown?entity_id={$c['entity_id']}&date=$date&column=omzet")->assertOk();
            $this->assertEqualsWithDelta($c['today']['omzet'], $r->json('total'), 0.005, $code);
            $this->assertStringContainsString('Bagi rata 3 pemilik (pengaturan Non-Inventaris)', $r->json('lines.0.items.0.reason'));
        }
        app(SaleReturnService::class)->processReturn($sale->id, [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1]]);
        foreach ($this->omzets() as $code => $v) {
            $this->assertEqualsWithDelta(0, $v, 0.005, "retur $code");
        }
        $this->assertBalanced();
    }

    public function test_k151_past_sales_are_not_rewritten_when_switched_on(): void
    {
        $old = $this->sell($this->ni(62000, false));
        $this->travel(5)->seconds();
        $this->setting('equal_owners')->assertOk();
        $this->assertEquals(62000, $this->omzets()['MSY']); // penjualan lama tetap di MSY
        app(SaleReturnService::class)->processReturn($old->id, [['sale_item_id' => $old->items()->first()->id, 'quantity' => 1]]);
        foreach ($this->omzets() as $code => $v) {
            $this->assertEqualsWithDelta(0, $v, 0.005, "retur lama $code"); // dibalik ke MSY, bukan dibagi 3
        }
        $this->assertBalanced();
    }

    public function test_k151_settings_api_validation_and_switch_back(): void
    {
        $this->setting('bukan')->assertStatus(422);
        $this->actingAs($this->admin)->getJson('/api/tax-settings')->assertOk()->assertJsonPath('non_inventory_revenue_split', 'per_product');
        $this->setting('equal_owners')->assertOk();
        $this->setting('per_product')->assertOk()->assertJsonPath('non_inventory_revenue_split', 'per_product');
        $this->sell($this->ni(62000, false));
        $this->assertEquals(62000, $this->omzets()['MSY']);
        $this->actingAs($this->kasir)->putJson('/api/tax-settings', ['tax_rate' => 11, 'non_inventory_revenue_split' => 'equal_owners'])->assertForbidden();
    }

    public function test_k151_settings_and_master_data_views_have_the_option(): void
    {
        $s = file_get_contents(resource_path('views/admin/settings.blade.php'));
        $this->assertStringContainsString('id="ni-split-input"', $s);
        $this->assertStringContainsString('non_inventory_revenue_split: document.getElementById("ni-split-input").value', $s);
        $m = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('Pengaturan: semua Non-Inventaris dibagi rata 3 pemilik', $m);
    }
}
