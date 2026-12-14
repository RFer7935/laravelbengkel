<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Entity;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K140: barcode di detail dokumen stok + urutan Nama/Jenis/Merk/HET untuk katalog kasir dan gudang (server). */
class K140BarcodeUrutanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->value('id'), 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
    }

    private function make(string $name, string $cat, ?string $brand, $het, array $barcodes = []): Product
    {
        $p = Product::create([
            'sku' => 'SKU-' . $name, 'name' => $name, 'unit_id' => $this->unit->id, 'base_unit_id' => $this->unit->id,
            'category_id' => Category::firstOrCreate(['name' => $cat])->id,
            'brand_id' => $brand ? Brand::firstOrCreate(['name' => $brand])->id : null,
            'product_type' => 'product', 'price_tier_1' => 1000, 'is_active' => true,
        ]);
        $p->forceFill(['het_price' => $het])->save();
        foreach ($barcodes as $b) {
            $p->barcodes()->create(['barcode' => $b]);
        }

        return $p;
    }

    private function seedCatalog(): void
    {
        $this->make('Delta', 'Oli', 'Yamalube', 30000);
        $this->make('Alfa', 'Ban', 'Federal', null);
        $this->make('Charlie', 'Aki', null, 10000);
        $this->make('Bravo', 'Ban', 'Aspira', 20000);
        $this->make('Echo', 'Aki', 'Federal', 0);
    }

    private function kasirNames(string $qs): array
    {
        return collect($this->actingAs($this->admin)->getJson('/api/products?product_type=product&' . $qs)->assertOk()->json('data'))->pluck('name')->all();
    }

    public function test_kasir_sort_nama_jenis_merk_het_with_server_pages(): void
    {
        $this->seedCatalog();
        $this->assertSame(['Alfa', 'Bravo', 'Charlie', 'Delta', 'Echo'], $this->kasirNames(''));
        $this->assertSame(['Charlie', 'Echo', 'Alfa', 'Bravo', 'Delta'], $this->kasirNames('catalog=1&sort=category'));
        $this->assertSame(['Bravo', 'Alfa', 'Echo', 'Delta', 'Charlie'], $this->kasirNames('catalog=1&sort=brand')); // Aspira, Federal(Alfa,Echo), Yamalube, tanpa merk terakhir
        $this->assertSame(['Charlie', 'Bravo', 'Delta', 'Alfa', 'Echo'], $this->kasirNames('catalog=1&sort=het')); // HET naik; null/0 terakhir, lalu nama
        // halaman 2 melanjutkan urutan
        $this->assertSame(['Charlie', 'Bravo'], $this->kasirNames('catalog=1&sort=het&per_page=2&page=1'));
        $this->assertSame(['Delta', 'Alfa'], $this->kasirNames('catalog=1&sort=het&per_page=2&page=2'));
    }

    public function test_kasir_unknown_sort_falls_back_to_name(): void
    {
        $this->seedCatalog();
        $by = ['Alfa', 'Bravo', 'Charlie', 'Delta', 'Echo'];
        $this->assertSame($by, $this->kasirNames('catalog=1&sort=hpp'));
        $this->assertSame($by, $this->kasirNames('catalog=1&sort=%27%3Bdrop'));
        $this->assertSame($by, $this->kasirNames('sort=het')); // tanpa catalog=1 tidak berlaku
    }

    public function test_gudang_search_sort_whitelist_and_fallback(): void
    {
        $this->seedCatalog();
        $names = fn (string $qs) => collect($this->actingAs($this->admin)->getJson('/api/warehouse/search-products?counts=1&' . $qs)->assertOk()->json('data'))->pluck('name')->all();

        $this->assertSame(['Alfa', 'Bravo', 'Charlie', 'Delta', 'Echo'], $names(''));
        $this->assertSame(['Charlie', 'Echo', 'Alfa', 'Bravo', 'Delta'], $names('sort=category'));
        $this->assertSame(['Bravo', 'Alfa', 'Echo', 'Delta', 'Charlie'], $names('sort=brand'));
        $this->assertSame(['Charlie', 'Bravo', 'Delta', 'Alfa', 'Echo'], $names('sort=het'));
        $this->assertSame(['Alfa', 'Bravo', 'Charlie', 'Delta', 'Echo'], $names('sort=bukan-kunci'));
    }

    public function test_document_detail_payload_has_primary_barcode_per_item(): void
    {
        $wh = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $a = $this->make('Kampas', 'Rem', null, null, ['8991111', '8992222']);
        $b = $this->make('Tanpa Kode', 'Rem', null, null);
        $r = $this->actingAs($this->admin)->postJson('/api/warehouse/stock-documents', [
            'type' => 'in', 'doc_date' => '2026-12-14', 'warehouse_id' => $wh->id,
            'entity_id' => Entity::where('code', 'MSY')->value('id'),
            'items' => [['product_id' => $a->id, 'qty' => 2, 'unit_price' => 500], ['product_id' => $b->id, 'qty' => 1, 'unit_price' => 500]],
        ])->assertOk();

        $d = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-documents/' . $r->json('id'))->assertOk();
        $d->assertJsonPath('items.0.barcode', '8991111')->assertJsonPath('items.1.barcode', null);
        $js = file_get_contents(public_path('js/stock-document.js'));
        $this->assertStringContainsString('i.barcode', $js);
        $this->assertStringContainsString('>Barcode</th>', $js);
    }

    public function test_views_have_sort_selects(): void
    {
        $pos = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('id="catalog-sort"', $pos);
        $this->assertStringContainsString("localStorage.setItem('pos_catalog_sort'", $pos);
        $wh = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('id="wh-sort"', $wh);
        $this->assertStringContainsString('&sort=', $wh);
    }

    public function test_receiving_form_shows_barcode_of_chosen_item_and_rows(): void
    {
        $v = file_get_contents(resource_path('views/warehouse/receiving-create.blade.php'));
        $this->assertStringContainsString('id="prod_barcode"', $v);
        $this->assertStringContainsString('showProdBarcode(selectedProduct)', $v);
        $this->assertStringContainsString('barcodeCell(item.barcodes)', $v); // baris item bon (K123)
        // pencarian produk bon masuk memuat barcode
        $p = $this->make('Kampas', 'Rem', null, null, ['8991111', '8992222']);
        $r = $this->actingAs($this->admin)->getJson('/api/warehouse/products?q=Kampas')->assertOk();
        $this->assertSame(['8991111', '8992222'], collect($r->json())->firstWhere('id', $p->id)['barcodes']);
    }

    public function test_warehouse_list_rows_selectable_and_copyable_as_tsv(): void
    {
        $wh = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('class="wh-row-check', $wh);
        $this->assertStringContainsString('id="wh-check-all"', $wh);
        $this->assertStringContainsString('copyWhSelectedRows', $wh);
        $this->assertStringContainsString('TableRowTools.copyRowsTSV([\'SKU\', \'Barcode\'', $wh);
        $this->assertStringContainsString('window.getSelection().toString()', $wh); // memblok teks tidak membuka detail
        $this->assertStringNotContainsString('select-none', substr($wh, strpos($wh, 'function renderProductListRows'), 3000));
    }
}
