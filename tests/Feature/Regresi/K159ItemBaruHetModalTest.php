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
use Tests\TestCase;

/** K159: dialog "Item Baru" di Penerimaan Bon punya HET + Harga Modal (modal hanya untuk pemegang hak ubah_hpp_produk). */
class K159ItemBaruHetModalTest extends TestCase
{
    use RefreshDatabase;

    private function gudang(bool $withHpp): User
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $role = Role::where('name', 'gudang')->first();
        $perm = Permission::where('name', 'ubah_hpp_produk')->firstOrFail();
        $withHpp ? $role->permissions()->syncWithoutDetaching([$perm->id]) : $role->permissions()->detach($perm->id);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    private function payload(): array
    {
        return [
            'name' => 'Kampas Rem Baru', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'], ['description' => 'x'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs'])->id, 'product_type' => 'product',
            'price_tier_1' => 165000, 'price_tier_2' => 0, 'price_tier_3' => 0, 'price_tier_4' => 0,
            'het_price' => 180000, 'hpp' => 120000,
        ];
    }

    public function test_dengan_hak_het_dan_modal_tersimpan(): void
    {
        $this->actingAs($this->gudang(true))->postJson('/api/products', $this->payload())->assertSuccessful();
        $p = Product::where('name', 'Kampas Rem Baru')->firstOrFail();
        $this->assertEquals(180000, (float) $p->het_price);
        $this->assertEquals(120000, (float) $p->hpp);
    }

    public function test_tanpa_hak_produk_tetap_dibuat_modal_diabaikan(): void
    {
        $this->actingAs($this->gudang(false))->postJson('/api/products', $this->payload())->assertSuccessful();
        $p = Product::where('name', 'Kampas Rem Baru')->firstOrFail();
        $this->assertEquals(180000, (float) $p->het_price);
        $this->assertEmpty((float) ($p->hpp ?? 0));
    }

    public function test_dialog_item_baru_punya_kolom_het_dan_modal(): void
    {
        $blade = file_get_contents(base_path('resources/views/warehouse/receiving-create.blade.php'));
        foreach (['id="swal-new-het"', 'id="swal-new-hpp"', 'payload.het_price', 'payload.hpp', "hasPermission('ubah_hpp_produk')"] as $needle) {
            $this->assertStringContainsString($needle, $blade);
        }
        $this->assertMatchesRegularExpression('/@if\(\$canEditHpp\)\s*<div>\s*<label[^>]*>Harga Modal[^<]*<\/label>\s*<input id="swal-new-hpp"/', $blade);
    }
}
