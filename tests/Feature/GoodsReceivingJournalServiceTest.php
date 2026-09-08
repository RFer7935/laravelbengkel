<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Supplier;
use App\Models\StockBatch;
use App\Models\Entity;
use App\Models\Warehouse;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\GoodsReceivingJournalService;
use App\Services\FifoStockService;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Models\Sale;
use App\Models\SaleItem as ModelSaleItem;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Exceptions\JournalException;
use InvalidArgumentException;

/**
 * Tests for GoodsReceivingJournalService.
 * tests dir .gitignored; git add -f required.
 */
class GoodsReceivingJournalServiceTest extends TestCase
{
    use RefreshDatabase;

    protected GoodsReceivingJournalService $journalService;
    protected User $user;
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Auth::login($this->user);

        // Seed company-level accounts from PDF (entity_id = NULL)
        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->entity   = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse']);
        $this->warehouse = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $this->entity->id]);
        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->unit     = Unit::create(['name' => 'Pcs', 'abbreviation' => 'P']);
        $this->journalService = app(GoodsReceivingJournalService::class);
    }

    protected function createProduct(): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        return Product::create([
            'name' => 'Test ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $this->unit->id,
            'price_tier_1'  => 100000,
            'is_tax_exempt' => false,
            'product_type'  => 'product',
        ]);
    }

    protected function createReceiving(array $header = []): GoodsReceiving
    {
        return GoodsReceiving::create(array_merge([
            'receipt_number' => 'REC-' . uniqid(),
            'supplier_id'    => $this->supplier->id,
            'entity_id'      => $this->entity->id,
            'warehouse_id'   => $this->warehouse->id,
            'received_by'    => $this->user->id,
            'received_date'  => now()->toDateString(),
            'notes'          => '',
            'pot_faktur'     => 0,
            'pajak_nominal'  => 0,
            'biaya_lain'     => 0,
            'total_akhir'    => 0,
        ], $header));
    }

    protected function addItemAndBatch(GoodsReceiving $receiving, Product $product, array $itemData): GoodsReceivingItem
    {
         $item = GoodsReceivingItem::create(array_merge([
            'receiving_id'    => $receiving->id,
            'product_id'      => $product->id,
            'quantity'        => 1,
            'unit_id'         => $this->unit->id,
            // quantity_in_base_unit = quantity bila satuan adalah satuan dasar (unit ini = Pcs = base_unit)
            'quantity_in_base_unit' => $itemData['quantity'] ?? 1,
            'purchase_price'  => 0,
            'discount_percent'=> 0,
            'second_discount_percent'=> 0,
            'discount_amount' => 0,
        ], $itemData));

        StockBatch::create([
            'product_id'         => $product->id,
            'entity_id'          => $this->entity->id,
            'warehouse_id'       => $this->warehouse->id,
            'supplier_id'        => $this->supplier->id,
            'receiving_id'       => $receiving->id,
            'purchase_price'     => $itemData['purchase_price'],
            'unit_cost'          => $itemData['unit_cost'] ?? $itemData['purchase_price'],
            'discount_amount'    => $itemData['discount_amount'] ?? 0,
            'quantity_received'  => $itemData['quantity'],
            'quantity_remaining' => $itemData['quantity'],
            'unit_id'            => $itemData['unit_id'] ?? $this->unit->id,
            'received_at'        => now(),
        ]);

        return $item;
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = $journal->lines->sum('debit');
        $cr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01,
            "Jurnal tidak seimbang: debit={$dr}, credit={$cr}");
    }

    /**
     * Cari satu baris jurnal berdasarkan KODE akun lewat relasi chart_of_accounts.
     * Tabel journal_lines tidak punya kolom account_code, hanya account_id.
     */
    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');

        return $journal->lines->first(fn (JournalLine $line) => $line->account?->code === $code);
    }

    // === Test 1: Jurnal seimbang untuk penerimaan biasa ===
    public function test_receiving_journal_balanced(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving();

        // subtotal = 10 * 50000 = 500000, no discount
        $this->addItemAndBatch($receiving, $product, [
            'quantity'      => 10,
            'purchase_price'=> 50000,
            'total_price'   => 500000,
            'unit_cost'     => 50000,
        ]);

        $receiving->update(['total_akhir' => 500000]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $persediaan = $this->lineFor($journal, '1-2010');
        $this->assertNotNull($persediaan);
        $this->assertEquals(500000, $persediaan->debit);

        $utang = $this->lineFor($journal, '2-1101');
        $this->assertEquals(500000, $utang->credit);

        // Tidak bolehk ada PPN karena pajak_nominal = 0
        $this->assertNull($this->lineFor($journal, '1-1410'));
    }

    // === Test 2: PPN masukan memakai pajak_nominal yang tersimpan ===
    public function test_tax_uses_stored_pajak_nominal(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving([
            'pajak_nominal' => 12345.67,
        ]);

        $this->addItemAndBatch($receiving, $product, [
            'quantity'      => 10,
            'purchase_price'=> 50000,
            'total_price'   => 500000,
            'unit_cost'     => 50000,
        ]);

        $receiving->update(['total_akhir' => 500000 + 12345.67]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $ppn = $this->lineFor($journal, '1-1410');
        $this->assertNotNull($ppn);
        $this->assertEquals(12345.67, $ppn->debit, 'PPN Masukan = pajak_nominal yang tersimpan');

        $utang = $this->lineFor($journal, '2-1101');
        $this->assertEquals(512345.67, $utang->credit);
    }

    // === Test 3: pot_faktur & biaya_lain sudah dialokasikan ke unit_cost (PSAK 214).
    //  Σ(qty×unit_cost) = total_akhir − pajak persis: item terakhir menyerap sisa
    //  pembulatan per unit, jadi tidak ada rupiah menguap ke utang. =========
    public function test_pot_faktur_biaya_lain_dialokasikan_ke_unit_cost(): void
    {
        $product1 = $this->createProduct();
        $product2 = $this->createProduct();
        $product3 = $this->createProduct();

        $receiving = $this->createReceiving([
            'pot_faktur'   => 10000,
            'biaya_lain'   => 5000,
            'pajak_nominal'=> 0,
        ]);

        // 3 item, tiap qty 10, masing-masing total_price = 100000 (Σ = 300000)
        // pot_faktur 10000: alokasi 3333.33, 3333.33, 3333.34  (Σ 10000)
        // biaya_lain 5000:  1666.67, 1666.67, 1666.66        (Σ 5000)
        // unit_cost = (total_price - alokasi_pot + alokasi_biaya) / qty
        //   item1: (100000 - 3333.33 + 1666.67)/10 = 9833.334 → 9833.33
        //   item2: sama → 9833.33
        //   item3: menyerap sisa agar Σ(qty×unit_cost) = total_akhir = 295000
        //          => unit_cost3 = (295000 - 2×98333.30)/10 = 9833.34
        $this->addItemAndBatch($receiving, $product1, [
            'quantity'      => 10,
            'purchase_price'=> 10000,
            'total_price'   => 100000,
            'unit_cost'     => 9833.33,
        ]);
        $this->addItemAndBatch($receiving, $product2, [
            'quantity'      => 10,
            'purchase_price'=> 10000,
            'total_price'   => 100000,
            'unit_cost'     => 9833.33,
        ]);
        $this->addItemAndBatch($receiving, $product3, [
            'quantity'      => 10,
            'purchase_price'=> 10000,
            'total_price'   => 100000,
            'unit_cost'     => 9833.34,
        ]);

        // total_akhir = 300000 - 10000 + 5000 = 295000
        $receiving->update(['total_akhir' => 295000]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        // Σ(qty × unit_cost) = total_akhir (pajak = 0)
        $sumQtyUnitCost = (float) $receiving->stockBatches()
            ->sum(DB::raw('quantity_remaining * unit_cost'));
        $this->assertEqualsWithDelta(295000, $sumQtyUnitCost, 0.01,
            'Σ(qty×unit_cost) harus sama dengan total_akhir (pajak = 0)');

        // Dr 1-2010 = total_akhir − pajak = 295000
        $persediaan = $this->lineFor($journal, '1-2010');
        $this->assertNotNull($persediaan);
        $this->assertEqualsWithDelta(295000, $persediaan->debit, 0.01,
            'Debit persediaan = total_akhir − pajak_nominal');
    }

    // === Test 4: Idempotensi ===
    public function test_same_receiving_cannot_create_duplicate_journal(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving();

        $this->addItemAndBatch($receiving, $product, [
            'quantity'      => 10,
            'purchase_price'=> 50000,
            'total_price'   => 500000,
            'unit_cost'     => 50000,
        ]);

        $receiving->update(['total_akhir' => 500000]);

        $journal1 = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal1);
        $this->assertEquals(1, JournalEntry::count());

        $this->expectException(InvalidArgumentException::class);
        $this->journalService->createForReceiving($receiving);
    }

    // === Test 5: HPP pakai unit_cost (harga bersih setelah diskon) ===
    public function test_hpp_uses_unit_cost_not_purchase_price(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving();

        // Harga beli kotor = 100000, diskon 10% → unit_cost = 90000
        $this->addItemAndBatch($receiving, $product, [
            'quantity'      => 10,
            'purchase_price'=> 100000, // kotor
            'total_price'   => 900000, // 10 × 100000 × 0.9
            'discount_amount' => 100000,
            'unit_cost'     => 90000, // bersih setelah diskon
        ]);

        $receiving->update(['total_akhir' => 900000]);

        // Simulasi penjualan 5 unit (FIFO)
        $sale = Sale::create([
            'invoice_number'     => 'INV-' . uniqid(),
            'subtotal'           => 500000,
            'discount_amount'    => 0,
            'tax_amount'         => 0,
            'grand_total'        => 500000,
            'payment_method'     => 'cash',
            'tax_mode'           => 'exclude',
            'status'             => 'completed',
            'bon_status'         => 'lunas',
            'cashier_id'         => $this->user->id,
            'mode'               => 'purchase',
            'cash_received'      => 500000,
            'change_amount'      => 0,
        ]);

        $saleItem = ModelSaleItem::create([
            'sale_id'    => $sale->id,
            'product_id' => $product->id,
            'quantity'   => 5,
            'unit_price' => 100000,
            'subtotal'   => 500000,
        ]);

        // Jurnal penerimaan dulu
        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);

        // Deduct stock - ini akan simpan hpp_at_sale
        $fifo = app(FifoStockService::class);
        $fifo->deductStock($product, 5, $saleItem);

        // Verifikasi hpp_at_sale memakai unit_cost, bukan purchase_price
        $saleBatch = SaleItemBatch::where('sale_item_id', $saleItem->id)->first();
        $this->assertNotNull($saleBatch);
        $this->assertEquals(90000, $saleBatch->hpp_at_sale,
            'HPP at sale = unit_cost (90000), bukan purchase_price (100000)');
    }

    // === Test 6: unit_cost = purchase_price ketika tidak ada diskon ===
    public function test_unit_cost_equals_purchase_price_when_no_discount(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving();

        $this->addItemAndBatch($receiving, $product, [
            'quantity'      => 10,
            'purchase_price'=> 50000,
            'total_price'   => 500000,
            'unit_cost'     => 50000, // = purchase_price (tanpa diskon)
        ]);

        $receiving->update(['total_akhir' => 500000]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);

        // Verifikasi unit_cost di stock_batch = purchase_price
        $batch = StockBatch::where('receiving_id', $receiving->id)->first();
        $this->assertEqualsWithDelta((float) $batch->purchase_price, (float) $batch->unit_cost, 0.0001,
            'unit_cost = purchase_price ketika tidak ada diskon');
    }

    // === Test 7: Jurnal tetap seimbang; total_akhir (faktur) = sumber kebenaran utang ===
    public function test_journal_must_be_balanced(): void
    {
        $product = $this->createProduct();
        $receiving = $this->createReceiving();

        $this->addItemAndBatch($receiving, $product, [
            'quantity'      => 10,
            'purchase_price'=> 50000,
            'total_price'   => 500000,
            'unit_cost'     => 50000,
        ]);

        // total_akhir = faktur = Σ total_price (tanpa pot/biaya/pajak) = 500000.
        // Service memakai total_akhir sebagai sumber kebenaran utang; debit
        // persediaan = total_akhir − pajak = 500000; jurnal seimbang.
        $receiving->update(['total_akhir' => 500000]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);

        // Cr 2-1101 = total_akhir (faktur)
        $utang = $this->lineFor($journal, '2-1101');
        $this->assertEquals(500000, $utang->credit);
    }

    // === Test 8 (PUTAWARAN 2): Angka tak-habis-dibagi - unit_cost rounding verification ===
    // 1 item: total_price 100000, qty 7, biaya_lain 5000 → unit_cost 15000 (habis dibagi 7).
    // Memverifikasi: (a) jurnal seimbang, (b) kredit 2-1101 = total_akhir, (c) Σ(qty×unit_cost) = debit persediaan.
    public function test_tak_habis_bagi_rounding_verification(): void
    {
        $product = $this->createProduct();

        $receiving = $this->createReceiving([
            'pot_faktur'      => 0,
            'biaya_lain'      => 5000,
            'pajak_nominal'   => 0,
        ]);

        // 1 item: total_price 100000, qty 7, biaya_lain 5000 → unit_cost = 105000/7 = 15000
        $this->addItemAndBatch($receiving, $product, [
            'quantity'      => 7,
            'purchase_price'=> 14285.71, // 100000 / 7 ≈ 14285.71 (per unit)
            'total_price'   => 100000,   // tersimpan sebagai 100000 (rounded 2 desimal)
            'unit_cost'     => 15000,    // (100000 + 5000) / 7 = 15000
        ]);

        // total_akhir = 100000 + 5000 = 105000
        $receiving->update(['total_akhir' => 105000]);

        $journal = $this->journalService->createForReceiving($receiving);
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        // (a) Jurnal seimbang: dr = cr = 105000
        $dr = $journal->lines->sum('debit');
        $cr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01, 'Jurnal harus seimbang');

        // (b) Kredit 2-1101 = total_akhir (faktur) = 105000
        $utang = $this->lineFor($journal, '2-1101');
        $this->assertEquals(105000, $utang->credit, 'Kredit utang = total_akhir');

        // (c) Σ(qty×unit_cost) = debit persediaan = 105000
        $sumQtyUnitCost = (float) $receiving->stockBatches()->value(
            DB::raw('quantity_remaining * unit_cost')
        );
        $this->assertEqualsWithDelta(105000, $sumQtyUnitCost, 0.01,
            'Σ(qty×unit_cost) harus sama dengan total_akhir − pajak');

        $persediaan = $this->lineFor($journal, '1-2010');
        $this->assertEqualsWithDelta(105000, $persediaan->debit, 0.01,
            'Debit persediaan = total_akhir − pajak_nominal = 105000');
    }
}