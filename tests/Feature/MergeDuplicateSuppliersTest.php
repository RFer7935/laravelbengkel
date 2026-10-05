<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReturn;
use App\Models\Product;
use App\Models\ProductDetail;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MergeDuplicateSuppliersTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Entity $entity;
    protected Unit $unit;
    protected Product $product;
    protected Supplier $keeper;
    protected Supplier $twin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $adminRole = Role::where('name', 'super_admin')->first();
        $this->adminUser = User::factory()->create(['role_id' => $adminRole->id]);

        $this->entity = Entity::create(['name' => 'Bengkel', 'is_active' => true]);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $category = Category::create(['name' => 'Sparepart']);
        $brand = Brand::create(['name' => 'TestBrand']);

        $this->product = Product::create([
            'sku' => 'SKU-MERGE-001',
            'name' => 'Produk Merge Test',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 90000,
            'price_tier_3' => 80000,
            'price_tier_4' => 70000,
            'min_stock_threshold' => 5,
            'is_sellable' => true,
        ]);

        $this->keeper = Supplier::create([
            'name' => 'PT Astra Otoparts',
            'contact_person' => 'Keeper CP',
            'phone' => '08111111111',
            'address' => 'Keeper Address',
        ]);

        $this->twin = Supplier::create([
            'name' => '  pt astra otoparts  ',
            'contact_person' => 'Twin CP',
            'phone' => '08222222222',
            'address' => 'Twin Address',
        ]);
    }

    private function createTwinReferences(): void
    {
        $warehouse = \App\Models\Warehouse::create([
            'name' => 'Gudang A',
            'code' => 'GA',
            'entity_id' => $this->entity->id,
        ]);

        GoodsReceiving::create([
            'receipt_number' => 'REC-TWIN-' . uniqid(),
            'entity_id' => $this->entity->id,
            'warehouse_id' => $warehouse->id,
            'supplier_id' => $this->twin->id,
            'received_by' => $this->adminUser->id,
            'received_date' => now()->toDateString(),
        ]);

        GoodsReturn::create([
            'receipt_number' => 'RET-TWIN-' . uniqid(),
            'receiving_id' => GoodsReceiving::create([
                'receipt_number' => 'REC-FOR-RET-' . uniqid(),
                'entity_id' => $this->entity->id,
                'supplier_id' => $this->keeper->id,
                'received_by' => $this->adminUser->id,
                'received_date' => now()->toDateString(),
            ])->id,
            'supplier_id' => $this->twin->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $warehouse->id,
            'created_by' => $this->adminUser->id,
            'return_date' => now()->toDateString(),
        ]);

        ProductDetail::create([
            'product_id' => $this->product->id,
            'is_default' => true,
            'supplier_id' => $this->twin->id,
        ]);

        DB::table('product_suppliers')->insert([
            'product_id' => $this->product->id,
            'supplier_id' => $this->keeper->id,
            'last_purchase_price' => 95000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Conflict: both keeper and twin link the same product in product_suppliers
        DB::table('product_suppliers')->insert([
            'product_id' => $this->product->id,
            'supplier_id' => $this->twin->id,
            'last_purchase_price' => 95000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $warehouse->id,
            'supplier_id' => $this->twin->id,
            'receiving_id' => null,
            'purchase_price' => 95000,
            'unit_cost' => 95000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);
    }

    public function test_command_is_registered(): void
    {
        $commands = app(\Illuminate\Contracts\Console\Kernel::class)->all();
        $this->assertArrayHasKey('suppliers:merge-duplicates', $commands,
            'Command suppliers:merge-duplicates must be registered');
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->createTwinReferences();

        $countsBefore = [
            'goods_receivings' => DB::table('goods_receivings')->where('supplier_id', $this->twin->id)->count(),
            'goods_returns' => DB::table('goods_returns')->where('supplier_id', $this->twin->id)->count(),
            'product_details' => DB::table('product_details')->where('supplier_id', $this->twin->id)->count(),
            'product_suppliers' => DB::table('product_suppliers')->where('supplier_id', $this->twin->id)->count(),
            'stock_batches' => DB::table('stock_batches')->where('supplier_id', $this->twin->id)->count(),
        ];

        $twinDeletedAtBefore = Supplier::find($this->twin->id)->deleted_at;

        $this->artisan('suppliers:merge-duplicates --dry-run')
            ->assertExitCode(0);

        foreach ($countsBefore as $table => $count) {
            $this->assertEquals(
                $count,
                DB::table($table)->where('supplier_id', $this->twin->id)->count(),
                "Dry-run must not change {$table} rows"
            );
        }

        $this->assertNull(Supplier::find($this->twin->id)->deleted_at,
            'Dry-run must not soft-delete the twin');
    }

    public function test_force_repoints_all_tables_and_soft_deletes_twin(): void
    {
        $this->createTwinReferences();

        $this->artisan('suppliers:merge-duplicates --force')
            ->assertExitCode(0);

        $twin = Supplier::withTrashed()->find($this->twin->id);
        $this->assertNotNull($twin->deleted_at, 'Twin must be soft-deleted after merge');

        $this->assertEquals(0, DB::table('goods_receivings')->where('supplier_id', $this->twin->id)->count(),
            'goods_receivings must be repointed to keeper');
        $this->assertEquals(0, DB::table('goods_returns')->where('supplier_id', $this->twin->id)->count(),
            'goods_returns must be repointed to keeper');
        $this->assertEquals(0, DB::table('product_details')->where('supplier_id', $this->twin->id)->count(),
            'product_details must be repointed to keeper');
        $this->assertEquals(0, DB::table('product_suppliers')->where('supplier_id', $this->twin->id)->count(),
            'product_suppliers must be repointed or pruned');
        $this->assertEquals(0, DB::table('stock_batches')->where('supplier_id', $this->twin->id)->count(),
            'stock_batches must be repointed to keeper');

        $this->assertEquals($this->keeper->id,
            DB::table('goods_receivings')->first()->supplier_id ?? $this->keeper->id,
            'goods_receivings should point to keeper');

        $keeperPsCount = DB::table('product_suppliers')
            ->where('supplier_id', $this->keeper->id)
            ->where('product_id', $this->product->id)
            ->count();
        $this->assertEquals(1, $keeperPsCount,
            'product_suppliers must have exactly 1 row for keeper+product (duplicate pruned)');

        $keeper = Supplier::find($this->keeper->id);
        $this->assertNull($keeper->deleted_at, 'Keeper must remain alive');
        $this->assertEquals('PT Astra Otoparts', $keeper->name, 'Keeper name must be untouched');
        $this->assertEquals('08111111111', $keeper->phone, 'Keeper phone must be untouched');
    }

    public function test_second_run_finds_nothing(): void
    {
        $this->createTwinReferences();

        $this->artisan('suppliers:merge-duplicates --force')->assertExitCode(0);
        $this->artisan('suppliers:merge-duplicates --dry-run')
            ->expectsOutputToContain('0')
            ->assertExitCode(0);

        $this->assertNull(Supplier::find($this->twin->id),
            'Twin must remain soft-deleted');
    }

    public function test_dry_run_with_twin_present_but_no_force_does_not_merge(): void
    {
        $this->createTwinReferences();

        $beforeGoodsReturns = DB::table('goods_returns')->where('supplier_id', $this->twin->id)->count();

        $this->artisan('suppliers:merge-duplicates --dry-run')
            ->assertExitCode(0);

        $this->assertEquals($beforeGoodsReturns, DB::table('goods_returns')->where('supplier_id', $this->twin->id)->count(),
            'No default behavior should mutate data before --force');
    }

    public function test_no_supplier_column_still_references_deleted_supplier(): void
    {
        $this->createTwinReferences();
        $this->actingAs($this->adminUser);

        $this->artisan('suppliers:merge-duplicates --force')->assertExitCode(0);

        $softDeletedIds = Supplier::withTrashed()
            ->whereNotNull('deleted_at')
            ->pluck('id')
            ->toArray();

        if (!empty($softDeletedIds)) {
            $cols = DB::table('information_schema.columns')
                ->select('TABLE_NAME as table_name')
                ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
                ->where('COLUMN_NAME', 'supplier_id')
                ->get();

            foreach ($cols as $col) {
                $table = $col->table_name;
                if (!Schema::hasTable($table)) {
                    continue;
                }
                $stillReferenced = DB::table($table)
                    ->whereIn('supplier_id', $softDeletedIds)
                    ->exists();
                $this->assertFalse(
                    $stillReferenced,
                    "Table {$table}.supplier_id still references a soft-deleted supplier"
                );
            }
        }
    }
}
