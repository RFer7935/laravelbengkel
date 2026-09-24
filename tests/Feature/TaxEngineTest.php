<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxEngineTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Product $product;
    protected Product $exemptProduct;
    protected Customer $customer;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $pcs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $kasirRole = \App\Models\Role::where('name', 'kasir')->first();
        $this->user = User::factory()->create([
            'role_id' => $kasirRole->id,
        ]);

        $this->entity = Entity::create(['name' => 'Andi', 'is_active' => true]);

        $this->supplier = Supplier::create([
            'name' => 'Supplier Utama',
            'contact_person' => 'Joko',
            'phone' => '08123456789',
            'address' => 'Jl. Merdeka 10',
        ]);

        $this->pcs = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $category = Category::create(['name' => 'Oli Mesin']);
        $brand = \App\Models\Brand::create(['name' => 'Shell']);

        $this->product = Product::create([
            'sku' => 'SKU-TAX-01',
            'name' => 'Produk Kena Pajak',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 95000,
            'price_tier_3' => 90000,
            'price_tier_4' => 85000,
            'min_stock_threshold' => 5,
            'is_flagged_for_alert' => false,
            'is_tax_exempt' => false,
        ]);

        $this->exemptProduct = Product::create([
            'sku' => 'SKU-TAX-02',
            'name' => 'Produk Bebas Pajak',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 50000,
            'price_tier_2' => 45000,
            'price_tier_3' => 40000,
            'price_tier_4' => 35000,
            'min_stock_threshold' => 2,
            'is_flagged_for_alert' => false,
            'is_tax_exempt' => true,
        ]);

        $this->customer = Customer::create([
            'name' => 'Pelanggan Umum',
            'phone' => '089999999',
            'address' => 'Samping Bengkel',
            'business_type' => 'retail',
            'price_tier' => 1,
        ]);

        foreach ([$this->product, $this->exemptProduct] as $stockedProduct) {
            StockBatch::create([
                'product_id' => $stockedProduct->id,
                'entity_id' => $this->entity->id,
                'supplier_id' => $this->supplier->id,
                'purchase_price' => 40000,
                'quantity_received' => 100,
                'quantity_remaining' => 100,
                'unit_id' => $this->pcs->id,
                'received_at' => now()->subDays(5),
            ]);
        }

        Setting::set('tax_rate', 11);
        Setting::flushCache();
    }

    /**
     * Mode exclude: pajak ditambahkan di atas subtotal.
     * Subtotal 100.000 → pajak 11.000 → grand total 111.000
     */
    public function test_exclude_mode_adds_tax_on_top(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'cash_received' => 200000,
            'tax_mode' => 'exclude',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100000],
            ],
        ]);

        $response->assertStatus(201);

        $sale = $response->json('data');
        $this->assertEquals(100000, (float) $sale['subtotal']);
        $this->assertEquals(11000, (float) $sale['tax_amount']);
        $this->assertEquals(111000, (float) $sale['grand_total']);
        $this->assertEquals('exclude', $sale['tax_mode']);
        $this->assertEquals(11, (float) $sale['tax_rate']);

        // Per-item tax amount must be stored
        $item = $sale['items'][0];
        $this->assertEquals(11000, (float) $item['tax_amount']);
        $this->assertEquals(11, (float) $item['tax_rate']);
    }

    /**
     * Mode include: harga sudah termasuk pajak, grand total = subtotal.
     * Subtotal 100.000 → grand total 100.000, tax portion = 100.000 * 11/111 ≈ 9.909,91 → 9910
     */
    public function test_include_mode_tax_inside_price(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'cash_received' => 200000,
            'tax_mode' => 'include',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100000],
            ],
        ]);

        $response->assertStatus(201);

        $sale = $response->json('data');
        $this->assertEquals(100000, (float) $sale['subtotal']);
        $this->assertEquals(9909.91, (float) $sale['tax_amount']);
        $this->assertEquals(100000, (float) $sale['grand_total']);
        $this->assertEquals('include', $sale['tax_mode']);
    }

    /**
     * Mode none + produk exempt: tidak ada pajak sama sekali.
     */
    public function test_none_mode_no_tax(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'cash_received' => 200000,
            'tax_mode' => 'none',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100000],
            ],
        ]);

        $response->assertStatus(201);

        $sale = $response->json('data');
        $this->assertEquals(100000, (float) $sale['subtotal']);
        $this->assertEquals(0, (float) $sale['tax_amount']);
        $this->assertEquals(100000, (float) $sale['grand_total']);
        $this->assertEquals('none', $sale['tax_mode']);
    }

    /**
     * Produk exempt di mode exclude: item-nya bebas pajak meski mode exclude.
     */
    public function test_exempt_product_skips_tax_in_exclude_mode(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'cash_received' => 200000,
            'tax_mode' => 'exclude',
            'items' => [
                ['product_id' => $this->exemptProduct->id, 'quantity' => 1, 'unit_price' => 50000],
            ],
        ]);

        $response->assertStatus(201);

        $sale = $response->json('data');
        $this->assertEquals(50000, (float) $sale['subtotal']);
        $this->assertEquals(0, (float) $sale['tax_amount']);
        $this->assertEquals(50000, (float) $sale['grand_total']);

        $item = $sale['items'][0];
        $this->assertEquals(0, (float) $item['tax_amount']);
        $this->assertEquals(0, (float) $item['tax_rate']);
    }

    /**
     * Rate dinamis dari Setting: ubah tarif jadi 12% → transaksi pakai 12%.
     */
    public function test_dynamic_rate_from_settings(): void
    {
        Setting::set('tax_rate', 12);
        Setting::flushCache();

        $response = $this->actingAs($this->user)->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'cash_received' => 200000,
            'tax_mode' => 'exclude',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100000],
            ],
        ]);

        $response->assertStatus(201);

        $sale = $response->json('data');
        $this->assertEquals(12000, (float) $sale['tax_amount']);
        $this->assertEquals(112000, (float) $sale['grand_total']);
        $this->assertEquals(12, (float) $sale['tax_rate']);
    }
}
