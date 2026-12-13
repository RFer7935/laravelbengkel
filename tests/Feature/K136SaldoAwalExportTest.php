<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DataResetService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** K136: "Ekspor untuk Saldo Awal" -> file diimpor lagi setelah data dikosongkan = stok per gudang + modal + barcode kembali. */
class K136SaldoAwalExportTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wa;
    private Warehouse $wb;
    private Category $cat;
    private Unit $pcs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->actingAs($this->user('super_admin', 'adm136'));
        $this->cat = Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $this->wa = $this->wh('Billy', 'ZE-A');
        $this->wb = $this->wh('Usaha', 'ZE-B');
    }

    private function user(string $role, string $username): User
    {
        return User::create(['name' => $username, 'username' => $username, 'email' => "$username@test.local",
            'password' => bcrypt('password123'), 'role_id' => Role::where('name', $role)->first()->id, 'is_active' => true]);
    }

    private function wh(string $name, string $code): Warehouse
    {
        $e = Entity::create(['name' => $name, 'is_active' => true]);
        return Warehouse::create(['entity_id' => $e->id, 'name' => $name, 'code' => $code, 'is_active' => true]);
    }

    private function product(string $sku, string $type = 'product', float $hpp = 0): Product
    {
        $p = Product::create(['sku' => $sku, 'name' => "Nama $sku", 'category_id' => $this->cat->id, 'base_unit_id' => $this->pcs->id,
            'product_type' => $type, 'hpp_method' => 'lifo', 'price_tier_1' => 25000, 'price_tier_2' => 24000, 'price_tier_3' => 23000,
            'price_tier_4' => 22000, 'het_price' => 30000]);
        $p->hpp = $hpp;
        $p->save();
        return $p;
    }

    private function batch(Product $p, Warehouse $w, float $qty, float $remaining, float $cost): void
    {
        StockBatch::create(['product_id' => $p->id, 'entity_id' => Entity::opening()->id, 'warehouse_id' => $w->id,
            'unit_id' => $this->pcs->id, 'purchase_price' => $cost + 123, 'unit_cost' => $cost, 'quantity_received' => $qty, 'quantity_remaining' => $remaining, 'received_at' => now()]);
    }

    public function test_export_importable_after_reset_restores_stock_cost_barcodes(): void
    {
        $p1 = $this->product('P-ONE', 'product', 777);
        $d1 = ProductDetail::create(['product_id' => $p1->id, 'is_default' => true, 'title' => 'Busi Satu', 'price_tier_1' => 25000, 'price_tier_2' => 24000, 'price_tier_3' => 23000, 'price_tier_4' => 22000]);
        $d2 = ProductDetail::create(['product_id' => $p1->id, 'is_default' => false, 'title' => 'Busi Satu Box', 'kemasan' => 'Box', 'price_tier_1' => 90000, 'price_tier_2' => 88000, 'price_tier_3' => 87000, 'price_tier_4' => 86000]);
        ProductBarcode::create(['product_id' => $p1->id, 'product_detail_id' => $d1->id, 'barcode' => '0891111111111']);
        ProductBarcode::create(['product_id' => $p1->id, 'product_detail_id' => $d1->id, 'barcode' => '8992222222222']);
        ProductBarcode::create(['product_id' => $p1->id, 'product_detail_id' => $d2->id, 'barcode' => '8993333333333']);
        $rack = RackLocation::create(['code' => 'RK-E1', 'entity_id' => $this->wa->entity_id, 'warehouse_id' => $this->wa->id]);
        ProductRack::create(['product_id' => $p1->id, 'warehouse_id' => $this->wa->id, 'rack_location_id' => $rack->id]);
        // WA 10@1000 + 10@2000, WB 20@3000 => 40 unit, rata-rata (10000+20000+60000)/40 = 2250; batch habis tidak ikut
        $this->batch($p1, $this->wa, 10, 10, 1000);
        $this->batch($p1, $this->wa, 10, 10, 2000);
        $this->batch($p1, $this->wb, 20, 20, 3000);
        $this->batch($p1, $this->wa, 5, 0, 99999);

        $p2 = $this->product('P-ZERO', 'product', 5000); // stok nol: modal dari field produk
        $p3 = $this->product('P-JASA', 'service', 15000);

        $res = $this->get(route('warehouse.export-saldo-awal'))->assertOk();
        $this->assertMatchesRegularExpression('/saldo-awal-\d{8}-\d{4}\.xlsx/', $res->headers->get('content-disposition'));
        $xlsx = file_get_contents($res->baseResponse->getFile()->getPathname());

        // cek isi mentah: angka murni, bukan teks berformat
        $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($res->baseResponse->getFile()->getPathname())->getSheet(0)->toArray(null, true, false, false);
        $h = array_flip($rows[0]);
        $this->assertSame(20, (int) $rows[1][$h['STOK AWAL ZE-A']]);
        $this->assertEquals(2250, $rows[1][$h['HARGA MODAL']]);
        $this->assertSame('0891111111111;8992222222222', $rows[1][$h['BARCODE']]);

        // Kosongkan seperti Reset Data opsi produk (stok + produk hilang, gudang/rak/kategori tetap)
        Schema::disableForeignKeyConstraints();
        foreach (array_merge(DataResetService::PRODUCTS, ['stock_batches', 'batch_movements']) as $t) {
            DB::table($t)->delete();
        }
        Schema::enableForeignKeyConstraints();
        $this->assertSame(0, Product::count());

        $this->postJson('/api/warehouse/import-excel', ['file' => File::createWithContent('saldo.xlsx', $xlsx)])
            ->assertOk()->assertJson(['success' => true]);

        $p1 = Product::where('sku', 'P-ONE')->firstOrFail();
        foreach ([[$this->wa, 20.0], [$this->wb, 20.0]] as [$w, $qty]) {
            $b = StockBatch::where('product_id', $p1->id)->where('warehouse_id', $w->id)->get();
            $this->assertEqualsWithDelta($qty, (float) $b->sum('quantity_remaining'), 0.0001);
            $this->assertEqualsWithDelta(2250, (float) $b->first()->unit_cost, 0.0001);
            $this->assertSame(Entity::opening()->id, (int) $b->first()->entity_id); // masuk ke Saldo Awal
        }
        $this->assertEqualsWithDelta(2250, (float) $p1->hpp, 0.0001);
        $this->assertEqualsWithDelta(30000, (float) $p1->het_price, 0.0001);
        $this->assertEqualsWithDelta(25000, (float) $p1->price_tier_1, 0.0001);
        $this->assertEqualsWithDelta(24000, (float) $p1->price_tier_2, 0.0001);
        $this->assertEqualsWithDelta(23000, (float) $p1->price_tier_3, 0.0001);
        $this->assertEqualsWithDelta(22000, (float) $p1->price_tier_4, 0.0001);
        $this->assertEqualsWithDelta(40.0, (float) $p1->total_stock, 0.0001); // varian kedua tak menggandakan stok
        $this->assertEqualsCanonicalizing(['0891111111111', '8992222222222', '8993333333333'], ProductBarcode::where('product_id', $p1->id)->pluck('barcode')->all());
        $box = ProductDetail::where('product_id', $p1->id)->where('kemasan', 'Box')->firstOrFail();
        $this->assertSame(['8993333333333'], $box->barcodes()->pluck('barcode')->all());
        $this->assertEqualsWithDelta(90000, (float) $box->price_tier_1, 0.0001);
        $this->assertSame('RK-E1', ProductRack::where('product_id', $p1->id)->where('warehouse_id', $this->wa->id)->first()->rack->code);

        $p2 = Product::where('sku', 'P-ZERO')->firstOrFail();
        $this->assertSame(0, StockBatch::where('product_id', $p2->id)->count());
        $this->assertEqualsWithDelta(5000, (float) $p2->hpp, 0.0001);
        $this->assertSame('service', Product::where('sku', 'P-JASA')->firstOrFail()->product_type);
        $this->assertSame(0, StockBatch::where('product_id', Product::where('sku', 'P-JASA')->value('id'))->count());
    }

    public function test_export_forbidden_without_master_data_permission(): void
    {
        $this->actingAs($this->user('pegawai', 'peg136'));
        $this->get(route('warehouse.export-saldo-awal'))->assertForbidden();
    }
}
