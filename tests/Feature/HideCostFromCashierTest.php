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
     * Test GET /api/stock-batches/available - kasir sees NO cost keys recursively.
     */
    public function test_kasir_stock_batches_available_hides_all_cost_fields(): void
    {
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/stock-batches/available');

        $response->assertStatus(200);

        $data = $response->json();

        // Recursive check: kasir must NOT see ANY cost key anywhere in JSON
        $costKeys = ['purchase_price', 'unit_cost', 'hpp', 'hpp_at_sale', 'last_purchase_price'];
        $found = $this->hasKeysRecursive($data, $costKeys);
        $this->assertFalse($found, 'kasir should NOT see any cost key in stock-batches/available response');
    }

    /**
     * Test GET /api/stock-batches/available - super_admin sees cost keys.
     */
    public function test_super_admin_stock_batches_available_sees_purchase_price(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/stock-batches/available');

        $response->assertStatus(200);

        $data = $response->json();

        // Recursive check: super_admin MUST see purchase_price somewhere
        $found = $this->hasKeysRecursive($data, ['purchase_price']);
        $this->assertTrue($found, 'super_admin MUST see purchase_price in stock-batches/available response');
    }

    /**
     * Test GET /api/products/{id} - kasir sees NO cost keys recursively.
     */
    public function test_kasir_product_show_hides_all_cost_fields(): void
    {
        $this->product->hpp = 80000; // hpp tak fillable; set lewat accessor
        $this->product->save();
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/products/' . $this->product->id);

        $response->assertStatus(200);

        $data = $response->json();

        // K74/K178: sebelum password admin dimasukkan, kasir tidak melihat hpp maupun biaya batch/pembelian
        $this->assertTrue($data['hpp_locked']);
        $this->assertArrayNotHasKey('hpp', $data);
        $costKeys = ['hpp', 'hpp_at_sale', 'purchase_price', 'unit_cost', 'last_purchase_price'];
        $found = $this->hasKeysRecursive($data, $costKeys);
        $this->assertFalse($found, 'kasir should NOT see any cost key before unlock');

        // Setelah verifikasi password admin: modal asli tampil, namun biaya batch/pembelian tetap tersembunyi
        $this->actingAs($this->kasir)->postJson('/api/hpp/unlock', ['password' => 'password'])->assertOk();
        $unlocked = $this->actingAs($this->kasir)->getJson('/api/products/' . $this->product->id)->assertOk()->json();
        $this->assertEquals(80000, $unlocked['hpp']);
        unset($unlocked['hpp']);
        $this->assertFalse($this->hasKeysRecursive($unlocked, $costKeys), 'kasir should NOT see any other cost key in product show response');
    }

    /**
     * Test GET /api/products/{id} - super_admin sees cost keys.
     */
    public function test_super_admin_product_show_sees_cost_fields(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/products/' . $this->product->id);

        $response->assertStatus(200);

        $data = $response->json();

        // Recursive check: super_admin MUST see hpp somewhere (assert it IS found, test would fail if not)
        $found = $this->hasKeysRecursive($data, ['hpp', 'last_purchase_price']);
        $this->assertTrue($found, 'super_admin MUST see hpp or last_purchase_price in product show response');
    }

    /**
     * Test GET /api/sales/{id} - kasir sees NO cost keys recursively in whole JSON.
     */
    public function test_kasir_sale_show_hides_all_cost_fields(): void
    {
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/sales/' . $this->sale->id);

        $response->assertStatus(200);

        $data = $response->json();

        // Recursive check: kasir must NOT see ANY cost key anywhere in JSON
        $costKeys = ['hpp_at_sale', 'purchase_price', 'unit_cost', 'hpp'];
        $found = $this->hasKeysRecursive($data, $costKeys);
        $this->assertFalse($found, 'kasir should NOT see any cost key in sale show response');
    }

    /**
     * Test GET /api/sales/{id} - super_admin sees cost keys.
     */
    public function test_super_admin_sale_show_sees_cost_fields(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/sales/' . $this->sale->id);

        $response->assertStatus(200);

        $data = $response->json();

        // Recursive check: super_admin MUST see hpp_at_sale somewhere (assert it IS found, test would fail if not)
        $found = $this->hasKeysRecursive($data, ['hpp_at_sale', 'purchase_price', 'unit_cost']);
        $this->assertTrue($found, 'super_admin MUST see cost keys in sale show response');
    }

    /**
     * Test GET /api/sales (index) - kasir sees NO cost keys recursively.
     */
    public function test_kasir_sales_index_hides_all_cost_fields(): void
    {
        $response = $this->actingAs($this->kasir)
            ->getJson('/api/sales');

        $response->assertStatus(200);

        $data = $response->json();

        // Recursive check: kasir must NOT see ANY cost key anywhere in JSON
        $costKeys = ['hpp_at_sale', 'purchase_price', 'unit_cost', 'hpp'];
        $found = $this->hasKeysRecursive($data, $costKeys);
        $this->assertFalse($found, 'kasir should NOT see any cost key in sales index response');
    }
}