<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tests for POS screen defects:
 * - C18: Bundle products show correct stock (min over components)
 * - C19: QRIS button hidden/disabled
 * - C20: Mechanic list filtered + initials avatars (no Unsplash)
 * - C3: Selesai button on queue + POS history for in_progress sales
 * - C21: Server validation messages shown in POS checkout
 * 
 * tests dir .gitignored; git add -f required.
 */
class RepairPosScreenTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected User $pegawai;
    protected Unit $unit;
    protected Category $category;
    protected Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasir = User::factory()->create(['role_id' => $kasirRole->id]);

        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $this->pegawai = User::factory()->create(['role_id' => $pegawaiRole->id]);

        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $this->category = Category::create(['name' => 'Sparepart']);
        $this->brand = Brand::create(['name' => 'Generic']);

        // Entities and supplier needed for StockBatch FK
        $this->entity = \App\Models\Entity::create(['name' => 'Gudang', 'is_active' => true]);
        $this->supplier = \App\Models\Supplier::create([
            'name' => 'Supplier Test', 'contact_person' => 'Test',
            'phone' => '08123', 'address' => 'Test',
        ]);
    }

    protected function createProductWithStock(string $sku, string $name, float $price, float $stock): Product
    {
        $product = Product::create([
            'sku' => $sku,
            'name' => $name,
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => $price,
            'price_tier_2' => $price,
            'price_tier_3' => $price,
            'price_tier_4' => $price,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => $price / 2,
            'unit_cost' => $price / 2,
            'quantity_received' => $stock,
            'quantity_remaining' => $stock,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    // ==========================================
    // C18: Bundle stock calculation
    // ==========================================

    /**
     * Test that bundle products show computed stock (min over components).
     * When a bundle requires 2x component A and 1x component B,
     * and component A has 5 stock, component B has 2 stock,
     * the bundle stock should be min(5/2, 2/1) = min(2, 2) = 2.
     */
    public function test_bundle_product_shows_computed_stock(): void
    {
        // Create component products with stock
        $componentA = $this->createProductWithStock('SKU-COMP-A', 'Komponen A', 5000, 5); // 5 units stock
        $componentB = $this->createProductWithStock('SKU-COMP-B', 'Komponen B', 10000, 3); // 3 units stock

        // Create bundle product (product_type = 'product' with bundle relation)
        $bundle = Product::create([
            'sku' => 'SKU-BUNDLE-01',
            'name' => 'Paket Servis',
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 20000,
            'price_tier_2' => 20000,
            'price_tier_3' => 20000,
            'price_tier_4' => 20000,
            'product_type' => 'product',
        ]);

        // Create bundle definition
        $bundleDef = \App\Models\Bundle::create([
            'product_id' => $bundle->id,
            'name' => 'Paket Servis',
        ]);

        // Bundle requires 2x component A per bundle, 1x component B per bundle
        $bundleDef->components()->create([
            'component_product_id' => $componentA->id,
            'quantity' => 2, // 2 units of A per bundle
        ]);
        $bundleDef->components()->create([
            'component_product_id' => $componentB->id,
            'quantity' => 1, // 1 unit of B per bundle
        ]);

        // Call the products endpoint as kasir
        $response = $this->actingAs($this->kasir)
            ->get('/api/products');

        $response->assertStatus(200);

        $products = $response->json();
        $bundleProduct = collect($products)->firstWhere('id', $bundle->id);

        $this->assertNotNull($bundleProduct, 'Bundle product should be in the list');

        // Bundle stock = min(floor(5/2), floor(3/1)) = min(2, 3) = 2
        $this->assertEquals(2, (int) ($bundleProduct['stock'] ?? 0),
            'Bundle stock should be 2 (min of floor(5/2)=2 and floor(3/1)=3)');
    }

    /**
     * Test bundle stock is 0 when component is out of stock.
     */
    public function test_bundle_stock_is_zero_when_component_out_of_stock(): void
    {
        // Create component with 1 unit (insufficient for 2 needed)
        $componentA = $this->createProductWithStock('SKU-COMP-A', 'Komponen A', 5000, 1);
        $componentB = $this->createProductWithStock('SKU-COMP-B', 'Komponen B', 10000, 10);

        $bundle = Product::create([
            'sku' => 'SKU-BUNDLE-ZERO',
            'name' => 'Paket Minimal',
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 15000,
            'product_type' => 'product',
        ]);

        $bundleDef = \App\Models\Bundle::create(['product_id' => $bundle->id, 'name' => 'Paket Minimal']);

        // Requires 2x component A, but A only has 1
        $bundleDef->components()->create([
            'component_product_id' => $componentA->id,
            'quantity' => 2,
        ]);
        $bundleDef->components()->create([
            'component_product_id' => $componentB->id,
            'quantity' => 1,
        ]);

        $response = $this->actingAs($this->kasir)->get('/api/products');
        $products = $response->json();
        $bundleProduct = collect($products)->firstWhere('id', $bundle->id);

        // Bundle stock = min(floor(1/2), floor(10/1)) = min(0, 10) = 0
        $this->assertEquals(0, (int) ($bundleProduct['stock'] ?? 0),
            'Bundle stock should be 0 when component stock insufficient');
    }

    /**
     * Test search endpoint also returns bundle stock.
     */
    public function test_bundle_stock_in_search_endpoint(): void
    {
        $component = $this->createProductWithStock('SKU-COMP-S', 'Komponen S', 5000, 5);

        $bundle = Product::create([
            'sku' => 'SKU-BUNDLE-S',
            'name' => 'Paket Cari',
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 15000,
            'product_type' => 'product',
        ]);

        $bundleDef = \App\Models\Bundle::create(['product_id' => $bundle->id, 'name' => 'Paket Cari']);
        $bundleDef->components()->create([
            'component_product_id' => $component->id,
            'quantity' => 1,
        ]);

        $response = $this->actingAs($this->kasir)
            ->get('/api/products?q=Paket');

        $response->assertStatus(200);
        $products = $response->json();
        $bundleProduct = collect($products)->firstWhere('name', 'Paket Cari');

        $this->assertNotNull($bundleProduct);
        $this->assertEquals(5, (int) ($bundleProduct['stock'] ?? 0),
            'Bundle stock should be 5 (floor of 5/1 = 5)');
    }

    // ==========================================
    // C19: QRIS button visibility
    // ==========================================

    /**
     * Test POS page does not render QRIS button as clickable by default.
     * QRIS is not supported yet.
     */
    public function test_pos_page_does_not_have_active_qris_button(): void
    {
        // This test checks the HTML structure - QRIS button should be disabled/hidden
        // or have title indicating it's not supported
        $response = $this->actingAs($this->kasir)->get('/pos-transaction');

        $response->assertStatus(200);

        // The QRIS button should either be hidden or have a disabled state
        // Check that #pay-qris either doesn't exist or has title "QRIS belum didukung"
        // or has disabled styles
        $html = $response->getContent();

        // QRIS button should NOT have onclick handler (user must not trigger QRIS payment)
        $this->assertStringNotContainsString("onclick=\"setPaymentMethod('QRIS')\"", $html,
            'QRIS button must not have onclick handler');

        // If QRIS button exists, it should have aria-disabled="true" and disabled styling
        if (strpos($html, 'id="pay-qris"') !== false) {
            // Verify aria-disabled is present
            $this->assertStringContainsString('aria-disabled="true"', $html,
                'QRIS button must have aria-disabled="true"');
            // QRIS button exists - verify it's not in active/emerald state
            // The active button has class "cursor-pointer" and emerald styling
            $this->assertStringNotContainsString(
                'id="pay-qris" class="border-2 border-emerald-600 bg-emerald-50/20',
                $html,
                'QRIS button should not be in active (emeralded) state'
            );
        }
    }

    // ==========================================
    // C20: Mechanic filter + initials avatars
    // ==========================================

    /**
     * Test mechanic list shows only mechanics (position contains 'mekanik' or 'montir'
     * OR commission_percent > 0), and uses initials circles instead of Unsplash photos.
     */
    public function test_pos_mechanic_list_filters_only_mechanics_and_no_unsplash(): void
    {
        // Create mechanic employee (position contains 'mekanik')
        Employee::create([
            'name' => 'Mekanik Test',
            'position' => 'Mekanik',
            'commission_percent' => 5.0,
        ]);

        // Create admin employee (position doesn't contain mechanic keywords)
        Employee::create([
            'name' => 'Admin Test',
            'position' => 'Admin',
            'commission_percent' => 0,
        ]);

        // Create cashier employee
        Employee::create([
            'name' => 'Kasir Test',
            'position' => 'Kasir',
            'commission_percent' => 0,
        ]);

        // Create employee with commission_percent > 0 (should appear)
        Employee::create([
            'name' => 'Komisi Satu',
            'position' => 'Sales',
            'commission_percent' => 2.5,
        ]);

        // Create attendance for today
        \App\Models\Attendance::create([
            'employee_id' => 1, // Mekanik Test
            'date' => now()->format('Y-m-d'),
            'status' => 'Hadir',
        ]);

        \App\Models\Attendance::create([
            'employee_id' => 4, // Komisi Satu
            'date' => now()->format('Y-m-d'),
            'status' => 'Hadir',
        ]);

        $response = $this->actingAs($this->kasir)->get('/pos-transaction');
        $html = $response->getContent();

        // Verify no Unsplash URLs in the response
        $this->assertStringNotContainsString('unsplash.com', $html,
            'POS should not contain Unsplash image URLs');

        // Verify mechanics-only filtering: only Mekanik Test and Komisi Satu should appear
        $this->assertStringContainsString('Mekanik Test', $html);
        $this->assertStringContainsString('Komisi Satu', $html);
        $this->assertStringNotContainsString('Admin Test', $html);
        $this->assertStringNotContainsString('Kasir Test', $html);

        // Verify initials circle avatar exists (first letter of name in circle)
        $this->assertStringContainsString('<div class="w-10 h-10 rounded-full', $html);
    }

    // ==========================================
    // C21: Server validation messages in POS
    // ==========================================

    /**
     * Test that POS checkout shows server validation error messages,
     * not generic "Gagal memproses transaksi!" text.
     */
    public function test_pos_checkout_shows_server_validation_message(): void
    {
        // Create a product
        $product = $this->createProductWithStock('SKU-TEST-POS', 'Produk Test', 10000, 5);

        // Create a bundle product with components
        $comp1 = $this->createProductWithStock('SKU-C1', 'Komponen 1', 5000, 5);
        $bundle = Product::create([
            'sku' => 'SKU-BUNDLE-POS',
            'name' => 'Paket Test',
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 20000,
            'product_type' => 'product',
        ]);
        $bundleDef = \App\Models\Bundle::create(['product_id' => $bundle->id, 'name' => 'Paket Test']);
        $bundleDef->components()->create([
            'component_product_id' => $comp1->id,
            'quantity' => 1,
        ]);

        // Create a mechanic for install mode
        $mechanicEmp = Employee::create(['name' => 'Mekanik Test C21', 'position' => 'Mekanik', 'commission_percent' => 5.0]);

        // Simulate a sale via install mode without motorcycle type (required)
        $response = $this->actingAs($this->kasir)
            ->postJson('/api/sales', [
                'mode' => 'install',
                'motorcycle_type' => '', // Missing required field
                'plate_number' => 'B1234',
                'mechanic_id' => $mechanicEmp->id,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1],
                ],
                'payment_method' => 'cash',
                'bon_status' => 'lunas',
            ]);

        $response->assertStatus(422);

        // The response should contain the actual validation message
        $json = $response->json();
        $this->assertArrayHasKey('message', $json);
        $this->assertNotEmpty($json['message'], 'Server validation message should be returned');
        // The message should be a specific validation message, not a generic error
        $this->assertStringNotContainsString('Server error', $json['message'] ?? '');
    }

    // ==========================================
    // C3: Selesai button in queue (antrean)
    // ==========================================

    /**
     * Test that the antrean page contains the "Selesai" button markup
     * and JS call to PUT /api/sales/{id}/status for finishing install jobs.
     */
    public function test_antrean_contains_selesai_button_for_in_progress_jobs(): void
    {
        // Create a pegawai user to access /pegawai/antrean
        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $pegawaiUser = User::factory()->create(['role_id' => $pegawaiRole->id]);

        $response = $this->actingAs($pegawaiUser)->get('/pegawai/antrean');
        $response->assertStatus(200);

        $html = $response->getContent();

        // The page must contain the Selesai button markup
        $this->assertStringContainsString('Selesai', $html,
            'Antrean page must contain Selesai button text');

        // The page must contain the markSaleCompleted JS function that calls PUT /api/sales/{id}/status
        $this->assertStringContainsString('markSaleCompleted', $html,
            'Antrean page must contain markSaleCompleted JS function for finishing install jobs');

        $this->assertStringContainsString("/api/sales/", $html,
            'Antrean page must call PUT /api/sales/{id}/status via markSaleCompleted');
    }
}