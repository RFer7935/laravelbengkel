<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Unit;
use App\Models\Supplier;
use App\Models\StockBatch;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\GoodsReturn;
use App\Models\GoodsReturnItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Entity;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tests for Goods Return to Supplier.
 * tests dir .gitignored; git add -f required.
 */
class GoodsReturnTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed chart of accounts for journal account codes (1-2010, 1-1410, 2-1101)
        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();

        // Assign role so middleware role:super_admin,gudang passes
        $adminRole = \App\Models\Role::firstOrCreate(
            ['name' => 'super_admin'],
            ['label' => 'Super Admin']
        );
        $this->user->role_id = $adminRole->id;
        $this->user->save();

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true]);
        $this->warehouse = Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Utama WH',
            'code' => 'GU',
            'is_active' => true,
        ]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);

        $category = Category::create(['name' => 'Sparepart']);
        $brand = Brand::create(['name' => 'Honda']);

        $this->product = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Oli Mesin',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 50000,
        ]);
    }

    /**
     * Bind a mock GoodsReturnJournalService that throws JournalException.
     */
    protected function bindFailingReturnJournal(): void
    {
        app()->instance(\App\Services\GoodsReturnJournalService::class, new class extends \App\Services\GoodsReturnJournalService {
            public function __construct() { /* skip parent JournalService DI */ }
            public function createForReturn(\App\Models\GoodsReturn $return): ?\App\Models\JournalEntry
            {
                throw new \App\Exceptions\JournalException('Simulated journal failure for rollback test');
            }
        });
    }

    /**
     * Restore the real GoodsReturnJournalService binding after test.
     */
    protected function restoreRealReturnJournal(): void
    {
        app()->forgetInstance(\App\Services\GoodsReturnJournalService::class);
        // Force re-resolution on next use
        app()->bind(\App\Services\GoodsReturnJournalService::class, function ($app) {
            return new \App\Services\GoodsReturnJournalService(
                $app->make(\App\Services\JournalService::class)
            );
        });
    }

    protected function createReceivingWithStock(int $qty = 10, float $price = 40000, float $pajakNominal = 0): array
    {
        // Create receiving (bon penerimaan)
        $receiving = GoodsReceiving::create([
            'receipt_number' => 'REC-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
            'notes' => '',
            'pajak_nominal' => $pajakNominal,
        ]);

        // Create receiving item
        $item = GoodsReceivingItem::create([
            'receiving_id' => $receiving->id,
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'unit_id' => $this->pcs->id,
            'quantity_in_base_unit' => $qty,
            'purchase_price' => $price,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => $qty * $price,
            'sort_order' => 0,
        ]);

        // Create stock batch (stok masuk)
        $batch = StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => $price,
            'unit_cost' => $price,
            'quantity_received' => $qty,
            'quantity_remaining' => $qty,
            'unit_id' => $this->pcs->id,
            'received_at' => now(),
            'batch_code' => 'BCH-' . $this->product->sku . '-GA-' . now()->format('Ymd'),
        ]);

        return compact('receiving', 'item', 'batch');
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = (float) $journal->lines->sum('debit');
        $cr = (float) $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01,
            "Jurnal tidak seimbang: debit={$dr}, credit={$cr}");
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn (JournalLine $line) => $line->account?->code === $code);
    }

    public function test_return_decreases_batch_stock(): void
    {
        $this->actingAs($this->user);

        $data = $this->createReceivingWithStock(10, 50000);
        $receiving = $data['receiving'];
        $batch = $data['batch'];

        $batchQtyBefore = (float) $batch->fresh()->quantity_remaining;

        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'items' => [
                [
                    'stock_batch_id' => $batch->id,
                    'quantity' => 3,
                    'reason' => 'Rusak',
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $return = GoodsReturn::where('receipt_number', $response->json('data.receipt_number'))->first();
        $this->assertNotNull($return);

        // Verify batch stock decreased
        $batch->refresh();
        $this->assertEquals($batchQtyBefore - 3, (float) $batch->quantity_remaining, 'Stok batch harus berkurang 3');
    }

    public function test_return_creates_balanced_journal_with_correct_accounts(): void
    {
        $this->actingAs($this->user);

        $data = $this->createReceivingWithStock(10, 50000, 5500); // 10 × 50000 = 500000, pajak 5500 (11%)
        $receiving = $data['receiving'];
        $batch = $data['batch'];

        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'items' => [
                [
                    'stock_batch_id' => $batch->id,
                    'quantity' => 3,
                    'reason' => 'Rusak',
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $return = GoodsReturn::where('receipt_number', $response->json('data.receipt_number'))->first();
        $journal = JournalEntry::where('reference_type', GoodsReturn::class)
            ->where('reference_id', $return->id)
            ->first();

        $this->assertNotNull($journal, 'Jurnal harus dibuat');
        $this->assertJournalBalanced($journal);

        // Verify jurnal lines use correct account codes
        $persediaan = $this->lineFor($journal, '1-2010');
        $this->assertNotNull($persediaan, 'Harus ada baris Dr/Cr Persediaan (1-2010)');
        $this->assertEquals(150000, (float) $persediaan->credit, 'Persediaan = 3 × 50000');

        $utang = $this->lineFor($journal, '2-1101');
        $this->assertNotNull($utang, 'Harus ada baris Dr Utang (2-1101)');
        // Total = return value + pro-rata PPN
        // PPN pro-rata = 5500 × (150000 / 500000) = 1650
        $this->assertEqualsWithDelta(151650, (float) $utang->debit, 1,
            'Utang = return value + pro-rata PPN');

        // PPN masukan juga dicatat
        $ppn = $this->lineFor($journal, '1-1410');
        $this->assertNotNull($ppn, 'Harus ada baris PPN Masukan (1-1410)');
        $this->assertEquals(1650, (float) $ppn->credit, 'PPN pro-rata harus dicatat');
    }

    public function test_return_exceeding_batch_stock_is_rejected(): void
    {
        $this->actingAs($this->user);

        $data = $this->createReceivingWithStock(10, 50000);
        $receiving = $data['receiving'];
        $batch = $data['batch'];

        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'items' => [
                [
                    'stock_batch_id' => $batch->id,
                    'quantity' => 15, // exceeds 10 remaining
                    'reason' => 'Salah ukuran',
                ],
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJson(['success' => false]);
        $response->assertJsonFragment(['message' => "Kuantitas retur {$this->product->name} melebihi stok tersisa (diminta 15, sisa 10)."]);

        // Verify no return was created
        $this->assertEquals(0, GoodsReturn::count());
    }

    public function test_journal_failure_rolls_back_return(): void
    {
        $this->actingAs($this->user);

        $data = $this->createReceivingWithStock(10, 50000);
        $receiving = $data['receiving'];
        $batch = $data['batch'];

        // State sebelum return
        $batchQtyBefore = (float) $batch->quantity_remaining;
        $goodsReturnCountBefore = GoodsReturn::count();
        $journalCountBefore = JournalEntry::where('reference_type', GoodsReturn::class)->count();

        // Bind mock journal service yang melempar exception
        $this->bindFailingReturnJournal();

        $journalExceptionThrown = false;
        try {
            $response = $this->postJson('/api/warehouse/retur', [
                'receipt_number' => 'RET-JOURNAL-FAIL',
                'receiving_id' => $receiving->id,
                'items' => [
                    [
                        'stock_batch_id' => $batch->id,
                        'quantity' => 3,
                        'reason' => 'Diuji untuk journal failure',
                    ],
                ],
            ]);

            // Response should be 500 karena transaksi di-rollaback
            $response->assertStatus(500);
            $response->assertJson(['success' => false]);

        } catch (\App\Exceptions\JournalException $e) {
            $journalExceptionThrown = true;
            $this->assertStringContainsString('Simulated journal failure', $e->getMessage());
        } finally {
            $this->restoreRealReturnJournal();
        }

        // Pastikan exception memang dilempar (bukan request yang gagal karena lain)
        $this->assertTrue($journalExceptionThrown || !$response['success'], 
            'JournalException harus dilempar atau response berisi success=false');

        // ROLLBACK VERIFICATION: tidak ada GoodsReturn yang tercipta
        $this->assertEquals($goodsReturnCountBefore, GoodsReturn::count(),
            'Tidak boleh ada GoodsReturn baru setelah journal failure');

        // ROLLBACK VERIFICATION: tidak ada GoodsReturnItem yang tercipta
        $this->assertEquals(0, GoodsReturnItem::count(),
            'Tidak boleh ada GoodsReturnItem baru setelah journal failure');

        // ROLLBACK VERIFICATION: tidak ada journal_entries baru
        $this->assertEquals(
            $journalCountBefore,
            JournalEntry::where('reference_type', GoodsReturn::class)->count(),
            'Tidak boleh ada journal entry baru setelah journal failure'
        );

        // ROLLBACK VERIFICATION: batch quantity KEMBALI seperti semula (tidak berkurang)
        $batch->refresh();
        $this->assertEquals($batchQtyBefore, (float) $batch->quantity_remaining,
            'Batch quantity harus tetap sama setelah rollback');
    }

    public function test_duplicate_returns_on_same_receiving(): void
    {
        $this->actingAs($this->user);

        $data = $this->createReceivingWithStock(10, 50000);
        $receiving = $data['receiving'];
        $batch = $data['batch'];

        $batchQtyBefore = (float) $batch->quantity_remaining;

        // First return
        $response1 = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-1',
            'receiving_id' => $receiving->id,
            'items' => [
                [
                    'stock_batch_id' => $batch->id,
                    'quantity' => 3,
                    'reason' => 'Rusak',
                ],
            ],
        ]);

        $response1->assertStatus(200);
        $response1->assertJson(['success' => true]);

        // Second return on same receiving - also succeeds (unique GoodsReturn ID = unique journal reference)
        $response2 = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-2',
            'receiving_id' => $receiving->id,
            'items' => [
                [
                    'stock_batch_id' => $batch->id,
                    'quantity' => 2,
                    'reason' => 'Rusak',
                ],
            ],
        ]);

        $response2->assertStatus(200);
        $response2->assertJson(['success' => true]);

        // Both returns created with unique receipt numbers
        $this->assertEquals(1, GoodsReturn::where('receipt_number', 'RET-1')->count());
        $this->assertEquals(1, GoodsReturn::where('receipt_number', 'RET-2')->count());

        // Verify both journal entries created
        $journal1 = JournalEntry::where('reference_type', GoodsReturn::class)
            ->where('description', 'like', '%RET-1%')->first();
        $journal2 = JournalEntry::where('reference_type', GoodsReturn::class)
            ->where('description', 'like', '%RET-2%')->first();
        $this->assertNotNull($journal1, 'Journal RET-1 harus dibuat');
        $this->assertNotNull($journal2, 'Journal RET-2 harus dibuat');

        // Verify batch stock after both returns (10 - 3 - 2 = 5)
        $batch->refresh();
        $this->assertEquals($batchQtyBefore - 5, (float) $batch->quantity_remaining,
            'Both returns should have deducted stock: 3 + 2 = 5');
    }

    public function test_return_without_pajak_nominal(): void
    {
        $this->actingAs($this->user);

        $data = $this->createReceivingWithStock(10, 50000, 0); // No PPN
        $receiving = $data['receiving'];
        $batch = $data['batch'];

        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'items' => [
                [
                    'stock_batch_id' => $batch->id,
                    'quantity' => 2,
                    'reason' => 'Bagus',
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $return = GoodsReturn::first();
        $journal = JournalEntry::where('reference_type', GoodsReturn::class)
            ->where('reference_id', $return->id)
            ->first();

        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        // PPN line should be null
        $ppn = $this->lineFor($journal, '1-1410');
        $this->assertNull($ppn, 'Tidak boleh ada baris PPN bila bon tidak kena PPN');

        // Only 2 lines: 1-2010 (Cr) and 2-1101 (Dr)
        $this->assertEquals(2, $journal->lines()->count());
    }

    public function test_return_item_count_symmetry(): void
    {
        $this->actingAs($this->user);

        $data = $this->createReceivingWithStock(10, 50000);
        $receiving = $data['receiving'];
        $batch = $data['batch'];

        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'items' => [
                [
                    'stock_batch_id' => $batch->id,
                    'quantity' => 5,
                    'reason' => 'Gagal kualitas',
                ],
            ],
        ]);

        $response->assertStatus(200);

        $return = GoodsReturn::first();
        $this->assertEquals(1, $return->items()->count());
        $this->assertEquals(5, (float) $return->items()->first()->quantity);
    }

    public function test_return_multiple_items(): void
    {
        $this->actingAs($this->user);

        // Create second product
        $product2 = Product::create([
            'sku' => 'SKU-002',
            'name' => 'Ban',
            'category_id' => Category::create(['name' => 'Ban'])->id,
            'brand_id' => Brand::create(['name' => 'Shumile'])->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 300000,
        ]);

        // Create receiving with two items
        $receiving = GoodsReceiving::create([
            'receipt_number' => 'REC-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
            'notes' => '',
        ]);

        $batch1 = StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now(),
            'batch_code' => 'BCH-001-GA-' . now()->format('Ymd'),
        ]);

        $batch2 = StockBatch::create([
            'product_id' => $product2->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => 300000,
            'unit_cost' => 300000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $this->pcs->id,
            'received_at' => now(),
            'batch_code' => 'BCH-002-GA-' . now()->format('Ymd'),
        ]);

        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'items' => [
                [
                    'stock_batch_id' => $batch1->id,
                    'quantity' => 2,
                    'reason' => 'Rusak',
                ],
                [
                    'stock_batch_id' => $batch2->id,
                    'quantity' => 1,
                    'reason' => 'Gagal kualitas',
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $return = GoodsReturn::first();
        $this->assertEquals(2, $return->items()->count());

        $batch1->refresh();
        $batch2->refresh();
        $this->assertEquals(8, (float) $batch1->quantity_remaining);
        $this->assertEquals(4, (float) $batch2->quantity_remaining);
    }

    public function test_return_validates_receiving_id(): void
    {
        $this->actingAs($this->user);

        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => 99999, // non-existent
            'items' => [
                [
                    'stock_batch_id' => 1,
                    'quantity' => 1,
                ],
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['receiving_id']);
    }

    public function test_return_validates_stock_batch_ownership(): void
    {
        $this->actingAs($this->user);

        $data = $this->createReceivingWithStock(10, 50000);
        $receiving = $data['receiving'];
        $batch = $data['batch'];

        // Create another receiving with different batch (same product)
        $data2 = $this->createReceivingWithStock(5, 30000);
        $receiving2 = $data2['receiving'];
        $batch2 = $data2['batch'];

        $response = $this->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id, // First receiving
            'items' => [
                [
                    'stock_batch_id' => $batch2->id, // But batch belongs to second receiving
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonFragment([
            'message' => "Batch #{$batch2->id} tidak ada di bon penerimaan ini.",
        ]);
    }
}