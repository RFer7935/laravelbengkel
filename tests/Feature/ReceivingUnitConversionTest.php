<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for unit conversion in receiving (P2).
 * tests dir .gitignored; git add -f required.
 */
class ReceivingUnitConversionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Unit $dus;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed chart of accounts for journal entries
        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();

        // Assign role super_admin (needed for warehouse routes)
        $adminRole = Role::firstOrCreate(
            ['name' => 'super_admin'],
            ['label' => 'Super Admin']
        );
        $this->user->role_id = $adminRole->id;
        $this->user->save();

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
        $this->warehouse = Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Utama WH',
            'code' => 'GU',
            'is_active' => true,
        ]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);

        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $this->dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'Dus']);

        $category = \App\Models\Category::create(['name' => 'Sparepart']);
        $brand = \App\Models\Brand::create(['name' => 'Honda']);

        $this->product = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Oli Mesin',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 50000,
            'price_tier_2' => 55000,
            'price_tier_3' => 60000,
            'price_tier_4' => 45000,
        ]);
    }

    /**
     * (a) 2 Dus with rule Dus→Pcs factor 12 → batch quantity_received 24, unit_id base,
     *     unit_cost = net line / 24.
     */
    public function test_receiving_with_conversion_dus_to_pcs(): void
    {
        $this->actingAs($this->user);

        // Create unit conversion: 1 Dus = 12 Pcs
        $this->product->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);

        // Receive 2 Dus @ 300000 per Dus, no discounts
        // total_price = 600000, baseQty = 24 Pcs
        $response = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'RCV-CONV-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_id' => $this->dus->id,
                    'purchase_price' => 300000,
                    'discount_percent' => 0,
                    'second_discount_percent' => 0,
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $receivingId = GoodsReceiving::where('receipt_number', 'RCV-CONV-001')->value('id');

        // Check the receiving item
        $item = GoodsReceivingItem::where('receiving_id', $receivingId)->first();
        $this->assertNotNull($item);
        $this->assertEquals(2, $item->quantity); // typed quantity = 2 Dus
        $this->assertEqualsWithDelta(24, $item->quantity_in_base_unit, 0.001, 'quantity_in_base_unit should be 24');

        // Check the stock batch
        $batch = StockBatch::where('product_id', $this->product->id)->first();
        $this->assertNotNull($batch);
        $this->assertEqualsWithDelta(24, $batch->quantity_received, 0.001, 'Batch quantity_received should be 24 (base units)');
        $this->assertEqualsWithDelta(24, $batch->quantity_remaining, 0.001, 'Batch quantity_remaining should be 24 (base units)');
        $this->assertEquals($this->pcs->id, $batch->unit_id, 'Batch unit should be base unit (Pcs)');
        // unit_cost = total_price / base_qty = 600000 / 24 = 25000
        $this->assertEqualsWithDelta(25000, (float) $batch->unit_cost, 0.01, 'unit_cost should be 600000 / 24 = 25000');

        // Verify journal
        $journal = JournalEntry::where('reference_type', GoodsReceiving::class)
            ->where('reference_id', $receivingId)
            ->first();
        $this->assertNotNull($journal, 'Journal should be created');
    }

    /**
     * (b) Reverse rule works: base = Dus, rule Pcs→Dus factor.
     *     1 Pcs = factor × Dus. Receiving in Pcs converts to base Dus.
     */
    public function test_receiving_with_reverse_rule(): void
    {
        $this->actingAs($this->user);

        // Product with Dus as base unit
        $productDus = Product::create([
            'sku' => 'SKU-DUS',
            'name' => 'Produk Dus',
            'category_id' => \App\Models\Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'brand_id' => \App\Models\Brand::firstOrCreate(['name' => 'Honda'])->id,
            'base_unit_id' => $this->dus->id, // base is Dus
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 100000,
            'price_tier_3' => 100000,
            'price_tier_4' => 100000,
        ]);

        // Reverse rule: 1 Dus = 12 Pcs (stored as base→container: from=Dus, to=Pcs, factor=12)
        $productDus->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);

        // Receive 12 Pcs → should convert to base (Dus): 12 Pcs * (1/12) = 1 Dus
        $response = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'RCV-CONV-REV',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $productDus->id,
                    'quantity' => 12,
                    'unit_id' => $this->pcs->id,
                    'purchase_price' => 100000,
                ],
            ],
        ]);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));

        $batch = StockBatch::where('product_id', $productDus->id)->first();
        $this->assertNotNull($batch);
        $this->assertEqualsWithDelta(1, $batch->quantity_received, 0.001, '12 Pcs should convert to 1 Dus (base unit)');
        $this->assertEquals($productDus->base_unit_id, $batch->unit_id, 'StockBatch unit should be Dus (base)');

        $item = GoodsReceivingItem::first();
        $this->assertEquals(12, $item->quantity); // typed qty preserved
        $this->assertEqualsWithDelta(1, $item->quantity_in_base_unit, 0.001);
    }

    /**
     * (c) Unit without rule → 422, no GoodsReceiving created.
     */
    public function test_receiving_without_conversion_rule_returns_422(): void
    {
        $this->actingAs($this->user);

        // Product base_unit = Pcs, receiving in Dus with NO conversion rule → must fail
        $response = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'RCV-CONV-FAIL',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_id' => $this->dus->id,
                    'purchase_price' => 300000,
                ],
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJson(['success' => false]);
        $this->assertStringContainsString('konversi', strtolower($response->json('message')));

        // No GoodsReceiving should be created
        $this->assertDatabaseMissing('goods_receivings', ['receipt_number' => 'RCV-CONV-FAIL']);
        $this->assertDatabaseMissing('stock_batches', ['product_id' => $this->product->id]);
    }

    /**
     * (d) Base unit → unchanged behaviour (factor = 1, no rule needed).
     */
    public function test_receiving_with_base_unit_unchanged(): void
    {
        $this->actingAs($this->user);

        $response = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'RCV-BASE-UNIT',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 100,
                    'unit_id' => $this->pcs->id, // Pcs = base unit
                    'purchase_price' => 50000,
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $receivingId = GoodsReceiving::where('receipt_number', 'RCV-BASE-UNIT')->value('id');
        $item = GoodsReceivingItem::where('receiving_id', $receivingId)->first();
        $this->assertEquals(100, $item->quantity);
        $this->assertEqualsWithDelta(100, $item->quantity_in_base_unit, 0.001);

        $batch = StockBatch::where('product_id', $this->product->id)->first();
        $this->assertEqualsWithDelta(100, $batch->quantity_received, 0.001);
        $this->assertEquals($this->pcs->id, $batch->unit_id);
        $this->assertEqualsWithDelta(50000, (float) $batch->unit_cost, 0.01);
    }

    /**
     * (e) Σ(batch qty × unit_cost) == total_akhir − pajak_nominal still holds.
     */
    public function test_stock_value_sum_matches_total_minus_tax(): void
    {
        $this->actingAs($this->user);

        $this->product->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);

        // 2 Dus @ 300000, 10% discount, pot_faktur 50000, pajak_nominal 11000
        $response = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'RCV-VALUE-SUM',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'no_faktur' => 'Faktur-001',
            'pot_faktur' => 50000,
            'pajak_nominal' => 11000,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_id' => $this->dus->id,
                    'purchase_price' => 300000,
                    'discount_percent' => 10,
                ],
            ],
        ]);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));

        $receiving = GoodsReceiving::where('receipt_number', 'RCV-VALUE-SUM')->first();
        $targetPersediaan = $receiving->total_akhir - $receiving->pajak_nominal;

        // Σ(batch qty × unit_cost)
        $batch = StockBatch::where('receiving_id', $receiving->id)->first();
        $actualPersediaan = $batch->quantity_received * $batch->unit_cost;

        $this->assertEqualsWithDelta(
            $targetPersediaan,
            $actualPersediaan,
            0.01,
            'Σ(batch qty × unit_cost) should equal total_akhir - pajak_nominal'
        );
    }
}
