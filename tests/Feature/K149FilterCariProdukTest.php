<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K149: filter Rak/Jenis/Merek + urut berdasar (kode, nama, jenis, merek, keterangan, supplier, HET) naik/turun, di server untuk kasir dan gudang. */
class K149FilterCariProdukTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Unit $unit;
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->value('id'), 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
    }

    private function make(string $name, string $sku, string $cat, ?string $brand, $het, ?string $desc, ?string $supplier): Product
    {
        $p = Product::create([
            'sku' => $sku, 'name' => $name, 'unit_id' => $this->unit->id, 'base_unit_id' => $this->unit->id,
            'category_id' => Category::firstOrCreate(['name' => $cat])->id,
            'brand_id' => $brand ? Brand::firstOrCreate(['name' => $brand])->id : null,
            'product_type' => 'product', 'price_tier_1' => 1000, 'is_active' => true,
        ]);
        $p->forceFill(['het_price' => $het, 'specification' => $desc])->save();
        if ($supplier) {
            $p->suppliers()->attach(Supplier::firstOrCreate(['name' => $supplier])->id, ['last_purchased_at' => now()]);
        }

        return $this->p[$name] = $p;
    }

    private function seedCatalog(): void
    {
        $this->make('Delta', 'K-04', 'Oli', 'Yamalube', 30000, 'Zebra', 'PT Sumber');
        $this->make('Alfa', 'K-01', 'Ban', 'Federal', null, null, null);
        $this->make('Charlie', 'K-03', 'Aki', null, 10000, 'Apel', 'CV Alam');
        $this->make('Bravo', 'K-02', 'Ban', 'Aspira', 20000, 'Mangga', 'PT Sumber');
        $this->make('Echo', 'K-05', 'Aki', 'Federal', 0, '', 'Abadi');
    }

    private function kasir(string $qs): array
    {
        return collect($this->actingAs($this->admin)->getJson('/api/products?product_type=product&catalog=1&' . $qs)->assertOk()->json('data'))->pluck('name')->all();
    }

    private function gudang(string $qs): array
    {
        return collect($this->actingAs($this->admin)->getJson('/api/warehouse/search-products?counts=1&' . $qs)->assertOk()->json('data'))->pluck('name')->all();
    }

    public function test_sort_every_option_asc_and_desc_with_empty_last_on_both_pages(): void
    {
        $this->seedCatalog();
        // kunci => [naik, turun]; nilai kosong selalu di akhir, seri ditutup nama naik
        $cases = [
            'sku' => [['Alfa', 'Bravo', 'Charlie', 'Delta', 'Echo'], ['Echo', 'Delta', 'Charlie', 'Bravo', 'Alfa']],
            'name' => [['Alfa', 'Bravo', 'Charlie', 'Delta', 'Echo'], ['Echo', 'Delta', 'Charlie', 'Bravo', 'Alfa']],
            'category' => [['Charlie', 'Echo', 'Alfa', 'Bravo', 'Delta'], ['Delta', 'Alfa', 'Bravo', 'Charlie', 'Echo']],
            'brand' => [['Bravo', 'Alfa', 'Echo', 'Delta', 'Charlie'], ['Delta', 'Alfa', 'Echo', 'Bravo', 'Charlie']],
            'description' => [['Charlie', 'Bravo', 'Delta', 'Alfa', 'Echo'], ['Delta', 'Bravo', 'Charlie', 'Alfa', 'Echo']],
            'supplier' => [['Echo', 'Charlie', 'Bravo', 'Delta', 'Alfa'], ['Bravo', 'Delta', 'Charlie', 'Echo', 'Alfa']],
            'het' => [['Charlie', 'Bravo', 'Delta', 'Alfa', 'Echo'], ['Delta', 'Bravo', 'Charlie', 'Alfa', 'Echo']],
        ];
        foreach ($cases as $key => [$asc, $desc]) {
            $this->assertSame($asc, $this->kasir("sort=$key&dir=asc"), "kasir $key naik");
            $this->assertSame($desc, $this->kasir("sort=$key&dir=desc"), "kasir $key turun");
            $this->assertSame($asc, $this->gudang("sort=$key&dir=asc"), "gudang $key naik");
            $this->assertSame($desc, $this->gudang("sort=$key&dir=desc"), "gudang $key turun");
        }
    }

    public function test_sort_page_two_continues_and_unknown_key_falls_back(): void
    {
        $this->seedCatalog();
        $this->assertSame(['Delta', 'Bravo'], $this->kasir('sort=het&dir=desc&per_page=2&page=1'));
        $this->assertSame(['Charlie', 'Alfa'], $this->kasir('sort=het&dir=desc&per_page=2&page=2'));
        $by = ['Alfa', 'Bravo', 'Charlie', 'Delta', 'Echo'];
        $this->assertSame($by, $this->kasir('sort=hpp&dir=desc'));
        $this->assertSame($by, $this->gudang('sort=%27%3Bdrop&dir=desc'));
    }

    public function test_filter_category_brand_rack_returns_only_matching_and_combines_with_search(): void
    {
        $this->seedCatalog();
        $wh = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $rack = RackLocation::create(['code' => 'A-01', 'warehouse_id' => $wh->id]);
        $other = RackLocation::create(['code' => 'B-01', 'warehouse_id' => $wh->id]);
        ProductRack::create(['product_id' => $this->p['Alfa']->id, 'warehouse_id' => $wh->id, 'rack_location_id' => $rack->id]);
        ProductRack::create(['product_id' => $this->p['Delta']->id, 'warehouse_id' => $wh->id, 'rack_location_id' => $rack->id]);
        ProductRack::create(['product_id' => $this->p['Echo']->id, 'warehouse_id' => $wh->id, 'rack_location_id' => $other->id]);

        $ban = Category::where('name', 'Ban')->value('id');
        $federal = Brand::where('name', 'Federal')->value('id');

        $this->assertSame(['Alfa', 'Bravo'], $this->kasir("category_id=$ban"));
        $this->assertSame(['Alfa', 'Echo'], $this->kasir("brand_id=$federal"));
        $this->assertSame(['Alfa', 'Delta'], $this->kasir("rack_id={$rack->id}"));
        $this->assertSame(['Alfa'], $this->kasir("category_id=$ban&brand_id=$federal&rack_id={$rack->id}"));
        $this->assertSame(['Delta', 'Alfa'], $this->kasir("rack_id={$rack->id}&sort=name&dir=desc"));
        $this->assertSame(['Alfa'], $this->kasir("rack_id={$rack->id}&q=alf"));

        $this->assertSame(['Alfa', 'Bravo'], $this->gudang("category_id=$ban"));
        $this->assertSame(['Alfa', 'Echo'], $this->gudang("brand_id=$federal"));
        $this->assertSame(['Alfa', 'Delta'], $this->gudang("rack_id={$rack->id}"));
        $this->assertSame(['Alfa'], $this->gudang("category_id=$ban&brand_id=$federal&rack_id={$rack->id}"));
        $this->assertSame(['Echo', 'Delta', 'Charlie', 'Bravo', 'Alfa'], $this->gudang('sort=name&dir=desc'));

        // jumlah tab ikut filter
        $counts = $this->actingAs($this->admin)->getJson("/api/warehouse/search-products?counts=1&rack_id={$rack->id}")->json('type_counts');
        $this->assertSame(2, $counts['product']);
    }

    public function test_filter_options_lists_racks_of_active_warehouse_and_lookups(): void
    {
        $a = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $b = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'is_active' => true]);
        RackLocation::create(['code' => 'A-01', 'warehouse_id' => $a->id]);
        RackLocation::create(['code' => 'B-01', 'warehouse_id' => $b->id]);
        Category::create(['name' => 'Oli']);
        Brand::create(['name' => 'Federal']);

        $r = $this->actingAs($this->admin)->withSession(['warehouse_active_warehouse_id' => $a->id])->getJson('/api/products/filter-options')->assertOk();
        $codes = collect($r->json('racks'))->pluck('code');
        $this->assertTrue($codes->contains('A-01') && !$codes->contains('B-01'));
        $this->assertTrue(collect($r->json('categories'))->pluck('name')->contains('Oli'));
        $this->assertTrue(collect($r->json('brands'))->pluck('name')->contains('Federal'));

        $all = collect($this->actingAs($this->admin)->withSession(['warehouse_active_warehouse_id' => null])->getJson('/api/products/filter-options')->assertOk()->json('racks'))->pluck('code');
        $this->assertTrue($all->contains('A-01') && $all->contains('B-01'));
    }

    public function test_views_have_filters_dir_toggle_and_remember_choices(): void
    {
        $pos = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        foreach (['id="catalog-f-rack"', 'id="catalog-f-category"', 'id="catalog-f-brand"', 'id="catalog-dir"', 'Urut: Kode Item', 'Urut: Supplier', 'Urut: Keterangan', "localStorage.setItem('pos_catalog_dir'", "localStorage.setItem('pos_catalog_rack'", "u.set('rack_id'", "u.set('brand_id'", 'flex flex-wrap'] as $needle) {
            $this->assertStringContainsString($needle, $pos, $needle);
        }
        $wh = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        foreach (['id="wh-f-rack"', 'id="wh-f-category"', 'id="wh-f-brand"', 'id="wh-dir"', 'Urut: Kode Item', "localStorage.setItem('wh_catalog_dir'", "localStorage.setItem('wh_catalog_rack'", "'&rack_id='"] as $needle) {
            $this->assertStringContainsString($needle, $wh, $needle);
        }
        // Ko: dropdown bisa diketik (komponen form-ux data-searchable) untuk Rak/Jenis/Merek dan Urut berdasar
        foreach (['catalog-f-rack', 'catalog-f-category', 'catalog-f-brand', 'catalog-sort'] as $id) {
            $this->assertMatchesRegularExpression('/<select id="' . $id . '" data-searchable/', $pos, $id);
        }
        foreach (['wh-f-rack', 'wh-f-category', 'wh-f-brand', 'wh-sort'] as $id) {
            $this->assertMatchesRegularExpression('/<select id="' . $id . '" data-searchable/', $wh, $id);
        }
        $this->assertStringNotContainsString('Dept', $pos . $wh); // Ko tidak mau filter Dept./Gudang
    }

    public function test_reimport_keeps_owner_split_of_non_inventory(): void
    {
        $header = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN';
        $row = fn (string $tipe) => "NI-9;Biaya Antar;Oli;;$tipe;fifo;0;dijual;;;Biaya Antar;;Pcs;0;0;5000;0";
        $import = fn (string $tipe) => $this->actingAs($this->admin)->postJson('/api/warehouse/import-excel', [
            'file' => \Illuminate\Http\Testing\File::createWithContent('t.csv', "$header\n" . $row($tipe) . "\n")->mimeType('text/plain'),
        ])->assertOk();
        Category::firstOrCreate(['name' => 'Oli']);
        $import('Non-Inventaris');
        $p = Product::where('sku', 'NI-9')->firstOrFail();
        $p->forceFill(['owner_split' => true, 'owner_entity_id' => null])->save();

        $import('Non-Inventaris'); // impor ulang: tetap bagi rata, pemilik tunggal tidak dipasang
        $p->refresh();
        $this->assertTrue($p->owner_split);
        $this->assertNull($p->owner_entity_id);

        $import('INV'); // ganti jadi Barang: bagi rata dilepas
        $p->refresh();
        $this->assertFalse($p->owner_split);
    }

    /** Akar HTTP 500 14 Des: kata kunci + urutan katalog (sisa binding ORDER BY relevansi). */
    public function test_keyword_with_every_sort_and_filter_works_on_both_endpoints(): void
    {
        $this->seedCatalog();
        $wh = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $rack = RackLocation::create(['code' => 'A-01', 'warehouse_id' => $wh->id]);
        ProductRack::create(['product_id' => $this->p['Alfa']->id, 'warehouse_id' => $wh->id, 'rack_location_id' => $rack->id]);
        $ban = Category::where('name', 'Ban')->value('id');
        $federal = Brand::where('name', 'Federal')->value('id');

        foreach (['kasir', 'gudang'] as $via) {
            foreach (Product::CATALOG_SORTS as $key) {
                foreach (['asc', 'desc'] as $dir) {
                    $all = $this->$via("sort=$key&dir=$dir");
                    $hit = $this->$via("q=a&sort=$key&dir=$dir");
                    $this->assertNotEmpty($hit, "$via $key $dir");
                    $this->assertSame(array_values(array_filter($all, fn ($n) => in_array($n, $hit, true))), $hit, "$via q=a $key $dir");
                }
            }
            $this->assertSame(['Alfa'], $this->$via("q=alf&category_id=$ban&brand_id=$federal&rack_id={$rack->id}&sort=supplier&dir=desc"), "$via semua filter");
            $this->assertSame(['Bravo', 'Alfa'], $this->$via("q=a&category_id=$ban&sort=het&dir=desc"), "$via filter jenis");
        }
        $this->actingAs($this->admin)->getJson('/api/warehouse/search-products?counts=1&q=a&sort=category&dir=asc&category_id=' . $ban)->assertOk();
    }
}
