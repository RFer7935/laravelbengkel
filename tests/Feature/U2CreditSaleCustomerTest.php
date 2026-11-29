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

class U2CreditSaleCustomerTest extends TestCase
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

        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $supplier = Supplier::firstOrCreate(['name' => 'Supplier Test']);
        $category = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $entity = \App\Models\Entity::firstOrCreate(['name' => 'Gudang Utama']);

        $this->product = Product::create([
            'name' => 'Test Product', 'sku' => 'SKU-U2-TEST',
            'category_id' => $category->id, 'base_unit_id' => $unit->id,
            'price_tier_1' => 100000, 'price_tier_4' => 200000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $entity->id,
            'supplier_id' => $supplier->id, 'purchase_price' => 50000, 'unit_cost' => 50000,
            'quantity_received' => 10, 'quantity_remaining' => 10, 'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        $role = Role::where('name', 'kasir')->first();
        $this->kasir = User::create([
            'name' => 'Kasir U2', 'username' => 'kasir_u2', 'email' => 'kasir_u2@test.local',
            'password' => bcrypt('password'), 'role_id' => $role->id, 'is_active' => true,
        ]);
    }

    public function test_dp_without_customer_returns_422_with_message(): void
    {
        $this->actingAs($this->kasir);
        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'customer_name' => 'Umum',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 50000,
            'bon_status' => 'dp', 'down_payment' => 50000,
        ]);
        $response->assertStatus(422)
            ->assertJsonPath('message', 'Status DP/Hutang/Pending wajib memilih atau mengisi nama pelanggan.')
            ->assertJsonPath('error_code', 'credit_bon_requires_customer');
    }

    public function test_hutang_without_customer_returns_422_with_message(): void
    {
        $this->actingAs($this->kasir);
        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'bon_status' => 'hutang',
        ]);
        $response->assertStatus(422)
            ->assertJsonPath('message', 'Status DP/Hutang/Pending wajib memilih atau mengisi nama pelanggan.')
            ->assertJsonPath('error_code', 'credit_bon_requires_customer');
    }

    public function test_dp_with_typed_name_creates_customer_ok(): void
    {
        $this->actingAs($this->kasir);
        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'customer_name' => 'Pak Joko', 'customer_phone' => '081111111111',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 100000,
            'bon_status' => 'dp', 'down_payment' => 50000,
        ]);
        $response->assertCreated();
        $this->assertNotNull(Customer::where('name', 'Pak Joko')->first(), 'Customer created');
    }

    public function test_lunas_without_customer_still_ok(): void
    {
        $this->actingAs($this->kasir);
        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'customer_name' => 'Umum',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 111000,
            'bon_status' => 'lunas',
        ]);
        $response->assertCreated();
        $this->assertNull(Sale::first()->customer_id);
    }

    public function test_implicit_dealer_customer_saves_tier_and_business_type(): void
    {
        $this->actingAs($this->kasir);
        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'customer_name' => 'Dealer Sejahtera', 'customer_phone' => '089999999999',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 4]],
            'payment_method' => 'cash', 'cash_received' => 220000,
            'bon_status' => 'dp', 'down_payment' => 100000,
        ]);
        $response->assertCreated();
        $customer = Customer::where('name', 'Dealer Sejahtera')->first();
        $this->assertEquals(4, $customer->price_tier);
        $this->assertEquals('dealer', $customer->business_type);
        $this->assertEquals('089999999999', $customer->phone);
    }
}