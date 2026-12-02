<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Tests\TestCase;

class K92dCbdCodTest extends TestCase
{
    protected User $user;
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);
        $this->user = User::factory()->create(['role_id' => $role->id, 'is_active' => true]);

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
        $this->warehouse = Warehouse::create([
            'entity_id' => $this->entity->id, 'name' => 'GU', 'code' => 'GU', 'is_active' => true,
        ]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $this->product = Product::create([
            'sku' => 'SKU-K92D', 'name' => 'Oli Mesin',
            'category_id' => Category::create(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::create(['name' => 'Honda'])->id,
            'base_unit_id' => $this->pcs->id, 'product_type' => 'product', 'price_tier_1' => 50000,
        ]);
        $this->actingAs($this->user);
    }

    private function bon(string $no, array $extra = []): int
    {
        $r = $this->postJson('/api/warehouse/receiving', array_merge([
            'receipt_number' => $no,
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'tax_mode' => 'exclude',
            'pajak_persen' => 11,
            'pajak_nominal' => 11000,
            'items' => [[
                'product_id' => $this->product->id, 'quantity' => 10,
                'unit_id' => $this->pcs->id, 'purchase_price' => 10000,
            ]],
        ], $extra));
        $r->assertOk();

        return $r->json('data.receiving_id');
    }

    /** Saldo akun dari jurnal: [debit - kredit]. */
    private function net(string $code): float
    {
        return (float) \DB::table('journal_lines as l')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.code', $code)
            ->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) as n')->value('n');
    }

    private function balanceSheet(): array
    {
        $r = $this->getJson('/api/financial-statements/balance-sheet?to=' . now()->toDateString());
        $r->assertOk();

        return $r->json();
    }

    public function test_cbd_save_makes_no_stock_and_journal_goes_to_in_transit(): void
    {
        $id = $this->bon('CBD-1', ['arrival_status' => 'in_transit']);

        $gr = GoodsReceiving::find($id);
        $this->assertSame('in_transit', $gr->arrival_status);
        $this->assertSame(0, StockBatch::where('receiving_id', $id)->count());

        $this->assertEquals(100000, $this->net('1-2020'));
        $this->assertEquals(0, $this->net('1-2010'));
        $this->assertEquals(11000, $this->net('1-1410'));
        $this->assertEquals(-111000, $this->net('2-1101'));

        $report = $this->getJson('/api/warehouse/stock-report')->assertOk();
        $this->assertEquals(0, $report->json('total_stock'));
        $this->assertEquals(0, StockBatch::where('product_id', $this->product->id)->sum('quantity_remaining'));
    }

    public function test_arrive_moves_stock_and_journal_and_second_call_is_422(): void
    {
        $id = $this->bon('CBD-2', ['arrival_status' => 'in_transit']);

        $this->postJson("/api/warehouse/receiving/{$id}/arrive")->assertOk();

        $batch = StockBatch::where('receiving_id', $id)->firstOrFail();
        $this->assertEquals(10, $batch->quantity_remaining);
        $this->assertEquals(10000, (float) $batch->unit_cost);
        $this->assertEquals(100000, $this->net('1-2010'));
        $this->assertEquals(0, $this->net('1-2020'));
        $this->assertEquals(-111000, $this->net('2-1101'));

        $gr = GoodsReceiving::find($id);
        $this->assertSame('arrived', $gr->arrival_status);
        $this->assertNotNull($gr->arrived_at);
        $this->assertSame($this->user->id, $gr->arrived_by);

        $this->postJson("/api/warehouse/receiving/{$id}/arrive")->assertStatus(422);
        $this->assertSame(1, StockBatch::where('receiving_id', $id)->count());
        $this->assertSame(1, JournalEntry::where('reference_type', 'receiving_arrival')->count());
    }

    public function test_old_payload_without_arrival_status_behaves_as_cod(): void
    {
        $id = $this->bon('COD-1');

        $this->assertSame('arrived', GoodsReceiving::find($id)->arrival_status);
        // K92i D5: COD langsung = datang saat disimpan
        $this->assertNotNull(GoodsReceiving::find($id)->arrived_at);
        $this->assertSame($this->user->id, (int) GoodsReceiving::find($id)->arrived_by);
        $this->assertEquals(10, StockBatch::where('receiving_id', $id)->sum('quantity_remaining'));
        $this->assertEquals(100000, $this->net('1-2010'));
        $this->assertEquals(0, $this->net('1-2020'));

        // bon COD tidak bisa ditekan "barang sudah datang"
        $this->postJson("/api/warehouse/receiving/{$id}/arrive")->assertStatus(422);
    }

    public function test_balance_sheet_balances_with_open_cbd_bon_and_after_arrival(): void
    {
        $id = $this->bon('CBD-3', ['arrival_status' => 'in_transit']);

        $bs = $this->balanceSheet();
        $this->assertTrue($bs['balanced'], 'neraca harus seimbang saat bon CBD terbuka');
        $codes = collect($bs['assets_detail'])->pluck('balance', 'code');
        $this->assertEquals(100000, $codes['1-2020']);
        $this->assertArrayNotHasKey('1-2010', $codes->all());

        $this->postJson("/api/warehouse/receiving/{$id}/arrive")->assertOk();

        $bs = $this->balanceSheet();
        $this->assertTrue($bs['balanced'], 'neraca harus seimbang setelah barang datang');
        $codes = collect($bs['assets_detail'])->pluck('balance', 'code');
        $this->assertEquals(100000, $codes['1-2010']);
        $this->assertArrayNotHasKey('1-2020', $codes->all());
    }

    public function test_history_filters_by_arrival_status_and_batch_endpoint_supports_cbd(): void
    {
        $cod = $this->bon('COD-2');
        $cbd = $this->bon('CBD-4', ['arrival_status' => 'in_transit']);

        $inTransit = $this->getJson('/api/warehouse/receiving-history?arrival_status=in_transit')->assertOk()->json();
        $this->assertSame([$cbd], array_column($inTransit, 'id'));
        $this->assertSame('in_transit', $inTransit[0]['arrival_status']);

        $arrived = $this->getJson('/api/warehouse/receiving-history?arrival_status=arrived')->assertOk()->json();
        $this->assertSame([$cod], array_column($arrived, 'id'));

        $r = $this->postJson('/api/warehouse/receiving-batch', [
            'receipt_number' => 'CBD-B1',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'arrival_status' => 'in_transit',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_id' => $this->pcs->id, 'purchase_price' => 5000]],
        ])->assertOk();
        $this->assertSame(0, StockBatch::where('receiving_id', $r->json('data.receiving_id'))->count());
        $this->assertNull(GoodsReceiving::find($r->json('data.receiving_id'))->arrived_at);

        // COD via batch: arrived_at + arrived_by terisi (K92i D5)
        $r2 = $this->postJson('/api/warehouse/receiving-batch', [
            'receipt_number' => 'COD-B2',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_id' => $this->pcs->id, 'purchase_price' => 5000]],
        ])->assertOk();
        $g2 = GoodsReceiving::find($r2->json('data.receiving_id'));
        $this->assertNotNull($g2->arrived_at);
        $this->assertSame($this->user->id, (int) $g2->arrived_by);
        $this->getJson('/api/warehouse/receiving-detail/' . $r->json('data.receiving_id'))
            ->assertOk()->assertJsonPath('receiving.arrival_status', 'in_transit');
    }
}
