<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\StockBatch;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseReceivingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        // Assign role so middleware role:super_admin,gudang passes
        $adminRole = \App\Models\Role::firstOrCreate(
            ['name' => 'super_admin'],
            ['label' => 'Super Admin']
        );
        $this->user->role_id = $adminRole->id;
        $this->user->save();
        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);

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

    public function test_it_can_receive_batch_with_stacking_discount()
    {
        $this->actingAs($this->user);

        // disc1 = 10%, disc2 = 5%
        // subtotal = 10 * 50000 = 500000
        // after disc1 = 450000
        // after disc2 = 427500
        // discount_amount = 72500
        $response = $this->postJson('/api/warehouse/receiving-batch', [
            'receipt_number' => 'RECEIPT-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 10,
                    'unit_id' => $this->pcs->id,
                    'purchase_price' => 50000,
                    'discount_percent' => 10,
                    'second_discount_percent' => 5,
                    'description' => 'Test Item',
                    'order_qty' => 10,
                    'type' => 'produk',
                ]
            ]
        ]);

        $response->assertStatus(200);

        $item = GoodsReceivingItem::first();
        $this->assertEquals(10, $item->discount_percent);
        $this->assertEquals(5, $item->second_discount_percent);
        $this->assertEquals(72500, $item->discount_amount);
        $this->assertEquals(427500, $item->total_price);

        $batch = StockBatch::first();
        $this->assertEquals(72500, $batch->discount_amount);
    }

    public function test_it_can_import_csv_products()
    {
        $this->actingAs($this->user);

        $csvContent = "KODE ITEM;NAMA ITEM;MERK;HARGA MODAL (T1);HARGA HET (T2);HARGA JUAL (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "SKU-001;Oli Mesin Honda;Honda;48000;54000;58000;44000\n";
        $csvContent .= "SKU-NEW;Rantai Motor;Federal;75000;85000;90000;70000\n";

        $file = \Illuminate\Http\Testing\File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);

        $p1 = Product::where('sku', 'SKU-001')->first();
        $this->assertEquals('Oli Mesin Honda', $p1->name);
        $this->assertEquals(48000, $p1->price_tier_1);

        $p2 = Product::where('sku', 'SKU-NEW')->first();
        $this->assertNotNull($p2);
        $this->assertEquals('Rantai Motor', $p2->name);
        $this->assertEquals(75000, $p2->price_tier_1);
    }

    public function test_it_can_sort_receiving_history()
    {
        $this->actingAs($this->user);

        GoodsReceiving::create([
            'receipt_number' => 'REC-B',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'received_by' => $this->user->id,
            'received_date' => now()->subDay()->toDateString(),
        ]);

        GoodsReceiving::create([
            'receipt_number' => 'REC-A',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
        ]);

        // Sort by receipt_number ASC
        $response = $this->getJson('/api/warehouse/receiving-history?sort_by=receipt_number&sort_dir=asc');
        $response->assertStatus(200);
        $data = $response->json();
        $this->assertEquals('REC-A', $data[0]['receipt_number']);
        $this->assertEquals('REC-B', $data[1]['receipt_number']);
    }
}
