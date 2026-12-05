<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\BundleComponent;
use App\Models\Category;
use App\Models\Entity;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K102b: paket bundling di POS disimpan sebagai baris KOMPONEN (sale_items biasa) + penanda bundle_group;
 * stok/HPP/jurnal/retur berjalan seperti barang biasa. Bon lama (satu baris produk paket) tetap jalan.
 */
class K102bBundlePosTest extends TestCase
{
    use RefreshDatabase;

    protected Warehouse $wh;
    protected Unit $pcs;
    protected Product $a;
    protected Product $b;
    protected Product $bundle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $legacy = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->wh = Warehouse::create(['entity_id' => $legacy->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->pcs = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $cat = Category::firstOrCreate(['name' => 'Body']);
        $mk = fn (string $sku, float $price) => Product::create([
            'name' => $sku, 'sku' => $sku, 'category_id' => $cat->id, 'base_unit_id' => $this->pcs->id,
            'price_tier_1' => $price, 'price_tier_2' => $price, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        $this->a = $mk('KOMP-A', 100000);
        $this->b = $mk('KOMP-B', 50000);
        $owner = Entity::where('code', 'BLM')->firstOrFail();
        $sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
        foreach ([$this->a, $this->b] as $p) {
            StockBatch::create([
                'product_id' => $p->id, 'entity_id' => $owner->id, 'warehouse_id' => $this->wh->id, 'supplier_id' => $sup->id,
                'purchase_price' => 30000, 'unit_cost' => 30000, 'quantity_received' => 20, 'quantity_remaining' => 20,
                'unit_id' => $this->pcs->id, 'received_at' => now()->subDay(),
            ]);
        }
        // Paket: 2 x A + 1 x B; harga paket Rp 200.000 (lebih murah dari 250.000)
        $this->bundle = $mk('BNDL-1', 200000);
        $bundle = Bundle::create(['product_id' => $this->bundle->id, 'name' => 'Paket Body']);
        BundleComponent::create(['bundle_id' => $bundle->id, 'component_product_id' => $this->a->id, 'quantity' => 2]);
        BundleComponent::create(['bundle_id' => $bundle->id, 'component_product_id' => $this->b->id, 'quantity' => 1]);
    }

    private function kasir(): User
    {
        return User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
    }

    /** Payload seperti yang dikirim POS: komponen jadi baris biasa dengan penanda grup. */
    private function bundleItems(int $packages = 1, array $override = []): array
    {
        $g = ['bundle_group' => 'bgrp1', 'bundle_product_id' => $this->bundle->id, 'bundle_name' => 'Paket Body', 'bundle_qty' => $packages];

        return [
            array_merge(['product_id' => $this->a->id, 'quantity' => 2 * $packages, 'unit_price' => 80000, 'price_tier_used' => 1], $g, $override['a'] ?? []),
            array_merge(['product_id' => $this->b->id, 'quantity' => 1 * $packages, 'unit_price' => 40000, 'price_tier_used' => 1], $g, $override['b'] ?? []),
        ];
    }

    private function sell(array $items)
    {
        return $this->actingAs($this->kasir())->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none', 'items' => $items,
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ]);
    }

    public function test_bundle_sale_stores_component_rows_that_sum_to_bundle_total_and_deducts_each_component(): void
    {
        // 2 x 80.000 + 1 x 40.000 = 200.000 per paket; 3 paket = 600.000
        $res = $this->sell($this->bundleItems(3))->assertCreated();

        $items = SaleItem::orderBy('id')->get();
        $this->assertCount(2, $items);
        $this->assertEquals([$this->a->id, $this->b->id], $items->pluck('product_id')->all()); // tidak ada baris produk paket
        $this->assertSame(['bgrp1', 'bgrp1'], $items->pluck('bundle_group')->all());
        $this->assertEquals(3, (float) $items[0]->bundle_qty);
        $this->assertEquals('Paket Body', $items[0]->bundle_name);
        $this->assertEquals(600000, $items->sum(fn ($i) => (float) $i->subtotal));
        $this->assertEquals(600000, (float) $res->json('data.grand_total'));

        // stok per komponen: A 20 - 6, B 20 - 3; paket sendiri tak punya batch
        $this->assertEquals(14, (float) StockBatch::where('product_id', $this->a->id)->sum('quantity_remaining'));
        $this->assertEquals(17, (float) StockBatch::where('product_id', $this->b->id)->sum('quantity_remaining'));
        $this->assertSame(0, StockBatch::where('product_id', $this->bundle->id)->count());

        // jurnal seimbang
        $sale = Sale::firstOrFail();
        $lines = JournalLine::whereHas('journalEntry', fn ($q) => $q->where('reference_type', Sale::class)->where('reference_id', $sale->id))->get();
        $this->assertGreaterThan(0, $lines->count());
        $this->assertEqualsWithDelta((float) $lines->sum('debit'), (float) $lines->sum('credit'), 0.01);
    }

    public function test_edited_component_qty_and_price_are_respected(): void
    {
        // kasir mengubah komponen A: qty 3 (bukan 2) @ Rp70.000; B @ Rp25.000 -> 210.000 + 25.000
        $this->sell($this->bundleItems(1, ['a' => ['quantity' => 3, 'unit_price' => 70000], 'b' => ['unit_price' => 25000]]))->assertCreated();

        $a = SaleItem::where('product_id', $this->a->id)->firstOrFail();
        $b = SaleItem::where('product_id', $this->b->id)->firstOrFail();
        $this->assertEquals(210000, (float) $a->subtotal);
        $this->assertEquals(25000, (float) $b->subtotal);
        $this->assertEquals(17, (float) StockBatch::where('product_id', $this->a->id)->sum('quantity_remaining'));
        $this->assertEquals(235000, (float) Sale::firstOrFail()->grand_total);
    }

    public function test_sale_json_carries_bundle_group_for_receipt_history_and_edit(): void
    {
        $id = $this->sell($this->bundleItems(2))->json('data.id');
        $rows = $this->getJson('/api/sales/' . $id)->assertOk()->json('items');
        foreach ($rows as $r) {
            $this->assertSame('bgrp1', $r['bundle_group']);
            $this->assertSame('Paket Body', $r['bundle_name']);
        }
        $list = $this->getJson('/api/sales')->assertOk()->json();
        $this->assertSame('bgrp1', $list[0]['items'][0]['bundle_group']);
    }

    public function test_old_style_bundle_sale_line_still_works_and_has_no_group(): void
    {
        // bon lama: satu baris produk paket, stok dipotong dari komponen
        $this->sell([['product_id' => $this->bundle->id, 'quantity' => 1, 'unit_price' => 200000, 'price_tier_used' => 1]])->assertCreated();

        $item = SaleItem::firstOrFail();
        $this->assertEquals($this->bundle->id, $item->product_id);
        $this->assertNull($item->bundle_group);
        $this->assertEquals(18, (float) StockBatch::where('product_id', $this->a->id)->sum('quantity_remaining'));
        $this->assertEquals(19, (float) StockBatch::where('product_id', $this->b->id)->sum('quantity_remaining'));
    }

    public function test_return_of_one_component_restores_only_that_component(): void
    {
        $saleId = $this->sell($this->bundleItems(1))->json('data.id');
        $itemA = SaleItem::where('product_id', $this->a->id)->firstOrFail();

        $this->postJson('/api/returns', ['sale_id' => $saleId, 'returns' => [['sale_item_id' => $itemA->id, 'quantity' => 1]], 'reason' => 'satu komponen balik'])
            ->assertCreated();

        $this->assertEquals(19, (float) StockBatch::where('product_id', $this->a->id)->sum('quantity_remaining')); // 20 - 2 + 1
        $this->assertEquals(19, (float) StockBatch::where('product_id', $this->b->id)->sum('quantity_remaining')); // tidak berubah
    }

    public function test_edit_bon_keeps_bundle_grouping(): void
    {
        // Total naik (1 -> 2 paket) = bon jadi belum lunas, yang mewajibkan pelanggan terdaftar (credit_bon_requires_customer).
        $cust = \App\Models\Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
        $saleId = $this->actingAs($this->kasir())->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none', 'items' => $this->bundleItems(1), 'customer_id' => $cust->id,
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ])->assertCreated()->json('data.id');

        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->actingAs($admin)->putJson("/api/sales/{$saleId}/items", [
            'items' => $this->bundleItems(2),
            'tax_mode' => 'none',
        ])->assertOk();

