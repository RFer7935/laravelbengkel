<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockOpnameHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudangUser;
    protected User $kasirUser;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $gudangRole = Role::firstOrCreate(['name' => 'gudang'], ['name' => 'gudang', 'label' => 'Staf Gudang']);
        $kasirRole  = Role::firstOrCreate(['name' => 'kasir'], ['name' => 'kasir', 'label' => 'Kasir']);

        // K92e: koreksi opname butuh hak batal_opname
        $batal = Permission::firstOrCreate(['name' => 'batal_opname'], ['label' => 'Batalkan / Koreksi Stok Opname', 'group' => 'Hak Ubah & Batal']);
        $gudangRole->permissions()->syncWithoutDetaching([$batal->id]);

        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);
        $this->kasirUser  = User::factory()->create(['role_id' => $kasirRole->id]);

        $this->entity   = Entity::create(['name' => 'Gudang Utama', 'is_active' => true]);
        $this->supplier = Supplier::create([
            'name' => 'Supplier A',
            'contact_person' => 'Budi',
            'phone' => '0800000000',
            'address' => 'Jl. Test',
        ]);
        $this->pcs = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);

        $category = Category::create(['name' => 'Kategori Test']);
        $brand    = Brand::create(['name' => 'Brand Test']);

        $this->product = Product::create([
            'sku' => 'SKU-OPN-01',
            'name' => 'Produk Opname',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
        ]);

        StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => 1000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now(),
        ]);
    }

    public function test_guard_rejects_non_warehouse_role_on_submit(): void
    {
        $response = $this->actingAs($this->kasirUser)->postJson('/api/warehouse/stock-opname', [
            'adjustments' => [
                ['product_id' => $this->product->id, 'actual_stock' => 8],
            ],
        ]);

        $response->assertStatus(403);
        $this->assertEquals(0, StockOpname::count());
    }

    public function test_guard_rejects_guest_on_history(): void
    {
        $response = $this->getJson('/api/warehouse/stock-opname-history');
        $response->assertStatus(401);
    }

    public function test_submit_creates_snapshot_header_and_items_with_notes(): void
    {
        $response = $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                [
                    'product_id' => $this->product->id,
                    'actual_stock' => 7,
                    'entity_id' => $this->entity->id,
                    'notes' => 'Rusak 3 unit',
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertEquals(1, StockOpname::count());
        $this->assertEquals(7.0, $this->product->fresh()->total_stock);

        $item = StockOpnameItem::first();
        $this->assertNotNull($item);
        $this->assertEquals(10.0, (float) $item->system_stock);
        $this->assertEquals(7.0, (float) $item->physical_stock);
        $this->assertEquals(-3.0, (float) $item->difference);
        $this->assertEquals('Rusak 3 unit', $item->notes);
    }

    public function test_submit_skips_negligible_diff_and_creates_no_item(): void
    {
        $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-opname', [
            'adjustments' => [
                ['product_id' => $this->product->id, 'actual_stock' => 10],
            ],
        ]);

        $this->assertEquals(1, StockOpname::count());
        $this->assertEquals(0, StockOpnameItem::count());
    }

    public function test_history_list_and_detail_are_visible(): void
    {
        $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-opname', [
            'entity_id' => $this->entity->id,
            'adjustments' => [
                ['product_id' => $this->product->id, 'actual_stock' => 6, 'notes' => 'Hilang'],
            ],
        ]);

        $opname = StockOpname::first();

        $listResponse = $this->actingAs($this->gudangUser)->getJson('/api/warehouse/stock-opname-history');
        $listResponse->assertStatus(200);
        $listResponse->assertJsonFragment(['id' => $opname->id, 'items_count' => 1]);

        $detailResponse = $this->actingAs($this->gudangUser)->getJson("/api/warehouse/stock-opname-history/{$opname->id}");
        $detailResponse->assertStatus(200);
        $detailResponse->assertJsonPath('items.0.notes', 'Hilang');
        $detailResponse->assertJsonPath('items.0.difference', -4);
    }

    public function test_editing_notes_only_does_not_touch_stock(): void
    {
        $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-opname', [
            'adjustments' => [
                ['product_id' => $this->product->id, 'actual_stock' => 8],
            ],
        ]);

        $item = StockOpnameItem::first();
        $stockAfterOpname = $this->product->fresh()->total_stock;

        $response = $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/stock-opname-item/{$item->id}",
            ['notes' => 'Dicek ulang, sudah benar']
        );

        $response->assertStatus(200);
        $this->assertEquals('Dicek ulang, sudah benar', $item->fresh()->notes);
        $this->assertEquals(8.0, (float) $item->fresh()->physical_stock); // historical row untouched
        $this->assertEquals((float) $stockAfterOpname, (float) $this->product->fresh()->total_stock);
    }

    public function test_correcting_physical_stock_creates_follow_up_item_and_preserves_original(): void
    {
        // Original opname: system said 10, physical counted 8 -> stock becomes 8
        $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-opname', [
            'adjustments' => [
                ['product_id' => $this->product->id, 'actual_stock' => 8],
            ],
        ]);

        $originalItem = StockOpnameItem::first();
        $this->assertEquals(8.0, $this->product->fresh()->total_stock);

        // Correction: turns out physical count should have been 9 (opname susulan)
        $response = $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/stock-opname-item/{$originalItem->id}",
            ['physical_stock' => 9, 'notes' => 'Ditemukan 1 unit terselip']
        );

        $response->assertStatus(200);

        // Historical row is untouched
        $this->assertEquals(8.0, (float) $originalItem->fresh()->physical_stock);
        $this->assertEquals(10.0, (float) $originalItem->fresh()->system_stock);

        // Stock actually moved from 8 -> 9
        $this->assertEquals(9.0, (float) $this->product->fresh()->total_stock);

        // A follow-up correction item exists, linked to the original
        $this->assertEquals(2, StockOpnameItem::count());
        $correction = StockOpnameItem::where('parent_item_id', $originalItem->id)->first();
        $this->assertNotNull($correction);
        $this->assertEquals(8.0, (float) $correction->system_stock);
        $this->assertEquals(9.0, (float) $correction->physical_stock);
        $this->assertEquals(1.0, (float) $correction->difference);
        $this->assertEquals('Ditemukan 1 unit terselip', $correction->notes);
    }

    public function test_correction_endpoint_guards_non_warehouse_role(): void
    {
        $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-opname', [
            'adjustments' => [
                ['product_id' => $this->product->id, 'actual_stock' => 8],
            ],
        ]);
        $item = StockOpnameItem::first();

        $response = $this->actingAs($this->kasirUser)->patchJson(
            "/api/warehouse/stock-opname-item/{$item->id}",
            ['physical_stock' => 9]
        );

        $response->assertStatus(403);
        $this->assertEquals(8.0, $this->product->fresh()->total_stock);
    }

    public function test_opname_snapshot_and_corrections_are_recorded_in_audit_log(): void
    {
        $this->actingAs($this->gudangUser)->postJson('/api/warehouse/stock-opname', [
            'adjustments' => [
                ['product_id' => $this->product->id, 'actual_stock' => 8],
            ],
        ]);
        $item = StockOpnameItem::first();

        $this->assertTrue(
            AuditLog::where('subject_type', StockOpnameItem::class)
                ->where('subject_id', $item->id)
                ->where('action', 'create')
                ->exists()
        );

        $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/stock-opname-item/{$item->id}",
            ['physical_stock' => 9]
        );

        $correction = StockOpnameItem::where('parent_item_id', $item->id)->first();
        $this->assertTrue(
            AuditLog::where('subject_type', StockOpnameItem::class)
                ->where('subject_id', $correction->id)
                ->where('action', 'create')
                ->exists()
        );
    }
}
