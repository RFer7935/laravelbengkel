<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K152: nama umum (UMUM/umum ) tidak jadi pelanggan; nama sama tanpa telepon dipakai ulang; hapus pelanggan bertransaksi ditolak. */
class K152PelangganDobelTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->product = Product::create([
            'name' => 'P ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $entity->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $this->product->base_unit_id, 'received_at' => now(),
        ]);
    }

    protected function sale(array $extra): Sale
    {
        $r = $this->actingAs($this->admin)->postJson('/api/sales', array_merge([
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payment_method' => 'cash', 'cash_received' => 111000, 'bon_status' => 'lunas',
        ], $extra));
        $r->assertStatus(201);
        return Sale::findOrFail($r->json('data.id'));
    }

    protected function job(): Sale
    {
        $mech = Employee::create(['name' => 'Pak Suparno', 'position' => 'Mechanic']);
        return $this->sale(['mode' => 'install', 'mechanic_id' => $mech->id, 'plate_number' => 'B 1234 XYZ', 'motorcycle_type' => 'Vario']);
    }

    protected function edit(Sale $sale, array $extra = [])
    {
        return $this->actingAs($this->admin)->putJson("/api/sales/{$sale->id}/items", array_merge([
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ], $extra));
    }

    protected function pending(string $name, string $phone = ''): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->postJson('/api/sales', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payment_method' => 'cash', 'cash_received' => 0, 'down_payment' => 0, 'bon_status' => 'pending',
            'customer_name' => $name, 'customer_phone' => $phone,
        ]);
    }

    public function test_k152_generic_names_never_create_customers(): void
    {
        foreach (['Umum', 'UMUM', 'umum ', ' Pelanggan  Umum', '-'] as $n) {
            $this->pending($n)->assertStatus(422)->assertJsonPath('error_code', 'credit_bon_requires_customer');
        }
        $this->assertSame(0, Customer::count());
    }

    public function test_k152_same_name_without_phone_reuses_one_customer_case_insensitive(): void
    {
        $this->pending('Budi')->assertStatus(201);
        $this->pending(' budi ')->assertStatus(201);
        $this->assertSame(1, Customer::count());
        $this->assertSame(2, Sale::where('customer_id', Customer::first()->id)->count());
    }

    public function test_k152_phone_match_reuses_customer(): void
    {
        $this->pending('Andi', '0811')->assertStatus(201);
        $this->pending('Nama Lain', '0811')->assertStatus(201);
        $this->assertSame(1, Customer::count());
    }

    public function test_k152_edit_path_follows_same_rules(): void
    {
        $this->pending('Budi')->assertStatus(201);
        $sale = $this->sale([]);
        $this->edit($sale, ['customer_name' => 'BUDI'])->assertOk();
        $this->assertSame(1, Customer::count());
        $this->assertSame(Customer::first()->id, $sale->fresh()->customer_id);

        $sale2 = $this->sale([]);
        $this->edit($sale2, ['customer_name' => 'UMUM'])->assertStatus(422)->assertJsonPath('error_code', 'credit_bon_requires_customer');
        $this->assertSame(1, Customer::count());
    }

    public function test_k152_delete_customer_with_sales_is_refused_but_empty_duplicate_can_go(): void
    {
        $this->pending('Budi')->assertStatus(201);
        $used = Customer::first();
        $empty = Customer::create(['name' => 'UMUM', 'price_tier' => 1, 'business_type' => 'retail']);

        $this->actingAs($this->admin)->deleteJson("/api/customers/{$used->id}")->assertStatus(422);
        $this->assertNotNull(Customer::find($used->id));
        $this->actingAs($this->admin)->deleteJson("/api/customers/{$empty->id}")->assertOk();
        $this->assertNull(Customer::find($empty->id));
    }
}
