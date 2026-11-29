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

/** K56: QRIS tercatat (EDC), Lunas/Pending, daftar Bon Pending. */
class K56PendingPaymentTest extends TestCase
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
            'name' => 'Kasir K56', 'username' => 'kasir_k56', 'email' => 'k56@test.local',
            'password' => bcrypt('password'), 'role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true,
        ]);
        $this->actingAs($kasir);

        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $this->product = Product::create([
            'name' => 'Produk K56', 'sku' => 'SKU-K56',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => Entity::firstOrCreate(['name' => 'Gudang Utama'])->id,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Supplier K56'])->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $unit->id, 'received_at' => now(),
        ]);
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'mode' => 'purchase', 'tax_mode' => 'none', 'customer_name' => 'Umum',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 100000, 'bon_status' => 'lunas',
        ], $over);
    }

    private function lines(Sale $sale): array
    {
        $je = JournalEntry::with('lines.account')->where('reference_id', $sale->id)->where('reference_type', '!=', 'sale_wip')->latest('id')->first();
        $this->assertNotNull($je);
        $this->assertEqualsWithDelta($je->lines->sum('debit'), $je->lines->sum('credit'), 0.01);
        return $je->lines->map(fn ($l) => [$l->account->code, (float) $l->debit, (float) $l->credit])->all();
    }

    public function test_qris_sale_accepted_and_booked_to_bank_not_cash(): void
    {
        $res = $this->postJson('/api/sales', $this->payload(['payment_method' => 'qris']))->assertCreated();
        $sale = Sale::find($res->json('data.id'));
        $this->assertSame('qris', $sale->payment_method);
        $codes = array_column($this->lines($sale), 0);
        $this->assertContains('1-1120', $codes);
        $this->assertNotContains('1-1110', $codes);
    }

    public function test_lunas_cash_underpaid_rejected_server_side(): void
    {
        $this->postJson('/api/sales', $this->payload(['cash_received' => 50000]))
            ->assertStatus(422)->assertJsonPath('error_code', 'lunas_underpaid');
        $this->assertSame(0, Sale::count());
    }

    public function test_pending_partial_payment_makes_receivable_and_moves_stock(): void
    {
        $res = $this->postJson('/api/sales', $this->payload([
            'customer_name' => 'Pak Pending', 'bon_status' => 'pending', 'cash_received' => 30000, 'down_payment' => 30000,
        ]))->assertCreated();
        $sale = Sale::find($res->json('data.id'));

        $this->assertSame(9.0, (float) StockBatch::where('product_id', $this->product->id)->sum('quantity_remaining'));
        $byCode = collect($this->lines($sale))->groupBy(0)->map(fn ($g) => [$g->sum(1), $g->sum(2)]);
        $this->assertEquals(30000, $byCode['1-1110'][0]);
        $this->assertEquals(70000, $byCode['1-1210'][0]);

        $list = $this->getJson('/api/customer-payments')->assertOk()->json('data');
        $row = collect($list)->firstWhere('sale_id', $sale->id);
        $this->assertNotNull($row);
        $this->assertEquals(70000, $row['ar_outstanding']);
        $this->assertEquals(70000, $this->getJson('/api/sales/'.$sale->id)->assertOk()->json('outstanding')); // K60

        // Lunasi -> hilang dari daftar, bon_status lunas
        $this->postJson('/api/customer-payments', [
            'sale_id' => $sale->id, 'amount' => 70000, 'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertCreated();
        $this->assertSame('lunas', $sale->fresh()->bon_status);
        $this->assertNull(collect($this->getJson('/api/customer-payments')->json('data'))->firstWhere('sale_id', $sale->id));
    }

    public function test_pending_without_customer_rejected(): void
    {
        $this->postJson('/api/sales', $this->payload(['bon_status' => 'pending', 'cash_received' => 0, 'down_payment' => 0]))
            ->assertStatus(422)->assertJsonPath('error_code', 'credit_bon_requires_customer');
    }

    public function test_pending_with_full_amount_or_kredit_rejected(): void
    {
        $this->postJson('/api/sales', $this->payload(['customer_name' => 'X', 'bon_status' => 'pending', 'down_payment' => 100000]))
            ->assertStatus(422);
        $this->postJson('/api/sales', $this->payload(['customer_name' => 'X', 'bon_status' => 'pending', 'payment_method' => 'kredit', 'down_payment' => 0]))
            ->assertStatus(422)->assertJsonPath('error_code', 'pending_kredit_not_allowed');
    }
}
