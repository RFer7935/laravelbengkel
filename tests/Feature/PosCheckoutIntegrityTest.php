<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Entity;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

/**
 * Tests for POS checkout integrity (discounts, price lock, note, clamping).
 * tests dir .gitignored; git add -f required.
 */
class PosCheckoutIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $kasirRole = \App\Models\Role::where('name', 'kasir')->first();
        $this->user = User::factory()->create([
            'password' => 'password123',
            'role_id' => $kasirRole->id,
        ]);
        Auth::login($this->user);

        $this->entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'Supplier Test'], []);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs Test'], ['abbreviation' => 'pcs']);
    }

    protected function createProductWithStock(float $priceT1, float $priceT2 = null, float $stock = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $this->unit->id,
            'price_tier_1'  => $priceT1,
            'price_tier_2'  => $priceT2 ?? $priceT1,
            'is_tax_exempt' => false,
            'product_type'  => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => round($priceT1 / 2, 2),
            'unit_cost' => round($priceT1 / 2, 2),
            'quantity_received' => $stock,
            'quantity_remaining' => $stock,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    protected function createMechanic(): int
    {
        $employee = Employee::create([
            'name' => 'Mekanik Test ' . uniqid(),
            'position' => 'Mechanic',
        ]);
        return $employee->id;
    }

    // === Test 1: Fixed discount_amount 5000 ===
    public function test_fixed_item_discount_applied_to_subtotal_and_grand_total(): void
    {
        $product = $this->createProductWithStock(10000);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'price_tier_used' => 1,
                    'discount_amount' => 5000,
                    'discount_type' => 'fixed',
                    'custom_print_name' => 'Test Item',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 20000,
            'bon_status' => 'lunas',
        ]);

        $res->assertCreated();

        $sale = Sale::first();
        $this->assertEquals(15000, $sale->subtotal, 'Subtotal = qty * price - discount = 2*10000-5000');
        $this->assertEquals(16650, $sale->grand_total, 'Grand total = subtotal + 11% tax');

        $item = SaleItem::first();
        $this->assertEquals(5000, $item->discount_amount, 'Item discount stored');
        $this->assertEquals(15000, $item->subtotal, 'Item subtotal = 20000 - 5000');
    }

    // === Test 2: Percentage item discount ===
    public function test_percentage_item_discount(): void
    {
        $product = $this->createProductWithStock(10000);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'price_tier_used' => 1,
                    'discount_amount' => 10,  // 10%
                    'discount_type' => 'percentage',
                    'custom_print_name' => 'Test Item',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 19980, // K56: lunas wajib >= grand total (18000 + PPN 11%)
            'bon_status' => 'lunas',
        ]);

        $res->assertCreated();

        $sale = Sale::first();
        // 2 * 10000 = 20000, 10% = 2000, subtotal = 18000
        $this->assertEquals(18000, $sale->subtotal, 'Subtotal = qty*price * (1 - pct/100)');
        $this->assertEquals(19980, $sale->grand_total, 'Grand total includes 11% tax on 18000');

        $item = SaleItem::first();
        $this->assertEquals(2000.00, $item->discount_amount, 'Discount = 10% of line total');
        $this->assertEquals(18000, $item->subtotal, 'Item subtotal correct');
    }

    // === Test 3: Tanpa unit_price -> harga tier produk ===
    public function test_default_price_comes_from_price_tier_when_no_unit_price(): void
    {
        $product = $this->createProductWithStock(10000, 8000);  // price_tier_1 = 10000, price_tier_2 = 8000

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 2,
                    'discount_amount' => 0,
                    'custom_print_name' => 'Test Item',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 8880,
            'bon_status' => 'lunas',
        ]);

        $res->assertCreated();

        $sale = Sale::first();
        $this->assertEquals(8000, $sale->subtotal, 'Harga default = price_tier_2 = 8000');

        $item = SaleItem::first();
        $this->assertEquals(8000, $item->unit_price, 'Stored unit_price = tier price');
        $this->assertEquals(8000, $item->subtotal, 'Item subtotal = 8000 (no discount)');
    }

    // === Test 3b (K92a): harga satuan yang diubah kasir disimpan & dipakai untuk total ===
    public function test_custom_unit_price_is_stored_and_used_for_totals(): void
    {
        $product = $this->createProductWithStock(10000, 8000);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 3,
                    'price_tier_used' => 1,
                    'unit_price' => 7000,
                    'discount_amount' => 1000,
                    'discount_type' => 'fixed',
                    'custom_print_name' => 'Test Item',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 22200,
            'bon_status' => 'lunas',
        ]);

        $res->assertCreated();

        $item = SaleItem::first();
        $this->assertEquals(7000, $item->unit_price, 'unit_price dari kasir tersimpan');
        $this->assertEquals(20000, $item->subtotal, '3 x 7000 - 1000');

        $sale = Sale::first();
        $this->assertEquals(20000, $sale->subtotal);
        $this->assertEquals(22200, $sale->grand_total, '20000 + PPN 11%');

        // HPP tetap dari unit_cost (5000), bukan dari harga jual
        $this->assertEquals(15000, (float) \DB::table('sale_item_batches')->where('sale_item_id', $item->id)->sum(\DB::raw('quantity_deducted * hpp_at_sale')));
    }

    // === Test 4: Item note stored ===
    public function test_item_note_stored_on_sale_item(): void
    {
        $product = $this->createProductWithStock(10000);

        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                    'discount_amount' => 0,
                    'custom_print_name' => 'Test Item',
                    'note' => 'Catatan item percobaan',
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 11100,
            'bon_status' => 'lunas',
        ]);

        $res->assertCreated();

        $item = SaleItem::first();
        $this->assertEquals('Catatan item percobaan', $item->note, 'Note stored correctly');
    }

    // === Test 5: Discount clamping to line subtotal ===
    public function test_item_discount_clamped_to_line_subtotal(): void
    {
        $product = $this->createProductWithStock(10000);

        // Use install mode so sale is in_progress (no journal needed, grand_total=0 OK)
        $res = $this->postJson('/api/sales', [
            'mode' => 'install',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                    'discount_amount' => 50000,  // Larger than line total (10000)
                    'discount_type' => 'fixed',
                    'custom_print_name' => 'Test Item',
                ],
            ],
            'mechanic_id' => $this->createMechanic(),
            'plate_number' => 'B1234',
            'motorcycle_type' => 'Honda',
            'payment_method' => 'cash',
            'cash_received' => 0,
            'bon_status' => 'lunas',
        ]);

        $res->assertCreated();

        $sale = Sale::first();
        $this->assertEquals(0, $sale->subtotal, 'Subtotal clamped to 0 (discount >= line total)');
        $this->assertEquals(0, $sale->tax_amount, 'No tax on zero subtotal');
        $this->assertEquals(0, $sale->grand_total, 'Grand total = 0');
        $this->assertEquals(Sale::STATUS_IN_PROGRESS, $sale->status, 'Install mode = in_progress');

        $item = SaleItem::first();
        $this->assertEquals(10000, $item->discount_amount, 'Discount clamped to line total');
        $this->assertEquals(0, $item->subtotal, 'Item subtotal = 0 after clamp');
    }

    // === Test 6: Percentage discount clamping ===
    public function test_percentage_item_discount_clamped_to_100_percent(): void
    {
        $product = $this->createProductWithStock(10000);

        $res = $this->postJson('/api/sales', [
            'mode' => 'install',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                    'discount_amount' => 150,  // > 100%
                    'discount_type' => 'percentage',
                    'custom_print_name' => 'Test Item',
                ],
            ],
            'mechanic_id' => $this->createMechanic(),
            'plate_number' => 'B1234',
            'motorcycle_type' => 'Honda',
            'payment_method' => 'cash',
            'cash_received' => 0,
            'bon_status' => 'lunas',
        ]);

        $res->assertCreated();

        $item = SaleItem::first();
        $this->assertEquals(10000, $item->discount_amount, 'Discount clamped to 100% of line total');
        $this->assertEquals(0, $item->subtotal, 'Subtotal = 0');
    }
}