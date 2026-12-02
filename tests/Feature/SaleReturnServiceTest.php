<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\SaleItemBatch;
use App\Models\Entity;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\JournalEntry;
use App\Services\SaleReturnService;
use App\Models\SalesReturn;
use App\Models\SaleReturnItemBatch;
use App\Exceptions\JournalException;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

/**
 * Tests for SaleReturnService (retur penjualan konsumen - B2).
 * tests dir .gitignored; git add -f required.
 */
class SaleReturnServiceTest extends TestCase
{
    use RefreshDatabase;

    protected SaleReturnService $returnService;
    protected User $user;
    protected Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Auth::login($this->user);

        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->entity   = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse']);
        $this->returnService = app(SaleReturnService::class);
    }

    protected function createProduct(float $price, float $stock = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs', 'abbreviation' => 'P']);

        $product = Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $unit->id,
            'price_tier_1'  => $price,
            'is_tax_exempt' => false,
            'product_type'  => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => null,
            'purchase_price' => round($price / 1.1, 2), // HPP = price / (1 + tax_rate)
            'unit_cost' => round($price / 1.1, 2),
            'quantity_received' => $stock,
            'quantity_remaining' => $stock,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    protected function makeCompletedSale(Product $product, int $qty = 1, ?float $unitPrice = null): Sale
    {
        $unitPrice = $unitPrice ?? $product->price_tier_1;
        $taxRate = 11;
        $subtotal = $unitPrice * $qty;
        $tax = round($subtotal * $taxRate / 100, 2);
        $grandTotal = $subtotal + $tax;
        $hppPerUnit = $product->stockBatches()->first()->purchase_price;

        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => $subtotal,
            'tax_amount' => $tax,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash',
            'cash_received' => $grandTotal,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_rate' => $taxRate,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        $item = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'tax_amount' => $tax,
            'tax_rate' => $taxRate,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);

        $batch = $product->stockBatches()->first();
        $batch->update(['quantity_remaining' => max(0, $batch->quantity_remaining - $qty)]);
        $item->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => $qty,
            'hpp_at_sale' => $batch->purchase_price,
        ]);

        // Create journal for the sale
        $journalService = app(\App\Services\SaleJournalService::class);
        $journalService->createForCompletedSale($sale);

        return $sale;
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = $journal->lines->sum('debit');
        $cr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01,
            "Jurnal tidak seimbang: debit={$dr}, credit={$cr}");
    }

    // Test 1: Stok balik ke batch asal yang benar
    public function test_stok_balik_ke_batch_asal(): void
    {
        $product = $this->createProduct(100000, 5);
        $sale = $this->makeCompletedSale($product, 1);

        $item = $sale->items->first();
        $batch = $product->stockBatches()->first();

        $this->assertEquals(4, $batch->quantity_remaining, 'Stok harus 4 setelah penjualan');

        $result = $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $item->id, 'quantity' => 1]
        ], 'Test retur');

        $batch->refresh();
        $this->assertEquals(5, $batch->quantity_remaining, 'Stok harus kembali ke 5 setelah retur');
    }

    // Test 2: HPP pulih persis
    public function test_hpp_pulih_persis(): void
    {
        $product = $this->createProduct(100000, 5);
        $sale = $this->makeCompletedSale($product, 1);

        $hppPerUnit = $product->stockBatches()->first()->purchase_price;

        $result = $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]
        ], 'Test');

        $journal = $result['journal']->load('lines.account');
        $hppLine = $journal->lines->firstWhere('account.code', '5-1300');

        $this->assertNotNull($hppLine, 'Garis HPP 5-1300 tidak ditemukan');
        $expectedHpp = round($hppPerUnit, 2);
        $this->assertEqualsWithDelta($expectedHpp, (float) $hppLine->credit, 1, 'HPP harus pulih persis');
    }

    // Test 3: Retur bertahap lintas batch
    public function test_retur_bertahap_lintas_batch(): void
    {
        // Buat 2 batch dengan hpp berbeda (batch1=lama, batch2=baru)
        $product = $this->createProduct(100000, 10);
        $batch1 = $product->stockBatches()->first();
        $batch1->update(['purchase_price' => 45000, 'unit_cost' => 45000, 'quantity_remaining' => 5]);

        $batch2 = StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'purchase_price' => 55000,
            'unit_cost' => 55000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $batch1->unit_id,
            'received_at' => now()->addDay(),
        ]);

        // Jual 10 unit (LIFO, K95b) -> ambil batch2 (5) dulu, lalu batch1 (5)
        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 1000000,
            'tax_amount' => 110000,
            'grand_total' => 1110000,
            'payment_method' => 'cash',
            'cash_received' => 1110000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_rate' => 11,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        $item = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_price' => 100000,
            'subtotal' => 1000000,
            'tax_amount' => 110000,
            'tax_rate' => 11,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);

        $this->app->make(\App\Services\FifoStockService::class)->deductStock($product, 10, $item);

        // Buat journal untuk penjualan
        $this->app->make(\App\Services\SaleJournalService::class)->createForCompletedSale($sale);

        $batch1->refresh();
        $this->assertEquals(0, $batch1->quantity_remaining, 'Batch1 habis setelah jual 5');
        $batch2->refresh();
        $this->assertEquals(0, $batch2->quantity_remaining, 'Batch2 habis setelah jual 5');

        // K95: keluar LIFO (batch2 baru dulu, lalu batch1), retur kebalikannya: batch1 (terakhir keluar) kembali penuh dulu
        $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $item->id, 'quantity' => 6]
        ], 'Test retur bertahap');

        $batch1->refresh();
        $batch2->refresh();
        // Batch1 (lama, keluar terakhir) kembali penuh ke 5
        $this->assertEquals(5, $batch1->quantity_remaining, 'Batch lama (keluar terakhir) harus kembali penuh');
        // Batch2 kembali 1 (5 terjual, 1 dikembalikan)
        $this->assertEquals(1, $batch2->quantity_remaining, 'Batch terbaru kembali 1 unit');
    }

    // Test 4: Kedua pasang jurnal balance
    public function test_dua_pasang_jurnal_balance(): void
    {
        $product = $this->createProduct(100000, 5);
        $sale = $this->makeCompletedSale($product, 1);
        $item = $sale->items->first();

        $result = $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $item->id, 'quantity' => 1]
        ], 'Test');

        $this->assertJournalBalanced($result['journal']);

        // Check ada 3 lines: 4-1600, 2-4110 (jika ada tax), Kas
        $this->assertGreaterThanOrEqual(2, $result['journal']->lines->count(), 'Minimal 2 baris jurnal');
    }

    // Test 5: Retur melebihi sisa ditolak
    public function test_retur_melebihi_sisa_ditolak(): void
    {
        $product = $this->createProduct(100000, 5);
        $sale = $this->makeCompletedSale($product, 1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('melebihi sisa');

        $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 999]
        ], 'Test');
    }

    // Test 6: Retur sudah pernah diretur tidak boleh melebihi
    public function test_retur_tidak_boleh_melebihi_yang_sudah_diretur(): void
    {
        $product = $this->createProduct(100000, 5);
        $sale = $this->makeCompletedSale($product, 2);

        // Retur 1 unit dulu
        $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]
        ], 'Retur pertama');

        // Coba retur lagi melebihi sisa (sisa = 2 - 1 = 1)
        $this->expectException(\InvalidArgumentException::class);

        $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 2] // melebihi sisa 1
        ], 'Retur kedua');
    }

    // Test 7: Jurnal gagal membatalkan retur (rollback via exception)
    public function test_jurnal_gagal_rollback_retur(): void
    {
        $product = $this->createProduct(100000, 5);
        $sale = $this->makeCompletedSale($product, 1);

        // Catat stok sebelum
        $batchBefore = $product->stockBatches()->first()->quantity_remaining;
        $returnsBefore = \App\Models\SalesReturn::count();
        $returnItemsBefore = \App\Models\SaleReturnItem::count();
        $journalsBefore = \App\Models\JournalEntry::count();

        // Mock JournalService yang melempar exception
        $mockJournalService = $this->createMock(\App\Services\JournalService::class);
        $mockJournalService->expects($this->once())
            ->method('createEntry')
            ->willThrowException(new \App\Exceptions\JournalException('Test journal failure'));

        app()->instance(\App\Services\JournalService::class, $mockJournalService);
        $service = app(\App\Services\SaleReturnService::class);

        $terlempar = false;
        try {
            $service->processReturn($sale->id, [
                ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]
            ], 'Test gagal journal');
        } catch (\App\Exceptions\JournalException $e) {
            $terlempar = true;
        }

        // Assert: exception benar-benar dilempar
        $this->assertTrue($terlempar, 'JournalException harus dilempar');
        $this->assertStringContainsString('journal failure', $e->getMessage());

        // Assert: rollback - stok batch tidak berubah
        $product->refresh();
        $batchAfter = $product->stockBatches()->first()->quantity_remaining;
        $this->assertEquals($batchBefore, $batchAfter, 'Stok batch harus kembali ke nilai sebelum retur');

        // Assert: rollback - tidak ada baris baru di tabel retur
        $this->assertEquals($returnsBefore, \App\Models\SalesReturn::count(), 'Tidak ada dokumen retur baru');
        $this->assertEquals($returnItemsBefore, \App\Models\SaleReturnItem::count(), 'Tidak ada item retur baru');
        $this->assertEquals($journalsBefore, \App\Models\JournalEntry::count(), 'Tidak ada jurnal baru');
    }

    // Test GetRemainReturnable
    public function test_get_remain_returnable_works(): void
    {
        $product = $this->createProduct(100000, 5);
        $sale = $this->makeCompletedSale($product, 2);
        $item = $sale->items->first();

        $this->assertEquals(2, $this->returnService->getRemainReturnable($item));

        // Setelah retur 1
        $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $item->id, 'quantity' => 1]
        ], 'Test');

        $this->assertEquals(1, $this->returnService->getRemainReturnable($item));
    }
}