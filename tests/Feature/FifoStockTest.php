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
use App\Models\Sale;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FifoStockTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $andi;
    protected Entity $budi;
    protected Entity $ceci;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $kasirRole = \App\Models\Role::where('name', 'kasir')->first();
        $this->user = User::factory()->create([
            'role_id' => $kasirRole->id,
        ]);

        // Setup common data

        $this->andi = Entity::create(['name' => 'Andi', 'is_active' => true]);
        $this->budi = Entity::create(['name' => 'Budi', 'is_active' => true]);
        $this->ceci = Entity::create(['name' => 'Ceci', 'is_active' => true]);

        $this->supplier = Supplier::create([
            'name' => 'Supplier Utama',
            'contact_person' => 'Joko',
            'phone' => '08123456789',
            'address' => 'Jl. Merdeka 10',
        ]);

        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $category = \App\Models\Category::create(['name' => 'Oli Mesin']);
        $brand = \App\Models\Brand::create(['name' => 'Shell']);

        $this->product = Product::create([
            'sku' => 'SKU-TEST-01',
            'name' => 'Oli Test FIFO',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 95000,
            'price_tier_3' => 90000,
            'price_tier_4' => 85000,
            'min_stock_threshold' => 5,
            'is_flagged_for_alert' => true,
        ]);

        $this->customer = Customer::create([
            'name' => 'Pelanggan Umum',
            'phone' => '089999999',
            'address' => 'Samping Bengkel',
            'business_type' => 'retail',
            'price_tier' => 1,
        ]);
    }

    /**
     * Test aggregated stock is calculated correctly across multiple entities.
     */
    public function test_aggregated_stock_calculation(): void
    {
        StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->budi->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now()->subDays(5),
        ]);

        StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->andi->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 52000,
            'unit_cost' => 52000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $this->pcs->id,
            'received_at' => now()->subDays(2),
        ]);

        $this->assertEquals(15.0, $this->product->fresh()->total_stock);
    }

    /**
     * Test absolute FIFO stock deduction order.
     */
    public function test_fifo_stock_deduction(): void
    {
        // Batch 1: Oldest, Budi (10 units)
        $batchOldest = StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->budi->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now()->subDays(10),
        ]);

        // Batch 2: Newer, Andi (10 units)
        $batchNewer = StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->andi->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 55000,
            'unit_cost' => 55000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now()->subDays(5),
        ]);

        // Act: Make a sale of 12 units
        $response = $this->actingAs($this->user)->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'cash_received' => 2000000,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 12,
                    'unit_price' => 100000,
                ]
            ]
        ]);

        $response->assertStatus(201);

        // Assert:
        // Batch 1 (oldest) should be exhausted (0 remaining)
        // Batch 2 (newer) should have 8 remaining
        $this->assertEquals(0.0, $batchOldest->fresh()->quantity_remaining);
        $this->assertEquals(8.0, $batchNewer->fresh()->quantity_remaining);

        // Verify sale_item_batches records
        $sale = Sale::first();
        $saleItem = $sale->items->first();

        $this->assertCount(2, $saleItem->itemBatches);
        $this->assertEquals(10.0, $saleItem->itemBatches[0]->quantity_deducted);
        $this->assertEquals(50000.0, $saleItem->itemBatches[0]->hpp_at_sale);

        $this->assertEquals(2.0, $saleItem->itemBatches[1]->quantity_deducted);
        $this->assertEquals(55000.0, $saleItem->itemBatches[1]->hpp_at_sale);
    }

    /**
     * Test voiding a sale reverses FIFO stock deductions back to original batches.
     */
    public function test_void_reverses_fifo_deduction(): void
    {
        $batchOldest = StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->budi->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now()->subDays(10),
        ]);

        $batchNewer = StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->andi->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 55000,
            'unit_cost' => 55000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now()->subDays(5),
        ]);

        $this->actingAs($this->user)->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'cash_received' => 2000000,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 12,
                    'unit_price' => 100000,
                ]
            ]
        ]);

        $sale = Sale::first();
        $this->assertEquals(0.0, $batchOldest->fresh()->quantity_remaining);
        $this->assertEquals(8.0, $batchNewer->fresh()->quantity_remaining);

        // Set up a super_admin with void_pin for void authorization
        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $superAdmin = User::factory()->create([
            'role_id' => $superAdminRole->id,
            'void_pin' => \Illuminate\Support\Facades\Hash::make('1234'),
        ]);

        // Act: Void the sale (kasir performs, but needs admin PIN)
        $response = $this->actingAs($this->user)->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'Customer changed mind',
            'pin' => '1234',
        ]);

        $response->assertStatus(200);

        // Assert: Stock is restored exactly as it was
        $this->assertEquals(10.0, $batchOldest->fresh()->quantity_remaining);
        $this->assertEquals(10.0, $batchNewer->fresh()->quantity_remaining);
        $this->assertEquals('voided', $sale->fresh()->status);
    }

    /**
     * Test low stock notification is triggered using aggregated stock.
     */
    public function test_low_stock_notification_uses_aggregated_stock(): void
    {
        // Threshold is 5.
        // If stock is 6, should not trigger.
        StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->budi->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 6,
            'quantity_remaining' => 6,
            'unit_id' => $this->pcs->id,
            'received_at' => now(),
        ]);

        $response = $this->actingAs($this->user)->getJson('/api/notifications/low-stock');
        $response->assertStatus(200);
        $response->assertJsonPath('total', 0);

        // If stock is 4, should trigger.
        StockBatch::first()->update(['quantity_remaining' => 4]);

        $response = $this->actingAs($this->user)->getJson('/api/notifications/low-stock');
        $response->assertStatus(200);
        $response->assertJsonPath('total', 1);
        $response->assertJsonFragment([
            'sku' => $this->product->sku,
            'stock' => 4.0,
        ]);
    }

    /**
     * Test virtual bundle component auto-deduction (M2-C2).
     */
    public function test_bundle_component_auto_deduction(): void
    {
        // 1. Create component product
        $component = Product::create([
            'sku' => 'SKU-COMP-01',
            'name' => 'Component Sparepart',
            'category_id' => $this->product->category_id,
            'brand_id' => $this->product->brand_id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 10000,
            'price_tier_3' => 10000,
            'price_tier_4' => 10000,
        ]);

        // 2. Create virtual bundle product
        $bundleProduct = Product::create([
            'sku' => 'SKU-BUNDLE-01',
            'name' => 'Paket Servis Virtual',
            'category_id' => $this->product->category_id,
            'brand_id' => $this->product->brand_id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 25000,
            'price_tier_2' => 25000,
            'price_tier_3' => 25000,
            'price_tier_4' => 25000,
        ]);

        // 3. Create Bundle definition and component mapping
        $bundle = \App\Models\Bundle::create([
            'product_id' => $bundleProduct->id,
            'name' => 'Paket Servis Virtual',
        ]);
        $bundle->components()->create([
            'component_product_id' => $component->id,
            'quantity' => 2, // 2 components per bundle
        ]);

        // 4. Create stock batch for component
        $batch = StockBatch::create([
            'product_id' => $component->id,
            'entity_id' => $this->budi->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 5000,
            'unit_cost' => 5000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now(),
        ]);

        // Act: Sell 3 bundles (should deduct 3 * 2 = 6 components)
        $response = $this->actingAs($this->user)->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'cash_received' => 500000,
            'items' => [
                [
                    'product_id' => $bundleProduct->id,
                    'quantity' => 3,
                    'unit_price' => 25000,
                ]
            ]
        ]);

        $response->assertStatus(201);
        $this->assertEquals(4.0, $batch->fresh()->quantity_remaining);
    }

    /**
     * Test service BOM material fractional deduction (M2-C3).
     */
    public function test_service_bom_material_fractional_deduction(): void
    {
        // 1. Create material product
        $material = Product::create([
            'sku' => 'SKU-MAT-01',
            'name' => 'Carb Cleaner (Material)',
            'category_id' => $this->product->category_id,
            'brand_id' => $this->product->brand_id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 40000,
            'price_tier_2' => 40000,
            'price_tier_3' => 40000,
            'price_tier_4' => 40000,
        ]);

        // 2. Create service product
        $service = Product::create([
            'sku' => 'SKU-SERV-01',
            'name' => 'Jasa Servis Injeksi',
            'category_id' => $this->product->category_id,
            'brand_id' => $this->product->brand_id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'service',
            'price_tier_1' => 50000,
            'price_tier_2' => 50000,
            'price_tier_3' => 50000,
            'price_tier_4' => 50000,
        ]);

        // 3. Create Service BOM mapping
        \App\Models\ServiceBom::create([
            'service_product_id' => $service->id,
            'material_product_id' => $material->id,
            'quantity' => 0.25, // Fractional deduction
        ]);

        // 4. Create stock batch for material
        $batch = StockBatch::create([
            'product_id' => $material->id,
            'entity_id' => $this->budi->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 20000,
            'unit_cost' => 20000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now(),
        ]);

        // Act: Sell 4 services (should deduct 4 * 0.25 = 1.0 material)
        $response = $this->actingAs($this->user)->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'cash_received' => 500000,
            'items' => [
                [
                    'product_id' => $service->id,
                    'quantity' => 4,
                    'unit_price' => 50000,
                ]
            ]
        ]);

        $response->assertStatus(201);
        $this->assertEquals(9.0, $batch->fresh()->quantity_remaining);
    }
}
