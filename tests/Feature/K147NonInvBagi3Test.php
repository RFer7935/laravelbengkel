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
 * K147: barang Non-Inventaris dengan pilihan "Bagi rata 3 pemilik" dibagi sama besar seperti jasa.
 * tests/ di-gitignore: git add -f.
 */
class K147NonInvBagi3Test extends TestCase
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

    public function test_k147_odd_amounts_split_equally_and_sum_to_the_sale_amount(): void
    {
        $this->sell($this->ni(62000, true));
        $o = $this->omzets();
        $this->assertEqualsWithDelta(62000, array_sum($o), 0.001);
        $this->assertCount(3, $o);
        // tiga bagian sama (selisih paling banyak 1 sen), sisa pembulatan ke pemilik terakhir
        $this->assertEqualsWithDelta(20666.67, min($o) + 0.01, 0.011);
        $this->assertLessThanOrEqual(0.011, max($o) - min($o));
        $this->assertEqualsWithDelta(0, $this->today()['MSY']['today']['modal'], 0.001);

        $this->sell($this->ni(100, true));
        $o2 = $this->omzets();
        $this->assertEqualsWithDelta(62100, array_sum($o2), 0.001);
        $this->assertEqualsWithDelta(100, array_sum($o2) - 62000, 0.001);
        $this->assertBalanced();
    }

    public function test_k147_breakdown_matches_table_and_names_the_reason(): void
    {
        $this->sell($this->ni(62000, true));
        $date = now()->toDateString();
        foreach ($this->today() as $code => $c) {
            if (! in_array($code, ['MSY', 'BLM', 'DNL'], true)) {
                continue;
            }
            foreach (['omzet', 'total'] as $col) {
                $r = $this->actingAs($this->admin)->getJson("/api/owner-settlements/breakdown?entity_id={$c['entity_id']}&date=$date&column=$col")->assertOk();
                $this->assertEqualsWithDelta($c['today'][$col], $r->json('total'), 0.005, "$code $col");
                $this->assertEqualsWithDelta($r->json('total'), collect($r->json('lines'))->sum('amount'), 0.005);
            }
            $r = $this->actingAs($this->admin)->getJson("/api/owner-settlements/breakdown?entity_id={$c['entity_id']}&date=$date&column=omzet")->json();
            $this->assertSame('Non-Inventaris', $r['lines'][0]['items'][0]['kind']);
            $this->assertStringContainsString('Bagi rata 3 pemilik (Non-Inventaris)', $r['lines'][0]['items'][0]['reason']);
        }
    }

    public function test_k147_single_owner_product_is_unchanged(): void
    {
        $this->sell($this->ni(62000, false));
        $o = $this->omzets();
        $this->assertEquals(62000, $o['MSY']);
        $this->assertEquals(0, $o['BLM']);
        $this->assertEquals(0, $o['DNL']);
    }

    public function test_k147_void_and_return_reverse_the_split(): void
    {
        $sale = $this->sell($this->ni(62000, true));
        app(SaleReturnService::class)->processReturn($sale->id, [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1]]);
        foreach ($this->omzets() as $code => $v) {
            $this->assertEqualsWithDelta(0, $v, 0.005, "retur $code");
        }
        $this->assertBalanced();

        $sale2 = $this->sell($this->ni(100, true));
        $sale2->update(['status' => Sale::STATUS_VOIDED, 'voided_at' => now(), 'voided_by' => $this->admin->id]);
        app(SaleJournalService::class)->createReverseForVoidedSale($sale2->fresh());
        foreach ($this->omzets() as $code => $v) {
            $this->assertEqualsWithDelta(0, $v, 0.005, "void $code");
        }
        $this->assertEqualsWithDelta(0, (float) IntercompanyEntry::sum('amount'), 0.005);
        $this->assertBalanced();
    }

    public function test_k147_product_api_stores_split_only_for_non_inventory(): void
    {
        $p = $this->ni(1000, false);
        $this->actingAs($this->admin)->putJson("/api/products/{$p->id}", ['owner_split' => true])->assertOk();
        $this->assertTrue($p->fresh()->owner_split);
        $this->actingAs($this->admin)->putJson("/api/products/{$p->id}", ['owner_split' => false])->assertOk();
        $this->assertFalse($p->fresh()->owner_split);

        $this->actingAs($this->admin)->putJson("/api/products/{$p->id}", ['owner_split' => true])->assertOk();
        $this->actingAs($this->admin)->putJson("/api/products/{$p->id}", ['product_type' => 'product'])->assertOk();
        $this->assertFalse($p->fresh()->owner_split);

        $new = $this->actingAs($this->admin)->postJson('/api/products', [
            'name' => 'Mur Bagi', 'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'product_type' => 'non_inventory', 'owner_split' => true,
            'price_tier_1' => 500, 'price_tier_2' => 500, 'price_tier_3' => 500, 'price_tier_4' => 500,
        ])->assertCreated();
        $this->assertTrue(Product::findOrFail($new->json('id'))->owner_split);
    }

    public function test_k147_master_data_form_offers_the_split_choice(): void
    {
        $src = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('Bagi rata 3 pemilik (seperti jasa)', $src);
        $this->assertStringContainsString("owner_split: productType === 'non_inventory'", $src);
    }
}
