<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/** K143 + K178: harga modal (HPP) produk hanya bisa diubah manual oleh admin (super_admin). */
class RegresiBUbahHppTest extends TestCase
{
    use RefreshDatabase;

    private Role $gudangRole;
    private Role $adminRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->gudangRole = Role::where('name', 'gudang')->first();
        $this->adminRole = Role::where('name', 'super_admin')->first();
        Category::firstOrCreate(['name' => 'Sparepart'], ['description' => 'Sparepart']);
        Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);
    }

    private function gudang(): User
    {
        return User::factory()->create(['role_id' => $this->gudangRole->id, 'is_active' => true]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role_id' => $this->adminRole->id, 'is_active' => true]);
    }

    private function produk(float $hpp = 100000): Product
    {
        $p = Product::create([
            'name' => 'Busi', 'sku' => 'BUSI-1', 'category_id' => Category::first()->id,
            'base_unit_id' => Unit::first()->id, 'price_tier_1' => 150000, 'price_tier_2' => 150000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        $p->hpp = $hpp;
        $p->save();

        return $p;
    }

    public function test_gudang_kasir_pegawai_tidak_punya_hak_ubah_hpp_bawaan(): void
    {
        $this->assertNotNull(Permission::where('name', 'ubah_hpp_produk')->first());
        $this->assertFalse(Role::where('name', 'gudang')->first()->permissions()->where('name', 'ubah_hpp_produk')->exists());
        $this->assertFalse(Role::where('name', 'kasir')->first()->permissions()->where('name', 'ubah_hpp_produk')->exists());
        $this->assertFalse(Role::where('name', 'pegawai')->first()->permissions()->where('name', 'ubah_hpp_produk')->exists());
    }

    public function test_bukan_admin_ditolak_mengubah_hpp_dan_nilai_tidak_berubah(): void
    {
        $p = $this->produk(100000);
        $this->actingAs($this->gudang())->putJson("/api/products/{$p->id}", ['hpp' => 90000])
            ->assertStatus(403)->assertJsonFragment(['message' => 'Hanya admin yang dapat mengubah harga modal produk.']);
        $this->assertEquals(100000, (float) $p->fresh()->hpp);
    }

    public function test_bukan_admin_simpan_tanpa_menyentuh_hpp_atau_hpp_sama_tetap_jalan(): void
    {
        $p = $this->produk(100000);
        $u = $this->gudang();
        $this->actingAs($u)->putJson("/api/products/{$p->id}", ['name' => 'Busi Iridium'])->assertOk();
        $this->actingAs($u)->putJson("/api/products/{$p->id}", ['name' => 'Busi Iridium 2', 'hpp' => 100000])->assertOk();
        $fresh = $p->fresh();
        $this->assertSame('Busi Iridium 2', $fresh->name);
        $this->assertEquals(100000, (float) $fresh->hpp);
    }

    public function test_admin_bisa_mengubah_hpp(): void
    {
        $p = $this->produk(100000);
        $this->actingAs($this->admin())->putJson("/api/products/{$p->id}", ['hpp' => 90000])->assertOk();
        $this->assertEquals(90000, (float) $p->fresh()->hpp);
    }

    public function test_produk_baru_bukan_admin_lahir_tanpa_modal_admin_modal_tersimpan(): void
    {
        $body = fn (string $sku) => [
            'name' => 'Baru ' . $sku, 'sku' => $sku, 'category_id' => Category::first()->id, 'base_unit_id' => Unit::first()->id,
            'product_type' => 'product', 'price_tier_1' => 1000, 'price_tier_2' => 1000, 'price_tier_3' => 1000, 'price_tier_4' => 1000, 'hpp' => 777,
        ];
        $this->actingAs($this->gudang())->postJson('/api/products', $body('TAK-HAK'))->assertCreated();
        $this->assertNull(Product::where('sku', 'TAK-HAK')->first()->hpp);

        $this->actingAs($this->admin())->postJson('/api/products', $body('ADA-HAK'))->assertCreated();
        $this->assertEquals(777, (float) Product::where('sku', 'ADA-HAK')->first()->hpp);
    }

    public function test_impor_bukan_admin_melewati_modal_produk_lama_dan_melaporkannya(): void
    {
        $p = $this->produk(100000);
        $csv = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL;HARGA JUAL\n"
            . "BUSI-1;Busi;Sparepart;;Busi;111;50000;160000\n"
            . "BARU-1;Barang Baru;Sparepart;;Barang Baru;222;70000;90000\n";
        $res = $this->actingAs($this->gudang())->postJson('/api/warehouse/import-excel', [
            'file' => File::createWithContent('p.csv', $csv)->mimeType('text/csv'),
        ])->assertOk();

        $this->assertEquals(100000, (float) $p->fresh()->hpp, 'modal produk lama tidak berubah');
        $this->assertEquals(160000, (float) $p->fresh()->price_tier_1, 'data lain tetap diimpor');
        $this->assertNull(Product::where('sku', 'BARU-1')->first()->hpp, 'produk baru bukan admin: modal kosong');
        $this->assertSame(0, $res->json('summary.gagal'));
        $this->assertNotEmpty($res->json('errors.0.alasan'));
    }

    public function test_impor_admin_mengubah_modal(): void
    {
        $p = $this->produk(100000);
        $csv = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL;HARGA JUAL\nBUSI-1;Busi;Sparepart;;Busi;111;50000;160000\n";
        $this->actingAs($this->admin())->postJson('/api/warehouse/import-excel', [
            'file' => File::createWithContent('p.csv', $csv)->mimeType('text/csv'),
        ])->assertOk();
        $this->assertEquals(50000, (float) $p->fresh()->hpp);
    }

    public function test_layar_mengunci_input_modal_non_admin(): void
    {
        $master = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('$canEditHpp = (bool) auth()->user()?->isSuperAdmin()', $master);
        $this->assertStringContainsString('@disabled(!$canEditHpp)', $master);
        $this->assertStringContainsString('Hanya admin yang dapat mengubah harga modal', $master);
        $this->assertStringContainsString('hppEl && !hppEl.disabled', $master);
        $quick = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('$canEditHpp = (bool) auth()->user()?->isSuperAdmin()', $quick);
        $this->assertStringContainsString('@disabled(!$canEditHpp)', $quick);
        $this->assertStringContainsString("document.getElementById('quick-edit-prod-hpp').disabled", $quick);
    }
}
