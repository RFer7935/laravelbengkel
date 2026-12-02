<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FinancialStatementService;
use App\Services\JournalService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K95i: perbaikan E2E (neraca per entitas, 422 stok kurang, CRUD gudang dari Pengaturan, form Item Keluar). */
class K95iE2eFixesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
    }

    private function entry(Entity $e, string $ref, float $amount): void
    {
        app(JournalService::class)->createEntry(
            ['entity_id' => $e->id, 'entry_date' => '2027-01-10', 'posting_period' => '2027-01', 'description' => "Jual {$ref}", 'entry_number' => "JRN-K95I-{$ref}"],
            [
                ['account_code' => '1-1110', 'debit' => $amount, 'credit' => 0],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => $amount],
            ]
        );
    }

    public function test_balance_sheet_per_entity_is_balanced_when_sale_is_split_across_owners(): void
    {
        $blm = Entity::where('code', 'BLM')->firstOrFail();
        $saldoAwal = Entity::opening();
        $this->entry($blm, 'A', 400000);
        $this->entry($saldoAwal, 'B', 100000);

        $svc = app(FinancialStatementService::class);
        foreach ([$blm, $saldoAwal] as $e) {
            $bs = $svc->balanceSheet('2027-01-31', $e->id);
            $this->assertTrue($bs['balanced'], "neraca {$e->code} harus seimbang");
            $this->assertEquals($e->id === $blm->id ? 400000 : 100000, $bs['laba_tahun_berjalan']);
        }
        $this->assertTrue($svc->balanceSheet('2027-01-31')['balanced']);
    }

    public function test_stock_out_shortage_returns_422_not_500(): void
    {
        $wh = Warehouse::create(['name' => 'Gudang K95i', 'code' => 'WH-I', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $product = Product::create([
            'name' => 'Kampas I', 'sku' => 'KMP-I', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 80000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $product->id, 'entity_id' => Entity::opening()->id, 'warehouse_id' => $wh->id,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Sup'], [])->id, 'purchase_price' => 40000, 'unit_cost' => 40000,
            'quantity_received' => 5, 'quantity_remaining' => 5, 'unit_id' => $unit->id, 'received_at' => '2026-12-01',
        ]);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $product->id, 'quantity' => 50, 'from_warehouse_id' => $wh->id,
        ])->assertStatus(422)->assertJsonFragment(['success' => false]);

        // skip_opening: Saldo Awal dianggap habis, stok 2027 tidak ada -> pesan khusus, tetap 422, dan tidak ada yang terpotong.
        $res = $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $product->id, 'quantity' => 1, 'from_warehouse_id' => $wh->id, 'opening_mode' => 'skip_opening',
        ])->assertStatus(422);
        $this->assertStringContainsString('Saldo Awal dianggap habis', $res->json('message'));
        $this->assertEquals(5, (float) StockBatch::where('product_id', $product->id)->sum('quantity_remaining'));
    }

    public function test_warehouse_crud_via_api_as_used_by_settings_tab(): void
    {
        $this->actingAs($this->admin)->postJson('/api/warehouses', ['code' => 'WH-X', 'name' => 'Gudang X', 'address' => 'Jl. Satu', 'is_active' => true])
            ->assertCreated();
        $this->actingAs($this->admin)->postJson('/api/warehouses', ['code' => 'WH-X', 'name' => 'Duplikat'])->assertStatus(422);

        $id = Warehouse::where('code', 'WH-X')->value('id');
        $this->actingAs($this->admin)->putJson("/api/warehouses/{$id}", ['name' => 'Gudang X2', 'code' => 'WH-X'])->assertOk();
        $this->actingAs($this->admin)->putJson("/api/warehouses/{$id}", ['is_active' => false])->assertOk();
        $this->assertFalse((bool) Warehouse::find($id)->is_active);
        $this->assertSame('Gudang X2', Warehouse::find($id)->name);
    }

    public function test_settings_page_has_separate_entitas_and_gudang_tabs_and_item_keluar_hides_target(): void
    {
        $html = $this->actingAs($this->admin)->get('/admin/settings')->assertOk()->getContent();
        $this->assertStringContainsString('data-tab="entitas"', $html);
        $this->assertStringContainsString('data-tab-panel="entitas"', $html);
        $this->assertStringContainsString('data-tab="gudang"', $html);
        $this->assertStringContainsString('id="warehouse-table-body"', $html);

        $wh = $this->actingAs($this->admin)->get('/dashboard-warehouse')->assertOk()->getContent();
        $this->assertStringContainsString("'mv-to-entity-wrap').classList.toggle('hidden', type === 'out')", $wh);
    }
}
