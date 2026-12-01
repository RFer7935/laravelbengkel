<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K92eHakUbahBatalTest extends TestCase
{
    use RefreshDatabase;

    private const NAMES = ['ubah_bon_penjualan', 'ubah_bon_masuk', 'ubah_item_keluar', 'batal_opname'];

    private function userWithRole(string $role): User
    {
        $r = Role::firstOrCreate(['name' => $role], ['label' => ucfirst($role)]);
        return User::factory()->create(['role_id' => $r->id]);
    }

    private function opnameItem(): StockOpnameItem
    {
        $entity = Entity::create(['name' => 'Gudang', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $product = Product::create([
            'sku' => 'K92E-1', 'name' => 'Produk', 'category_id' => Category::create(['name' => 'Kat'])->id, 'brand_id' => Brand::create(['name' => 'Br'])->id, 'base_unit_id' => $unit->id, 'product_type' => 'product',
            'price_tier_1' => 1000, 'price_tier_2' => 1000, 'price_tier_3' => 1000, 'price_tier_4' => 1000,
        ]);
        $opname = StockOpname::create([
            'entity_id' => $entity->id, 'user_id' => $this->userWithRole('gudang')->id, 'opname_date' => now()->toDateString(),
        ]);
        return StockOpnameItem::create([
            'stock_opname_id' => $opname->id, 'product_id' => $product->id,
            'system_stock' => 5, 'physical_stock' => 5, 'difference' => 0,
        ]);
    }

    public function test_migration_membuat_empat_hak_dan_idempotent(): void
    {
        $migration = require database_path('migrations/2026_12_01_000000_create_hak_ubah_batal_permissions.php');
        Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);

        $migration->up();
        $migration->up(); // dua kali tidak boleh melempar atau menggandakan

        $this->assertSame(4, Permission::whereIn('name', self::NAMES)->where('group', 'Hak Ubah & Batal')->count());
        $this->assertSame(4, \DB::table('role_permission')
            ->where('role_id', Role::where('name', 'super_admin')->value('id'))
            ->whereIn('permission_id', Permission::whereIn('name', self::NAMES)->pluck('id'))->count());
    }

    public function test_admin_memberi_hak_ke_gudang_lewat_endpoint_hak_akses(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'ubah_item_keluar'], ['label' => 'Ubah Item Keluar', 'group' => 'Hak Ubah & Batal']);
        $gudang = $this->userWithRole('gudang');
        $admin = $this->userWithRole('super_admin');
        $this->assertFalse($gudang->hasPermission('ubah_item_keluar'));

        $this->actingAs($admin)->putJson('/api/roles/gudang/permissions', [
            'permission_ids' => [$perm->id],
        ])->assertOk();

        $this->assertTrue($gudang->fresh()->hasPermission('ubah_item_keluar'));
        $this->assertTrue($admin->hasPermission('batal_opname'));
    }

    public function test_koreksi_opname_403_tanpa_hak_200_dengan_hak_dan_super_admin_selalu_boleh(): void
    {
        $item = $this->opnameItem();
        $url = "/api/warehouse/stock-opname-item/{$item->id}";
        $perm = Permission::firstOrCreate(['name' => 'batal_opname'], ['label' => 'Batal Opname', 'group' => 'Hak Ubah & Batal']);
        $gudang = $this->userWithRole('gudang');
        $gudang->role->permissions()->syncWithoutDetaching([Permission::firstOrCreate(['name' => 'module_gudang'], ['label' => 'Gudang', 'group' => 'Operasional'])->id]);

        $this->actingAs($gudang)->patchJson($url, ['notes' => 'a'])->assertStatus(403);

        $gudang->role->permissions()->attach($perm->id);
        $this->actingAs($gudang->fresh())->patchJson($url, ['notes' => 'b'])->assertOk();

        $this->actingAs($this->userWithRole('super_admin'))->patchJson($url, ['notes' => 'c'])->assertOk();
    }
}
