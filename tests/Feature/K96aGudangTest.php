<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K96aGudangTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id]);
    }

    private function product(string $name, ?string $brand, ?string $barcode): Product
    {
        $p = Product::create([
            'name' => $name, 'sku' => 'K96A-' . $name,
            'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'brand_id' => $brand ? Brand::firstOrCreate(['name' => $brand])->id : null,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        if ($barcode) {
            $p->barcodes()->create(['barcode' => $barcode]);
        }
        return $p;
    }

    public function test_products_endpoint_returns_brand_and_barcode_and_matches_both(): void
    {
        $a = $this->product('Laher A', 'Yamaha', '8991234500011');
        $this->product('Laher B', 'Honda', '8991234500022');

        $byBarcode = $this->actingAs($this->gudang)->getJson('/api/warehouse/products?q=8991234500011')->assertOk()->json();
        $this->assertCount(1, $byBarcode);
        $this->assertSame($a->id, $byBarcode[0]['id']);
        $this->assertSame('Yamaha', $byBarcode[0]['brand']);
        $this->assertSame(['8991234500011'], $byBarcode[0]['barcodes']);

        $byBrand = $this->actingAs($this->gudang)->getJson('/api/warehouse/products?q=Honda')->assertOk()->json();
        $this->assertSame(['Laher B'], array_column($byBrand, 'name'));
    }

    public function test_search_products_endpoint_matches_brand_and_returns_barcode(): void
    {
        $this->product('Kampas X', 'Yamaha', '8990000000017');
        $rows = $this->actingAs($this->gudang)->getJson('/api/warehouse/search-products?q=Yamaha')->assertOk()->json();
        $this->assertCount(1, $rows);
        $this->assertSame('Yamaha', $rows[0]['brand']);
        $this->assertSame(['8990000000017'], $rows[0]['barcodes']);
    }

    public function test_opname_sorts_by_brand_on_server(): void
    {
        $this->product('P1', 'Zeta', null);
        $this->product('P2', 'Alfa', null);
        $rows = $this->actingAs($this->gudang)->getJson('/api/warehouse/products?sort=brand&dir=asc')->assertOk()->json();
        $this->assertSame(['Alfa', 'Zeta'], array_column($rows, 'brand'));
    }

    public function test_stock_report_deep_link_page_renders_with_handler_and_dashboard_has_kartu_link(): void
    {
        $html = $this->actingAs($this->gudang)->get('/warehouse/stock-report?tab=kartu&product_id=5')->assertOk()->getContent();
        $this->assertStringContainsString("qs.get('tab') === 'kartu'", $html);

        $dash = $this->actingAs($this->gudang)->get('/dashboard-warehouse')->assertOk()->getContent();
        $this->assertStringContainsString('stock-report?tab=kartu&product_id=', $dash);
        $this->assertStringContainsString('js/product-picker.js', $dash);
    }

    public function test_opname_and_transfer_pages_use_merk_column_and_picker(): void
    {
        $op = $this->actingAs($this->gudang)->get('/warehouse/stock-opname')->assertOk()->getContent();
        $this->assertStringContainsString("setOpnameSort('brand')", $op);
        $this->assertStringNotContainsString("setOpnameSort('rack')", $op);

        $tr = $this->actingAs($this->gudang)->get('/warehouse/transfer')->assertOk()->getContent();
        $this->assertStringContainsString('id="sd-transfer"', $tr); // K103b: Pindah Gudang = dokumen; picker dipasang js/stock-document.js
        $this->assertStringContainsString('js/stock-document.js', $tr);
    }
}