        $items = SaleItem::where('sale_id', $saleId)->get();
        $this->assertCount(2, $items);
        $this->assertSame(['bgrp1'], $items->pluck('bundle_group')->unique()->values()->all());
        $this->assertEquals(2, (float) $items->first()->bundle_qty);
        $this->assertEquals(16, (float) StockBatch::where('product_id', $this->a->id)->sum('quantity_remaining'));
    }

    public function test_products_api_can_split_bundles_from_normal_products(): void
    {
        $user = $this->kasir();
        $only = $this->actingAs($user)->getJson('/api/products?bundle=1&per_page=50')->assertOk()->json('data');
        $this->assertSame(['BNDL-1'], array_column($only, 'sku'));
        $this->assertTrue($only[0]['is_bundle']);
        $this->assertCount(2, $only[0]['bundle']['components']);

        $byType = $this->getJson('/api/products?product_type=bundle&per_page=50')->assertOk()->json('data');
        $this->assertSame(['BNDL-1'], array_column($byType, 'sku'));
        $notBundle = $this->getJson('/api/products?product_type=product&per_page=50')->assertOk()->json('data');
        $this->assertNotContains('BNDL-1', array_column($notBundle, 'sku'));

        $plain = $this->getJson('/api/products?product_type=product&bundle=0&per_page=50')->assertOk()->json('data');
        $this->assertNotContains('BNDL-1', array_column($plain, 'sku'));
        $this->assertContains('KOMP-A', array_column($plain, 'sku'));
    }

    public function test_pos_page_has_bundling_tab_and_component_lines(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString("data-catalog-type=\"bundle\"", $src);
        $this->assertStringContainsString('function addBundleToCart', $src);
        $this->assertStringContainsString('bundle_group: item.bundle.key', $src);
        $this->assertStringContainsString('function saleBonLines', $src);
    }
}
