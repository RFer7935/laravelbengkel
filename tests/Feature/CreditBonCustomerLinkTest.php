<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Sale;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tests for F-23: Credit bon customer link.
 * When saving a bon (dp/hutang/pending) with a NEW customer name,
 * the server must link or create a customer.
 * tests/Feature/CreditBonCustomerLinkTest.php
 */
class CreditBonCustomerLinkTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasir = User::create([
            'name' => 'Kasir Test',
            'username' => 'kasir_credit_bon',
            'email' => 'kasir_credit_bon@test.local',
            'password' => bcrypt('password'),
            'role_id' => $kasirRole->id,
            'is_active' => true,
        ]);

        // Create a product with stock
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $supplier = Supplier::firstOrCreate(['name' => 'Supplier Test']);
        $category = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $entity = \App\Models\Entity::firstOrCreate(['name' => 'Gudang Utama']);

        $this->product = Product::create([
            'name' => 'Test Product',
            'sku' => 'SKU-CREDIT-BON',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'price_tier_1' => 100000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $entity->id,
            'supplier_id' => $supplier->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);
    }

    public function test_dp_sale_with_new_name_and_phone_creates_customer_and_links_it(): void
    {
        $this->actingAs($this->kasir);

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'customer_name' => 'Pak Joko',
            'customer_phone' => '081111111111',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'bon_status' => 'dp',
            'down_payment' => 50000,
        ]);

        $response->assertCreated();

        // Verify customer was created
        $customer = Customer::where('name', 'Pak Joko')->first();
        $this->assertNotNull($customer, 'Customer should be created');
        $this->assertEquals('081111111111', $customer->phone);

        // Verify sale has customer_id
        $sale = Sale::first();
        $this->assertEquals($customer->id, $sale->customer_id, 'Sale should have customer_id');
    }

    public function test_dp_sale_with_existing_phone_links_same_customer(): void
    {
        $this->actingAs($this->kasir);

        // First sale creates customer
        $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'customer_name' => 'Pak Joko',
            'customer_phone' => '082222222222',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'bon_status' => 'dp',
            'down_payment' => 50000,
        ])->assertCreated();

        $firstCustomer = Customer::where('phone', '082222222222')->first();
        $this->assertNotNull($firstCustomer);

        // Second sale with same phone links same customer
        $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'customer_name' => 'Customer Lain', // Different name
            'customer_phone' => '082222222222', // Same phone
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'bon_status' => 'hutang',
        ])->assertCreated();

        $secondSale = Sale::where('customer_name', 'Customer Lain')->first();
        $this->assertEquals($firstCustomer->id, $secondSale->customer_id, 'Should link existing customer by phone');

        // Only one customer exists
        $this->assertEquals(1, Customer::count(), 'Only one customer should exist');
    }

    public function test_lunas_sale_does_not_create_customer(): void
    {
        $this->actingAs($this->kasir);

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'customer_name' => 'Pak Baru',
            'customer_phone' => '083333333333',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'bon_status' => 'lunas',
        ]);

        $response->assertCreated();

        // No customer should be created
        $this->assertEquals(0, Customer::count(), 'No customer should be created for lunas sale');

        // Sale should have no customer_id but have customer_name
        $sale = Sale::first();
        $this->assertNull($sale->customer_id, 'customer_id should be null for lunas sale');
        $this->assertEquals('Pak Baru', $sale->customer_name, 'customer_name should be stored');
    }

    public function test_umum_name_does_not_create_customer(): void
    {
        $this->actingAs($this->kasir);

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'customer_name' => 'Umum', // Special name
            'customer_phone' => '084444444444',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'bon_status' => 'dp',
            'down_payment' => 50000,
        ]);

        $response->assertCreated();

        // No customer should be created
        $this->assertEquals(0, Customer::count(), 'No customer should be created for "Umum" name');

        // Sale should have customer_name but no customer_id
        $sale = Sale::first();
        $this->assertNull($sale->customer_id, 'customer_id should be null for Umum sale');
        $this->assertEquals('Umum', $sale->customer_name);
    }

    public function test_receivables_api_shows_customer_name(): void
    {
        $this->actingAs($this->kasir);

        // Create a customer
        $customer = Customer::create([
            'name' => 'Pak Pelanggan',
            'phone' => '085555555555',
            'address' => 'Jl. Pelanggan',
            'business_type' => 'retail',
            'price_tier' => 1,
        ]);

        // Create a DP sale linked to that customer
        $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'customer_id' => $customer->id,
            'customer_name' => 'Pak Pelanggan',
            'customer_phone' => '085555555555',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'bon_status' => 'dp',
            'down_payment' => 50000,
        ])->assertCreated();

        // Get receivables list
        $response = $this->getJson('/api/customer-payments');

        $response->assertOk();
        $data = $response->json('data');

        // Find our sale in the receivables
        $saleItem = collect($data)->firstWhere('invoice_number', Sale::first()->invoice_number);
        $this->assertNotNull($saleItem, 'Sale should appear in receivables');
        $this->assertEquals('Pak Pelanggan', $saleItem['customer_name'], 'Receivables should show customer name');
        $this->assertEquals('085555555555', $saleItem['customer_phone']);
    }
}