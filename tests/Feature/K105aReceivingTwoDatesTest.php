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

/** K105a: bon masuk punya Tanggal Faktur (received_date) dan Tanggal Barang Datang (arrival_date). */
class K105aReceivingTwoDatesTest extends TestCase
{
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
        $this->warehouse = Warehouse::create(['entity_id' => $this->entity->id, 'name' => 'GU', 'code' => 'GU', 'is_active' => true]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $this->product = Product::create([
            'sku' => 'SKU-K105A', 'name' => 'Oli Mesin',
            'category_id' => Category::create(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::create(['name' => 'Honda'])->id,
            'base_unit_id' => $this->pcs->id, 'product_type' => 'product', 'price_tier_1' => 50000,
        ]);
    }

    private function payload(string $no, array $extra = []): array
    {
        return array_merge([
            'receipt_number' => $no,
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => '2026-12-01',
            'tax_mode' => 'non',
            'items' => [['product_id' => $this->product->id, 'quantity' => 10, 'unit_id' => $this->pcs->id, 'purchase_price' => 10000]],
        ], $extra);
    }

    private function bon(string $no, array $extra = []): int
    {
        return $this->postJson('/api/warehouse/receiving', $this->payload($no, $extra))->assertOk()->json('data.receiving_id');
    }

    private function journalDate(string $type, int $id): string
    {
        return JournalEntry::where('reference_type', $type)->where('reference_id', $id)->firstOrFail()->entry_date->toDateString();
    }

    public function test_cod_with_different_dates_uses_arrival_date_for_batch_and_journal(): void
    {
        $id = $this->bon('K105-1', ['arrival_date' => '2026-12-05']);

        $gr = GoodsReceiving::find($id);
        $this->assertSame('2026-12-01', $gr->received_date->toDateString());
        $this->assertSame('2026-12-05', $gr->arrival_date->toDateString());
        $this->assertSame('2026-12-05', StockBatch::where('receiving_id', $id)->firstOrFail()->received_at->toDateString());
        $this->assertSame('2026-12-05', $this->journalDate(GoodsReceiving::class, $id));

        $row = collect($this->getJson('/api/warehouse/receiving-history')->assertOk()->json())->firstWhere('id', $id);
        $this->assertSame('01/12/2026', $row['received_date']);
        $this->assertSame('05/12/2026', $row['arrival_date']);
        $detail = $this->getJson("/api/warehouse/receiving-detail/{$id}")->assertOk()->json('receiving');
        $this->assertSame('2026-12-01', $detail['received_date']);
        $this->assertSame('2026-12-05', $detail['arrival_date']);

        // filter tanggal tetap memakai Tanggal Faktur
        $this->assertCount(1, $this->getJson('/api/warehouse/receiving-history?date_from=2026-12-01&date_to=2026-12-01')->json());
        $this->assertCount(0, $this->getJson('/api/warehouse/receiving-history?date_from=2026-12-05&date_to=2026-12-05')->json());
    }

    public function test_payload_without_arrival_date_falls_back_to_invoice_date(): void
    {
        $id = $this->bon('K105-2');

        $this->assertSame('2026-12-01', GoodsReceiving::find($id)->arrival_date->toDateString());
        $this->assertSame('2026-12-01', StockBatch::where('receiving_id', $id)->firstOrFail()->received_at->toDateString());
    }

    public function test_cbd_has_no_arrival_date_until_marked_arrived_with_a_date(): void
    {
        $id = $this->bon('K105-3', ['arrival_status' => 'in_transit', 'arrival_date' => '2026-12-09']);

        $gr = GoodsReceiving::find($id);
        $this->assertNull($gr->arrival_date);
        $this->assertSame('2026-12-01', $this->journalDate(GoodsReceiving::class, $id));

        $this->postJson("/api/warehouse/receiving/{$id}/arrive", ['arrival_date' => '2026-12-07'])->assertOk();

        $this->assertSame('2026-12-07', GoodsReceiving::find($id)->arrival_date->toDateString());
        $this->assertSame('2026-12-07', StockBatch::where('receiving_id', $id)->firstOrFail()->received_at->toDateString());
        $this->assertSame('2026-12-07', $this->journalDate('receiving_arrival', $id));
    }

    public function test_arrive_without_date_defaults_to_today(): void
    {
        $id = $this->bon('K105-4', ['arrival_status' => 'in_transit']);
        $this->postJson("/api/warehouse/receiving/{$id}/arrive")->assertOk();

        $this->assertSame(now()->toDateString(), GoodsReceiving::find($id)->arrival_date->toDateString());
    }

    public function test_edit_moves_arrival_date_of_batch_and_journal_but_not_invoice_date(): void
    {
        $id = $this->bon('K105-5', ['arrival_date' => '2026-12-05']);
        $itemId = GoodsReceiving::find($id)->items()->value('id');

        $this->putJson("/api/warehouse/receiving/{$id}", [
            'supplier_id' => $this->supplier->id,
            'received_date' => '2026-12-02',
            'arrival_date' => '2026-12-06',
            'tax_mode' => 'non',
            'items' => [['id' => $itemId, 'product_id' => $this->product->id, 'quantity' => 10, 'unit_id' => $this->pcs->id, 'purchase_price' => 10000]],
        ])->assertOk();

        $gr = GoodsReceiving::find($id);
        $this->assertSame('2026-12-02', $gr->received_date->toDateString());
        $this->assertSame('2026-12-06', $gr->arrival_date->toDateString());
        $this->assertSame('2026-12-06', StockBatch::where('receiving_id', $id)->firstOrFail()->received_at->toDateString());
        $this->assertSame('2026-12-06', $this->journalDate(GoodsReceiving::class, $id));
        $this->assertEquals(100000, (float) $gr->total_akhir);
    }
}
