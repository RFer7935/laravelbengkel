<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\StockBatch;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K29ReceivingTaxModeTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected \App\Models\Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed chart of accounts for journal account codes (1-2010, 1-1410, 2-1101)
        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();

        // Assign role so middleware role:super_admin,gudang passes
        $adminRole = \App\Models\Role::firstOrCreate(
            ['name' => 'super_admin'],
            ['label' => 'Super Admin']
        );
        $this->user->role_id = $adminRole->id;
        $this->user->save();
        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
        $this->warehouse = \App\Models\Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Utama WH',
            'code' => 'GU',
            'is_active' => true,
        ]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);
        $this->pcs = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);

        $category = \App\Models\Category::create(['name' => 'Sparepart']);
        $brand = \App\Models\Brand::create(['name' => 'Honda']);

        $this->product = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Oli Mesin',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 50000,
            'price_tier_2' => 55000,
            'price_tier_3' => 60000,
            'price_tier_4' => 45000,
        ]);
    }

    private function recv(string $mode, array $over = [], string $url = '/api/warehouse/receiving')
    {
        $this->actingAs($this->user);
        $r = $this->postJson($url, array_merge([
            'receipt_number' => 'K29-' . $mode . '-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'received_date' => now()->toDateString(),
            'tax_mode' => $mode,
            'pajak_persen' => 11,
            'pajak_nominal' => 999, // must be ignored in non/include
            'pot_faktur' => 1000,
            'biaya_lain' => 500,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 3, 'unit_id' => $this->pcs->id, 'purchase_price' => 33333],
                ['product_id' => $this->product->id, 'quantity' => 7, 'unit_id' => $this->pcs->id, 'purchase_price' => 10001],
            ],
        ], $over));
        $r->assertStatus(200);
        return GoodsReceiving::latest('id')->first();
    }

    private function assertBooks(GoodsReceiving $g): void
    {
        $inv = StockBatch::where('receiving_id', $g->id)->get()->sum(fn ($b) => $b->quantity_received * $b->unit_cost);
        $this->assertEqualsWithDelta((float) $g->total_akhir - (float) $g->pajak_nominal, $inv, 0.005);
        $je = JournalEntry::where('reference_id', $g->id)->where('reference_type', GoodsReceiving::class)->first();
        $this->assertNotNull($je);
        $dr = $je->lines()->sum('debit');
        $cr = $je->lines()->sum('credit');
        $this->assertEqualsWithDelta($dr, $cr, 0.005);
        $this->assertEqualsWithDelta((float) $g->total_akhir, $cr, 0.005);
    }

    public function test_mode_non(): void
    {
        $g = $this->recv('non');
        $sum = 3 * 33333 + 7 * 10001 - 1000 + 500;
        $this->assertSame('non', $g->tax_mode);
        $this->assertEquals(0, $g->pajak_nominal);
        $this->assertEquals(0, $g->pajak_persen);
        $this->assertEqualsWithDelta($sum, (float) $g->total_akhir, 0.001);
        $this->assertBooks($g);
    }

    public function test_mode_exclude(): void
    {
        $g = $this->recv('exclude', ['pajak_nominal' => 12345.67]);
        $sum = 3 * 33333 + 7 * 10001 - 1000 + 500;
        $this->assertEqualsWithDelta($sum + 12345.67, (float) $g->total_akhir, 0.001);
        $this->assertEquals(12345.67, (float) $g->pajak_nominal);
        $this->assertBooks($g);
    }

    public function test_mode_include(): void
    {
        $g = $this->recv('include');
        $taxable = 3 * 33333 + 7 * 10001 - 1000 + 500;
        $this->assertSame('include', $g->tax_mode);
        $this->assertEqualsWithDelta($taxable, (float) $g->total_akhir, 0.001);
        $this->assertEqualsWithDelta(round($taxable * 11 / 111, 2), (float) $g->pajak_nominal, 0.001);
        $this->assertBooks($g);
    }

    public function test_default_mode_is_exclude_and_batch_endpoint_supports_include(): void
    {
        $g = $this->recv('', ['tax_mode' => null, 'pajak_nominal' => 100]);
        $this->assertSame('exclude', $g->tax_mode);
        $g2 = $this->recv('include', [], '/api/warehouse/receiving-batch');
        $this->assertSame('include', $g2->tax_mode);
        $this->assertBooks($g2);
    }

    public function test_four_discount_levels(): void
    {
        $g = $this->recv('non', ['pot_faktur' => 0, 'biaya_lain' => 0, 'items' => [[
            'product_id' => $this->product->id, 'quantity' => 10, 'unit_id' => $this->pcs->id, 'purchase_price' => 50000,
            'discount_percent' => 10, 'second_discount_percent' => 5, 'third_discount_percent' => 4, 'fourth_discount_percent' => 2,
        ]]]);
        $item = $g->items()->first();
        $exp = round(500000 * 0.9 * 0.95 * 0.96 * 0.98, 2);
        $this->assertEqualsWithDelta($exp, (float) $item->total_price, 0.001);
        $this->assertEqualsWithDelta(500000 - $exp, (float) $item->discount_amount, 0.001);
        $this->assertEquals(4, $item->third_discount_percent);
        $this->assertEquals(2, $item->fourth_discount_percent);
    }

    public function test_update_item_sets_updated_by_and_uses_d3_d4(): void
    {
        $g = $this->recv('non', ['pot_faktur' => 0, 'biaya_lain' => 0]);
        $item = $g->items()->first();
        $this->assertNull($g->updated_by);
        $this->patchJson('/api/warehouse/receiving-item/' . $item->id, ['third_discount_percent' => 10, 'fourth_discount_percent' => 5])->assertStatus(200);
        $this->assertEquals($this->user->id, $g->fresh()->updated_by);
        $this->assertEqualsWithDelta(round(3 * 33333 * 0.9 * 0.95, 2), (float) $item->fresh()->total_price, 0.001);
    }

    public function test_products_expose_last_purchase_price_per_base_unit(): void
    {
        $this->actingAs($this->user);
        $find = fn () => collect($this->getJson('/api/warehouse/products')->json())->firstWhere('id', $this->product->id);
        $this->assertEquals(0, $find()['last_purchase_price_base']);

        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'Dus']);
        $this->product->unitConversions()->create(['from_unit_id' => $dus->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 12]);
        // 1 Dus @ 120000 with 10% pot-nota-free discount-less => 10000 per Pcs, untouched by nota allocation
        $this->recv('non', ['pot_faktur' => 5000, 'biaya_lain' => 0, 'items' => [
            ['product_id' => $this->product->id, 'quantity' => 1, 'unit_id' => $dus->id, 'purchase_price' => 120000],
        ]]);
        $row = $find();
        $this->assertEqualsWithDelta(10000, $row['last_purchase_price_base'], 0.001);
        $this->assertNotEquals(10000, $row['last_unit_cost']); // unit_cost carries the nota discount
    }

    private function productsQueryCount(): int
    {
        \DB::flushQueryLog();
        \DB::enableQueryLog();
        $this->getJson('/api/warehouse/products')->assertOk();
        $n = count(\DB::getQueryLog());
        \DB::disableQueryLog();
        return $n;
    }

    public function test_products_endpoint_query_count_is_constant(): void
    {
        $this->actingAs($this->user);
        $cat = \App\Models\Category::first();
        $mk = function (int $from, int $to) use ($cat) {
            for ($i = $from; $i <= $to; $i++) {
                \App\Models\Product::create(['sku' => "BULK-$i", 'name' => "Bulk $i", 'category_id' => $cat->id,
                    'base_unit_id' => $this->pcs->id, 'product_type' => 'product',
                    'price_tier_1' => 1, 'price_tier_2' => 1, 'price_tier_3' => 1, 'price_tier_4' => 1]);
            }
        };
        $mk(1, 4); // + setUp product = 5
        $this->recv('non', ['pot_faktur' => 0, 'biaya_lain' => 0, 'items' => [
            ['product_id' => $this->product->id, 'quantity' => 4, 'unit_id' => $this->pcs->id, 'purchase_price' => 2500],
        ]]);
        $n5 = $this->productsQueryCount();
        $mk(5, 29); // 30 products
        $this->assertSame($n5, $this->productsQueryCount());

        $rows = collect($this->getJson('/api/warehouse/products')->json());
        $this->assertCount(30, $rows);
        $r = $rows->firstWhere('id', $this->product->id);
        $this->assertEquals(4, $r['stock']);
        $this->assertEquals(2500, $r['last_purchase_price_base']);
        $this->assertEquals(0, $rows->firstWhere('sku', 'BULK-7')['stock']);
    }
}
