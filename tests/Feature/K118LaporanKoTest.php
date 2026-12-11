<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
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

/** K118: filter kasir di tab bon terbuka (Bon Pending & Pengerjaan). */
class K118LaporanKoTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kasir2;
    protected Customer $customer;
    protected Entity $entity;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->kasir2 = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $this->customer = Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
    }

    protected function product(float $price = 100000, ?float $het = null, float $stock = 10): Product
    {
        $p = Product::create([
            'name' => 'P ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => $price, 'het_price' => $het,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $this->entity->id,
            'purchase_price' => 37000, 'unit_cost' => 37000,
            'quantity_received' => $stock, 'quantity_remaining' => $stock,
            'unit_id' => $this->unit->id, 'received_at' => '2026-12-01',
        ]);

        return $p;
    }

    protected function bon(array $extra, ?Product $p = null)
    {
        $p ??= $this->product();

        return $this->actingAs($this->admin)->postJson('/api/sales', array_merge([
            'customer_id' => $this->customer->id, 'payment_method' => 'cash', 'bon_status' => 'pending',
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
        ], $extra));
    }

    // ── 1. filter kasir bon terbuka ──
    public function test_open_bill_endpoint_filters_by_cashier(): void
    {
        $mine = Sale::findOrFail($this->bon(['down_payment' => 0])->assertStatus(201)->json('data.id'));
        $theirs = Sale::findOrFail($this->bon(['down_payment' => 0])->assertStatus(201)->json('data.id'));
        $mine->update(['cashier_id' => $this->admin->id]);
        $theirs->update(['cashier_id' => $this->kasir2->id]);

        $ids = fn (string $q) => collect($this->actingAs($this->admin)->getJson('/api/customer-payments' . $q)->assertOk()->json('data'))->pluck('sale_id')->all();

        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], $ids(''));
        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], $ids('?cashier_id=all'));
        $this->assertSame([$mine->id], $ids('?cashier_id=me'));
        $this->assertSame([$theirs->id], $ids('?cashier_id=' . $this->kasir2->id));
    }
}
