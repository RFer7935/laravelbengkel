<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Bundle;
use App\Models\BundleComponent;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Models\SalesReturn;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class K178FourteenRevisionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kasir;
    private User $gudang;
    private Category $cat;
    private Brand $brand;
    private Unit $unit;
    private Warehouse $w1;
    private Warehouse $w2;
    private Warehouse $w3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->admin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
            'is_active' => true,
            'password' => Hash::make('admin-pass-123'),
        ]);
        $this->kasir = User::factory()->create([
            'role_id' => Role::where('name', 'kasir')->first()->id,
            'is_active' => true,
        ]);
        $this->gudang = User::factory()->create([
            'role_id' => Role::where('name', 'gudang')->first()->id,
            'is_active' => true,
        ]);

        $this->cat = Category::firstOrCreate(['name' => 'Oli Mesin'], ['description' => 'Oli']);
        $this->brand = Brand::firstOrCreate(['name' => 'AHM']);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);

        $this->w1 = Warehouse::firstOrCreate(['code' => 'WH-A'], ['name' => 'BILLY MOTOR', 'is_active' => true]);
        $this->w2 = Warehouse::firstOrCreate(['code' => 'WH-B'], ['name' => 'USAHA BARU', 'is_active' => true]);
        $this->w3 = Warehouse::firstOrCreate(['code' => 'WH-C'], ['name' => 'GUDANG STOK', 'is_active' => true]);
    }

    public function test_item2_and_5_keywords_persamaan_and_specification_are_separate(): void
    {
        $res = $this->actingAs($this->admin)->postJson('/api/products', [
            'name' => 'Rantai Keteng Blade',
            'category_id' => $this->cat->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 80000,
            'price_tier_2' => 80000,
            'price_tier_3' => 75000,
            'price_tier_4' => 70000,
            'aliases' => ['14610KWB600', '14502086001'],
            'keywords' => 'rantai keteng, cam chain',
            'specification' => '',
        ])->assertCreated();

        $id = $res->json('id');
        $product = Product::with('aliases')->findOrFail($id);
        $this->assertSame('rantai keteng, cam chain', $product->keywords);
        $this->assertSame(['14610KWB600', '14502086001'], $product->aliases->pluck('alias')->all());
        $this->assertNull($product->specification);

        $master = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('id="prod-keywords"', $master);
        $this->assertStringContainsString('>Persamaan</label>', $master);
        $this->assertStringContainsString("const ketText = p.specification || '';", $master);
        $this->assertStringNotContainsString('const ketText = p.specification || aliasVal;', $master);
    }

    public function test_item3_return_notes_include_date_and_reason_without_kasir_truncation(): void
    {
        $p = Product::create([
            'name' => 'Per Kopling Supra X',
            'sku' => 'SKU-PK-1',
            'category_id' => $this->cat->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 25000,
            'price_tier_2' => 25000,
            'product_type' => 'product',
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-TEST-RET-1',
            'cashier_id' => $this->kasir->id,
            'customer_name' => 'Budi',
            'subtotal' => 50000,
            'grand_total' => 50000,
            'payment_method' => 'cash',
            'bon_status' => 'lunas',
            'status' => 'completed',
        ]);

        $si = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $p->id,
            'product_name' => $p->name,
            'quantity' => 2,
            'unit_price' => 25000,
            'subtotal' => 50000,
        ]);

        $ret = SalesReturn::create([
            'sale_id' => $sale->id,
            'refunded_by' => $this->kasir->id,
            'reason' => 'Barang tidak sesuai tipe motor pelanggan',
            'refunded_at' => '2026-12-18 10:00:00',
            'status' => SalesReturn::STATUS_COMPLETED,
        ]);

        SaleReturnItem::create([
            'return_id' => $ret->id,
            'sale_item_id' => $si->id,
            'quantity_returned' => 2,
        ]);

        $notes = $sale->fresh()->returnNotes();
        $this->assertCount(1, $notes);
        $this->assertSame('18/12/2026', $notes[0]['date']);
        $this->assertSame('Barang tidak sesuai tipe motor pelanggan', $notes[0]['reason']);
        $this->assertStringContainsString('18/12/2026', $notes[0]['text']);
        $this->assertStringContainsString('Alasan: Barang tidak sesuai tipe motor pelanggan', $notes[0]['text']);

        $posBlade = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringNotContainsString('style="max-width:18rem" title="${esc(n.text)}"', $posBlade);
        $this->assertStringContainsString('whitespace-normal break-words leading-snug mt-0.5', $posBlade);
    }

    public function test_item4_6_7_views_contain_expected_fixes(): void
    {
        $posBlade = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('showSpecMeta: true', $posBlade);
        $this->assertStringContainsString('Spesifikasi:', $posBlade);
        $this->assertStringContainsString('Persamaan:', $posBlade);

        $empBlade = file_get_contents(resource_path('views/admin/employee.blade.php'));
        $pegBlade = file_get_contents(resource_path('views/dashboard-pegawai.blade.php'));
        $this->assertStringContainsString('const startDay = firstDay.getDay();', $empBlade);
        $this->assertStringContainsString('const startDay = firstDay.getDay();', $pegBlade);
        $this->assertStringNotContainsString('(firstDay.getDay() + 6) % 7', $empBlade);
        $this->assertStringNotContainsString('(firstDay.getDay() + 6) % 7', $pegBlade);

        $whBlade = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString("['wh-f-rack', 'wh-f-category', 'wh-f-brand']", $whBlade);
        $this->assertStringContainsString("localStorage.removeItem('wh_catalog_rack')", $whBlade);
        $this->assertStringContainsString('KATA KUNCI', $whBlade);
        $this->assertStringContainsString('keywordsText', $whBlade);

        $whProd = Product::create([
            'name' => 'As Pully Test Keywords',
            'sku' => 'AS-KW-1',
            'category_id' => $this->cat->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'price_tier_2' => 100000,
            'keywords' => 'fazzio, filano, gear ultima',
            'product_type' => 'product',
        ]);
        $whRow = collect($this->actingAs($this->gudang)->getJson('/api/warehouse/search-products?ids[]=' . $whProd->id)->assertOk()->json())->firstWhere('id', $whProd->id);
        $this->assertSame('fazzio, filano, gear ultima', $whRow['keywords']);
    }

    public function test_item8_bundling_components_return_all_warehouse_racks_stacked(): void
    {
        $r1 = RackLocation::create(['code' => 'RAK-A1', 'warehouse_id' => $this->w1->id]);
        $r2 = RackLocation::create(['code' => 'RAK-B2', 'warehouse_id' => $this->w2->id]);

        $comp = Product::create([
            'name' => 'As Pully NMAX',
            'sku' => 'SKU-COMP-1',
            'category_id' => $this->cat->id,
            'base_unit_id' => $this->unit->id,
            'rack_location_id' => $r1->id,
            'price_tier_1' => 220000,
            'price_tier_2' => 220000,
            'product_type' => 'product',
        ]);
        ProductRack::create(['product_id' => $comp->id, 'warehouse_id' => $this->w1->id, 'rack_location_id' => $r1->id]);
        ProductRack::create(['product_id' => $comp->id, 'warehouse_id' => $this->w2->id, 'rack_location_id' => $r2->id]);

        $bundleProd = Product::create([
            'name' => 'Paket Rasio NMAX',
            'sku' => 'BNDL-NMAX-1',
            'category_id' => $this->cat->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 920000,
            'price_tier_2' => 920000,
            'product_type' => 'product',
        ]);
        $bundle = Bundle::create(['product_id' => $bundleProd->id, 'name' => 'Paket Rasio NMAX']);
        BundleComponent::create(['bundle_id' => $bundle->id, 'component_product_id' => $comp->id, 'quantity' => 1]);

        $detail = $this->actingAs($this->admin)->getJson("/api/products/{$bundleProd->id}")->assertOk()->json('bundle_detail.0');
        $this->assertCount(3, $detail['racks']);
        $this->assertSame('RAK-A1', $detail['racks'][0]['rack_code']);
        $this->assertSame('RAK-B2', $detail['racks'][1]['rack_code']);
        $this->assertNull($detail['racks'][2]['rack_code']);
    }

    public function test_item9_10_11_hpp_masking_and_admin_password_unlock_across_endpoints(): void
    {
        $p = Product::create([
            'name' => 'Knalpot Racing',
            'sku' => 'KNL-1',
            'category_id' => $this->cat->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 500000,
            'price_tier_2' => 500000,
            'product_type' => 'product',
        ]);
        $p->hpp = 325000;
        $p->save();

        // Kasir & gudang terkunci di awal
        foreach ([$this->kasir, $this->gudang] as $u) {
            $status = $this->actingAs($u)->getJson('/api/hpp/status')->assertOk()->json();
            $this->assertTrue($status['can_unlock']);
            $this->assertFalse($status['unlocked']);

            $res = $this->actingAs($u)->getJson("/api/products/{$p->id}")->assertOk()->json();
            $this->assertTrue($res['hpp_locked']);
            $this->assertArrayNotHasKey('hpp', $res);

            $this->actingAs($u)->postJson('/api/hpp/unlock', ['password' => 'wrong-pass'])->assertStatus(422);
            $this->actingAs($u)->postJson('/api/hpp/unlock', ['password' => 'admin-pass-123'])->assertOk();

            $unlocked = $this->actingAs($u)->getJson("/api/products/{$p->id}")->assertOk()->json();
            $this->assertFalse($unlocked['hpp_locked']);
            $this->assertEquals(325000, $unlocked['hpp']);

            // Tetap tidak boleh ubah HPP walau sudah unlock untuk melihat
            $this->actingAs($u)->putJson("/api/products/{$p->id}", ['hpp' => 111000])->assertStatus(403);
            $this->actingAs($u)->postJson('/api/hpp/lock')->assertOk();
        }
    }

    public function test_item12_pos_default_tax_mode_setting_and_authorization(): void
    {
        $this->actingAs($this->admin)->getJson('/api/tax-settings')->assertOk()->assertJsonPath('pos_default_tax_mode', 'none');

        $this->actingAs($this->kasir)->putJson('/api/tax-settings', [
            'tax_rate' => 11,
            'pos_default_tax_mode' => 'include',
        ])->assertForbidden();

        $this->actingAs($this->admin)->putJson('/api/tax-settings', [
            'tax_rate' => 11,
            'pos_default_tax_mode' => 'invalid_mode',
        ])->assertStatus(422);

        $this->actingAs($this->admin)->putJson('/api/tax-settings', [
            'tax_rate' => 11,
            'pos_default_tax_mode' => 'include',
        ])->assertOk()->assertJsonPath('pos_default_tax_mode', 'include');

        $this->actingAs($this->kasir)->getJson('/api/tax-settings')->assertOk()->assertJsonPath('pos_default_tax_mode', 'include');
        Setting::set('pos_default_tax_mode', 'none');
    }

    public function test_item13_cannot_delete_category_brand_unit_used_by_product_even_with_zero_stock(): void
    {
        $usedCat = Category::create(['name' => 'KATEGORI TERPAKAI']);
        $unusedCat = Category::create(['name' => 'KATEGORI KOSONG']);
        $usedBrand = Brand::create(['name' => 'MERK TERPAKAI']);
        $unusedBrand = Brand::create(['name' => 'MERK KOSONG']);
        $usedUnit = Unit::create(['name' => 'UNIT TERPAKAI', 'abbreviation' => 'UT']);
        $unusedUnit = Unit::create(['name' => 'UNIT KOSONG', 'abbreviation' => 'UK']);

        // Produk ber-stok 0 tetap dianggap memakai kategori, merk, dan satuan tersebut
        $prod = Product::create([
            'name' => 'Produk Stok Kosong',
            'sku' => 'STK-0',
            'category_id' => $usedCat->id,
            'brand_id' => $usedBrand->id,
            'base_unit_id' => $usedUnit->id,
            'price_tier_1' => 10000,
            'price_tier_2' => 10000,
            'product_type' => 'product',
        ]);

        // Single delete: yang dipakai -> 422, relasi produk tetap utuh; yang tidak dipakai -> 200
        $this->actingAs($this->admin)->deleteJson("/api/categories/{$usedCat->id}")->assertStatus(422);
        $this->actingAs($this->admin)->deleteJson("/api/brands/{$usedBrand->id}")->assertStatus(422);
        $this->actingAs($this->admin)->deleteJson("/api/units/{$usedUnit->id}")->assertStatus(422);
        $this->assertSame($usedBrand->id, $prod->fresh()->brand_id);

        $this->actingAs($this->admin)->deleteJson("/api/categories/{$unusedCat->id}")->assertOk();
        $this->actingAs($this->admin)->deleteJson("/api/brands/{$unusedBrand->id}")->assertOk();
        $this->actingAs($this->admin)->deleteJson("/api/units/{$unusedUnit->id}")->assertOk();

        // Bulk delete ("Hapus semua"): buat lagi yang kosong -> hanya yang kosong terhapus, yang dipakai produk dilewati
        $emptyB = Brand::create(['name' => 'MERK HAPUS SEMUA']);
        $this->actingAs($this->admin)->deleteJson('/api/lookups/brands')
            ->assertOk()
            ->assertJson(['deleted' => 2]); // $this->brand (tanpa produk) + $emptyB terhapus; $usedBrand dilewati
        $this->assertNotNull(Brand::find($usedBrand->id));
        $this->assertNull(Brand::find($emptyB->id));
    }

    public function test_item14_filter_products_missing_category_and_or_brand(): void
    {
        $dashBrand = Brand::create(['name' => '-']);

        $complete = Product::create([
            'name' => 'Item Lengkap', 'sku' => 'CMP-1', 'category_id' => $this->cat->id, 'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000, 'product_type' => 'product',
        ]);
        $noBrandNull = Product::create([
            'name' => 'Item Tanpa Merk Null', 'sku' => 'NB-1', 'category_id' => $this->cat->id, 'brand_id' => null,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000, 'product_type' => 'product',
        ]);
        $noBrandDash = Product::create([
            'name' => 'Item Merk Dash', 'sku' => 'NB-2', 'category_id' => $this->cat->id, 'brand_id' => $dashBrand->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000, 'product_type' => 'product',
        ]);
        $dashCat = Category::create(['name' => '-']);
        $noCatOnly = Product::create([
            'name' => 'Item Kategori Dash', 'sku' => 'NC-1', 'category_id' => $dashCat->id, 'brand_id' => $this->brand->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000, 'product_type' => 'product',
        ]);
        $noBoth = Product::create([
            'name' => 'Item Tanpa Keduanya', 'sku' => 'NBTH-1', 'category_id' => $dashCat->id, 'brand_id' => null,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000, 'product_type' => 'product',
        ]);

        // Counts check (termasuk kombinasi q + counts=1 agar aman di MySQL ONLY_FULL_GROUP_BY)
        $baseRes = $this->actingAs($this->admin)->getJson('/api/products?product_type=product&counts=1&q=Item')->assertOk();
        $this->assertSame([
            'no_category' => 2, // noCatOnly, noBoth
            'no_brand' => 3,    // noBrandNull, noBrandDash, noBoth
            'no_any' => 4,      // all except $complete
            'no_both' => 1,     // noBoth
        ], $baseRes->json('missing_counts'));

        // missing=category
        $catIds = collect($this->actingAs($this->admin)->getJson('/api/products?product_type=product&missing=category')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$noCatOnly->id, $noBoth->id], $catIds);

        // missing=brand & brand_id=none
        $brandIds = collect($this->actingAs($this->admin)->getJson('/api/products?product_type=product&missing=brand')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$noBrandNull->id, $noBrandDash->id, $noBoth->id], $brandIds);
        $brandNoneIds = collect($this->actingAs($this->admin)->getJson('/api/products?product_type=product&brand_id=none')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$noBrandNull->id, $noBrandDash->id, $noBoth->id], $brandNoneIds);

        // missing=both
        $bothIds = collect($this->actingAs($this->admin)->getJson('/api/products?product_type=product&missing=both')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$noBoth->id], $bothIds);

        // category_id=none on warehouse search-products
        $whCatNone = collect($this->actingAs($this->gudang)->getJson('/api/warehouse/search-products?product_type=product&category_id=none')->assertOk()->json())->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$noCatOnly->id, $noBoth->id], $whCatNone);
        $this->assertNotContains($complete->id, $whCatNone);
    }
}
