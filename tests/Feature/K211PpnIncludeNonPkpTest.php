<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K211: toko non-PKP, bon Include: pajak tersimpan 0 (tidak dipungut) tapi nota menulis "Harga sudah termasuk PPN"
 * tanpa nominal. Total dan jurnal tidak berubah. tests/ di-gitignore: git add -f.
 */
class K211PpnIncludeNonPkpTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);
    }

    private function nonPkp(): void
    {
        Entity::query()->update(['is_pkp' => false]);
    }

    private function product(int $qty = 5, bool $exempt = false, ?string $owner = null): Product
    {
        $p = Product::create([
            'name' => 'P ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => $exempt, 'product_type' => 'product',
        ]);
        $entity = $owner ? Entity::where('code', $owner)->firstOrFail() : Entity::firstOrCreate(['name' => 'Gudang Utama']);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $entity->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => $qty, 'quantity_remaining' => $qty,
            'unit_id' => $p->base_unit_id, 'received_at' => now(),
        ]);

        return $p;
    }

    private function sell(Product $p, int $qty, string $mode = 'include'): Sale
    {
        $r = $this->actingAs($this->kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => $mode,
            'items' => [['product_id' => $p->id, 'quantity' => $qty, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 100000000,
        ])->assertCreated();

        return Sale::findOrFail($r->json('data.id'));
    }

    private function assertFlag(Sale $sale, bool $flag): void
    {
        $this->actingAs($this->admin)->getJson('/api/sales/' . $sale->id)->assertOk()->assertJsonPath('ppn_included', $flag);
        $row = collect($this->getJson('/api/sales')->assertOk()->json())->firstWhere('id', $sale->id);
        $this->assertSame($flag, $row['ppn_included']);
        $this->getJson('/api/sales/' . $sale->id . '/preview')->assertOk()->assertJsonPath('ppn_included', $flag);
    }

    public function test_non_pkp_include_saves_no_tax_but_flags_price_as_ppn_inclusive(): void
    {
        $this->nonPkp();
        $sale = $this->sell($this->product(), 2);

        $this->assertEquals(0, (float) $sale->tax_amount);
        $this->assertEquals(200000, (float) $sale->grand_total);
        foreach (JournalEntry::with('lines.account')->get() as $e) {
            $this->assertEquals(0, $e->lines->filter(fn ($l) => $l->account?->code === '2-4110')->sum('credit'));
            $this->assertEqualsWithDelta($e->lines->sum('debit'), $e->lines->sum('credit'), 0.01);
        }
        $this->assertFlag($sale, true);
        $html = view('exports.sale-receipt-pdf', ['sale' => $sale->fresh(), 'cfg' => \App\Support\ReceiptSettings::all(), 'outstanding' => null])->render();
        $this->assertStringContainsString('Harga sudah termasuk PPN', $html);
    }

    public function test_pkp_include_exempt_only_and_other_modes_are_not_flagged(): void
    {
        $pkp = $this->sell($this->product(), 1);
        $this->assertEquals(9909.91, (float) $pkp->tax_amount);
        $this->assertFlag($pkp, false);

        $this->nonPkp();
        $this->assertFlag($this->sell($this->product(5, true), 1), false);
        $this->assertFlag($this->sell($this->product(), 1, 'exclude'), false);
        $this->assertFlag($this->sell($this->product(), 1, 'none'), false);
    }

    public function test_preview_with_sale_id_matches_saved_result_even_when_bon_used_the_last_stock(): void
    {
        Entity::where('code', 'BLM')->update(['is_pkp' => false]);
        $p = $this->product(2, false, 'BLM');
        $sale = $this->sell($p, 2); // stok habis
        $items = [['product_id' => $p->id, 'quantity' => 2]];

        // Tanpa kredit stok bon lama, simulasi tak menemukan batch BLM dan menganggapnya kena PPN.
        $this->actingAs($this->admin)->postJson('/api/sales/pkp-preview', ['items' => $items])->assertOk()->assertJsonPath('shares.0', 1);
        $this->postJson('/api/sales/pkp-preview', ['items' => $items, 'sale_id' => $sale->id])->assertOk()->assertJsonPath('shares.0', 0);

        $this->putJson('/api/sales/' . $sale->id . '/items', ['tax_mode' => 'include', 'items' => $items])->assertOk();
        $this->assertEquals(0, (float) $sale->fresh()->tax_amount);
    }

    public function test_preview_rejects_unauthorised_or_invalid_sale(): void
    {
        $p = $this->product();
        $sale = $this->sell($p, 1);
        $body = ['items' => [['product_id' => $p->id, 'quantity' => 1]]];

        $this->kasir->role->permissions()->detach(\App\Models\Permission::where('name', 'ubah_bon_penjualan')->pluck('id'));
        $this->actingAs($this->kasir->fresh())->postJson('/api/sales/pkp-preview', $body + ['sale_id' => $sale->id])->assertForbidden();
        $this->actingAs($this->admin)->postJson('/api/sales/pkp-preview', $body + ['sale_id' => 999999])->assertStatus(422);
        $sale->update(['status' => Sale::STATUS_VOIDED]);
        $this->postJson('/api/sales/pkp-preview', $body + ['sale_id' => $sale->id])->assertStatus(422);
    }
}
