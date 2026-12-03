<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K97c: saklar PKP per entitas. PPN hanya atas barang dari batch entitas PKP dan jasa untuk pemilik PKP.
 * tests/ di-gitignore: git add -f.
 */
class K97cPkpTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;
    private User $admin;
    private Unit $unit;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'S']);
    }

    private function owner(string $code): Entity
    {
        return Entity::where('code', $code)->firstOrFail();
    }

    /** Produk Rp100.000; $stocks = [[kode entitas, qty, hari lalu diterima]]. Batch terbaru dipakai dulu (LIFO). */
    private function product(array $stocks): Product
    {
        $p = Product::create([
            'name' => 'Barang ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        foreach ($stocks as [$code, $qty, $daysAgo]) {
            StockBatch::create([
                'product_id' => $p->id, 'entity_id' => $this->owner($code)->id, 'supplier_id' => $this->supplier->id,
                'purchase_price' => 60000, 'unit_cost' => 60000, 'quantity_received' => $qty, 'quantity_remaining' => $qty,
                'unit_id' => $this->unit->id, 'received_at' => now()->subDays($daysAgo),
            ]);
        }

        return $p;
    }

    private function sell(array $lines, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->kasir)->postJson('/api/sales', $extra + [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1], 'price_tier_used' => 1], $lines),
            'payment_method' => 'cash', 'cash_received' => 100000000,
        ]);
    }

    /** Kredit satu akun pada jurnal sisi pemilik penjualan (reference sale_ic_<id>); 0 bila tak ada jurnalnya. */
    private function ownerCredit(Sale $sale, string $code, string $entityCode): float
    {
        $entry = JournalEntry::where('reference_type', 'sale_ic_' . $this->owner($entityCode)->id)->where('reference_id', $sale->id)->with('lines.account')->first();

        return $entry ? round((float) $entry->lines->filter(fn ($l) => $l->account?->code === $code)->sum('credit'), 2) : 0.0;
    }

    private function abcCredit(Sale $sale, string $code): float
    {
        $entry = JournalEntry::where('reference_type', Sale::class)->where('reference_id', $sale->id)->with('lines.account')->firstOrFail();

        return round((float) $entry->lines->filter(fn ($l) => $l->account?->code === $code)->sum('credit'), 2);
    }

    private function assertAllBalanced(): void
    {
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta($e->lines->sum('debit'), $e->lines->sum('credit'), 0.01, "Jurnal {$e->id} tidak seimbang");
        }
    }

    public function test_all_pkp_behaves_exactly_as_before(): void
    {
        $this->assertTrue(\App\Services\PkpService::allPkp());
        $this->actingAs($this->kasir)->getJson('/api/tax-settings')->assertOk()->assertJson(['all_pkp' => true]);
        $this->actingAs($this->kasir)->postJson('/api/sales/pkp-preview', ['items' => [['product_id' => $this->product([['MSY', 5, 1]])->id, 'quantity' => 2]]])
            ->assertOk()->assertJson(['all_pkp' => true, 'shares' => [1], 'service_share' => 1]);

        $p = $this->product([['MSY', 5, 1]]);
        $this->sell([[$p, 3]])->assertCreated();
        $sale = Sale::latest('id')->first();

        $this->assertEquals(33000, (float) $sale->tax_amount);
        $this->assertEquals(333000, (float) $sale->grand_total);
        $this->assertEquals(33000, (float) $sale->items->first()->tax_amount);
        $this->assertEquals(300000, $this->ownerCredit($sale, '4-1100', 'MSY'));
        $this->assertEquals(33000, $this->ownerCredit($sale, '2-4110', 'MSY'));
        $this->assertEquals(0, $this->abcCredit($sale, '2-4110'));
        $this->assertAllBalanced();
    }

    public function test_non_pkp_batch_owner_charges_no_ppn_while_pkp_line_still_does(): void
    {
        $this->owner('BLM')->update(['is_pkp' => false]);
        $blmGoods = $this->product([['BLM', 5, 1]]);
        $msyGoods = $this->product([['MSY', 5, 1]]);

        $this->sell([[$blmGoods, 2], [$msyGoods, 1]])->assertCreated();
        $sale = Sale::latest('id')->first();
        $items = $sale->items->keyBy('product_id');

        $this->assertEquals(0, (float) $items[$blmGoods->id]->tax_amount);
        $this->assertEquals(11000, (float) $items[$msyGoods->id]->tax_amount);
        $this->assertEquals(11000, (float) $sale->tax_amount);
        $this->assertEquals(311000, (float) $sale->grand_total); // 300.000 + PPN 11.000 saja atas baris MSY
        $this->assertEquals(0, $this->ownerCredit($sale, '2-4110', 'BLM'));
        $this->assertEquals(200000, $this->ownerCredit($sale, '4-1100', 'BLM'));
        $this->assertEquals(11000, $this->ownerCredit($sale, '2-4110', 'MSY'));
        $this->assertAllBalanced();
    }

    public function test_include_mode_non_pkp_whole_price_is_revenue(): void
    {
        $this->owner('BLM')->update(['is_pkp' => false]);
        $this->sell([[$this->product([['BLM', 5, 1]]), 1]], ['tax_mode' => 'include'])->assertCreated();
        $sale = Sale::latest('id')->first();

        $this->assertEquals(0, (float) $sale->tax_amount);
        $this->assertEquals(100000, (float) $sale->grand_total);
        $this->assertEquals(100000, $this->ownerCredit($sale, '4-1100', 'BLM'));
        $this->assertEquals(0, $this->ownerCredit($sale, '2-4110', 'BLM'));
        $this->assertAllBalanced();
    }

    public function test_mixed_item_charges_ppn_only_on_the_pkp_slice_share(): void
    {
        $this->owner('BLM')->update(['is_pkp' => false]);
        // LIFO: MSY (lebih baru) 5 dulu, lalu BLM 2 dari batch lama
        $p = $this->product([['BLM', 5, 3], ['MSY', 5, 1]]);

        $preview = $this->actingAs($this->kasir)->postJson('/api/sales/pkp-preview', ['items' => [['product_id' => $p->id, 'quantity' => 7]]])
            ->assertOk()->json();
        $this->assertFalse($preview['all_pkp']);
        $this->assertEqualsWithDelta(5 / 7, $preview['shares'][0], 0.0001);

        $this->sell([[$p, 7]])->assertCreated();
        $sale = Sale::latest('id')->first();

        $this->assertEquals(55000, (float) $sale->tax_amount); // 11% x (700.000 x 5/7)
        $this->assertEquals(755000, (float) $sale->grand_total);
        $this->assertEquals(55000, $this->ownerCredit($sale, '2-4110', 'MSY'));
        $this->assertEquals(0, $this->ownerCredit($sale, '2-4110', 'BLM'));
        $this->assertEquals(200000, $this->ownerCredit($sale, '4-1100', 'BLM'));
        $this->assertAllBalanced();
    }

    public function test_service_ppn_only_on_pkp_owners_thirds(): void
    {
        $this->owner('BLM')->update(['is_pkp' => false]);
        $this->sell([[$this->product([['MSY', 5, 1]]), 1]], ['service_fee' => 30000, 'service_name' => 'Pasang', 'service_taxable' => true])->assertCreated();
        $sale = Sale::latest('id')->first();

        // jasa 30.000 dibagi 3 pemilik (10.000 each); PPN jasa 11% x 30.000 x 2/3 = 2.200, hanya MSY dan DNL (1.100 each)
        $this->assertEquals(2200, (float) $sale->service_tax_amount);
        $this->assertEquals(13200, (float) $sale->tax_amount); // 11.000 barang + 2.200 jasa
        $this->assertEquals(10000, $this->ownerCredit($sale, '4-2000', 'BLM'));
        $this->assertEquals(0, $this->ownerCredit($sale, '2-4110', 'BLM'));
        $this->assertEquals(12100, $this->ownerCredit($sale, '2-4110', 'MSY')); // 11.000 barang + 1.100 jasa
        $this->assertEquals(1100, $this->ownerCredit($sale, '2-4110', 'DNL'));
        $this->assertEquals(0, $this->abcCredit($sale, '2-4110'));
        $this->assertAllBalanced();
    }

    public function test_save_returns_409_when_ppn_differs_from_preview_and_writes_nothing(): void
    {
        $this->owner('BLM')->update(['is_pkp' => false]);
        $p = $this->product([['BLM', 5, 3], ['MSY', 5, 1]]);
        $stockBefore = (float) StockBatch::where('product_id', $p->id)->sum('quantity_remaining');

        // Pratinjau lama: kasir melihat PPN penuh 11% x 700.000 = 77.000, padahal bagian BLM (non-PKP) tidak kena PPN
        $this->actingAs($this->kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude', 'items' => [['product_id' => $p->id, 'quantity' => 7, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 100000000, 'expected_tax' => 77000,
        ])->assertStatus(409)->assertJson(['error_code' => 'ppn_changed', 'message' => 'Stok berubah, PPN dihitung ulang. Periksa total lalu konfirmasi lagi.']);

        $this->assertSame(0, Sale::count());
        $this->assertEquals($stockBefore, (float) StockBatch::where('product_id', $p->id)->sum('quantity_remaining'));

        // Angka yang benar (selisih <= Rp1) lolos
        $this->sell([[$p, 7]], ['expected_tax' => 55000.6])->assertCreated();
        $this->assertSame(1, Sale::count());
    }

    public function test_pkp_flag_is_editable_in_entities_and_tax_report_shows_it(): void
    {
        $blm = $this->owner('BLM');
        $this->actingAs($this->admin)->putJson('/admin/entities/' . $blm->id, ['name' => $blm->name, 'is_pkp' => false])->assertOk()->assertJson(['is_pkp' => false]);
        $this->assertFalse($blm->fresh()->is_pkp);

        // Simpan tanpa mengirim is_pkp (edit inline) tidak mengubah flag
        $this->actingAs($this->admin)->putJson('/admin/entities/' . $blm->id, ['name' => $blm->name])->assertOk();
        $this->assertFalse($blm->fresh()->is_pkp);

        $this->actingAs($this->kasir)->getJson('/api/tax-settings')->assertJson(['all_pkp' => false]);
        $report = $this->actingAs($this->admin)->getJson('/api/accounting/tax-report?entity_id=' . $blm->id . '&year=' . now()->year)->assertOk()->json();
        $this->assertFalse($report['entities'][0]['is_pkp']);
        $this->assertEquals(0, $report['entities'][0]['ppn_keluaran_entitas']);
    }
}
