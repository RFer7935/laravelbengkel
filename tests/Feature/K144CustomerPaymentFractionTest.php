<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K144: bon pelanggan berpecahan rupiah, bayar sisa yang dibulatkan layar harus lolos dan melunasi. */
class K144CustomerPaymentFractionTest extends TestCase
{
    use RefreshDatabase;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $kasir = User::create([
            'name' => 'Kasir K144', 'username' => 'kasir_k144', 'email' => 'k144@test.local',
            'password' => bcrypt('password'), 'role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true,
        ]);
        $this->actingAs($kasir);

        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $this->product = Product::create([
            'name' => 'Produk K144', 'sku' => 'SKU-K144',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 100000.60, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => Entity::firstOrCreate(['name' => 'Gudang Utama'])->id,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Supplier K144'])->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $unit->id, 'received_at' => now(),
        ]);
    }

    public function test_pay_rounded_residue_closes_fractional_bon_and_overpay_rejected(): void
    {
        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none', 'customer_name' => 'Pak Pecahan',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 30000, 'down_payment' => 30000, 'bon_status' => 'pending',
        ])->assertCreated();
        $sale = Sale::find($res->json('data.id'));
        $pay = fn ($amount) => $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id, 'amount' => $amount, 'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ]);

        $this->assertEqualsWithDelta(70000.60, $this->getJson('/api/sales/'.$sale->id)->json('outstanding'), 0.001);
        $pay(70002)->assertStatus(422);
        $pay(70001)->assertCreated();
        $this->assertEqualsWithDelta(70000.60, (float) \App\Models\CustomerPayment::first()->amount, 0.001);
        $this->assertSame('lunas', $sale->fresh()->bon_status);
        $this->assertEqualsWithDelta(0, $this->getJson('/api/sales/'.$sale->id)->json('outstanding'), 0.001);
    }

    /** K156: bayar dibulatkan ke bawah (70.000 dari 70.000,60) tetap melunasi bon pelanggan dan hilang dari piutang. */
    public function test_k156_pay_rounded_down_settles_customer_bon(): void
    {
        $res = $this->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none', 'customer_name' => 'Pak Pecahan',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 30000, 'down_payment' => 30000, 'bon_status' => 'pending',
        ])->assertCreated();
        $sale = Sale::find($res->json('data.id'));
        $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id, 'amount' => 70000, 'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertCreated();
        $this->assertEqualsWithDelta(70000.60, (float) \App\Models\CustomerPayment::first()->amount, 0.001);
        $this->assertSame('lunas', $sale->fresh()->bon_status);
        $this->assertEqualsWithDelta(0, $this->getJson('/api/sales/'.$sale->id)->json('outstanding'), 0.001);
    }
}
