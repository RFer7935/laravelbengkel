<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBarcode;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kartu Cari Barang di dasbor gudang menampilkan barcode dan harga jual umum (Tier 1). */
class WarehouseSearchCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_products_returns_barcodes_and_tier1_price(): void
    {
        $this->seed(RoleSeeder::class);
        $role = \App\Models\Role::where('name', 'gudang')->first();
        $this->actingAs(\App\Models\User::create([
            'name' => 'Gudang', 'username' => 'gudang_test', 'email' => 'g@test.local',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_active' => true,
        ]));
        $unit = \App\Models\Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $cat = \App\Models\Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        $p = Product::create(['sku' => 'CARD-1', 'name' => 'Handgrip Kartu', 'base_unit_id' => $unit->id, 'category_id' => $cat->id,
            'product_type' => 'product', 'price_tier_1' => 50000, 'price_tier_2' => 47000]);
        ProductBarcode::create(['product_id' => $p->id, 'barcode' => '9911001']);
        ProductBarcode::create(['product_id' => $p->id, 'barcode' => '9911009']);

        $row = collect($this->getJson('/api/warehouse/search-products?q=')->assertOk()->json())->firstWhere('sku', 'CARD-1');

        $this->assertSame(['9911001', '9911009'], $row['barcodes']);
        $this->assertEquals(50000, $row['price']);
    }
}
