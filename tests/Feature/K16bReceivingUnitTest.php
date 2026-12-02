<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K16bReceivingUnitTest extends TestCase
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

        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();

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
        ]);
    }

    public function test_receiving_payload_quantity_not_double_converted(): void
    {
        $this->actingAs($this->user);

        $this->product->unitConversions()->create([
            'from_unit_id' => $this->dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 10,
        ]);

        $response = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'RCV-K16B-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_id' => $this->dus->id,
                    'purchase_price' => 100000,
                    'discount_percent' => 0,
                    'second_discount_percent' => 0,
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $receivingId = GoodsReceiving::where('receipt_number', 'RCV-K16B-001')->value('id');
        $item = GoodsReceivingItem::where('receiving_id', $receivingId)->first();

        $this->assertEquals(2, $item->quantity, 'goods_receiving_items.quantity should be 2 (typed quantity)');
        $this->assertEqualsWithDelta(20, $item->quantity_in_base_unit, 0.001, 'quantity_in_base_unit should be 20');

        $batch = StockBatch::where('product_id', $this->product->id)->first();
        $this->assertEqualsWithDelta(20, $batch->quantity_received, 0.001, 'stock_batches.quantity_received should be 20');
        $this->assertEquals($this->pcs->id, $batch->unit_id, 'Batch unit should be base unit (Pcs)');

        $journalDebit = JournalLine::whereHas('journalEntry', function ($q) use ($receivingId) {
            $q->where('reference_type', GoodsReceiving::class)
              ->where('reference_id', $receivingId);
        })->sum('debit');

        $this->assertEqualsWithDelta(200000, $journalDebit, 0.01, 'Journal debit should equal total_price = 2 * 100000 = 200000');
    }
}