<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Tests\TestCase;

/** K123: formulir penerimaan: supplier baru inline, barcode di kolom kode, kolom nama/potongan. */
class K123ReceivingFormTest extends TestCase
{
    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true]);
    }

    public function test_supplier_created_from_receiving_flow_with_master_data_permission_only(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->actingAs($this->user('kasir'))->postJson('/api/suppliers', ['name' => 'CV Tanpa Izin'])->assertForbidden();
        $this->assertSame(0, Supplier::count());

        $gudang = $this->user('gudang');
        $this->actingAs($gudang)->postJson('/api/suppliers', ['name' => 'CV Baru', 'phone' => '0812'])->assertCreated()->assertJsonPath('name', 'CV Baru');
        $this->actingAs($gudang)->postJson('/api/suppliers', ['name' => 'cv baru'])->assertStatus(422);
        $this->assertContains('CV Baru', collect($this->actingAs($gudang)->getJson('/api/warehouse/suppliers')->json())->pluck('name')->all());

        $page = $this->actingAs($gudang)->get('/warehouse/receiving/create')->assertOk();
        $page->assertSee('openNewSupplierModal', false);
    }

    public function test_receiving_lookup_and_detail_return_barcodes(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $admin = $this->user('super_admin');
        $this->actingAs($admin);

        $entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
        $wh = Warehouse::create(['entity_id' => $entity->id, 'name' => 'GU', 'code' => 'GU', 'is_active' => true]);
        $supplier = Supplier::create(['name' => 'Supplier A']);
        $pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $product = Product::create([
            'sku' => 'SKU-AUTO-123', 'name' => 'Ban 130/70-13',
            'category_id' => Category::create(['name' => 'Ban'])->id,
            'brand_id' => Brand::create(['name' => 'IRC'])->id,
            'base_unit_id' => $pcs->id, 'product_type' => 'product', 'price_tier_1' => 50000,
        ]);
        ProductBarcode::create(['product_id' => $product->id, 'barcode' => '8991111']);
        ProductBarcode::create(['product_id' => $product->id, 'barcode' => '8992222']);

        $list = $this->getJson('/api/warehouse/products?q=Ban+130&include_non_inventory=1')->assertOk()->json();
        $this->assertSame(['8991111', '8992222'], collect($list)->firstWhere('id', $product->id)['barcodes']);

        $id = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'K123-1', 'supplier_id' => $supplier->id, 'entity_id' => $entity->id, 'warehouse_id' => $wh->id,
            'received_date' => '2026-12-01', 'tax_mode' => 'non',
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_id' => $pcs->id, 'purchase_price' => 10000]],
        ])->assertOk()->json('data.receiving_id');

        $item = $this->getJson("/api/warehouse/receiving-detail/{$id}")->assertOk()->json('items.0');
        $this->assertSame(['8991111', '8992222'], $item['barcodes']);
    }
}
