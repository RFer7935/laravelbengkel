<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\CommissionService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K100a: qty keranjang bisa diketik, tab katalog Produk/Jasa/Non-Inventaris, Biaya Jasa manual dihapus (jasa = item keranjang). */
class K100aPosTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        \App\Models\Setting::set('service_revenue_split', 'abc');
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
    }

    private function make(string $type, float $price, float $stock = 0): Product
    {
        $p = Product::create([
            'name' => ucfirst($type) . ' ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'price_tier_1' => $price, 'is_tax_exempt' => false, 'product_type' => $type, 'min_stock_threshold' => 5,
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

    private function lineSum(Sale $sale, string $code, string $side): float
    {
        return (float) JournalEntry::where('reference_id', $sale->id)->where('reference_type', Sale::class)->with('lines.account')->get()
            ->flatMap->lines->filter(fn ($l) => $l->account?->code === $code)->sum($side);
    }

    public function test_source_qty_diketik_tab_katalog_dan_biaya_jasa_dihapus(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));

        // 1. qty: input yang bisa diketik, tombol -/+ tetap, memakai changeQty yang sama
        $this->assertStringContainsString('data-cart-qty="${index}"', $src);
        $this->assertStringContainsString('inputmode="numeric"', $src);
        $this->assertStringContainsString('onfocus="this.select()"', $src);
        $this->assertStringContainsString('onchange="setCartQty(${index}, this)"', $src);
        $this->assertStringContainsString('changeQty(${index}, -1)', $src);
        $this->assertStringContainsString('changeQty(${index}, 1)', $src);
        $this->assertMatchesRegularExpression('/function setCartQty[\s\S]*?changeQty\(index, n - item\.qty\)/', $src);
        $this->assertMatchesRegularExpression("/function onCartQtyKey[\s\S]*?'Enter'[\s\S]*?getElementById\('catalog-search'\)/", $src);

        // 2. tab katalog + parameter product_type ke /api/products
        foreach (['product', 'service', 'non_inventory'] as $t) {
            $this->assertStringContainsString("setCatalogType('{$t}')", $src);
        }
        $this->assertStringContainsString('product_type: catalogType', $src);
        $this->assertStringContainsString("let catalogType = \"product\"", $src);

        // 3. blok Biaya Jasa manual hilang; saklar PPN jasa tetap ada; tidak mengirim service_fee
        $this->assertStringNotContainsString('pos-service-fee', $src);
        $this->assertStringNotContainsString('pos-service-name', $src);
        $this->assertStringNotContainsString('pos-service-group', $src);
        $this->assertStringNotContainsString('service_fee: serviceFee', $src);
        $this->assertStringContainsString('id="pos-service-taxable"', $src);
        $this->assertStringContainsString('Kenakan PPN pada jasa', $src);
        // Mode Transaksi tetap (mekanik/plat/status in_progress)
        $this->assertStringContainsString("setMode('install')", $src);
        $this->assertStringContainsString('Mode Pasang Sekalian wajib memilih mekanik.', $src);
    }

    public function test_api_products_memfilter_product_type(): void
    {
        $b = $this->make('product', 1000, 1);
        $j = $this->make('service', 5000);
        $n = $this->make('non_inventory', 200);
        foreach (['product' => $b, 'service' => $j, 'non_inventory' => $n] as $type => $p) {
            $ids = collect($this->actingAs($this->kasir)->getJson('/api/products?per_page=50&product_type=' . $type)->assertOk()->json('data'))->pluck('id');
            $this->assertTrue($ids->contains($p->id), $type);
            $this->assertCount(1, $ids, $type);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('ppn')]
    public function test_item_jasa_di_keranjang_tanpa_service_fee_jurnal_benar(bool $taxable): void
    {
        $barang = $this->make('product', 100000, 10);
        $jasa = $this->make('service', 75000);

        $this->actingAs($this->kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude', 'service_taxable' => $taxable,
            'items' => [
                ['product_id' => $barang->id, 'quantity' => 2, 'price_tier_used' => 1],
                ['product_id' => $jasa->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'payment_method' => 'cash', 'cash_received' => 10000000,
        ])->assertCreated();
        $sale = Sale::latest('id')->first();

        $this->assertEquals(0, (float) $sale->service_fee);
        $this->assertEqualsWithDelta(75000, $this->lineSum($sale, '4-2000', 'credit'), 0.01);
        $expectedTax = 22000 + ($taxable ? 8250 : 0); // 11% barang 200.000 (+ jasa 75.000 bila saklar aktif)
        $this->assertEqualsWithDelta($expectedTax, (float) $sale->tax_amount, 1.0);
        $this->assertEqualsWithDelta($expectedTax, $this->lineSum($sale, '2-4110', 'credit'), 1.0); // PPN Keluaran
        $this->assertEqualsWithDelta(275000 + $expectedTax, (float) $sale->grand_total, 1.0);
        $js = JournalEntry::where('reference_id', $sale->id)->with('lines')->get();
        foreach ($js as $j) {
            $this->assertEqualsWithDelta($j->lines->sum('debit'), $j->lines->sum('credit'), 0.01);
        }
    }

    public static function ppn(): array
    {
        return [[true], [false]];
    }

    public function test_bon_lama_dengan_service_fee_manual_tetap_terbaca(): void
    {
        $this->actingAs($this->kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none', 'service_fee' => 50000, 'service_name' => 'service cvt', 'service_taxable' => false,
            'items' => [['product_id' => $this->make('product', 100000, 5)->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 10000000,
        ])->assertCreated();
        $sale = Sale::latest('id')->first();

        $this->assertEquals(150000, (float) $sale->grand_total);
        $this->assertEqualsWithDelta(50000, $this->lineSum($sale, '4-2000', 'credit'), 0.01);
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $json = $this->actingAs($admin)->getJson("/api/sales/{$sale->id}")->assertOk()->json();
        $this->assertSame('service cvt', $json['service_name']);
        $this->assertEquals(50000, $json['service_fee']);
    }

    public function test_komisi_montir_menghitung_item_jasa_dan_biaya_jasa_lama(): void
    {
        $montir = Employee::create(['name' => 'Montir K', 'position' => 'Mekanik', 'base_salary' => 0, 'commission_percent' => 10, 'is_active' => true]);
        $jasa = $this->make('service', 100000);
        $post = fn (array $extra) => $this->actingAs($this->kasir)->postJson('/api/sales', array_merge([
            'mode' => 'purchase', 'tax_mode' => 'none', 'mechanic_id' => $montir->id,
            'payment_method' => 'cash', 'cash_received' => 10000000,
        ], $extra))->assertCreated();

        // bon baru: jasa lewat item keranjang (2 x 100.000)
        $post(['items' => [['product_id' => $jasa->id, 'quantity' => 2, 'price_tier_used' => 1]]]);
        // bon lama: Biaya Jasa manual 50.000
        $post(['service_fee' => 50000, 'items' => [['product_id' => $this->make('product', 1000, 5)->id, 'quantity' => 1, 'price_tier_used' => 1]]]);

        $month = now()->format('Y-m');
        $this->assertEqualsWithDelta(25000.0, app(CommissionService::class)->forMonth($montir, $month), 0.01); // (200.000 + 50.000) x 10%
    }
}
