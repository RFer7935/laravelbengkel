<?php

namespace Tests\Feature;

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

/** K122b: nama/telepon yang diketik di layar Ubah Bon dipakai server saat bon (pengerjaan / beli langsung) tanpa pelanggan jadi belum lunas. */
class K122bUbahBonNamaPelangganTest extends TestCase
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

    public function test_paid_upfront_job_without_customer_with_typed_name_creates_customer_keeps_mode_and_mechanic(): void
    {
        $sale = $this->job();
        $this->assertNull($sale->customer_id);
        $mechId = $sale->mechanic_id;

        $this->edit($sale, ['customer_name' => 'Pak Ketik', 'customer_phone' => '0812-555'])->assertOk();

        $sale->refresh();
        $this->assertSame('pending', $sale->bon_status);
        $this->assertNotNull($sale->customer_id);
        $this->assertSame('Pak Ketik', Customer::find($sale->customer_id)->name);
        $this->assertSame('Pak Ketik', $sale->customer_name);
        $this->assertSame('0812-555', $sale->customer_phone);
        $this->assertSame(Sale::MODE_INSTALL, $sale->mode);
        $this->assertSame($mechId, $sale->mechanic_id);
        $this->assertSame('B 1234 XYZ', $sale->plate_number);
        $this->assertSame('Vario', $sale->motorcycle_type);
    }

    public function test_paid_upfront_job_without_name_is_still_422_with_message(): void
    {
        $sale = $this->job();
        $this->edit($sale)->assertStatus(422)
            ->assertJsonPath('error_code', 'credit_bon_requires_customer')
            ->assertJsonPath('message', 'Bon jadi belum lunas: isi nama pelanggan atau pilih pelanggan terdaftar dulu.');
        $this->assertSame('lunas', $sale->fresh()->bon_status);
    }

    public function test_direct_purchase_edit_with_typed_name_works(): void
    {
        $sale = $this->sale([]);
        $this->edit($sale, ['customer_name' => 'Bu Ketik'])->assertOk();
        $sale->refresh();
        $this->assertSame('pending', $sale->bon_status);
        $this->assertSame('Bu Ketik', Customer::find($sale->customer_id)->name);
    }

    public function test_typed_name_never_overwrites_an_existing_registered_customer(): void
    {
        $c = Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
        $sale = $this->sale(['customer_id' => $c->id]);
        $this->edit($sale, ['customer_name' => 'Orang Lain', 'customer_phone' => '0899'])->assertOk();
        $sale->refresh();
        $this->assertSame($c->id, $sale->customer_id);
        $this->assertSame('Budi', $c->fresh()->name);
        $this->assertNotSame('Orang Lain', $sale->customer_name);
        $this->assertSame(1, Customer::count());
    }

    public function test_show_returns_mechanic_for_the_edit_screen(): void
    {
        $sale = $this->job();
        $this->actingAs($this->admin)->getJson("/api/sales/{$sale->id}")
            ->assertOk()->assertJsonPath('mechanic.name', 'Pak Suparno')->assertJsonPath('mode', 'install');
    }
}
