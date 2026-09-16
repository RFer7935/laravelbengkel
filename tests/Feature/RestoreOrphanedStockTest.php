<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\PhysicalStockLog;
use App\Models\Product;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\SaleItemBatch;
use App\Models\SaleItem;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\StockBatch;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestoreOrphanedStockTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $adminRole = Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $adminRole->id]);

        $this->entity = Entity::create(['name' => 'Bengkel', 'is_active' => true]);
        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $category = Category::create(['name' => 'Oli Mesin']);
        $brand = \App\Models\Brand::create(['name' => 'Shell']);

        $this->product = Product::create([
            'sku'          => 'SKU-ORPHAN-01',
            'name'         => 'Oli Shell Test',
            'category_id'  => $category->id,
            'brand_id'     => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 120000,
            'price_tier_2' => 115000,
            'price_tier_3' => 110000,
            'price_tier_4' => 105000,
            'min_stock_threshold' => 5,
        ]);
    }

    /**
     * Helper: create a stock batch.
     */
    private function createBatch(float $qtyReceived, float $qtyRemaining, float $unitCost = 120000): StockBatch
    {
        return StockBatch::create([
            'product_id'         => $this->product->id,
            'entity_id'          => $this->entity->id,
            'warehouse_id'       => null,
            'supplier_id'        => $this->supplier->id,
            'purchase_price'     => $unitCost,
            'unit_cost'          => $unitCost,
            'quantity_received'  => $qtyReceived,
            'quantity_remaining' => $qtyRemaining,
            'unit_id'            => $this->pcs->id,
            'received_at'        => now(),
        ]);
    }

    /**
     * Helper: create a sale_item_batches record attached to a proper Sale → SaleItem chain.
     * This is used for batches whose stock deduction IS explained by a real sale.
     */
    private function createSaleItemBatch(StockBatch $batch, float $qty): SaleItemBatch
    {
        $customer = \App\Models\Customer::create([
            'name'         => 'Pelanggan Test',
            'phone'        => '08123456789',
            'address'      => 'Jl. Test',
            'business_type' => 'retail',
            'price_tier'   => 1,
        ]);

        $sale = Sale::create([
            'invoice_number'  => 'INV-TEST-' . uniqid(),
            'customer_id'     => $customer->id,
            'cashier_id'      => $this->user->id,
            'subtotal'        => 120000,
            'discount_amount' => 0,
            'tax_amount'      => 13200,
            'grand_total'     => 133200,
            'payment_method'  => 'cash',
            'cash_received'   => 133200,
            'change_amount'   => 0,
            'status'          => 'completed',
            'customer_name'   => 'Pelanggan Test',
        ]);

        $saleItem = SaleItem::create([
            'sale_id'      => $sale->id,
            'product_id'   => $this->product->id,
            'quantity'     => $qty,
            'unit_price'   => 120000,
            'subtotal'     => 120000,
        ]);

        return SaleItemBatch::create([
            'sale_item_id'      => $saleItem->id,
            'stock_batch_id'     => $batch->id,
            'quantity_deducted'  => $qty,
            'hpp_at_sale'        => $batch->unit_cost,
        ]);
    }

    // ── Test 1: Batch with orphaned stock is restored ──

    public function test_batch_with_orphaned_stock_is_restored(): void
    {
        // Batch received 10, remaining 0, no sale_item_batches → yatim = 10
        $batch = $this->createBatch(10, 0, 120000);

        $this->artisan('stock:restore-orphaned')
            ->assertExitCode(0);

        $this->assertEquals(10.0, $batch->fresh()->quantity_remaining);
    }

    // ── Test 2: Batch with fully-explained deduction is NOT touched ──

    public function test_batch_with_explained_deduction_is_untouched(): void
    {
        // Batch received 10, remaining 2, sale_item_batches total 8 → yatim = 10 - 2 - 8 = 0
        $batch = $this->createBatch(10, 2, 126000);

        // Create a sale_item_batches record explaining the deduction of 8 units
        $this->createSaleItemBatch($batch, 8.0);

        $this->artisan('stock:restore-orphaned')
            ->assertExitCode(0);

        $this->assertEquals(2.0, $batch->fresh()->quantity_remaining, 'Batch with fully-explained deductions must not be touched.');
    }

    // ── Test 3: --dry-run changes nothing ──

    public function test_dry_run_does_not_modify_anything(): void
    {
        $batch = $this->createBatch(10, 0, 120000);

        $this->artisan('stock:restore-orphaned --dry-run')
            ->assertExitCode(0);

        $this->assertEquals(0.0, $batch->fresh()->quantity_remaining, 'Dry-run must not change quantity_remaining.');
        $this->assertEquals(0, PhysicalStockLog::count(), 'Dry-run must not create physical_stock_logs.');
    }

    // ── Test 4: Idempotent — running twice doesn't change anything on second run ──

    public function test_idempotent_second_run_changes_nothing(): void
    {
        $batch = $this->createBatch(10, 0, 120000);

        // First run: restores 10
        $this->artisan('stock:restore-orphaned')->assertExitCode(0);
        $this->assertEquals(10.0, $batch->fresh()->quantity_remaining);

        $logCountAfterFirst = PhysicalStockLog::count();

        // Second run: should find 0 orphaned, no changes
        $this->artisan('stock:restore-orphaned')->assertExitCode(0);
        $this->assertEquals(10.0, $batch->fresh()->quantity_remaining, 'Second run must not change quantity.');
        $this->assertEquals($logCountAfterFirst, PhysicalStockLog::count(), 'Second run must not create log entries.');
    }

    // ── Test 5: physical_stock_logs gets one row per restored batch ──

    public function test_physical_stock_logs_created_with_correct_values(): void
    {
        // Batch 1: received 10, remaining 0 → yatim 10
        $batch1 = $this->createBatch(10, 0, 120000);

        // Batch 2: received 10, remaining 0, sale_item_batches total 8 → yatim 2
        $batch2 = $this->createBatch(10, 0, 126000);
        $this->createSaleItemBatch($batch2, 8.0);

        $this->artisan('stock:restore-orphaned')->assertExitCode(0);

        // Should have 2 log entries (one per restored batch)
        $this->assertEquals(2, PhysicalStockLog::count());

        $logs = PhysicalStockLog::where('event_type', 'restore_orphaned')
            ->orderBy('id')
            ->get();

        // Log for batch1: qty_before=0, qty_change=10, qty_after=10
        $this->assertEquals(0.0, (float) $logs[0]->qty_before);
        $this->assertEquals(10.0, (float) $logs[0]->qty_change);
        $this->assertEquals(10.0, (float) $logs[0]->qty_after);
        $this->assertEquals('restore_orphaned', $logs[0]->event_type);
        $this->assertStringContainsString('penjualan uji', $logs[0]->notes);

        // Log for batch2: qty_before=0, qty_change=2, qty_after=2
        $this->assertEquals(0.0, (float) $logs[1]->qty_before);
        $this->assertEquals(2.0, (float) $logs[1]->qty_change);
        $this->assertEquals(2.0, (float) $logs[1]->qty_after);
        $this->assertEquals('restore_orphaned', $logs[1]->event_type);
    }

    // ── Test 6: No journal_entries created ──

    public function test_no_journal_entries_created(): void
    {
        $batch = $this->createBatch(10, 0, 120000);

        $this->artisan('stock:restore-orphaned')->assertExitCode(0);

        $this->assertEquals(0, JournalEntry::count(), 'Restore orphaned stock must NOT create journal entries.');
    }

    // ── Additional: dry-run prints table, doesn't modify ──

    public function test_dry_run_prints_table_and_does_not_modify(): void
    {
        // Batch 1: received 10, remaining 0 → yatim 10 @ 120.000 = 1.200.000
        $batch1 = $this->createBatch(10, 0, 120000);

        // Batch 2: received 10, remaining 0, sale_item_batches 8 → yatim 2 @ 126.000 = 252.000
        $batch2 = $this->createBatch(10, 0, 126000);
        $this->createSaleItemBatch($batch2, 8.0);

        $this->artisan('stock:restore-orphaned --dry-run')
            ->assertExitCode(0);

        // Dry-run must not modify anything
        $this->assertEquals(0.0, $batch1->fresh()->quantity_remaining);
        $this->assertEquals(0.0, $batch2->fresh()->quantity_remaining);
        $this->assertEquals(0, PhysicalStockLog::count());
        $this->assertEquals(0, JournalEntry::count());
    }
}
