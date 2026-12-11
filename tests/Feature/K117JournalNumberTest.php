<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\StockDocument;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\JournalService;
use App\Services\StockDocumentService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/** K117: penomoran tidak macet di 10000 (urut string: 9999 > 10000). */
class K117JournalNumberTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::create([
            'name' => 'Admin', 'username' => 'adm117', 'email' => 'a117@test.local',
            'password' => bcrypt('password123'), 'role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true,
        ]);
        $this->actingAs($this->admin);
    }

    private function seedNumbers(string $period, array $seqs): void
    {
        foreach ($seqs as $n) {
            JournalEntry::create([
                'entry_number' => sprintf('JRN-%s-%04d', $period, $n), 'entry_date' => $period . '-01',
                'posting_period' => $period, 'description' => 'seed', 'posted_at' => now(),
            ]);
        }
    }

    public function test_journal_after_10000_gets_10001(): void
    {
        $period = now()->format('Y-m');
        $this->seedNumbers($period, [9999, 10000]);

        $entry = (new JournalService())->createEntry([
            'entry_date' => $period . '-02', 'posting_period' => $period, 'description' => 'uji', 'created_by' => $this->admin->id,
        ], [
            ['account_code' => '1-1110', 'debit' => 1000, 'credit' => 0],
            ['account_code' => '4-1100', 'debit' => 0, 'credit' => 1000],
        ]);

        $this->assertSame("JRN-{$period}-10001", $entry->entry_number);
    }

    public function test_stock_document_number_after_999_gets_1000(): void
    {
        Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        foreach ([999, 1000] as $n) {
            StockDocument::create([
                'type' => 'in', 'number' => sprintf('MSK-20261206-%03d', $n), 'doc_date' => '2026-12-06',
                'warehouse_id' => Warehouse::first()->id, 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id,
            ]);
        }
        $m = new \ReflectionMethod(StockDocumentService::class, 'nextNumber');
        $m->setAccessible(true);

        $this->assertSame('MSK-20261206-1001', $m->invoke(app(StockDocumentService::class), 'in', '2026-12-06'));
    }

    public function test_master_import_with_opening_stock_succeeds_after_10000_and_reports_units(): void
    {
        $period = now()->format('Y-m');
        $this->seedNumbers($period, [9999, 10000]);
        Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $e = Entity::create(['name' => 'Billy', 'is_active' => true]);
        Warehouse::create(['entity_id' => $e->id, 'name' => 'Billy', 'code' => 'ZA-A', 'is_active' => true]);

        $header = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;RAK ZA-A;HARGA MODAL;HARGA JUAL;STOK AWAL ZA-A';
        $rows = [
            'P1;Busi P1;Sparepart;;product;fifo;1;dijual;;;Busi P1;;Pcs;;5.000;10.000;7',
            'P2;Busi P2;Sparepart;;product;fifo;1;dijual;;;Busi P2;;Pcs;;5.000;10.000;3',
        ];
        $f = File::createWithContent('t.csv', $header . "\n" . implode("\n", $rows) . "\n")->mimeType('text/plain');
        $p = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $f])->assertOk();
        $this->assertEquals(10, $p->json('stok_awal_qty'));
        $a = $this->postJson('/api/warehouse/import-excel', ['import_token' => $p->json('import_token')])->assertOk();

        $this->assertSame(0, $a->json('summary.gagal'));
        $this->assertSame(2, $a->json('summary.stok_awal_dibuat'));
        $this->assertEquals(10, $a->json('summary.stok_awal_qty'));
        $this->assertStringContainsString('(total 10 unit)', $a->json('message'));
        $this->assertSame(2, StockBatch::count());
        $this->assertTrue(JournalEntry::where('entry_number', "JRN-{$period}-10001")->exists());
    }

    public function test_receipt_html_builder_does_not_print_het(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $start = strpos($src, 'function buildSaleReceiptHtml');
        $this->assertNotFalse($start);
        $end = strpos($src, "\n        function ", $start + 10);
        $body = substr($src, $start, $end - $start);
        $this->assertStringNotContainsString('HET', $body);
        $this->assertStringNotContainsString('het_price', $body);
    }
}
