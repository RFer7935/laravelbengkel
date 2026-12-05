<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Bundle;
use App\Models\Category;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K102a: paket bundling = tab sendiri, tombol Ubah, detail komponen, tak pernah ber-stok sendiri. */
class K102aBundlingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Category $cat;
    private Unit $unit;
    private Entity $entity;
    private Warehouse $wh;
    private Product $compA;
    private Product $compB;
    private Product $bundleProduct;
    private Bundle $bundle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->value('id')]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->cat = Category::firstOrCreate(['name' => 'Body']);
        $this->entity = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse']);
        $this->wh = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $this->entity->id]);
        $brand = Brand::firstOrCreate(['name' => 'YMH']);

        $this->compA = $this->product('COMP-A', 'Body Kiri', 100000, 120000, $brand->id);
        $this->compB = $this->product('COMP-B', 'Body Kanan', 50000, 60000, $brand->id);
        $this->batch($this->compA, 5, 80000);
        $this->batch($this->compB, 3, 40000);

        $this->bundleProduct = $this->product('BNDL-TEST', 'Paket Body', 0, 0, null);
        $this->bundle = Bundle::create(['product_id' => $this->bundleProduct->id, 'name' => 'Paket Body']);
        $this->bundle->components()->create(['component_product_id' => $this->compA->id, 'quantity' => 2]);
        $this->bundle->components()->create(['component_product_id' => $this->compB->id, 'quantity' => 1]);
    }

    private function product(string $sku, string $name, float $het, float $price, ?int $brandId): Product
    {
        return Product::create([
            'sku' => $sku, 'name' => $name, 'category_id' => $this->cat->id, 'brand_id' => $brandId,
            'base_unit_id' => $this->unit->id, 'product_type' => 'product',
            'price_tier_1' => $price, 'het_price' => $het ?: null, 'search_text' => $name,
        ]);
    }

    private function batch(Product $p, float $qty, float $cost): StockBatch
    {
        return StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $this->entity->id, 'warehouse_id' => $this->wh->id,
            'purchase_price' => $cost, 'unit_cost' => $cost, 'discount_amount' => 0,
            'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $this->unit->id, 'received_at' => now(),
        ]);
    }

    public function test_predicate_and_scopes(): void
    {
        $this->assertTrue($this->bundleProduct->isBundle());
        $this->assertFalse($this->compA->isBundle());
        $this->assertSame([$this->bundleProduct->id], Product::bundles()->pluck('id')->all());
        $this->assertFalse(Product::notBundle()->pluck('id')->contains($this->bundleProduct->id));
    }

    public function test_products_index_has_bundle_tab_and_product_tab_excludes_bundles(): void
    {
        $b = $this->actingAs($this->admin)->getJson('/api/products?product_type=bundle&counts=1')->assertOk();
        $this->assertSame(1, $b->json('total'));
        $this->assertSame($this->bundleProduct->id, $b->json('data.0.id'));
        $this->assertSame(1, $b->json('type_counts.bundle'));
        $this->assertSame(2, $b->json('type_counts.product')); // 2 komponen, paket tidak dihitung

        $p = $this->actingAs($this->admin)->getJson('/api/products?product_type=product')->assertOk();
        $this->assertSame(2, $p->json('total'));
        $this->assertNotContains($this->bundleProduct->id, collect($p->json('data'))->pluck('id')->all());

        $this->actingAs($this->admin)->getJson('/api/products?product_type=bogus')->assertStatus(422);
    }

    public function test_bundle_availability_and_component_detail_come_from_components(): void
    {
        // satu batch milik paket sendiri (data lama) tidak boleh dihitung
        $this->batch($this->bundleProduct, 7, 1000);

        $row = collect($this->actingAs($this->admin)->getJson('/api/products?product_type=bundle')->json('data'))->first();
        $this->assertSame(2, $row['bundle_available']); // min(floor(5/2), floor(3/1))
        $this->assertEquals(2, $row['saleable_stock']);
        $this->assertEquals(2, $row['total_stock']);
        $this->assertEquals(2, collect($row['stock_by_warehouse'])->firstWhere('warehouse_id', $this->wh->id)['qty']);

        $a = collect($row['bundle_detail'])->firstWhere('sku', 'COMP-A');
        foreach (['barcode', 'name', 'brand', 'rack', 'stock', 'het_price', 'price', 'quantity'] as $k) {
            $this->assertArrayHasKey($k, $a);
        }
        $this->assertSame('Body Kiri', $a['name']);
        $this->assertSame('YMH', $a['brand']);
        $this->assertEquals(5, $a['stock']);
        $this->assertEquals(100000, $a['het_price']);
        $this->assertEquals(120000, $a['price']);
        $this->assertEquals(2, $a['quantity']);

        $one = $this->actingAs($this->admin)->getJson('/api/products/' . $this->bundleProduct->id)->assertOk();
        $this->assertSame(2, $one->json('bundle_available'));
    }

    public function test_bundles_api_exposes_het_total_and_update_edits_name_sku_category_components(): void
    {
        $idx = $this->actingAs($this->admin)->getJson('/api/bundles')->assertOk();
        $this->assertEquals(250000, $idx->json('0.het_total')); // 2 x 100.000 + 1 x 50.000

        $cat2 = Category::create(['name' => 'Lain']);
        $this->actingAs($this->admin)->putJson('/api/bundles/' . $this->bundle->id, [
            'name' => 'Paket Body Baru', 'sku' => 'BNDL-BARU', 'category_id' => $cat2->id,
            'components' => [['product_id' => $this->compB->id, 'quantity' => 4]],
        ])->assertOk();

        $p = $this->bundleProduct->fresh();
        $this->assertSame('Paket Body Baru', $p->name);
        $this->assertSame('BNDL-BARU', $p->sku);
        $this->assertSame($cat2->id, $p->category_id);
        $this->assertEquals(240000, (float) $p->price_tier_1); // 4 x 60.000
        $this->assertSame(1, $this->bundle->components()->count());

        // paket tidak boleh jadi komponen paket
        $this->actingAs($this->admin)->putJson('/api/bundles/' . $this->bundle->id, [
            'components' => [['product_id' => $this->bundleProduct->id, 'quantity' => 1]],
        ])->assertStatus(422);
    }

    public function test_opname_search_and_import_preview_hide_bundles(): void
    {
        $r = $this->actingAs($this->admin)->getJson('/api/warehouse/products?q=Paket')->assertOk();
        $this->assertNotContains($this->bundleProduct->id, collect($r->json('data') ?? $r->json())->pluck('id')->all());
        $r = $this->actingAs($this->admin)->getJson('/api/warehouse/search-products?q=Paket')->assertOk();
        $this->assertNotContains($this->bundleProduct->id, collect($r->json())->pluck('id')->all());
        $r = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-report?q=Paket')->assertOk();
        $this->assertStringNotContainsString('BNDL-TEST', $r->getContent());
    }

    public function test_stock_endpoints_reject_bundle_with_422(): void
    {
        $msg = 'Paket bundling tidak punya stok sendiri';

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [['product_id' => $this->bundleProduct->id, 'actual_stock' => 1]],
        ])->assertStatus(422)->assertJsonFragment(['success' => false]);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->bundleProduct->id, 'stock' => 1, 'warehouse_id' => $this->wh->id,
        ])->assertStatus(422)->assertSee($msg);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $this->bundleProduct->id, 'quantity' => 1, 'from_warehouse_id' => $this->wh->id,
        ])->assertStatus(422)->assertSee($msg);

        $this->assertSame(0.0, (float) StockBatch::where('product_id', $this->bundleProduct->id)->sum('quantity_remaining'));
    }

    public function test_low_stock_and_stock_actual_skip_bundles(): void
    {
        $this->bundleProduct->update(['is_flagged_for_alert' => true, 'min_stock_threshold' => 5]);
        $low = $this->actingAs($this->admin)->getJson('/api/notifications/low-stock')->assertOk();
        $this->assertNotContains($this->bundleProduct->id, collect($low->json('data'))->pluck('id')->all());
        $act = $this->actingAs($this->admin)->getJson('/api/reports/stock-actual')->assertOk();
        $this->assertStringNotContainsString('BNDL-TEST', $act->getContent());
    }

    public function test_data_fix_migration_zeroes_bundle_batches_and_balances_journal(): void
    {
        $this->batch($this->bundleProduct, 4, 100000); // mis. hasil opname uji: 4 x 100.000
        $this->assertSame(1, StockBatch::where('product_id', $this->bundleProduct->id)->count());

        $migration = require base_path('database/migrations/2026_12_06_000300_zero_bundle_own_stock.php');
        $migration->up();

        $this->assertSame(0.0, (float) StockBatch::where('product_id', $this->bundleProduct->id)->sum('quantity_remaining'));
        // komponen tidak tersentuh
        $this->assertEquals(5, StockBatch::where('product_id', $this->compA->id)->sum('quantity_remaining'));

        $je = JournalEntry::where('reference_type', 'BundleStockFix')->with('lines')->first();
        $this->assertNotNull($je);
        $this->assertEquals(400000, (float) $je->lines->sum('debit'));
        $this->assertEquals((float) $je->lines->sum('debit'), (float) $je->lines->sum('credit'));

        // idempotent
        $migration->up();
        $this->assertSame(1, JournalEntry::where('reference_type', 'BundleStockFix')->count());
    }
}
