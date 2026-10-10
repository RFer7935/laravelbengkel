<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Role;
use App\Models\Product;
use App\Models\Unit;
use App\Models\Supplier;
use App\Models\StockBatch;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class K19ChangeAmountTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected Product $product;
    protected \App\Models\Employee $mechanic;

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
            'name' => 'Test Product', 'sku' => 'SKU-K19-TEST',
            'category_id' => $category->id, 'base_unit_id' => $unit->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);

        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $entity->id,
            'supplier_id' => $supplier->id, 'purchase_price' => 50000, 'unit_cost' => 50000,
            'quantity_received' => 10, 'quantity_remaining' => 10, 'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        $role = Role::where('name', 'kasir')->first();
        $this->kasir = User::create([
            'name' => 'Kasir K19', 'username' => 'kasir_k19', 'email' => 'kasir_k19@test.local',
            'password' => bcrypt('password'), 'role_id' => $role->id, 'is_active' => true,
        ]);

        $this->mechanic = \App\Models\Employee::create([
            'name' => 'Mekanik Test', 'position' => 'Mekanik', 'base_salary' => 0,
            'commission_percent' => 0, 'is_active' => true,
        ]);
    }

    private function salePayload(float $serviceFee, float $cashReceived): array
    {
        return [
            'mode' => 'install', 'tax_mode' => 'exclude',
            'customer_name' => 'Umum',
            'mechanic_id' => $this->mechanic->id,
            'plate_number' => 'AB 1234 CD',
            'motorcycle_type' => 'Honda',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash',
            'service_fee' => $serviceFee, 'service_name' => 'Pasang', 'service_taxable' => false,
            'bon_status' => 'lunas',
            'cash_received' => $cashReceived,
        ];
    }

    public function test_change_amount_zero_when_paid_exact_total_with_service_fee(): void
    {
        $this->actingAs($this->kasir);
        // product 100000 + tax 11000 + service_fee 22800 = 133800 (service_taxable=false)
        $resp = $this->postJson('/api/sales', $this->salePayload(22800, 133800));
        $resp->assertCreated();
        $resp->assertJsonPath('data.change_amount', '0.00');
    }

    public function test_change_amount_five_thousand_when_paid_total_plus_5000_with_service_fee(): void
    {
        $this->actingAs($this->kasir);
        $resp = $this->postJson('/api/sales', $this->salePayload(22800, 138800));
        $resp->assertCreated();
        $resp->assertJsonPath('data.change_amount', '5000.00');
    }
}
