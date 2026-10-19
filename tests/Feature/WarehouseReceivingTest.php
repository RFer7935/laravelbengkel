<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\StockBatch;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseReceivingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected \App\Models\Warehouse $warehouse;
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
        $this->warehouse = \App\Models\Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Utama WH',
            'code' => 'GU',
            'is_active' => true,
        ]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);
        $this->pcs = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);

        $category = \App\Models\Category::create(['name' => 'Sparepart']);
        $brand = \App\Models\Brand::create(['name' => 'Honda']);

        $this->product = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Oli Mesin',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 50000,
            'price_tier_2' => 55000,
            'price_tier_3' => 60000,
            'price_tier_4' => 45000,
        ]);
    }

    public function test_it_can_receive_batch_with_stacking_discount()
    {
        $this->actingAs($this->user);

        // disc1 = 10%, disc2 = 5%
        // subtotal = 10 * 50000 = 500000
        // after disc1 = 450000
        // after disc2 = 427500
        // discount_amount = 72500
        $response = $this->postJson('/api/warehouse/receiving-batch', [
            'receipt_number' => 'RECEIPT-001',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 10,
                    'unit_id' => $this->pcs->id,
                    'purchase_price' => 50000,
                    'discount_percent' => 10,
                    'second_discount_percent' => 5,
                    'description' => 'Test Item',
                    'order_qty' => 10,
                    'type' => 'produk',
                ]
            ]
        ]);

        $response->assertStatus(200);

        $item = GoodsReceivingItem::first();
        $this->assertEquals(10, $item->discount_percent);
        $this->assertEquals(5, $item->second_discount_percent);
        $this->assertEquals(72500, $item->discount_amount);
        $this->assertEquals(427500, $item->total_price);

        $batch = StockBatch::first();
        $this->assertEquals(72500, $batch->discount_amount);
    }

    public function test_it_can_import_csv_products()
    {
        $this->actingAs($this->user);

        // CSV dengan semua kolom wajib (kode_item, nama_item, jenis, barcode, judul_item)
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (T1);HARGA HET (T2);HARGA JUAL (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "SKU-001;Oli Mesin Honda;Oli;Honda;Oli Mesin Honda;1234567890001;48000;54000;58000;44000\n";
        $csvContent .= "SKU-NEW;Rantai Motor;Rantai;Federal;Rantai Motor;1234567890002;75000;85000;90000;70000\n";

        $file = \Illuminate\Http\Testing\File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        $response->assertStatus(200);

        $p1 = Product::where('sku', 'SKU-001')->first();
        $this->assertEquals('Oli Mesin Honda', $p1->name);
        // HARGA MODAL → hpp, HARGA JUAL → price_tier_1 (HET bukan harga jual)
        $this->assertEquals(58000, $p1->price_tier_1);

        $p2 = Product::where('sku', 'SKU-NEW')->first();
        $this->assertNotNull($p2);
        $this->assertEquals('Rantai Motor', $p2->name);
        $this->assertEquals(90000, $p2->price_tier_1);

        // === Assertions: struktur berjenjang terbentuk ===
        // product_details terbuat untuk tiap produk, satu is_default
        $details1 = ProductDetail::where('product_id', $p1->id)->get();
        $this->assertCount(1, $details1, 'SKU-001 harus punya satu product_detail');
        $this->assertTrue($details1->first()->is_default, 'product_detail pertama harus is_default');
        $this->assertEquals('Oli Mesin Honda', $details1->first()->title);
        // D9: HARGA LANGGANAN → price_tier_3 AND price_tier_4
        $this->assertEquals(44000, $details1->first()->price_tier_3);

        $details2 = ProductDetail::where('product_id', $p2->id)->get();
        $this->assertCount(1, $details2, 'SKU-NEW harus punya satu product_detail');
        $this->assertTrue($details2->first()->is_default);
        $this->assertEquals('Rantai Motor', $details2->first()->title);
        $this->assertEquals(70000, $details2->first()->price_tier_3);

        // product_barcodes terbuat & product_detail_id menunjuk varian yang benar
        $barcode1 = ProductBarcode::where('product_id', $p1->id)->first();
        $this->assertNotNull($barcode1, 'Barcode harus dibuat');
        $this->assertNotNull($barcode1->product_detail_id, 'product_detail_id harus diisi, bukan null');
        $this->assertEquals($details1->first()->id, $barcode1->product_detail_id, 'Barcode harus menunjuk detail yang benar');
        $this->assertEquals('1234567890001', $barcode1->barcode);

        $barcode2 = ProductBarcode::where('product_id', $p2->id)->first();
        $this->assertNotNull($barcode2);
        $this->assertEquals($details2->first()->id, $barcode2->product_detail_id);
        $this->assertEquals('1234567890002', $barcode2->barcode);
    }

    public function test_it_rejects_csv_without_barcode()
    {
        $this->actingAs($this->user);

        // CSV TANPA kolom BARCODE
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;HARGA MODAL (T1);HARGA HET (T2);HARGA JUAL (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "SKU-NOBAR;Sample Product;Oli;Honda;Sample Product;48000;54000;58000;44000\n";

        $file = \Illuminate\Http\Testing\File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        // Harus 422 (masalah fatal: barcode wajib diisi)
        $response->assertStatus(422);
        $response->assertJsonStructure(['success', 'masalah']);

        // Tidak boleh membuat produk
        $this->assertDatabaseMissing('products', ['sku' => 'SKU-NOBAR']);

        // Pastikan ada masalah barcode wajib
        $masalah = $response->json('masalah');
        $found = false;
        foreach ($masalah as $m) {
            if (($m['kolom'] ?? '') === 'barcode' && str_contains($m['pesan'] ?? '', 'wajib')) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Harus ada masalah fatal "barcode wajib diisi"');
    }

    public function test_it_rejects_unparseable_modal()
    {
        $this->actingAs($this->user);

        // CSV dengan harga_modal berisi teks sampah yang tidak terbaca sebagai angka
        $csvContent = "KODE ITEM;NAMA ITEM;JENIS;MERK;JUDUL ITEM;BARCODE;HARGA MODAL (T1);HARGA HET (T2);HARGA JUAL (T3);HARGA LANGGANAN (T4)\n";
        $csvContent .= "SKU-BAD;Sample Product;Oli;Honda;Sample Product;1234567890088;Rp 211.00O;54000;58000;44000\n";

        $file = \Illuminate\Http\Testing\File::createWithContent('products.csv', $csvContent)
            ->mimeType('text/csv');

        $response = $this->postJson('/api/warehouse/import-excel', [
            'file' => $file,
        ]);

        // Harus 422 (masalah fatal: harga_modal tidak terbaca)
        $response->assertStatus(422);
        $response->assertJsonStructure(['success', 'masalah']);

        // Tidak boleh membuat produk (impor dibatalkan seluruhnya)
        $this->assertDatabaseMissing('products', ['sku' => 'SKU-BAD']);

        // Pastikan ada masalah fatal harga_modal tidak terbaca beserta nilai mentah
        $found = false;
        foreach ($response->json('masalah') as $m) {
            if (($m['kolom'] ?? '') === 'harga_modal' && str_contains($m['pesan'] ?? '', 'tidak terbaca')) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Harus ada masalah fatal: harga_modal tidak terbaca sebagai angka');
    }

    public function test_it_can_sort_receiving_history()
    {
        $this->actingAs($this->user);

        GoodsReceiving::create([
            'receipt_number' => 'REC-B',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'received_by' => $this->user->id,
            'received_date' => now()->subDay()->toDateString(),
        ]);

        GoodsReceiving::create([
            'receipt_number' => 'REC-A',
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
        ]);

        // Sort by receipt_number ASC
        $response = $this->getJson('/api/warehouse/receiving-history?sort_by=receipt_number&sort_dir=asc');
        $response->assertStatus(200);
        $data = $response->json();
        $this->assertEquals('REC-A', $data[0]['receipt_number']);
        $this->assertEquals('REC-B', $data[1]['receipt_number']);
    }

    // ── Endpoint → journal integration tests ──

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

    public function test_receiving_endpoint_creates_balanced_journal(): void
    {
        $this->actingAs($this->user);

        // POST ke endpoint — ini uji celah: sebelumnya endpoint tidak pernah
        // memanggil GoodsReceivingJournalService, jadi tidak ada jurnal.
        $response = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'RCV-JOURNAL-001',
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 10,
                    'unit_id' => $this->pcs->id,
                    'purchase_price' => 40000,
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $receiving = GoodsReceiving::where('receipt_number', 'RCV-JOURNAL-001')->firstOrFail();

        // Jurnal harus ada dan merujuk ke penerimaan ini
        $journal = JournalEntry::where('reference_type', GoodsReceiving::class)
            ->where('reference_id', $receiving->id)
            ->first();

        $this->assertNotNull($journal, 'Endpoint receiving harus membuat jurnal');
        $this->assertJournalBalanced($journal);

        // Dr Persediaan (1-2010) = Σ total_price = 400.000
        $persediaan = $this->lineFor($journal, '1-2010');
        $this->assertNotNull($persediaan, 'Harus ada baris Dr Persediaan (1-2010)');
        $this->assertEquals(400000, $persediaan->debit);

        // Cr Utang (2-1101) = 400.000
        $utang = $this->lineFor($journal, '2-1101');
        $this->assertNotNull($utang, 'Harus ada baris Cr Utang (2-1101)');
        $this->assertEquals(400000, $utang->credit);
    }

    public function test_receiving_batch_endpoint_creates_balanced_journal_with_discount(): void
    {
        $this->actingAs($this->user);

        // disc1 = 10%, disc2 = 5%
        // subtotal = 10 × 40000 = 400.000
        // after disc1 = 360.000
        // after disc2 = 342.000
        $response = $this->postJson('/api/warehouse/receiving-batch', [
            'receipt_number' => 'RCV-JOURNAL-002',
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 10,
                    'unit_id' => $this->pcs->id,
                    'purchase_price' => 40000,
                    'discount_percent' => 10,
                    'second_discount_percent' => 5,
                    'description' => 'Test Item',
                    'order_qty' => 10,
                    'type' => 'produk',
                ],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $receiving = GoodsReceiving::where('receipt_number', 'RCV-JOURNAL-002')->firstOrFail();

        $journal = JournalEntry::where('reference_type', GoodsReceiving::class)
            ->where('reference_id', $receiving->id)
            ->first();

        $this->assertNotNull($journal, 'Endpoint receiving-batch harus membuat jurnal');
        $this->assertJournalBalanced($journal);

        // Dr Persediaan (1-2010) = Σ total_price = 342.000 (setelah diskon)
        // Bukan purchase_price bruto (400.000) — jurnal memakai total_price per item.
        $persediaan = $this->lineFor($journal, '1-2010');
        $this->assertNotNull($persediaan);
        $this->assertEquals(342000, $persediaan->debit);

        // Cr Utang (2-1101) = 342.000 (jumlah total_price, tidak termasuk pot_faktur karena 0)
        $utang = $this->lineFor($journal, '2-1101');
        $this->assertNotNull($utang);
        $this->assertEquals(342000, $utang->credit);
    }
}
