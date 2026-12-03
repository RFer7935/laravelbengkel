<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnitConversion;
use App\Models\Role;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K96b: kasir jual per DUS (1 DUS = 12 PCS), Kartu Stok di POS, cari barcode/merk. */
class K96bPosUnitTest extends TestCase
{
    use RefreshDatabase;

    protected Product $oli;
    protected Unit $pcs;
    protected Unit $dus;
    protected Warehouse $wh;
    protected StockBatch $old;
    protected StockBatch $new;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $legacy = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->wh = Warehouse::create(['entity_id' => $legacy->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $owner = Entity::where('code', 'BLM')->firstOrFail();
        $this->pcs = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->dus = Unit::firstOrCreate(['name' => 'Dus'], ['abbreviation' => 'dus']);
        $brand = Brand::create(['name' => 'Yamalube']);
        $this->oli = Product::create([
            'name' => 'Oli Mesin', 'sku' => 'OLI-1', 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'brand_id' => $brand->id, 'base_unit_id' => $this->pcs->id, 'price_tier_1' => 100000, 'price_tier_2' => 100000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        ProductUnitConversion::create(['product_id' => $this->oli->id, 'from_unit_id' => $this->dus->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 12]);
        ProductBarcode::create(['product_id' => $this->oli->id, 'barcode' => '8991234500012']);

        $sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
        $mk = fn (float $qty, float $cost, $at) => StockBatch::create([
            'product_id' => $this->oli->id, 'entity_id' => $owner->id, 'warehouse_id' => $this->wh->id,
            'supplier_id' => $sup->id, 'purchase_price' => $cost, 'unit_cost' => $cost,
            'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $this->pcs->id, 'received_at' => $at,
        ]);
        $this->old = $mk(10, 70000, now()->subDays(5));
        $this->new = $mk(20, 75000, now()->subDay());
    }

    private function kasir(): User
    {
        return User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
    }

    private function sellDus(float $qty, ?float $price = 1200000)
    {
        return $this->actingAs($this->kasir())->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none',
            'items' => [array_filter([
                'product_id' => $this->oli->id, 'quantity' => $qty, 'unit_id' => $this->dus->id,
                'unit_price' => $price, 'price_tier_used' => 1,
            ], fn ($v) => $v !== null)],
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ]);
    }

    public function test_selling_two_dus_deducts_24_base_units_lifo_and_stores_unit(): void
    {
        $this->sellDus(2)->assertCreated();

        $item = SaleItem::firstOrFail();
        $this->assertEquals(24, (float) $item->quantity);
        $this->assertEquals(12, (float) $item->unit_factor);
        $this->assertEquals($this->dus->id, $item->unit_id);
        $this->assertEquals('Dus', $item->unit_name);
        $this->assertEquals(100000, (float) $item->unit_price);
        $this->assertEquals(2400000, (float) $item->subtotal);
        $this->assertEquals(2, $item->display_quantity);
        $this->assertEquals(1200000, $item->display_unit_price);

        // LIFO: batch terbaru (20) habis lebih dulu, lalu 4 dari batch lama.
        $this->assertEquals(0, (float) $this->new->fresh()->quantity_remaining);
        $this->assertEquals(6, (float) $this->old->fresh()->quantity_remaining);
    }

    public function test_default_price_follows_unit_when_not_overridden(): void
    {
        $this->sellDus(1, null)->assertCreated();
        $item = SaleItem::firstOrFail();
        $this->assertEquals(1200000, (float) $item->subtotal); // 12 x harga tier 1
        $this->assertEquals(12, (float) $item->quantity);
    }

    public function test_invalid_unit_for_product_is_rejected(): void
    {
        $other = Unit::firstOrCreate(['name' => 'Set'], ['abbreviation' => 'set']);
        $this->actingAs($this->kasir())->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none',
            'items' => [['product_id' => $this->oli->id, 'quantity' => 1, 'unit_id' => $other->id]],
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.unit_id']);
        $this->assertEquals(30, (float) StockBatch::sum('quantity_remaining'));
    }

    public function test_returning_one_dus_restores_12_base_units(): void
    {
        $saleId = $this->sellDus(2)->json('data.id');
        $item = SaleItem::firstOrFail();

        $this->postJson('/api/returns', ['sale_id' => $saleId, 'returns' => [['sale_item_id' => $item->id, 'quantity' => 12]], 'reason' => 'balik 1 dus'])
            ->assertCreated();

        $this->assertEquals(18, (float) StockBatch::sum('quantity_remaining')); // 30 - 24 + 12
    }

    public function test_sale_json_carries_unit_for_receipt_and_edit(): void
    {
        $saleId = $this->sellDus(2)->json('data.id');
        $row = $this->getJson('/api/sales/' . $saleId)->assertOk()->json('items.0');

        $this->assertEquals('Dus', $row['unit_name']);
        $this->assertEquals(2, $row['display_quantity']);
        $this->assertEquals(1200000, $row['display_unit_price']);
        $this->assertContains($this->dus->id, array_column($row['sale_units'], 'unit_id'));

        // Bon dicetak "2 DUS"; keterangan "1 DUS = 12 PCS" hanya milik keranjang.
        $view = file_get_contents(base_path('resources/views/pos-transaction.blade.php'));
        $receipt = substr($view, strpos($view, 'function buildSaleReceiptHtml'), 3000);
        $this->assertStringContainsString('saleItemQtyLabel(item)', $receipt);
        $this->assertStringNotContainsString('cartUnitHint', $receipt);
    }

    public function test_product_list_exposes_sale_units_and_search_matches_barcode_and_brand(): void
    {
        $k = $this->kasir();
        // search_text basi (belum memuat merk/barcode): pencarian harus tetap menemukan.
        DB::table('products')->where('id', $this->oli->id)->update(['search_text' => null]);

        $byBarcode = $this->actingAs($k)->getJson('/api/products?q=8991234500012')->assertOk();
        $this->assertSame($this->oli->id, $byBarcode->json('data.0.id'));
        $units = $byBarcode->json('data.0.sale_units');
        $this->assertSame(['Pcs', 'Dus'], array_column($units, 'name'));
        $this->assertEquals(12, $units[1]['factor']);

        $this->assertSame($this->oli->id, $this->actingAs($k)->getJson('/api/products?q=Yamalube')->json('data.0.id'));
    }

    public function test_kasir_can_read_stock_card_but_pegawai_cannot(): void
    {
        $this->actingAs($this->kasir())->getJson('/api/pos/stock-card?product_id=' . $this->oli->id)
            ->assertOk()->assertJsonPath('success', true)->assertJsonCount(2, 'data.ledger');

        $this->actingAs($this->kasir())->getJson('/api/pos/stock-card?product_id=' . $this->oli->id . '&warehouse_id=' . $this->wh->id . '&date_from=' . now()->subDays(2)->toDateString())
            ->assertOk()->assertJsonCount(1, 'data.ledger');

        $pegawai = User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id, 'is_active' => true]);
        $this->actingAs($pegawai)->getJson('/api/pos/stock-card?product_id=' . $this->oli->id)->assertForbidden();
    }
}
