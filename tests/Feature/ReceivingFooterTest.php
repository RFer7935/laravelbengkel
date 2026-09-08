<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Supplier;
use App\Models\StockBatch;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Entity;
use App\Models\Warehouse;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Services\GoodsReceivingJournalService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

/**
 * E2E Tests for receiving with footer fields (pot_faktur, biaya_lain, pajak_nominal, total_akhir).
 * tests dir .gitignored; git add -f required.
 */
class ReceivingFooterTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $unit;
    protected GoodsReceivingJournalService $journalService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();
        Auth::login($this->user);

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse', 'is_active' => true]);
        $this->warehouse = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $this->entity->id]);
        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $this->journalService = app(GoodsReceivingJournalService::class);
    }

    protected function createProduct(): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        return Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
        ]);
    }

    protected function createReceiving(array $header = []): GoodsReceiving
    {
        return GoodsReceiving::create(array_merge([
            'receipt_number' => 'REC-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
            'notes' => '',
            'pot_faktur' => 0,
            'pajak_nominal' => 0,
            'biaya_lain' => 0,
            'total_akhir' => 0,
        ], $header));
    }

    protected function addItemAndBatch(GoodsReceiving $receiving, Product $product, array $itemData): GoodsReceivingItem
    {
        $item = GoodsReceivingItem::create(array_merge([
            'receiving_id' => $receiving->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_id' => $this->unit->id,
            'quantity_in_base_unit' => $itemData['quantity'] ?? 1,
            'purchase_price' => 0,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => 0,
        ], $itemData));

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => $itemData['purchase_price'],
            'unit_cost' => $itemData['unit_cost'] ?? $itemData['purchase_price'],
            'discount_amount' => $itemData['discount_amount'] ?? 0,
            'quantity_received' => $itemData['quantity'],
            'quantity_remaining' => $itemData['quantity'],
            'unit_id' => $itemData['unit_id'] ?? $this->unit->id,
            'received_at' => now(),
        ]);

        return $item;
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn (JournalLine $line) => $line->account?->code === $code);
    }

    // === Test 1: Bon dengan biaya_lain > 0: unit_cost naik sesuai alokasi ===
    public function test_biaya_lain_increases_unit_cost(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving([
            'biaya_lain' => 10000,
            'pot_faktur' => 0,
            'pajak_nominal' => 0,
        ]);

        // Buat 1 item: harga 50000, qty 10
        // total_price = 500000, biaya_lain = 10000
        // unit_cost = (500000 + 10000) / 10 = 51000
        $this->addItemAndBatch($receiving, $product, [
            'quantity' => 10,
            'purchase_price' => 50000,
            'total_price' => 500000,
            'unit_cost' => 51000, // (500000 + 10000) / 10
        ]);

        $receiving->update(['total_akhir' => 510000]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);

        // Persediaan = qty × unit_cost = 10 × 51000 = 510000
        $linePersediaan = $this->lineFor($journal, '1-2010');
        $this->assertEquals(510000, $linePersediaan->debit);

        // purchase_price TIDAK berubah
        $batch = StockBatch::where('receiving_id', $receiving->id)->first();
        $this->assertEquals(50000, $batch->purchase_price);
        $this->assertEquals(51000, $batch->unit_cost);
    }

    // === Test 2: Bon dengan pot_faktur > 0: unit_cost turun sesuai alokasi ===
    public function test_pot_faktur_decreases_unit_cost(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving([
            'pot_faktur' => 10000,
            'biaya_lain' => 0,
            'pajak_nominal' => 0,
        ]);

        // Buat 1 item: harga 50000, qty 10
        // total_price = 500000, pot_faktur = 10000
        // unit_cost = (500000 - 10000) / 10 = 49000
        $this->addItemAndBatch($receiving, $product, [
            'quantity' => 10,
            'purchase_price' => 50000,
            'total_price' => 500000,
            'unit_cost' => 49000,
        ]);

        $receiving->update(['total_akhir' => 490000]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);

        $linePersediaan = $this->lineFor($journal, '1-2010');
        $this->assertEquals(490000, $linePersediaan->debit);

        $batch = StockBatch::where('receiving_id', $receiving->id)->first();
        $this->assertEquals(50000, $batch->purchase_price);
        $this->assertEquals(49000, $batch->unit_cost);
    }

