<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Sale;
use App\Models\User;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\Role;
use App\Models\Setting;
use Database\Seeders\RoleSeeder;

class Stage2PosTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    public function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $kasirRole = Role::where('name', 'kasir')->first();
        $this->user = User::factory()->create([
            'password' => 'password123',
            'role_id' => $kasirRole->id,
        ]);
        $this->actingAs($this->user);

        Setting::set('tax_rate', 11);

        $entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $supplier = Supplier::firstOrCreate(['name' => 'Supplier Test'], []);
        $unit = Unit::firstOrCreate(['name' => 'Pcs Test'], ['abbreviation' => 'pcs']);
        $brand = Brand::firstOrCreate(['name' => 'BrandA']);
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $employee = Employee::firstOrCreate(['name' => 'Montir Test'], ['position' => 'Mechanic']);

        $this->product = Product::firstOrCreate(
            ['sku' => 'SKU001'],
            ['name' => 'Produk Test', 'unit_id' => $unit->id, 'base_unit_id' => $unit->id, 'brand_id' => $brand->id, 'category_id' => $cat->id, 'entity_id' => $entity->id, 'selling_price' => 100000, 'purchase_price' => 80000, 'is_active' => true,
             'price_tier_1' => 100000, 'price_tier_2' => 100000, 'price_tier_3' => 100000, 'price_tier_4' => 100000]
        );
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $entity->id,
            'supplier_id' => $supplier->id, 'unit_id' => $unit->id,
            'quantity_received' => 10, 'quantity_remaining' => 10,
            'purchase_price' => 80000, 'received_at' => now(),
        ]);

        $this->mechanic = $employee->id;
    }

    public function test_purchase_mode_sets_completed_status_and_no_service()
    {
        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100000,
                 'discount_amount' => 0, 'discount_type' => 'fixed', 'custom_print_name' => 'Produk Test'],
            ],
            'payment_method' => 'cash', 'cash_received' => 111000, 'bon_status' => 'lunas',
        ]);

        $res->assertCreated();
        $sale = Sale::first();
        $this->assertEquals('purchase', $sale->mode);
        $this->assertEquals('completed', $sale->status);
        $this->assertEquals(0, $sale->service_fee);
    }

    public function test_install_mode_requires_mechanic_and_sets_in_progress()
    {
        $res = $this->postJson('/api/sales', [
            'mode' => 'install', 'tax_mode' => 'exclude',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100000,
                 'discount_amount' => 0, 'discount_type' => 'fixed', 'custom_print_name' => 'Produk Test'],
            ],
            'mechanic_id' => $this->mechanic, 'plate_number' => 'B1234', 'motorcycle_type' => 'Honda',
            'service_fee' => 50000, 'service_name' => 'Pasang',
            'payment_method' => 'cash', 'cash_received' => 150000,
        ]);
        $res->assertCreated();
        $sale = Sale::first();
        $this->assertEquals('install', $sale->mode);
        $this->assertEquals('in_progress', $sale->status);
        $this->assertEquals(50000, $sale->service_fee);
    }

    public function test_install_mode_validates_missing_mechanic()
    {
        $res = $this->postJson('/api/sales', [
            'mode' => 'install', 'tax_mode' => 'exclude',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100000,
                 'discount_amount' => 0, 'discount_type' => 'fixed', 'custom_print_name' => 'Produk Test'],
            ],
            'plate_number' => 'B1234']);
        $res->assertStatus(422);
    }

    public function test_status_transition_in_progress_to_completed()
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-TEST-001', 'customer_id' => null, 'cashier_id' => $this->user->id,
            'mode' => 'install', 'subtotal' => 100000, 'discount_amount' => 0,
            'tax_mode' => 'exclude', 'tax_amount' => 0, 'grand_total' => 100000,
            'service_fee' => 0, 'payment_method' => 'cash', 'cash_received' => 100000,
            'change_amount' => 0, 'status' => 'in_progress', 'bon_status' => 'lunas',
        ]);

        $this->call('PUT', "/api/sales/{$sale->id}/status", ['status' => 'completed']);
        $sale->refresh();
        $this->assertEquals('completed', $sale->status);
    }
}
