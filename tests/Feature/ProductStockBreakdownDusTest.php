<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\UnitConversion;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductStockBreakdownDusTest extends TestCase
{
    use RefreshDatabase;

    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Category $category;
    protected Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entity = Entity::create(['name' => 'Andi', 'is_active' => true]);
        // K95: rincian stok per gudang fisik (batch.warehouse_id), bukan per entitas pemilik.
        $this->warehouse = Warehouse::create(['entity_id' => $this->entity->id, 'name' => 'Andi', 'code' => 'WH-ANDI', 'is_active' => true]);
        $this->supplier = Supplier::create([
            'name' => 'Supplier Utama',
            'contact_person' => 'Joko',
            'phone' => '08123456789',
            'address' => 'Jl. Merdeka 10',
        ]);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $this->category = Category::create(['name' => 'Sparepart']);
        $this->brand = Brand::create(['name' => 'Generic']);
    }

    protected function makeProduct(string $sku): Product
    {
        return Product::create([
            'sku' => $sku,
            'name' => 'Produk ' . $sku,
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 1000,
            'price_tier_2' => 1000,
            'price_tier_3' => 1000,
            'price_tier_4' => 1000,
        ]);
    }

    protected function stockIn(Product $product, float $qty, ?Warehouse $warehouse = null): void
    {
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id, // pemilik batch
            'warehouse_id' => ($warehouse ?? $this->warehouse)->id,
            'supplier_id' => $this->supplier->id,
            'unit_id' => $this->pcs->id,
            'quantity_received' => $qty,
            'quantity_remaining' => $qty,
            'purchase_price' => 1000,
            'received_at' => now(),
        ]);
    }

    // ── 1. Product-specific rule wins ──

    public function test_uses_product_specific_conversion_when_present(): void
    {
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $product = $this->makeProduct('SKU-RULE');
        $product->unitConversions()->create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);
        $this->stockIn($product, 36);

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertEquals(36, $breakdown[0]['pcs']);
        $this->assertEquals(36, $breakdown[0]['base_qty']);
        $this->assertEquals('Pcs', $breakdown[0]['base_unit']);
        $this->assertCount(1, $breakdown[0]['conversions']);
        $conv = $breakdown[0]['conversions'][0];
        $this->assertEquals('Dus', $conv['unit']);
        $this->assertEquals(12, $conv['factor']);
        $this->assertEquals(3, $conv['qty']);
        $this->assertEquals(0, $conv['remainder']);
    }

    // ── 2. Global rule used when product has no rule (CHANGED FROM ÷5) ──

    public function test_falls_back_to_global_unit_conversion_when_product_has_no_rule(): void
    {
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        UnitConversion::create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 100,
        ]);
        $product = $this->makeProduct('SKU-GLOBAL');
        $this->stockIn($product, 250);

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertCount(1, $breakdown[0]['conversions']);
        $conv = $breakdown[0]['conversions'][0];
        $this->assertEquals('Dus', $conv['unit']);
        $this->assertEquals(100, $conv['factor']);
        // 250 ÷ 100 = 2 dus, remainder 50 pcs
        $this->assertEquals(2, $conv['qty']);
        $this->assertEquals(50, $conv['remainder']);
    }

    // ── 3. No rule = no conversions (CHANGED: no longer divides by 5) ──

    public function test_no_conversion_shown_when_no_rule_anywhere(): void
    {
        $product = $this->makeProduct('SKU-NORULE');
        $this->stockIn($product, 36);

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertCount(0, $breakdown[0]['conversions']);
        $this->assertEquals(36, $breakdown[0]['pcs']);
        $this->assertEquals(36, $breakdown[0]['base_qty']);
    }

    public function test_no_conversion_shown_when_no_dus_unit_exists_at_all(): void
    {
        // No "Dus" unit seeded in the system at all — and no global rules.
        $product = $this->makeProduct('SKU-NOUNIT');
        $this->stockIn($product, 36);

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertCount(0, $breakdown[0]['conversions']);
        $this->assertEquals(36, $breakdown[0]['pcs']);
    }

    // ── 4. Arbitrary unit name (not "Dus") ──

    public function test_works_with_arbitrary_unit_name_karton(): void
    {
        $karton = Unit::create(['name' => 'Karton', 'abbreviation' => 'karton']);
        $product = $this->makeProduct('SKU-KARTON');
        $product->unitConversions()->create([
            'from_unit_id' => $karton->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 24,
        ]);
        $this->stockIn($product, 72);

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertCount(1, $breakdown[0]['conversions']);
        $this->assertEquals('Karton', $breakdown[0]['conversions'][0]['unit']);
        $this->assertEquals(3, $breakdown[0]['conversions'][0]['qty']);
        $this->assertEquals(0, $breakdown[0]['conversions'][0]['remainder']);
    }

    // ── 5. Remainder computed correctly ──

    public function test_remainder_is_correct(): void
    {
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $product = $this->makeProduct('SKU-REM');
        $product->unitConversions()->create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);
        $this->stockIn($product, 38); // 3 dus (36) + 2 pcs remainder

        $breakdown = $product->fresh()->stock_breakdown;

        $conv = $breakdown[0]['conversions'][0];
        $this->assertEquals(3, $conv['qty']);
        $this->assertEquals(2, $conv['remainder']);
    }

    // ── 6. Reverse rule direction (base → container instead of container → base) ──

    public function test_handles_rule_stored_in_reverse_direction(): void
    {
        // Store as Pcs -> Dus (factor = 0.1, meaning 1 Pcs = 0.1 Dus, so 1 Dus = 10 Pcs)
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $product = $this->makeProduct('SKU-REV');
        $product->unitConversions()->create([
            'from_unit_id' => $this->pcs->id,
            'to_unit_id' => $dus->id,
            'conversion_factor' => 0.1,
        ]);
        $this->stockIn($product, 36); // 3 dus (30) + 6 pcs remainder

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertCount(1, $breakdown[0]['conversions']);
        $this->assertEquals('Dus', $breakdown[0]['conversions'][0]['unit']);
        $this->assertEquals(10, $breakdown[0]['conversions'][0]['factor']);
        $this->assertEquals(3, $breakdown[0]['conversions'][0]['qty']);
        $this->assertEquals(6, $breakdown[0]['conversions'][0]['remainder']);
    }

    // ── 7. Chain conversion (Dus → Lusin → Pcs) ──

    public function test_chain_conversion_resolves_indirect_factor(): void
    {
        // 1 Lusin = 12 Pcs, 1 Dus = 12 Lusin → 1 Dus = 144 Pcs
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $lusin = Unit::create(['name' => 'Lusin', 'abbreviation' => 'lusin']);
        $product = $this->makeProduct('SKU-CHAIN');
        $product->unitConversions()->create([
            'from_unit_id' => $lusin->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);
        $product->unitConversions()->create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $lusin->id,
            'conversion_factor' => 12,
        ]);
        $this->stockIn($product, 144); // 1 Dus (144 pcs) + 0 remainder

        $breakdown = $product->fresh()->stock_breakdown;

        $convs = $breakdown[0]['conversions'];
        $this->assertCount(2, $convs);

        // Dus should have factor 144, qty 1, remainder 0
        $dusConv = collect($convs)->firstWhere('unit', 'Dus');
        $this->assertEquals(144, $dusConv['factor']);
        $this->assertEquals(1, $dusConv['qty']);
        $this->assertEquals(0, $dusConv['remainder']);

        // Lusin should have factor 12, qty 12, remainder 0
        $lusinConv = collect($convs)->firstWhere('unit', 'Lusin');
        $this->assertEquals(12, $lusinConv['factor']);
        $this->assertEquals(12, $lusinConv['qty']);
        $this->assertEquals(0, $lusinConv['remainder']);
    }

    // ── 8. Multiple conversions at once ──

    public function test_multiple_container_units_shown_simultaneously(): void
    {
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $lusin = Unit::create(['name' => 'Lusin', 'abbreviation' => 'lusin']);
        $product = $this->makeProduct('SKU-MULTI');
        $product->unitConversions()->create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 24,
        ]);
        $product->unitConversions()->create([
            'from_unit_id' => $lusin->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 12,
        ]);
        $this->stockIn($product, 72); // 3 Dus + 0, or 6 Lusin + 0

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertCount(2, $breakdown[0]['conversions']);

        $dusConv = collect($breakdown[0]['conversions'])->firstWhere('unit', 'Dus');
        $this->assertEquals(24, $dusConv['factor']);
        $this->assertEquals(3, $dusConv['qty']);

        $lusinConv = collect($breakdown[0]['conversions'])->firstWhere('unit', 'Lusin');
        $this->assertEquals(12, $lusinConv['factor']);
        $this->assertEquals(6, $lusinConv['qty']);
    }

    // ── 9. Backward compatibility: pcs key preserved ──

    public function test_pcs_key_still_present_for_backward_compat(): void
    {
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $product = $this->makeProduct('SKU-BC');
        $product->unitConversions()->create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 10,
        ]);
        $this->stockIn($product, 25);

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertArrayHasKey('pcs', $breakdown[0]);
        $this->assertArrayHasKey('base_qty', $breakdown[0]);
        $this->assertArrayHasKey('base_unit', $breakdown[0]);
        $this->assertArrayHasKey('conversions', $breakdown[0]);
        $this->assertEquals($breakdown[0]['pcs'], $breakdown[0]['base_qty']);
    }

    // ── 10. Product-specific rule wins over global ──

    public function test_product_specific_rule_wins_over_global(): void
    {
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        UnitConversion::create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 100,
        ]);
        $product = $this->makeProduct('SKU-OVERRIDE');
        $product->unitConversions()->create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 10,
        ]);
        $this->stockIn($product, 25); // 2 dus + 5 pcs (using product rule ÷10, not global ÷100)

        $breakdown = $product->fresh()->stock_breakdown;

        $conv = $breakdown[0]['conversions'][0];
        $this->assertEquals(10, $conv['factor']);
        $this->assertEquals(2, $conv['qty']);
        $this->assertEquals(5, $conv['remainder']);
    }

    // ── 11. Cycle rejection via API ──

    public function test_rejects_indirect_cycle_via_api(): void
    {
        $this->seed(RoleSeeder::class);
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $lusin = Unit::create(['name' => 'Lusin', 'abbreviation' => 'lusin']);
        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $user = \App\Models\User::factory()->create(['role_id' => $superAdminRole->id]);

        // Inconsistent 3-cycle: Dus→Pcs (12), Lusin→Dus (2), Pcs→Lusin (1)
        // → 1 Dus = 12 Pcs, 1 Lusin = 2 Dus = 24 Pcs, 1 Pcs = 1 Lusin → 1 Pcs = 24 Pcs → contradiction
        $response = $this->actingAs($user)->postJson('/api/products', [
            'name' => 'Produk Cycle',
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 1000,
            'price_tier_2' => 1000,
            'price_tier_3' => 1000,
            'price_tier_4' => 1000,
            'hpp' => 500,
            'unit_conversions' => [
                ['from_unit_id' => $dus->id,   'to_unit_id' => $this->pcs->id,  'conversion_factor' => 12],
                ['from_unit_id' => $lusin->id, 'to_unit_id' => $dus->id,       'conversion_factor' => 2],
                ['from_unit_id' => $this->pcs->id, 'to_unit_id' => $lusin->id,   'conversion_factor' => 1],
            ],
        ]);

        $response->assertStatus(422);
    }

    // ── 12. Per-entity breakdown with conversions ──

    public function test_breakdown_per_entity_with_conversions(): void
    {
        $dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'dus']);
        $entityB = Entity::create(['name' => 'Budi', 'is_active' => true]);

        $product = $this->makeProduct('SKU-ENTITY');
        $product->unitConversions()->create([
            'from_unit_id' => $dus->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 10,
        ]);
        $warehouseB = Warehouse::create(['entity_id' => $entityB->id, 'name' => 'Budi', 'code' => 'WH-BUDI', 'is_active' => true]);
        $this->stockIn($product, 25, $this->warehouse);
        $this->stockIn($product, 15, $warehouseB);

        $breakdown = $product->fresh()->stock_breakdown;

        // Two entities, each with its own conversion breakdown
        $this->assertCount(2, $breakdown);

        $andiEntry = collect($breakdown)->firstWhere('entity_name', 'Andi');
        $this->assertNotNull($andiEntry);
        $this->assertEquals(25, $andiEntry['base_qty']);
        $this->assertEquals(2, $andiEntry['conversions'][0]['qty']);
        $this->assertEquals(5, $andiEntry['conversions'][0]['remainder']);

        $budiEntry = collect($breakdown)->firstWhere('entity_name', 'Budi');
        $this->assertNotNull($budiEntry);
        $this->assertEquals(15, $budiEntry['base_qty']);
        $this->assertEquals(1, $budiEntry['conversions'][0]['qty']);
        $this->assertEquals(5, $budiEntry['conversions'][0]['remainder']);
    }

    // ── 13. Global fallback also supports arbitrary unit name ──

    public function test_global_fallback_works_with_arbitrary_unit_name(): void
    {
        $karton = Unit::create(['name' => 'Karton', 'abbreviation' => 'karton']);
        UnitConversion::create([
            'from_unit_id' => $karton->id,
            'to_unit_id' => $this->pcs->id,
            'conversion_factor' => 24,
        ]);
        $product = $this->makeProduct('SKU-GLOBAL-KARTON');
        $this->stockIn($product, 72);

        $breakdown = $product->fresh()->stock_breakdown;

        $this->assertCount(1, $breakdown[0]['conversions']);
        $this->assertEquals('Karton', $breakdown[0]['conversions'][0]['unit']);
        $this->assertEquals(24, $breakdown[0]['conversions'][0]['factor']);
        $this->assertEquals(3, $breakdown[0]['conversions'][0]['qty']);
        $this->assertEquals(0, $breakdown[0]['conversions'][0]['remainder']);
    }
}
