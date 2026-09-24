<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Role;
use App\Models\User;
use App\Models\Entity;
use App\Models\Unit;
use App\Models\Category;
use App\Models\Brand;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HideCostFromCashierTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasir;
    protected Product $product;
    protected StockBatch $stockBatch;
    protected Sale $sale;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed roles
        $this->seed(RoleSeeder::class);

        // Create super_admin and kasir users
        $superAdminRole = Role::where('name', 'super_admin')->first();
        $kasirRole = Role::where('name', 'kasir')->first();

        $this->superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
        $this->kasir = User::factory()->create(['role_id' => $kasirRole->id]);

        // Setup test data
        $entity = Entity::create(['name' => 'Toko Utama', 'is_active' => true]);
        $supplier = Supplier::create(['name' => 'Supplier Test', 'contact_person' => 'Joko', 'phone' => '08123456789', 'address' => 'Jl. Merdeka 10']);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $category = Category::create(['name' => 'Sparepart']);
        $brand = Brand::create(['name' => 'BrandA']);

        $this->product = Product::create([
            'sku' => 'SKU-TEST-01',
            'name' => 'Produk Test',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $unit->id,
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 95000,
            'price_tier_3' => 90000,
            'price_tier_4' => 85000,
            'hpp' => 80000,
        ]);

        // Attach supplier with last_purchase_price
        $this->product->suppliers()->attach($supplier->id, ['last_purchase_price' => 75000, 'last_purchased_at' => now()]);

        $this->stockBatch = StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $entity->id,
            'supplier_id' => $supplier->id,
            'unit_id' => $unit->id,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'purchase_price' => 75000,
            'unit_cost' => 75000,
            'received_at' => now(),
        ]);

        // Create a sale
        $this->sale = Sale::create([
            'invoice_number' => 'INV-TEST-001',
            'customer_id' => null,
            'cashier_id' => $this->kasir->id,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 11000,
            'grand_total' => 111000,
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'change_amount' => 0,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
        ]);

        // Create sale item with itemBatches
        $saleItem = SaleItem::create([
            'sale_id' => $this->sale->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'tax_amount' => 11000,
        ]);

        // Create sale item batch with cost fields
        $saleItem->itemBatches()->create([
            'stock_batch_id' => $this->stockBatch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 75000,
        ]);
    }

    /**
     * Helper to recursively search an array for specific keys.
     */
    protected function hasKeysRecursive(array $data, array $keys): bool
    {
        foreach ($data as $key => $value) {
            if (in_array($key, $keys, true)) {
                return true;
            }
            if (is_array($value) && $this->hasKeysRecursive($value, $keys)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Test GET /api/stock-batches/available - kasir sees no purchase_price.
     */
    public function test_kasir_stock_batches_available_hides_purchase_price(): void
    {
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/stock-batches/available');

        $response->assertStatus(200);

        $data = $response->json()->all();

        // Check that purchase_price is NOT in any batch
        $found = $this->hasKeysRecursive($data, ['purchase_price']);
        $this->assertFalse($found, 'kasir should NOT see purchase_price in stock-batches/available response');
    }

    /**
     * Test GET /api/stock-batches/available - super_admin sees purchase_price.
     */
    public function test_super_admin_stock_batches_available_sees_purchase_price(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/stock-batches/available');

        $response->assertStatus(200);

        $data = $response->json()->all();

        // Check that purchase_price IS in batches
        $found = $this->hasKeysRecursive($data, ['purchase_price']);
        $this->assertTrue($found, 'super_admin should see purchase_price in stock-batches/available response');
    }

    /**
     * Test GET /api/products/{id} - kasir sees no hpp or last_purchase_price.
     */
    public function test_kasir_product_show_hides_cost_fields(): void
    {
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/products/' . $this->product->id);

        $response->assertStatus(200);

        $data = $response->json()->all();

        // Product should have hpp and hpp_encrypted stripped
        $this->assertArrayNotHasKey('hpp', $data, 'Product hpp should be hidden for kasir');
        $this->assertArrayNotHasKey('hpp_encrypted', $data, 'Product hpp_encrypted should be hidden for kasir');

        // Suppliers pivot should not have last_purchase_price
        if (isset($data['suppliers']) && is_array($data['suppliers'])) {
            foreach ($data['suppliers'] as $supplier) {
                if (isset($supplier['pivot'])) {
                    $this->assertArrayNotHasKey('last_purchase_price', $supplier['pivot'],
                        'Suppliers pivot last_purchase_price should be hidden for kasir');
                }
            }
        }
    }

    /**
     * Test GET /api/products/{id} - super_admin sees hpp and last_purchase_price.
     */
    public function test_super_admin_product_show_sees_cost_fields(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/products/' . $this->product->id);

        $response->assertStatus(200);

        $data = $response->json()->all();

        // Product should have hpp visible
        $this->assertArrayHasKey('hpp', $data, 'Product hpp should be visible for super_admin');

        // Suppliers pivot should have last_purchase_price
        if (isset($data['suppliers']) && is_array($data['suppliers'])) {
            foreach ($data['suppliers'] as $supplier) {
                if (isset($supplier['pivot'])) {
                    $this->assertArrayHasKey('last_purchase_price', $supplier['pivot'],
                        'Suppliers pivot last_purchase_price should be visible for super_admin');
                }
            }
        }
    }

    /**
     * Test GET /api/sales/{id} - kasir sees no hpp_at_sale or related cost fields.
     */
    public function test_kasir_sale_show_hides_cost_fields(): void
    {
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/sales/' . $this->sale->id);

        $response->assertStatus(200);

        $data = $response->json()->all();

        // Check items.itemBatches for cost fields
        $costKeys = ['hpp_at_sale', 'purchase_price', 'unit_cost'];

        if (isset($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $item) {
                if (isset($item['itemBatches']) && is_array($item['itemBatches'])) {
                    foreach ($item['itemBatches'] as $batch) {
                        foreach ($costKeys as $key) {
                            $this->assertArrayNotHasKey($key, $batch,
                                "Cost field '$key' should be hidden for kasir in sale itemBatches");
                        }
                        if (isset($batch['stockBatch'])) {
                            foreach ($costKeys as $key) {
                                $this->assertArrayNotHasKey($key, $batch['stockBatch'],
                                    "Cost field '$key' should be hidden for kasir in stockBatch");
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Test GET /api/sales/{id} - super_admin sees hpp_at_sale and related cost fields.
     */
    public function test_super_admin_sale_show_sees_cost_fields(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/sales/' . $this->sale->id);

        $response->assertStatus(200);

        $data = $response->json()->all();

        // Check items.itemBatches for cost fields
        $costKeys = ['hpp_at_sale', 'purchase_price', 'unit_cost'];

        if (isset($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $item) {
                if (isset($item['itemBatches']) && is_array($item['itemBatches'])) {
                    foreach ($item['itemBatches'] as $batch) {
                        $this->assertArrayHasKey('hpp_at_sale', $batch,
                            'hpp_at_sale should be visible for super_admin in sale itemBatches');
                        $this->assertArrayHasKey('stockBatch', $batch,
                            'stockBatch should be present for super_admin');

                        if (isset($batch['stockBatch'])) {
                            $this->assertArrayHasKey('purchase_price', $batch['stockBatch'],
                                'purchase_price should be visible for super_admin in stockBatch');
                            $this->assertArrayHasKey('unit_cost', $batch['stockBatch'],
                                'unit_cost should be visible for super_admin in stockBatch');
                        }
                    }
                }
            }
        }
    }

    /**
     * Test GET /api/sales (index) - no cost fields should be present in items.
     */
    public function test_kasir_sales_index_has_no_cost_fields(): void
    {
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/sales');

        $response->assertStatus(200);

        $data = $response->json()->all();

        // Check that itemBatches with cost fields are not included in index
        foreach ($data as $sale) {
            if (isset($sale['items']) && is_array($sale['items'])) {
                // index method already excludes itemBatches entirely, so verify they're not there
                $this->assertArrayNotHasKey('itemBatches', $sale['items'][0] ?? [],
                    'Index should not include itemBatches with cost fields');
            }
        }
    }
}