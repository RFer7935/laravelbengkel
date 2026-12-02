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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** K51: jasa sebagai item sendiri: tanpa stok, banyak baris per nota, jurnal seimbang. */
class K51ServiceLinesTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;
    private User $admin;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        \App\Models\Setting::set('service_revenue_split', 'abc'); // K95h: tes ini memeriksa jurnal satu buku ABC
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true, 'void_pin' => Hash::make('1234')]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
    }

    private function make(string $type, float $price, float $stock = 0): Product
    {
        $p = Product::create([
            'name' => ($type === 'service' ? 'Jasa ' : 'Barang ') . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'price_tier_1' => $price, 'is_tax_exempt' => false, 'product_type' => $type, 'min_stock_threshold' => 5, 'is_flagged_for_alert' => true,
        ]);
        if ($stock > 0) {
            StockBatch::create([
                'product_id' => $p->id, 'entity_id' => Entity::firstOrCreate(['name' => 'Gudang Utama'])->id,
                'supplier_id' => Supplier::firstOrCreate(['name' => 'S'])->id, 'purchase_price' => $price / 2, 'unit_cost' => $price / 2,
                'quantity_received' => $stock, 'quantity_remaining' => $stock, 'unit_id' => $this->unit->id, 'received_at' => now(),
            ]);
        }
        return $p;
    }

    private function sell(array $lines, bool $taxable, string $taxMode = 'exclude'): Sale
    {
        $r = $this->actingAs($this->kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => $taxMode, 'service_taxable' => $taxable,
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1], 'price_tier_used' => 1], $lines),
            'payment_method' => 'cash', 'cash_received' => 10000000,
        ]);
        $r->assertCreated();
        return Sale::latest('id')->first();
    }

    private function assertAllBalanced(Sale $sale): void
    {
        $js = JournalEntry::where('reference_id', $sale->id)->with('lines')->get();
        $this->assertNotEmpty($js);
        foreach ($js as $j) {
            $this->assertEqualsWithDelta($j->lines->sum('debit'), $j->lines->sum('credit'), 0.01);
        }
    }

    private function credit(Sale $sale, string $code): float
    {
        return (float) JournalEntry::where('reference_id', $sale->id)->where('reference_type', Sale::class)->with('lines.account')->get()
            ->flatMap->lines->filter(fn ($l) => $l->account?->code === $code)->sum('credit');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modes')]
    public function test_three_services_and_one_product(bool $taxable, string $mode): void
    {
        $barang = $this->make('product', 100000, 10);
        $j1 = $this->make('service', 50000);
        $j2 = $this->make('service', 30000);
        $j3 = $this->make('service', 20000);

        $sale = $this->sell([[$barang, 2], [$j1, 1], [$j2, 2], [$j3, 1]], $taxable, $mode);

        $this->assertSame(4, $sale->items()->count());
        $this->assertEquals(8, StockBatch::where('product_id', $barang->id)->value('quantity_remaining'));
        $this->assertSame(0, StockBatch::whereIn('product_id', [$j1->id, $j2->id, $j3->id])->count());
        $this->assertAllBalanced($sale);

        // Pendapatan jasa = 130.000 (exclude) atau 130.000 - PPN di dalamnya (include, bila kena PPN)
        $svc = $this->credit($sale, '4-2000');
        $expected = ($mode === 'include' && $taxable) ? 130000 - round(130000 * 11 / 111, 2) : 130000;
        $this->assertEqualsWithDelta($expected, $svc, 1.0);
        $tax = (float) $sale->tax_amount;
        $goodsTax = $mode === 'none' ? 0 : ($mode === 'include' ? 200000 * 11 / 111 : 22000);
        $svcTax = ($taxable && $mode !== 'none') ? ($mode === 'include' ? 130000 * 11 / 111 : 14300) : 0;
        $this->assertEqualsWithDelta($goodsTax + $svcTax, $tax, 1.5);

        // void: hanya stok barang kembali
        $this->actingAs($this->admin)->postJson("/api/sales/{$sale->id}/void", ['reason' => 't', 'pin' => '1234'])->assertOk();
        $this->assertEquals(10, StockBatch::where('product_id', $barang->id)->value('quantity_remaining'));
        $this->assertSame(0, StockBatch::whereIn('product_id', [$j1->id, $j2->id, $j3->id])->count());
        $this->assertAllBalanced($sale);

        // nota tetap memuat 4 baris
        $this->actingAs($this->admin)->getJson("/api/sales/{$sale->id}")->assertOk()->assertJsonCount(4, 'items');
    }

    public static function modes(): array
    {
        return [[true, 'exclude'], [false, 'exclude'], [true, 'include'], [false, 'include'], [true, 'none']];
    }

    public function test_service_only_sale_and_never_blocked(): void
    {
        $j = $this->make('service', 75000);
        $sale = $this->sell([[$j, 50]], true);
        $this->assertSame(1, $sale->items()->count());
        $this->assertAllBalanced($sale);
        $this->assertEqualsWithDelta(3750000, $this->credit($sale, '4-2000'), 0.01);
    }

    public function test_service_excluded_from_stock_lists_and_alerts(): void
    {
        $j = $this->make('service', 75000);
        $b = $this->make('product', 10000, 1);

        $names = collect($this->actingAs($this->admin)->getJson('/api/warehouse/products?q=Jasa')->assertOk()->json())->flatten(1);
        $this->assertStringNotContainsString((string) $j->sku, json_encode($names));

        $alerts = $this->actingAs($this->admin)->getJson('/api/notifications/low-stock')->assertOk()->json('data');
        $ids = array_column($alerts, 'id');
        $this->assertContains($b->id, $ids);
        $this->assertNotContains($j->id, $ids);

        $this->assertStringNotContainsString($j->sku, $this->actingAs($this->admin)->getJson('/api/reports/stock-actual')->assertOk()->getContent());
    }
}
