<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tests for POS customer picker + tier 4 + customer price tier override + history.
 * Package C files: pos-transaction.blade.php, SaleController::store, CustomerController::history.
 * tests dir .gitignored; git add -f required.
 */
class PosCustomerTierTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $unit;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $kasirRole = Role::where('name', 'kasir')->first();
        $this->user = User::factory()->create([
            'password' => 'password123',
            'role_id' => $kasirRole->id,
        ]);
        $this->actingAs($this->user);

        $this->entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'Supplier Test'], []);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs Test'], ['abbreviation' => 'pcs']);
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $brand = Brand::firstOrCreate(['name' => 'BrandA']);

        $this->product = Product::create([
            'sku'            => 'SKU-TIER-TEST',
            'name'           => 'Produk Tier Test',
            'category_id'    => $category->id,
            'brand_id'       => $brand->id,
            'base_unit_id'   => $this->unit->id,
            'product_type'   => 'product',
            'price_tier_1'   => 100000,
            'price_tier_2'   => 90000,
            'price_tier_3'   => 80000,
            'price_tier_4'   => 70000,
            'is_active'      => true,
        ]);

        StockBatch::create([
            'product_id'           => $this->product->id,
            'entity_id'            => $this->entity->id,
            'supplier_id'          => $this->supplier->id,
            'purchase_price'       => 50000,
            'unit_cost'            => 50000,
            'quantity_received'    => 10,
            'quantity_remaining'   => 10,
            'unit_id'              => $this->unit->id,
            'received_at'          => now(),
        ]);
    }

    protected function createTierCustomer(int $tier): Customer
    {
        $types = [1 => 'retail', 2 => 'bengkel', 3 => 'langganan', 4 => 'dealer'];
        return Customer::create([
            'name'          => "Customer Tier {$tier} " . uniqid(),
            'phone'         => '08' . rand(1000, 9999) . rand(1000, 9999),
            'address'       => 'Test Address',
            'business_type' => $types[$tier] ?? 'retail',
            'price_tier'    => $tier,
        ]);
    }

    /**
     * (a) Sale with customer_id of a tier-4 customer and price_tier_used = 1
     *     → stored unit_price = price_tier_4, sale.customer_id set.
     */
    public function test_sale_with_tier4_customer_forces_customer_tier_price(): void
    {
        $customer = $this->createTierCustomer(4);

        $res = $this->postJson('/api/sales', [
            'customer_id'  => $customer->id,
            'customer_name' => $customer->name,
            'mode'         => 'purchase',
            'tax_mode'     => 'exclude',
            'items'        => [
                [
                    'product_id'       => $this->product->id,
                    'quantity'         => 1,
                    'price_tier_used'  => 1,  // browser sends tier 1, but server must force tier 4
                    'discount_amount'  => 0,
                    'discount_type'    => 'fixed',
                    'custom_print_name' => 'Test Item',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received'  => 77700,
            'bon_status'     => 'lunas',
        ]);

        $res->assertCreated();

        $sale = Sale::first();
        $this->assertNotNull($sale->customer_id, 'sale.customer_id must be set');
        $this->assertEquals($customer->id, $sale->customer_id, 'sale.customer_id matches customer');

        $item = SaleItem::first();
        $this->assertEquals(70000, $item->unit_price, 'unit_price = price_tier_4 (forced by customer), ignoring browser tier 1');
        $this->assertEquals(4, $item->price_tier_used, 'price_tier_used stored as 4 (customer tier)');
    }

    /**
     * (b) GET /api/customers/{id}/history returns that sale.
     */
    public function test_customer_history_returns_sale_with_items(): void
    {
        $customer = $this->createTierCustomer(4);

        $res = $this->postJson('/api/sales', [
            'customer_id'  => $customer->id,
            'customer_name' => $customer->name,
            'mode'         => 'purchase',
            'tax_mode'     => 'exclude',
            'items'        => [
                [
                    'product_id'       => $this->product->id,
                    'quantity'         => 1,
                    'price_tier_used'  => 1,
                    'discount_amount'  => 0,
                    'discount_type'    => 'fixed',
                    'custom_print_name' => 'Test Item',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received'  => 77700,
            'bon_status'     => 'lunas',
        ]);

        $res->assertCreated();

        $historyRes = $this->getJson("/api/customers/{$customer->id}/history");
        $historyRes->assertOk();

        $data = $historyRes->json();
        $this->assertCount(1, $data['history'], 'history contains the sale');
        $this->assertEquals(Sale::first()->id, $data['history'][0]['id']);
        $this->assertCount(1, $data['history'][0]['items'], 'sale has items loaded');
    }

    /**
     * (c) Without customer, tier from payload still used.
     */
    public function test_sale_without_customer_uses_browser_tier(): void
    {
        $res = $this->postJson('/api/sales', [
            'customer_id'  => null,
            'mode'         => 'purchase',
            'tax_mode'     => 'exclude',
            'items'        => [
                [
                    'product_id'       => $this->product->id,
                    'quantity'         => 1,
                    'price_tier_used'  => 2,  // browser tier 2 → server must use tier 2
                    'discount_amount'  => 0,
                    'discount_type'    => 'fixed',
                    'custom_print_name' => 'Test Item',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received'  => 100100,
            'bon_status'     => 'lunas',
        ]);

        $res->assertCreated();

        $sale = Sale::first();
        $this->assertNull($sale->customer_id, 'sale.customer_id is null when no customer');

        $item = SaleItem::first();
        $this->assertEquals(90000, $item->unit_price, 'unit_price = price_tier_2 (from browser payload)');
        $this->assertEquals(2, $item->price_tier_used, 'price_tier_used stored as 2');
    }
}