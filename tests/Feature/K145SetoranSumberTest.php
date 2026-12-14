<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\OwnerSettlementService;
use App\Services\SaleReturnService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K145: angka di tabel Setoran (Modal/Omzet/Jasa/Total) bisa diklik; rincian per nota memakai sumber hitung yang sama.
 * tests/ di-gitignore: git add -f.
 */
class K145SetoranSumberTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kasir;
    private Unit $unit;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'S']);
    }

    private function product(string $type, float $price, ?Entity $owner = null): Product
    {
        return Product::create([
            'name' => ucfirst($type) . ' ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'price_tier_1' => $price, 'is_tax_exempt' => false, 'product_type' => $type,
            'owner_entity_id' => $type === 'non_inventory' ? ($owner ?? Entity::where('code', 'MSY')->firstOrFail())->id : null,
        ]);
    }

    private function batch(Product $p, Entity $owner, float $cost, float $qty, string $when): void
    {
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $owner->id, 'supplier_id' => $this->supplier->id,
            'purchase_price' => $cost, 'unit_cost' => $cost, 'quantity_received' => $qty, 'quantity_remaining' => $qty,
            'unit_id' => $this->unit->id, 'received_at' => $when,
        ]);
    }

    /** Satu nota: 4 kampas (BLM + Modal Awal), 1 baut Non-Inventaris (pemilik bawaan MSY), 1 item jasa. */
    private function mixedSale(): Sale
    {
        $kampas = $this->product('product', 60000);
        $this->batch($kampas, Entity::where('code', 'BLM')->firstOrFail(), 42000, 3, now()->subDays(2));
        $this->batch($kampas, Entity::opening(), 40000, 3, now()->subDay());
        $baut = $this->product('non_inventory', 62000);
        $jasa = $this->product('service', 30000);

        $this->actingAs($this->kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none',
            'items' => [
                ['product_id' => $kampas->id, 'quantity' => 4, 'price_tier_used' => 1],
                ['product_id' => $baut->id, 'quantity' => 1, 'price_tier_used' => 1],
                ['product_id' => $jasa->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash', 'cash_received' => 100000000,
        ])->assertCreated();

        return Sale::latest('id')->firstOrFail();
    }

    private function assertBreakdownMatchesTable(): array
    {
        $date = now()->toDateString();
        $ov = app(OwnerSettlementService::class)->overview($date);
        $checked = 0;
        foreach ($ov['creditors'] as $c) {
            foreach (['modal', 'omzet', 'jasa', 'total'] as $col) {
                $r = $this->actingAs($this->admin)->getJson("/api/owner-settlements/breakdown?entity_id={$c['entity_id']}&date=$date&column=$col")->assertOk();
                $this->assertEqualsWithDelta($c['today'][$col], $r->json('total'), 0.005, "{$c['code']} $col");
                $this->assertEqualsWithDelta($r->json('total'), collect($r->json('lines'))->sum('amount'), 0.005);
                $checked++;
            }
        }
        $this->assertSame(count($ov['creditors']) * 4, $checked);

        return collect($ov['creditors'])->keyBy('code')->all();
    }

    public function test_k145_breakdown_sums_equal_table_for_owner_opening_jasa_and_non_inventory_defaulting_to_msy(): void
    {
        $sale = $this->mixedSale();
        $by = $this->assertBreakdownMatchesTable();

        $this->assertEquals(62000, $by['MSY']['today']['omzet']);
        $this->assertEquals(0, $by['MSY']['today']['modal']);
        $this->assertGreaterThan(0, $by['BLM']['today']['modal']);
        $this->assertGreaterThan(0, $by['SALDO-AWAL']['today']['modal']);
        $this->assertGreaterThan(0, $by['MSY']['today']['jasa']);

        // Ko: "kenapa 62.000 di MSY" -> satu baris nota, barang Non-Inventaris, alasan menyebut pemilik produk
        $msy = Entity::where('code', 'MSY')->firstOrFail();
        $r = $this->actingAs($this->admin)->getJson("/api/owner-settlements/breakdown?entity_id={$msy->id}&date=" . now()->toDateString() . '&column=omzet')->assertOk();
        $this->assertSame($sale->invoice_number, $r->json('lines.0.invoice'));
        $this->assertSame(62000.0, (float) $r->json('lines.0.amount'));
        $this->assertSame('Non-Inventaris', $r->json('lines.0.items.0.kind'));
        $this->assertTrue($r->json('lines.0.items.0.non_inventory'));
        $this->assertStringContainsString('kolom Pemilik produk', $r->json('lines.0.items.0.reason'));

        // jasa: item jasa dijelaskan "bagi rata"
        $j = $this->actingAs($this->admin)->getJson("/api/owner-settlements/breakdown?entity_id={$msy->id}&date=" . now()->toDateString() . '&column=jasa')->assertOk();
        $this->assertStringContainsString('Bagi rata', $j->json('lines.0.items.0.reason'));

        // Modal Awal: baris batch stok Saldo Awal
        $op = Entity::opening();
        $m = $this->actingAs($this->admin)->getJson("/api/owner-settlements/breakdown?entity_id={$op->id}&date=" . now()->toDateString() . '&column=modal')->assertOk();
        $this->assertSame('Barang', $m->json('lines.0.items.0.kind'));
        $this->assertStringContainsString('Modal Awal', $m->json('lines.0.items.0.reason'));
    }

    public function test_k145_breakdown_matches_table_on_hpp_basis_and_after_return(): void
    {
        Setting::set('intercompany_basis', 'hpp');
        $this->mixedSale();
        $this->assertBreakdownMatchesTable();

        Setting::set('intercompany_basis', 'sale_price');
        $sale2 = $this->mixedSale();
        $item = $sale2->items()->whereHas('itemBatches')->firstOrFail();
        app(SaleReturnService::class)->processReturn($sale2->id, [['sale_item_id' => $item->id, 'quantity' => 1]]);
        $this->assertBreakdownMatchesTable();

        // retur ikut tampil sebagai baris negatif pada pemilik slice yang dikembalikan (BLM atau Modal Awal)
        $neg = collect(Entity::whereIn('code', ['BLM', 'SALDO-AWAL'])->pluck('id'))->flatMap(fn ($id) => $this->actingAs($this->admin)
            ->getJson("/api/owner-settlements/breakdown?entity_id=$id&date=" . now()->toDateString() . '&column=omzet')->assertOk()->json('lines'));
        $this->assertTrue($neg->contains(fn ($l) => $l['type'] === 'return' && $l['amount'] < 0));
    }

    public function test_k145_breakdown_permission_and_validation(): void
    {
        $this->mixedSale();
        $date = now()->toDateString();
        $msy = Entity::where('code', 'MSY')->firstOrFail();
        $url = "/api/owner-settlements/breakdown?entity_id={$msy->id}&date=$date&column=omzet";
        $pegawai = User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id, 'is_active' => true]);

        $this->actingAs($this->kasir)->getJson($url)->assertOk();
        $this->actingAs($pegawai)->getJson($url)->assertStatus(403);
        $this->actingAs($this->admin)->getJson("/api/owner-settlements/breakdown?entity_id={$msy->id}&date=$date&column=xx")->assertStatus(422);
        $this->actingAs($this->admin)->getJson('/api/owner-settlements/breakdown?entity_id=' . Entity::abc()->id . "&date=$date&column=omzet")->assertStatus(422);
    }

    public function test_k145_setoran_view_makes_amounts_clickable(): void
    {
        $src = file_get_contents(resource_path('views/admin/setoran.blade.php'));
        $this->assertStringContainsString("cell(c, 'modal')", $src);
        $this->assertStringContainsString("cell(c, 'omzet')", $src);
        $this->assertStringContainsString("cell(c, 'jasa')", $src);
        $this->assertStringContainsString("cell(c, 'total')", $src);
        $this->assertStringContainsString('/api/owner-settlements/breakdown', $src);
        $this->assertStringContainsString('Data Master', $src);
    }
}
