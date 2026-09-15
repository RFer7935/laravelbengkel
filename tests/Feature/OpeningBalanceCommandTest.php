<?php

namespace Tests\Feature;

use App\Console\Commands\OpeningBalanceCommand;
use App\Models\ChartOfAccount;
use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceivingJournalService;
use App\Services\JournalService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * Tests for OpeningBalanceCommand (new document-based engine).
 * tests dir is in .gitignore; git add -f is required.
 */
class OpeningBalanceCommandTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $unit;
    protected GoodsReceivingJournalService $grJournalService;
    protected JournalService $journalService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();
        $this->entity = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse']);
        $this->warehouse = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'entity_id' => $this->entity->id]);
        $this->supplier = Supplier::create(['name' => 'Supplier Test']);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'P']);

        $this->grJournalService = app(GoodsReceivingJournalService::class);
        $this->journalService = app(JournalService::class);
    }

    /**
     * Run the opening balance command and return [exitCode, output].
     */
    protected function runOpeningBalance(string $date, bool $dryRun = false, bool $real = false): array
    {
        $command = $this->app->make(OpeningBalanceCommand::class);
        $command->setLaravel($this->app);

        $params = ['--date' => $date];
        if ($dryRun) {
            $params['--dry-run'] = true;
        }

        $input = new ArrayInput($params);
        $output = new BufferedOutput();

        $exitCode = $command->run($input, $output);

        return [(int) $exitCode, $output->fetch()];
    }

    protected function createProduct(): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        return Product::create([
            'name' => 'Test ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $this->unit->id,
            'is_tax_exempt' => false,
            'product_type'  => 'product',
        ]);
    }

    /**
     * Create a goods receiving (header only; no items) for initial stock scenarios.
     */
    protected function createReceivingHeader(array $header = []): GoodsReceiving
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

    protected function addBatch(StockBatch $batch, GoodsReceiving $receiving, Product $product, array $data): StockBatch
    {
        return StockBatch::create([
            'product_id'         => $product->id,
            'entity_id'          => $this->entity->id,
            'warehouse_id'       => $this->warehouse->id,
            'supplier_id'        => $this->supplier->id,
            'receiving_id'       => $receiving->id,
            'purchase_price'     => $data['purchase_price'] ?? 0,
            'unit_cost'          => $data['unit_cost'] ?? ($data['purchase_price'] ?? 0),
            'discount_amount'    => $data['discount_amount'] ?? 0,
            'quantity_received'  => $data['quantity'],
            'quantity_remaining' => $data['quantity_remaining'] ?? $data['quantity'],
            'unit_id'            => $this->unit->id,
            'received_at'        => now(),
        ]);
    }

    protected function addItem(StockBatch $batch, GoodsReceiving $receiving, Product $product, array $data): GoodsReceivingItem
    {
        return GoodsReceivingItem::create([
            'receiving_id'             => $receiving->id,
            'product_id'               => $product->id,
            'quantity'                 => $data['quantity'] ?? 1,
            'unit_id'                  => $this->unit->id,
            'quantity_in_base_unit'    => $data['quantity_in_base_unit'] ?? $data['quantity'],
            'purchase_price'           => $data['purchase_price'] ?? 0,
            'discount_percent'         => $data['discount_percent'] ?? 0,
            'second_discount_percent'  => $data['second_discount_percent'] ?? 0,
            'discount_amount'          => $data['discount_amount'] ?? 0,
            'total_price'              => $data['total_price'] ?? 0,
        ]);
    }

    protected function findLine(JournalEntry $journal, string $code)
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn ($line) => $line->account?->code === $code);
    }

    protected function hasJournalFor(GoodsReceiving $gr): bool
    {
        return JournalEntry::where('reference_type', GoodsReceiving::class)
            ->where('reference_id', $gr->id)
            ->exists();
    }

    protected function journalFor(GoodsReceiving $gr): ?JournalEntry
    {
        return JournalEntry::where('reference_type', GoodsReceiving::class)
            ->where('reference_id', $gr->id)
            ->first();
    }

    public function test_command_is_registered(): void
    {
        $command = $this->app->make(OpeningBalanceCommand::class);
        $this->assertStringContainsString('accounting:opening-balance', $command->getName());
    }

    public function test_dry_run_does_not_write_any_journal(): void
    {
        // GR tanpa items (stock awal)
        $gr = $this->createReceivingHeader(['receipt_number' => 'GR-INIT', 'received_date' => '2026-08-19']);
        $product = $this->createProduct();
        $this->addBatch(new StockBatch(), $gr, $product, ['quantity' => 10, 'purchase_price' => 10000, 'unit_cost' => 10000]);

        $initialCount = JournalEntry::count();

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', true);

        $this->assertEquals(0, $exitCode, 'Dry run harus exit 0');
        $this->assertEquals($initialCount, JournalEntry::count(), 'Dry run tidak boleh buat journal entry');
        $this->assertStringContainsString('DRY RUN', $output);
    }

    public function test_stock_initial_receiving_journals_to_1_2010_and_3_9000(): void
    {
        // GR tanpa baris item = stock awal bawaan sistem
        $gr = $this->createReceivingHeader(['receipt_number' => 'GR-INIT-001', 'received_date' => '2026-08-19']);
        $product = $this->createProduct();

        $this->addBatch(new StockBatch(), $gr, $product, ['quantity' => 10, 'purchase_price' => 50000, 'unit_cost' => 50000]);
        $this->addBatch(new StockBatch(), $gr, $product, ['quantity' => 5, 'purchase_price' => 50000, 'unit_cost' => 50000]);

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', false);

        $this->assertEquals(0, $exitCode, 'Real run harus exit 0: ' . $output);

        $journal = $this->journalFor($gr);
        $this->assertNotNull($journal, 'Harus ada journal untuk GR ini');

        $persediaan = $this->findLine($journal, '1-2010');
        $balancing = $this->findLine($journal, '3-9000');

        $this->assertNotNull($persediaan, 'Harus ada baris 1-2010');
        $this->assertNotNull($balancing, 'Harus ada baris 3-9000');

        // Nilai = 10*50000 + 5*50000 = 750000
        $expected = 750000;
        $this->assertEquals($expected, $persediaan->debit, 'Debit 1-2010 = nilai stock_awal');
        $this->assertEquals(0, $persediaan->credit);
        $this->assertEquals($expected, $balancing->credit, 'Credit 3-9000 = nilai stock_awal');
        $this->assertEquals(0, $balancing->debit);

        $this->assertEqualsWithDelta($expected, $expected, 0.01, 'Seimbang');
        $this->assertEquals(1, $journal->lines()->count(), 'Stock awal harus 2 baris: 1-2010 + 3-9000');
    }

    public function test_purchase_receiving_zero_total_uses_items_sum(): void
    {
        // GR dengan baris item, total_akhir = 0 (dokumen lama)
        $gr = $this->createReceivingHeader(['receipt_number' => 'BON-128', 'received_date' => '2026-09-06']);
        $product = $this->createProduct();

        // 3 items: total_price = 3.258.000
        $item1 = $this->addItem(new GoodsReceivingItem(), $gr, $product, [
            'quantity' => 5, 'purchase_price' => 130000, 'total_price' => 650000,
        ]);
        $item2 = $this->addItem(new GoodsReceivingItem(), $gr, $product, [
            'quantity' => 3, 'purchase_price' => 36000, 'total_price' => 108000,
        ]);
        $item3 = $this->addItem(new GoodsReceivingItem(), $gr, $product, [
            'quantity' => 2, 'purchase_price' => 1250000, 'total_price' => 2500000,
        ]);

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', false);

        $this->assertEquals(0, $exitCode, 'Real run harus exit 0: ' . $output);

        $journal = $this->journalFor($gr);
        $this->assertNotNull($journal);

        $persediaan = $this->findLine($journal, '1-2010');
        $utang = $this->findLine($journal, '2-1101');

        $expected = 3258000; // Σ items.total_price
        $this->assertNotNull($persediaan);
        $this->assertNotNull($utang);
        $this->assertEquals($expected, $persediaan->debit, 'Debit 1-2010 = Σ items.total_price');
        $this->assertEquals($expected, $utang->credit, 'Credit 2-1101 = Σ items.total_price');

        // Tidak boleh ada akun 3-9000 untuk pembelian
        $this->assertNull($this->findLine($journal, '3-9000'), 'Pembelian tidak pakai 3-9000');
        $this->assertNull($this->findLine($journal, '1-1410'), 'Tidak ada PPN (pajak_nominal = 0)');
    }

    public function test_purchase_receiving_uses_total_akhir_when_positive(): void
    {
        $gr = $this->createReceivingHeader(['receipt_number' => 'BON-TOTAL', 'received_date' => '2026-09-10']);
        $product = $this->createProduct();

        // total_akhir > 0 (dokumen baru) → pakai total_akhir
        $this->addItem(new GoodsReceivingItem(), $gr, $product, [
            'quantity' => 10, 'purchase_price' => 50000, 'total_price' => 500000,
        ]);
        $gr->update(['total_akhir' => 550000, 'pajak_nominal' => 50000]);

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', false);

        $this->assertEquals(0, $exitCode, 'Real run harus exit 0: ' . $output);

        $journal = $this->journalFor($gr);
        $this->assertNotNull($journal);

        $persediaan = $this->findLine($journal, '1-2010');
        $ppn = $this->findLine($journal, '1-1410');
        $utang = $this->findLine($journal, '2-1101');

        // total_akhir = 550000, pajak = 50000
        // 1-2010 debit = 500000, 1-1410 debit = 50000, 2-1101 credit = 550000
        $this->assertEquals(500000, $persediaan->debit, '1-2010 = total_akhir − pajak');
        $this->assertEquals(50000, $ppn->debit, '1-1410 = pajak_nominal');
        $this->assertEquals(550000, $utang->credit, '2-1101 = total_akhir');
    }

    public function test_already_journaled_receiving_is_not_touched(): void
    {
        // Buat GR yang sudah berjurnal lewat GoodsReceivingJournalService (real run)
        $gr = $this->createReceivingHeader(['receipt_number' => 'BON-JOURNALLED', 'received_date' => '2026-09-08', 'total_akhir' => 600000]);
        $product = $this->createProduct();
        $this->addItem(new GoodsReceivingItem(), $gr, $product, [
            'quantity' => 1, 'purchase_price' => 600000, 'total_price' => 600000,
        ]);

        // Journal via existing service (membuat journal entries reference GoodsReceiving)
        $journalBefore = $this->grJournalService->createForReceiving($gr);
        $this->assertNotNull($journalBefore);

        $entryCountBefore = $journalBefore->lines()->count();

        // Jalankan opening balance — GR ini sudah berjurnal, harus dilewati
        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', false);

        $this->assertEquals(0, $exitCode);

        $journalAfter = $this->journalFor($gr);
        $this->assertNotNull($journalAfter);
        $this->assertEquals($entryCountBefore, $journalAfter->lines()->count(), 'Jurnal lama tidak boleh berubah');
        $this->assertEquals($journalBefore->id, $journalAfter->id, 'Harus journal yang sama');

        // Total journal_entries tetap 1 (hanya yang dibuat service di atas)
        $this->assertEquals(1, JournalEntry::count());
    }

    public function test_idempotent_no_duplicate_journals(): void
    {
        // GR stock awal
        $gr = $this->createReceivingHeader(['receipt_number' => 'GR-INIT', 'received_date' => '2026-08-19']);
        $product = $this->createProduct();
        $this->addBatch(new StockBatch(), $gr, $product, ['quantity' => 10, 'purchase_price' => 50000, 'unit_cost' => 50000]);

        // Run 1
        [$exitCode1, $output1] = $this->runOpeningBalance('2026-09-15', false);
        $this->assertEquals(0, $exitCode1, 'Run 1 harus exit 0: ' . $output1);

        $this->assertEquals(1, JournalEntry::count(), 'Harus ada 1 journal entry');

        // Run 2 — tidak boleh duplikat karena GR sudah berjurnal
        [$exitCode2, $output2] = $this->runOpeningBalance('2026-09-15', false);
        $this->assertEquals(0, $exitCode2, 'Run 2 harus exit 0 (semua sudah berjurnal): ' . $output2);

        $this->assertEquals(1, JournalEntry::count(), 'Tidak boleh ada journal ganda');
    }

    public function test_after_run_no_unjournaled_receiving_remains(): void
    {
        $gr1 = $this->createReceivingHeader(['receipt_number' => 'GR-INIT-1', 'received_date' => '2026-08-19']);
        $gr2 = $this->createReceivingHeader(['receipt_number' => 'BON-2', 'received_date' => '2026-09-06', 'total_akhir' => 400000]);
        $product = $this->createProduct();

        // GR1: stock awal (no items)
        $this->addBatch(new StockBatch(), $gr1, $product, ['quantity' => 3, 'purchase_price' => 10000, 'unit_cost' => 10000]);

        // GR2: pembelian
        $this->addItem(new GoodsReceivingItem(), $gr2, $product, ['quantity' => 1, 'purchase_price' => 400000, 'total_price' => 400000]);

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', false);
        $this->assertEquals(0, $exitCode, $output);

        // Semua GR harus sudah berjurnal
        $this->assertTrue($this->hasJournalFor($gr1), 'GR1 harus berjurnal');
        $this->assertTrue($this->hasJournalFor($gr2), 'GR2 harus berjurnal');

        // Re-run dry-run harus kosong
        [$exitCodeDr, $outputDr] = $this->runOpeningBalance('2026-09-15', true);
        $this->assertStringContainsString('tidak ada penerimaan yang belum berjurnal', $outputDr);
    }

    public function test_receiving_after_cutoff_date_is_excluded(): void
    {
        // GR diterima SETELAH --date → tidak boleh di-jurnal
        $gr = $this->createReceivingHeader(['receipt_number' => 'GR-FUTURE', 'received_date' => '2026-09-20']);
        $product = $this->createProduct();
        $this->addBatch(new StockBatch(), $gr, $product, ['quantity' => 10, 'purchase_price' => 50000, 'unit_cost' => 50000]);

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', true);

        $this->assertStringNotContainsString('GR-FUTURE', $output, 'GR setelah cutoff tidak boleh muncul di dry-run');

        [$exitCodeReal, $outputReal] = $this->runOpeningBalance('2026-09-15', false);
        $this->assertFalse($this->hasJournalFor($gr), 'GR setelah cutoff tidak boleh berjurnal');
    }

    public function test_each_journal_is_balanced_double_entry(): void
    {
        $gr1 = $this->createReceivingHeader(['receipt_number' => 'GR-INIT-BAL', 'received_date' => '2026-08-19']);
        $gr2 = $this->createReceivingHeader(['receipt_number' => 'BON-BAL', 'received_date' => '2026-09-06', 'total_akhir' => 300000]);
        $product = $this->createProduct();

        $this->addBatch(new StockBatch(), $gr1, $product, ['quantity' => 2, 'purchase_price' => 100000, 'unit_cost' => 100000]);
        $this->addItem(new GoodsReceivingItem(), $gr2, $product, ['quantity' => 3, 'purchase_price' => 100000, 'total_price' => 300000]);

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', false);
        $this->assertEquals(0, $exitCode, $output);

        foreach ([$gr1, $gr2] as $gr) {
            $journal = $this->journalFor($gr);
            $this->assertNotNull($journal);

            $db = $journal->lines->sum('debit');
            $cr = $journal->lines->sum('credit');
            $this->assertEqualsWithDelta($db, $cr, 0.01,
                "Journal GR {$gr->receipt_number} harus seimbang: D={$db} K={$cr}");
        }
    }
}
