<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** K200 (Ko Biliam 19 Des): layar Stock Opname menampilkan barcode tiap produk (daftar, detail riwayat, pratinjau impor). */
class K200OpnameBarcodeTest extends TestCase
{
    use RefreshDatabase;

    private User $gudang;
    private Warehouse $wh;
    private Product $dua;
    private Product $tanpa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $entity = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->wh = Warehouse::create(['entity_id' => $entity->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id, 'is_active' => true]);

        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $kat = Category::firstOrCreate(['name' => 'Sparepart'])->id;
        $mk = fn (string $sku, string $nama) => Product::create([
            'name' => $nama, 'sku' => $sku, 'category_id' => $kat, 'base_unit_id' => $unit->id,
            'price_tier_1' => 90000, 'price_tier_2' => 90000, 'het_price' => 150000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        $this->dua = $mk('K200-A', 'Busi Dua Barcode');
        $this->dua->barcodes()->createMany([['barcode' => '8990000000011'], ['barcode' => '8990000000028']]);
        $this->tanpa = $mk('K200-B', 'Busi Tanpa Barcode');
    }

    public function test_daftar_produk_opname_memuat_semua_barcode_atau_kosong(): void
    {
        $rows = collect($this->actingAs($this->gudang)->getJson('/api/warehouse/products?per_page=50&warehouse_id=' . $this->wh->id)
            ->assertOk()->json())->keyBy('sku');

        $this->assertEqualsCanonicalizing(['8990000000011', '8990000000028'], $rows['K200-A']['barcodes']);
        $this->assertSame([], $rows['K200-B']['barcodes']);

        // pencarian lewat barcode tetap menemukan produknya
        $cari = $this->actingAs($this->gudang)->getJson('/api/warehouse/products?q=8990000000028&page=1&per_page=50')->assertOk()->json();
        $this->assertSame(['K200-A'], array_column($cari, 'sku'));
    }

    public function test_detail_riwayat_opname_memuat_barcode_baris_dan_koreksinya(): void
    {
        $opname = StockOpname::create([
            'entity_id' => $this->wh->entity_id, 'warehouse_id' => $this->wh->id, 'user_id' => $this->gudang->id, 'opname_date' => now()->toDateString(),
        ]);
        $induk = StockOpnameItem::create(['stock_opname_id' => $opname->id, 'product_id' => $this->dua->id, 'system_stock' => 5, 'physical_stock' => 4, 'difference' => -1]);
        StockOpnameItem::create(['stock_opname_id' => $opname->id, 'product_id' => $this->dua->id, 'parent_item_id' => $induk->id, 'system_stock' => 4, 'physical_stock' => 3, 'difference' => -1]);
        StockOpnameItem::create(['stock_opname_id' => $opname->id, 'product_id' => $this->tanpa->id, 'system_stock' => 1, 'physical_stock' => 1, 'difference' => 0]);

        $items = collect($this->actingAs($this->gudang)->getJson('/api/warehouse/stock-opname-history/' . $opname->id)
            ->assertOk()->json('items'))->keyBy('sku');

        $this->assertEqualsCanonicalizing(['8990000000011', '8990000000028'], $items['K200-A']['barcodes']);
        $this->assertEqualsCanonicalizing(['8990000000011', '8990000000028'], $items['K200-A']['corrections'][0]['barcodes']);
        $this->assertSame([], $items['K200-B']['barcodes']);
    }

    public function test_pratinjau_impor_opname_memuat_barcode(): void
    {
        $file = UploadedFile::fake()->createWithContent('opname.csv', "SKU;Stok Fisik\nK200-A;3\nK200-B;1\n");
        $items = collect($this->actingAs($this->gudang)->postJson('/api/warehouse/stock-opname/import-preview', ['file' => $file, 'warehouse_id' => $this->wh->id])
            ->assertOk()->json('items'))->keyBy('sku');

        $this->assertEqualsCanonicalizing(['8990000000011', '8990000000028'], $items['K200-A']['barcodes']);
        $this->assertSame([], $items['K200-B']['barcodes']);
    }

    /** Penjaga statis: layar opname merender barcode (.barcode-text) di daftar, detail riwayat, dan pratinjau impor. */
    public function test_blade_opname_merender_barcode_di_ketiga_tabel(): void
    {
        $blade = file_get_contents(resource_path('views/warehouse/stock-opname.blade.php'));

        $this->assertMatchesRegularExpression('/function barcodeLine\(list\).*?barcode-text/s', $blade);
        $this->assertStringContainsString("barcodeLine(p.barcodes)", $blade);       // daftar utama (#products_tbody)
        $this->assertStringContainsString('${barcodeLine(item.barcodes)}', $blade); // detail riwayat (#od-items-body)
        $this->assertStringContainsString('${barcodeLine(it.barcodes)}', $blade);   // pratinjau impor
        $this->assertStringContainsString('Cari nama / SKU / barcode', $blade);     // pencarian barcode tetap ada
    }
}