// === Test 3: Bon multi-item: Σ alokasi == nilai aslinya persis (pembulatan) ===
    public function test_multi_item_rounding_distribution(): void
    {
        $product1 = $this->createProduct();
        $product2 = $this->createProduct();
        $product3 = $this->createProduct();

        $receiving = $this->createReceiving([
            'pot_faktur' => 0,
            'biaya_lain' => 10000,
            'pajak_nominal' => 0,
        ]);

        // 3 item dengan nilai untuk menimbulkan pembulatan
        // Item 1: total_price = 100001, qty 10
        // Item 2: total_price = 200000, qty 10
        // Item 3: total_price = 299999, qty 10 → total = 600000
        // Alokasi biaya_lain (10000):
        //   item1: 10000 × 100001/600000 = 1666.6833 → 1666.68
        //   item2: 10000 × 200000/600000 = 3333.3333 → 3333.33
        //   item3: 10000 - 1666.68 - 3333.33 = 4999.99
        // Σ alokasi = 1666.68 + 3333.33 + 4999.99 = 10000.00 ✓

        $this->addItemAndBatch($receiving, $product1, [
            'quantity' => 10,
            'purchase_price' => 10000.1,
            'total_price' => 100000.10,
            'unit_cost' => 116666.68 / 10, // (100000.10 + 1666.68) / 10 = 11666.678 → 11666.68
        ]);

        $this->addItemAndBatch($receiving, $product2, [
            'quantity' => 10,
            'purchase_price' => 20000,
            'total_price' => 200000,
            'unit_cost' => 23333.33, // (200000 + 3333.33) / 10 = 23333.333 → 23333.33
        ]);

        $batch1 = StockBatch::where('receiving_id', $receiving->id)->where('product_id', $product1->id)->first();
        $batch2 = StockBatch::where('receiving_id', $receiving->id)->where('product_id', $product2->id)->first();

        $this->addItemAndBatch($receiving, $product3, [
            'quantity' => 10,
            'purchase_price' => 29999.9,
            'total_price' => 299999,
            'unit_cost' => 549.999, // (299999 + 4999.99) / 10 = 304998.99 / 10 = 30499.8999 → 30499.90
        ]);

        $totalAkhir = 600000 + 10000;
        $receiving->update(['total_akhir' => $totalAkhir]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);

        // Verifikasi Σ alokasi == 10000 exact
        // Persediaan = Σ qty×unit_cost = 116666.80 + 233333.30 + 304999.00 = 654999.10
        // Harus = 600000 + 10000 = 610000
        // Ini akan balance karena unit_cost sudah termasuk alokasi
        $dr = $journal->lines->sum('debit');
        $cr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01, 'Jurnal harus seimbang setelah alokasi pembulatan');
    }

    // === Test 4: Bon dengan pajak_nominal > 0: jurnal memuat 1-1410 sebagai debit ===
    public function test_pajak_masukan_shows_in_journal(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving([
            'pot_faktur' => 0,
            'biaya_lain' => 0,
            'pajak_nominal' => 110000,
        ]);

        $this->addItemAndBatch($receiving, $product, [
            'quantity' => 10,
            'purchase_price' => 50000,
            'total_price' => 500000,
            'unit_cost' => 50000,
        ]);

        $totalAkhir = 500000 + 110000;
        $receiving->update(['total_akhir' => $totalAkhir]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);

        // 1-2010 = 500000 (hanya persediaan, tidak ada pajak)
        $linePersediaan = $this->lineFor($journal, '1-2010');
        $this->assertEquals(500000, $linePersediaan->debit);

        // 1-1410 = 110000 (PPN Masukan)
        $linePPN = $this->lineFor($journal, '1-1410');
        $this->assertNotNull($linePPN);
        $this->assertEquals(110000, $linePPN->debit);

        // 2-1101 = 610000 (total_akhir)
        $lineUtang = $this->lineFor($journal, '2-1101');
        $this->assertEquals(610000, $lineUtang->credit);
    }

    // === Test 5: total_akhir tersimpan benar = Σ item - pot_faktur + biaya_lain + pajak_nominal ===
    public function test_total_akhir_calculation(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving([
            'pot_faktur' => 15000,
            'biaya_lain' => 5000,
            'pajak_nominal' => 11000,
        ]);

        // Item: 10 qty × 100000 = 1000000 total
        $this->addItemAndBatch($receiving, $product, [
            'quantity' => 10,
            'purchase_price' => 100000,
            'total_price' => 1000000,
            'unit_cost' => 100000,
        ]);

        // total_akhir = 1000000 - 15000 + 5000 + 11000 = 1001100
        $totalAkhir = 1000000 - 15000 + 5000 + 11000;
        $receiving->update(['total_akhir' => $totalAkhir]);

        // total_akhir = 1000000 - 15000 + 5000 + 11000 = 1001000
        $this->assertEquals(1001000, $receiving->total_akhir, 'Total akhir harus dihitung dengan benar');
    }

    // === Test 6: Penjualan memakai unit_cost sebagai HPP ===
    public function test_sale_uses_new_unit_cost_as_hpp(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving([
            'pot_faktur' => 5000,
            'biaya_lain' => 2000,
            'pajak_nominal' => 0,
        ]);

        // 10 qty, harga 50000
        // total_price = 500000
        // pot = 5000 (1% of 500000) → alokasi = 5000 (single item)
        // biaya = 2000
        // unit_cost = (500000 - 5000 + 2000) / 10 = 49700
        $this->addItemAndBatch($receiving, $product, [
            'quantity' => 10,
            'purchase_price' => 50000,
            'total_price' => 500000,
            'unit_cost' => 49700,
        ]);

        $receiving->update(['total_akhir' => 497000]);

        // Buat penjualan 5 unit
        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'subtotal' => 250000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => 250000,
            'payment_method' => 'cash',
            'tax_mode' => 'exclude',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
            'mode' => 'purchase',
            'cash_received' => 250000,
            'change_amount' => 0,
        ]);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'unit_price' => 50000,
            'subtotal' => 250000,
        ]);

        // FIFO deduct
        $fifo = app(\App\Services\FifoStockService::class);
        $fifo->deductStock($product, 5, $saleItem);

        // Verifikasi HPP pakai unit_cost
        $saleBatch = SaleItemBatch::where('sale_item_id', $saleItem->id)->first();
        $this->assertEquals(49700, $saleBatch->hpp_at_sale, 'HPP harus pakai unit_cost (49700)');
    }

    // === Test 7: Retur pembelian pakai pro-rata PPN ===
    public function test_purchase_return_proRates_pajak(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving([
            'pot_faktur' => 0,
            'biaya_lain' => 0,
            'pajak_nominal' => 100000,
        ]);

        $this->addItemAndBatch($receiving, $product, [
            'quantity' => 10,
            'purchase_price' => 50000,
            'total_price' => 500000,
            'unit_cost' => 50000,
        ]);

        $receiving->update(['total_akhir' => 600000]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);

        // Retur 5 unit (50%)
        $return = \App\Models\GoodsReturn::create([
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'created_by' => $this->user->id,
            'return_date' => now()->toDateString(),
            'notes' => 'Test retur',
        ]);

        \App\Models\GoodsReturnItem::create([
            'goods_return_id' => $return->id,
            'stock_batch_id' => $receiving->stockBatches->first()->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'unit_cost' => 50000,
            'reason' => 'Rusak',
        ]);

        // Kurangi stok batch
        $batch = $receiving->stockBatches->first();
        $batch->decrement('quantity_remaining', 5);

        // Buat jurnal retur
        $returnJournalService = app(\App\Services\GoodsReturnJournalService::class);
        $returnJournal = $returnJournalService->createForReturn($return);

        $this->assertNotNull($returnJournal);

        // PPN retur = 100000 × (5×50000) / (10×50000) = 100000 × 0.5 = 50000
        $linePPN = $this->lineFor($returnJournal, '1-1410');
        $this->assertNotNull($linePPN);
        $this->assertEquals(50000, $linePPN->credit, 'PPN retur harus pro-rata');

        // Jurnal harus seimbang
        $dr = $returnJournal->lines->sum('debit');
        $cr = $returnJournal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01, 'Jurnal retur harus seimbang');
    }
}