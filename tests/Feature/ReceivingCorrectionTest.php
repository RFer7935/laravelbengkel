<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceivingCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudangUser;
    protected User $kasirUser;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;
    protected GoodsReceiving $receiving;
    protected GoodsReceivingItem $item;
    protected StockBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $gudangRole = Role::firstOrCreate(['name' => 'gudang'], ['name' => 'gudang', 'label' => 'Staf Gudang']);
        $kasirRole  = Role::firstOrCreate(['name' => 'kasir'], ['name' => 'kasir', 'label' => 'Kasir']);

        // K92c: koreksi item butuh ubah_bon_masuk
        $gudangRole->permissions()->syncWithoutDetaching([
            \App\Models\Permission::firstOrCreate(['name' => 'ubah_bon_masuk'], ['label' => 'Ubah bon masuk', 'group' => 'Hak Ubah & Batal'])->id,
        ]);

        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);
        $this->kasirUser  = User::factory()->create(['role_id' => $kasirRole->id]);

        $this->entity   = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
        $this->supplier = Supplier::create([
            'name' => 'Supplier A',
            'contact_person' => 'Budi',
            'phone' => '0800000000',
            'address' => 'Jl. Test',
        ]);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $category = \App\Models\Category::create(['name' => 'Kategori Test']);
        $brand    = \App\Models\Brand::create(['name' => 'Brand Test']);

        $this->product = Product::create([
            'sku' => 'SKU-COR-01',
            'name' => 'Produk Koreksi',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 10000,
            'price_tier_2' => 9500,
            'price_tier_3' => 9000,
            'price_tier_4' => 8500,
        ]);

        $this->receiving = GoodsReceiving::create([
            'receipt_number' => 'RCV-001',
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'received_by' => $this->gudangUser->id,
            'received_date' => now(),
        ]);

        $this->item = GoodsReceivingItem::create([
            'receiving_id' => $this->receiving->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_id' => $this->pcs->id,
            'quantity_in_base_unit' => 10,
            'purchase_price' => 1000,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => 10000,
        ]);

        $this->batch = StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $this->receiving->id,
            'purchase_price' => 1000,
            'unit_cost' => 1000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now(),
        ]);
    }

    public function test_guard_rejects_non_warehouse_role(): void
    {
        $response = $this->actingAs($this->kasirUser)->patchJson(
            "/api/warehouse/receiving-item/{$this->item->id}",
            ['delta_quantity' => 2]
        );

        $response->assertStatus(403);
        $this->assertEquals(10.0, $this->batch->fresh()->quantity_received);
    }

    public function test_guard_rejects_guest(): void
    {
        $response = $this->patchJson(
            "/api/warehouse/receiving-item/{$this->item->id}",
            ['delta_quantity' => 2]
        );

        $response->assertStatus(401);
    }

    public function test_positive_delta_increases_received_and_remaining(): void
    {
        $response = $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/receiving-item/{$this->item->id}",
            ['delta_quantity' => 5]
        );

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertEquals(15.0, $this->item->fresh()->quantity);
        $this->assertEquals(15.0, $this->batch->fresh()->quantity_received);
        $this->assertEquals(15.0, $this->batch->fresh()->quantity_remaining);
    }

    public function test_negative_delta_is_rejected_when_remaining_would_go_negative(): void
    {
        // Sell down the batch so only 2 remain
        $this->batch->update(['quantity_remaining' => 2]);

        $response = $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/receiving-item/{$this->item->id}",
            ['delta_quantity' => -5]
        );

        $response->assertStatus(422);
        $this->assertEquals(10.0, $this->batch->fresh()->quantity_received);
        $this->assertEquals(2.0, $this->batch->fresh()->quantity_remaining);
    }

    public function test_negative_delta_reduces_remaining_when_within_bounds(): void
    {
        $this->batch->update(['quantity_remaining' => 8]); // 2 already sold

        $response = $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/receiving-item/{$this->item->id}",
            ['delta_quantity' => -3]
        );

        $response->assertStatus(200);
        $this->assertEquals(7.0, $this->item->fresh()->quantity);
        $this->assertEquals(7.0, $this->batch->fresh()->quantity_received);
        $this->assertEquals(5.0, $this->batch->fresh()->quantity_remaining);
    }

    public function test_discount_edit_recomputes_total_price_and_discount_amount_together(): void
    {
        $response = $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/receiving-item/{$this->item->id}",
            [
                'purchase_price' => 1000,
                'discount_percent' => 10,
                'second_discount_percent' => 5,
            ]
        );

        $response->assertStatus(200);

        $fresh = $this->item->fresh();
        // subtotal 10*1000=10000; after 10% -> 9000; after 5% -> 8550
        $this->assertEquals(8550.0, (float) $fresh->total_price);
        $this->assertEquals(1450.0, (float) $fresh->discount_amount);
        $this->assertEquals(1450.0, (float) $this->batch->fresh()->discount_amount);
    }

    public function test_batch_code_can_be_set(): void
    {
        $response = $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/receiving-item/{$this->item->id}",
            ['batch_code' => 'BATCH-XYZ']
        );

        $response->assertStatus(200);
        $this->assertEquals('BATCH-XYZ', $this->batch->fresh()->batch_code);
    }

    public function test_rack_location_field_is_ignored_by_correction_endpoint(): void
    {
        $rack = \App\Models\RackLocation::create(['code' => 'R1', 'entity_id' => $this->entity->id]);

        $response = $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/receiving-item/{$this->item->id}",
            ['rack_location_id' => $rack->id]
        );

        $response->assertStatus(200);
        $this->assertNull($this->product->fresh()->rack_location_id);
    }

    public function test_receiving_detail_endpoint_returns_items_with_batch_info(): void
    {
        $response = $this->actingAs($this->gudangUser)->getJson(
            "/api/warehouse/receiving-detail/{$this->receiving->id}"
        );

        $response->assertStatus(200);
        $response->assertJsonPath('receiving.receipt_number', 'RCV-001');
        $response->assertJsonFragment([
            'product_id' => $this->product->id,
            'quantity_received' => 10.0,
            'quantity_remaining' => 10.0,
        ]);
    }

    public function test_correction_is_recorded_in_audit_log(): void
    {
        $this->actingAs($this->gudangUser)->patchJson(
            "/api/warehouse/receiving-item/{$this->item->id}",
            ['delta_quantity' => 5]
        );

        $this->assertTrue(
            AuditLog::where('subject_type', GoodsReceivingItem::class)
                ->where('subject_id', $this->item->id)
                ->where('action', 'update')
                ->exists()
        );

        $this->assertTrue(
            AuditLog::where('subject_type', StockBatch::class)
                ->where('subject_id', $this->batch->id)
                ->where('action', 'update')
                ->exists()
        );
    }
}
