<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K110: Hapus Semua rak hanya rak kosong; hapus data referensi butuh izin hapus_data_referensi. */
class K110HapusRakLookupTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wh;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wh = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->product = Product::create([
            'name' => 'Kampas', 'sku' => 'K110-1', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 80000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
    }

    private function user(string $role, array $grant = []): User
    {
        $r = Role::where('name', $role)->firstOrFail();
        if ($grant) {
            $r->permissions()->syncWithoutDetaching(Permission::whereIn('name', $grant)->pluck('id')->all());
        }

        return User::factory()->create(['role_id' => $r->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
    }

    private function rack(string $code): RackLocation
    {
        return RackLocation::create(['code' => $code, 'warehouse_id' => $this->wh->id]);
    }

    public function test_hapus_semua_rak_hanya_rak_kosong(): void
    {
        $kosong1 = $this->rack('R-1');
        $kosong2 = $this->rack('R-2');
        $dipakaiKolom = $this->rack('R-3');
        $dipakaiPivot = $this->rack('R-4');
        $this->product->update(['rack_location_id' => $dipakaiKolom->id]);
        DB::table('product_racks')->insert([
            'product_id' => $this->product->id, 'warehouse_id' => $this->wh->id, 'rack_location_id' => $dipakaiPivot->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->getJson('/api/rack-locations-bulk')->assertOk()
            ->assertJson(['racks' => 4, 'empty' => 2, 'used' => 2]);

        $this->actingAs($admin)->deleteJson('/api/rack-locations-bulk', ['confirm' => 'HAPUS'])->assertOk()
            ->assertJson(['deleted' => 2, 'skipped' => 2]);

        $this->assertNull(RackLocation::find($kosong1->id));
        $this->assertNull(RackLocation::find($kosong2->id));
        $this->assertNotNull(RackLocation::find($dipakaiKolom->id));
        $this->assertNotNull(RackLocation::find($dipakaiPivot->id));
        $this->assertSame($dipakaiKolom->id, $this->product->fresh()->rack_location_id);
        $this->assertSame($dipakaiPivot->id, (int) DB::table('product_racks')->value('rack_location_id'));
    }

    public function test_tanpa_izin_hapus_data_referensi_gudang_403_tapi_buat_dan_ubah_boleh(): void
    {
        $gudang = $this->user('gudang');
        $brand = Brand::create(['name' => 'Honda']);
        $rack = $this->rack('R-9');

        $this->actingAs($gudang)->postJson('/api/brands', ['name' => 'Yamaha'])->assertCreated();
        $this->actingAs($gudang)->putJson('/api/brands/' . $brand->id, ['name' => 'Honda 2'])->assertOk();

        $this->actingAs($gudang)->deleteJson('/api/brands/' . $brand->id)->assertForbidden();
        $this->actingAs($gudang)->deleteJson('/api/categories/' . $this->product->category_id)->assertForbidden();
        $this->actingAs($gudang)->deleteJson('/api/units/' . $this->product->base_unit_id)->assertForbidden();
        $this->actingAs($gudang)->deleteJson('/api/rack-locations/' . $rack->id)->assertForbidden();
        $this->actingAs($gudang)->deleteJson('/api/rack-locations-bulk', ['confirm' => 'HAPUS'])->assertForbidden();
        $this->actingAs($gudang)->deleteJson('/api/lookups/brands')->assertForbidden();
        $this->assertNotNull(Brand::find($brand->id));
        $this->assertNotNull(RackLocation::find($rack->id));
    }

    public function test_dengan_izin_atau_super_admin_hapus_berhasil_dan_tombol_tampil(): void
    {
        $gudang = $this->user('gudang', ['hapus_data_referensi']);
        $brand = Brand::create(['name' => 'Honda']);
        $rack = $this->rack('R-9');

        $this->actingAs($gudang)->deleteJson('/api/brands/' . $brand->id)->assertOk();
        $this->actingAs($gudang)->deleteJson('/api/rack-locations/' . $rack->id)->assertOk();
        $this->actingAs($gudang)->deleteJson('/api/rack-locations-bulk', ['confirm' => 'HAPUS'])->assertOk();
        $this->actingAs($gudang)->get('/admin/master-data')->assertOk()->assertSee('const CAN_DEL_REF = true', false);

        $admin = $this->user('super_admin');
        $b2 = Brand::create(['name' => 'Suzuki']);
        $this->actingAs($admin)->deleteJson('/api/brands/' . $b2->id)->assertOk();
    }

    public function test_tombol_hapus_disembunyikan_tanpa_izin(): void
    {
        $this->actingAs($this->user('gudang'))->get('/admin/master-data')->assertOk()
            ->assertSee('const CAN_DEL_REF = false', false)
            ->assertDontSee('onclick="deleteAllRacks()"', false);
    }

    public function test_migrasi_idempoten_dan_hanya_super_admin(): void
    {
        $m = require database_path('migrations/2026_12_08_000200_create_hapus_data_referensi_permission.php');
        $m->up();
        $m->up();
        $this->assertSame(1, Permission::where('name', 'hapus_data_referensi')->count());
        $this->assertSame('Hak Ubah & Batal', Permission::where('name', 'hapus_data_referensi')->value('group'));

        $m->down();
        $this->assertSame(0, Permission::where('name', 'hapus_data_referensi')->count());
        $m->up();
        $granted = Role::whereHas('permissions', fn ($q) => $q->where('name', 'hapus_data_referensi'))->pluck('name')->all();
        $this->assertSame(['super_admin'], $granted);
    }
}
