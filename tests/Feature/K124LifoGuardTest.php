<?php

namespace Tests\Feature;

use App\Models\BatchMovement;
use App\Models\Bundle;
use App\Models\BundleComponent;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * K124: bukti bahwa sistem HPP master (LIFO) benar-benar dipakai SEMUA jalur potong stok lewat endpoint aslinya.
 * Satu produk, tiga batch: Saldo Awal (opening, terlama, @1000), batch A (@2000), batch B (terbaru, @3000), masing-masing 4.
 * Urutan wajib: B -> A -> Saldo Awal. purchase_price sengaja dibedakan dari unit_cost: HPP harus unit_cost.
 */
class K124LifoGuardTest extends TestCase
{
    use RefreshDatabase;

    protected Warehouse $wa;
    protected Warehouse $wb;
    protected Entity $legacy;
    protected Entity $opening;
    protected Entity $blm;
    protected Entity $msy;
    protected Unit $unit;
    protected Category $cat;
    protected User $admin;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $this->legacy = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->wa = Warehouse::create(['entity_id' => $this->legacy->id, 'name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $this->wb = Warehouse::create(['entity_id' => $this->legacy->id, 'name' => 'Gudang B', 'code' => 'GB', 'is_active' => true]);
        $this->opening = Entity::opening();
        $this->blm = Entity::where('code', 'BLM')->firstOrFail();
        $this->msy = Entity::where('code', 'MSY')->firstOrFail();
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $this->admin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true, 'void_pin' => Hash::make('1234'),
        ]);
        $this->customer = Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
        $this->actingAs($this->admin);
    }

    // ───────────── bahan ─────────────

    private function newProduct(string $name = 'Kampas', string $type = 'product'): Product
    {
        return Product::create([
            'name' => $name, 'sku' => strtoupper(substr(md5($name . microtime()), 0, 8)), 'category_id' => $this->cat->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000, 'price_tier_3' => 10000, 'price_tier_4' => 10000,
            'is_tax_exempt' => false, 'product_type' => $type,
        ]);
    }

    private function batch(Product $p, Entity $owner, Warehouse $w, float $cost, $at, float $qty = 4): StockBatch
    {
        return StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $owner->id, 'warehouse_id' => $w->id,
            'purchase_price' => $cost + 111, 'unit_cost' => $cost, // beda sengaja: HPP = unit_cost
            'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $this->unit->id, 'received_at' => $at,
        ]);
    }

    /**
     * @return array{0: Product, 1: StockBatch, 2: StockBatch, 3: StockBatch} [produk, saldo awal, A, B]
     */
    private function scenario(string $name = 'Kampas', ?Warehouse $bWarehouse = null, bool $owners = false): array
    {
        $p = $this->newProduct($name);
        $o = $this->batch($p, $this->opening, $this->wa, 1000, now()->subDays(60));
        $a = $this->batch($p, $owners ? $this->blm : $this->legacy, $this->wa, 2000, now()->subDays(20));
        $b = $this->batch($p, $owners ? $this->msy : $this->legacy, $bWarehouse ?? $this->wa, 3000, now()->subDay());

        return [$p, $o, $a, $b];
    }

    /** Sisa [saldo awal, A, B]. */
    private function left(StockBatch ...$batches): array
    {
        return array_map(fn (StockBatch $b) => (float) $b->fresh()->quantity_remaining, $batches);
    }

    /** Urutan potongan bertipe $type: [[batch_id, qty (positif), unit_cost], ...]. */
    private function cuts(string $type): array
    {
        return BatchMovement::where('type', $type)->where('qty', '<', 0)->orderBy('id')->get()
            ->map(fn ($m) => [(int) $m->stock_batch_id, abs((float) $m->qty), (float) $m->unit_cost])->all();
    }

    private function net(string $code): float
    {
        $id = ChartOfAccount::where('code', $code)->whereNull('entity_id')->value('id') ?? ChartOfAccount::where('code', $code)->value('id');

        return round((float) JournalLine::where('account_id', $id)->sum('debit') - (float) JournalLine::where('account_id', $id)->sum('credit'), 2);
    }

    private function saleBody(array $items, array $extra = []): array
    {
        return array_merge([
            'mode' => 'purchase', 'tax_mode' => 'none', 'items' => $items,
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ], $extra);
    }

    private function sell(Product $p, float $qty, array $extra = [])
    {
        return $this->postJson('/api/sales', $this->saleBody([['product_id' => $p->id, 'quantity' => $qty, 'price_tier_used' => 1]], $extra));
    }

    private function hppSold(): float
    {
        return round(\App\Models\SaleItemBatch::all()->sum(fn ($x) => (float) $x->quantity_deducted * (float) $x->hpp_at_sale), 2);
    }

    // ───────────── penjualan ─────────────

    public function test_pos_cash_sale_takes_newest_first_across_warehouses_and_saldo_awal_last(): void
    {
        [$p, $o, $a, $b] = $this->scenario('Kampas', $this->wb); // B (terbaru) di gudang lain

        $this->sell($p, 6)->assertCreated();

        $this->assertEquals([4.0, 2.0, 0.0], $this->left($o, $a, $b));
        $this->assertSame([[$b->id, 4.0, 3000.0], [$a->id, 2.0, 2000.0]], $this->cuts('sale'));
        $this->assertEquals(16000, $this->hppSold(), 'HPP = unit_cost batch yang terpakai, bukan purchase_price');
        $this->assertEquals(16000, $this->net('5-1300'));

        // sisa dijual lagi: A habis dulu, Saldo Awal terakhir
        $this->sell($p, 5)->assertCreated();
        $this->assertEquals([1.0, 0.0, 0.0], $this->left($o, $a, $b));
        $this->assertEquals(16000 + 4000 + 3000, $this->hppSold());
        $this->assertEquals(23000, $this->net('5-1300'));
    }

    public function test_pending_bon_then_append_item_continues_lifo(): void
    {
        [$p, $o, $a, $b] = $this->scenario();
        $sale = $this->sell($p, 1, ['customer_id' => $this->customer->id, 'bon_status' => 'pending', 'down_payment' => 5000]);
        $sale->assertCreated();
        $saleId = $sale->json('data.id');
        $this->assertEquals([4.0, 4.0, 3.0], $this->left($o, $a, $b));

        $this->postJson("/api/sales/{$saleId}/items", ['items' => [['product_id' => $p->id, 'quantity' => 5, 'price_tier_used' => 1]]])->assertOk();

        $this->assertEquals([4.0, 2.0, 0.0], $this->left($o, $a, $b));
        $this->assertSame([[$b->id, 1.0, 3000.0], [$b->id, 3.0, 3000.0], [$a->id, 2.0, 2000.0]], $this->cuts('sale'));
        $this->assertEquals(16000, $this->hppSold());
        $this->assertEquals(16000, $this->net('5-1300'));
    }

    public function test_bon_pengerjaan_install_add_item_continues_lifo(): void
    {
        [$p, $o, $a, $b] = $this->scenario();
        $mekanik = Employee::create(['name' => 'Mekanik K124', 'position' => 'Mekanik', 'base_salary' => 0, 'commission_percent' => 5, 'is_active' => true]);

        $res = $this->sell($p, 2, [
            'mode' => 'install', 'mechanic_id' => $mekanik->id, 'plate_number' => 'B1234XYZ', 'motorcycle_type' => 'Beat',
            'customer_id' => $this->customer->id, 'bon_status' => 'pending', 'down_payment' => 5000,
        ]);
        $res->assertCreated();
        $this->assertEquals([4.0, 4.0, 2.0], $this->left($o, $a, $b));

        $this->postJson('/api/sales/' . $res->json('data.id') . '/items', ['items' => [['product_id' => $p->id, 'quantity' => 4, 'price_tier_used' => 1]]])->assertOk();

        $this->assertEquals([4.0, 2.0, 0.0], $this->left($o, $a, $b));
        $this->assertSame([[$b->id, 2.0, 3000.0], [$b->id, 2.0, 3000.0], [$a->id, 2.0, 2000.0]], $this->cuts('sale'));
        $this->assertEquals(2 * 3000 + 2 * 3000 + 2 * 2000, $this->hppSold());
    }

    public function test_sale_edit_that_increases_qty_relifos_from_released_batches(): void
    {
        [$p, $o, $a, $b] = $this->scenario();
        $id = $this->sell($p, 3, ['customer_id' => $this->customer->id])->assertCreated()->json('data.id'); // total naik > terbayar => jadi bon pending, wajib ada pelanggan
        $this->assertEquals([4.0, 4.0, 1.0], $this->left($o, $a, $b));

        $this->putJson("/api/sales/{$id}/items", ['items' => [['product_id' => $p->id, 'quantity' => 6, 'price_tier_used' => 1]]])->assertOk();

        // bon lama dilepas ke batch asalnya, lalu 6 unit dipotong ulang B -> A (bukan B1 + A + sisa acak)
        $this->assertEquals([4.0, 2.0, 0.0], $this->left($o, $a, $b));
        $this->assertEquals(16000, $this->hppSold());
        $this->assertEquals(16000, $this->net('5-1300'));
    }

    public function test_virtual_bundle_sale_takes_its_component_lifo(): void
    {
        [$p, $o, $a, $b] = $this->scenario();
        $paket = $this->newProduct('Paket K124');
        $def = Bundle::create(['product_id' => $paket->id, 'name' => 'Paket K124']);
        BundleComponent::create(['bundle_id' => $def->id, 'component_product_id' => $p->id, 'quantity' => 2]);

        $this->sell($paket, 3)->assertCreated(); // 3 paket = 6 unit komponen

        $this->assertEquals([4.0, 2.0, 0.0], $this->left($o, $a, $b));
        $this->assertSame([[$b->id, 4.0, 3000.0], [$a->id, 2.0, 2000.0]], $this->cuts('sale'));
        $this->assertEquals(16000, $this->net('5-1300'));
    }

    public function test_void_and_return_put_stock_back_into_the_same_batches(): void
    {
        [$p, $o, $a, $b] = $this->scenario();
        $id = $this->sell($p, 6)->assertCreated()->json('data.id');
        $this->assertEquals([4.0, 2.0, 0.0], $this->left($o, $a, $b));

        // retur 3: batch yang keluar terakhir kembali dulu (A 2, lalu B 1)
        $item = SaleItem::where('sale_id', $id)->firstOrFail();
        $this->postJson('/api/returns', ['sale_id' => $id, 'returns' => [['sale_item_id' => $item->id, 'quantity' => 3]], 'reason' => 'uji K124'])->assertCreated();
        $this->assertEquals([4.0, 4.0, 1.0], $this->left($o, $a, $b));
        $this->assertEquals(0, StockBatch::where('product_id', $p->id)->whereNotIn('id', [$o->id, $a->id, $b->id])->count(), 'tidak ada batch baru');

        // bon lain dibatalkan: kembali persis ke batch asal
        $id2 = $this->sell($p, 5)->assertCreated()->json('data.id'); // B1 + A4
        $this->assertEquals([4.0, 0.0, 0.0], $this->left($o, $a, $b));
        $this->postJson("/api/sales/{$id2}/void", ['reason' => 'uji K124', 'pin' => '1234'])->assertOk();
        $this->assertEquals([4.0, 4.0, 1.0], $this->left($o, $a, $b));
    }

    // ───────────── gudang ─────────────

    public function test_item_keluar_takes_saldo_awal_first_with_journal_at_unit_cost(): void
    {
        [$p, $o, $a, $b] = $this->scenario();

        $this->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $p->id, 'quantity' => 6, 'from_warehouse_id' => $this->wa->id, 'opening_mode' => 'auto',
        ])->assertOk();

        // K126: Item Keluar tanpa bon memotong Saldo Awal dulu, lalu stok 2027 terbaru
        $this->assertEquals([0.0, 4.0, 2.0], $this->left($o, $a, $b));
        $this->assertSame([[$o->id, 4.0, 1000.0], [$b->id, 2.0, 3000.0]], $this->cuts('out'));
        $this->assertEquals(10000, $this->net('5-2202'));
        $this->assertEquals(-10000, $this->net('1-2010'));
    }

    public function test_stock_document_out_takes_saldo_awal_first_and_edit_reapplies(): void
    {
        [$p, $o, $a, $b] = $this->scenario('Kampas A', null, true);
        [$q, $qo, $qa, $qb] = $this->scenario('Kampas Q', null, true);
        $body = fn (float $pQty) => [
            'type' => 'out', 'doc_date' => '2026-12-06', 'warehouse_id' => $this->wa->id, 'note' => 'uji K124',
            'items' => [['product_id' => $p->id, 'qty' => $pQty, 'opening_mode' => 'auto'], ['product_id' => $q->id, 'qty' => 5]],
        ];

        $id = $this->postJson('/api/warehouse/stock-documents', $body(6))->assertOk()->json('id');

        $this->assertEquals([0.0, 4.0, 2.0], $this->left($o, $a, $b)); // Saldo Awal 4 @1000 + B 2 @3000
        $this->assertEquals([0.0, 4.0, 3.0], $this->left($qo, $qa, $qb)); // Saldo Awal 4 @1000 + B 1 @3000
        $this->assertEquals(10000 + 7000, $this->net('5-2202'));

        // ubah dokumen: 9 unit -> Saldo Awal 4 @1000, B 4 @3000, A 1 @2000
        $this->putJson("/api/warehouse/stock-documents/{$id}", $body(9))->assertOk();
        $this->assertEquals([0.0, 3.0, 0.0], $this->left($o, $a, $b));
        $this->assertEquals(18000 + 7000, $this->net('5-2202'));
        $this->assertEquals(-(18000 + 7000), $this->net('1-2010'));
    }

    public function test_transfer_takes_source_lifo_and_keeps_owner_age_and_cost(): void
    {
        [$p, $o, $a, $b] = $this->scenario('Kampas', null, true);
        $atA = $a->fresh()->received_at->timestamp;
        $atB = $b->fresh()->received_at->timestamp;

        $this->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer', 'product_id' => $p->id, 'quantity' => 6,
            'from_warehouse_id' => $this->wa->id, 'to_warehouse_id' => $this->wb->id,
        ])->assertOk();

        $this->assertEquals([4.0, 2.0, 0.0], $this->left($o, $a, $b));
        $this->assertSame([[$b->id, 4.0, 3000.0], [$a->id, 2.0, 2000.0]], $this->cuts('transfer_out'));
        $dest = StockBatch::where('warehouse_id', $this->wb->id)->where('product_id', $p->id)->orderBy('id')->get();
        $this->assertSame([$this->msy->id, $this->blm->id], $dest->pluck('entity_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$atB, $atA], $dest->map(fn ($d) => $d->received_at->timestamp)->all());
        $this->assertEquals([3000.0, 2000.0], $dest->map(fn ($d) => (float) $d->unit_cost)->all());
        $this->assertEquals([4.0, 2.0], $dest->map(fn ($d) => (float) $d->quantity_remaining)->all());
    }

    public function test_stock_document_transfer_is_lifo_too(): void
    {
        [$p, $o, $a, $b] = $this->scenario('Kampas', null, true);

        $this->postJson('/api/warehouse/stock-documents', [
            'type' => 'transfer', 'doc_date' => '2026-12-06', 'warehouse_id' => $this->wa->id, 'to_warehouse_id' => $this->wb->id,
            'items' => [['product_id' => $p->id, 'qty' => 6]],
        ])->assertOk();

        $this->assertEquals([4.0, 2.0, 0.0], $this->left($o, $a, $b));
        $this->assertSame([[$b->id, 4.0, 3000.0], [$a->id, 2.0, 2000.0]], $this->cuts('transfer_out'));
    }

    public function test_opname_shortage_takes_saldo_awal_first_bulk_and_single(): void
    {
        [$p, $o, $a, $b] = $this->scenario();

        $this->postJson('/api/warehouse/stock-opname', [
            'warehouse_id' => $this->wa->id, 'opening_mode' => 'auto', 'adjustments' => [['product_id' => $p->id, 'actual_stock' => 6]],
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertEquals([0.0, 4.0, 2.0], $this->left($o, $a, $b));
        $this->assertSame([[$o->id, 4.0, 1000.0], [$b->id, 2.0, 3000.0]], $this->cuts('opname'));
        $this->assertEquals(10000, $this->net('5-2202'));
        $this->assertEquals(-10000, $this->net('1-2010'));

        // opname satu produk lewat stock-move: sisa 6 -> 3, Saldo Awal sudah habis jadi B lalu A
        $this->postJson('/api/warehouse/stock-move', [
            'type' => 'opname', 'product_id' => $p->id, 'quantity' => 3, 'warehouse_id' => $this->wa->id,
        ])->assertOk();
        $this->assertEquals([0.0, 3.0, 0.0], $this->left($o, $a, $b));
        $this->assertEquals(10000 + 2 * 3000 + 1 * 2000, $this->net('5-2202'));
    }

    public function test_stock_report_adjust_shortage_takes_saldo_awal_first_scoped_and_aggregate(): void
    {
        // lingkup gudang: B di gudang yang sama
        [$p, $o, $a, $b] = $this->scenario();
        $this->postJson('/api/warehouse/stock-adjust', ['product_id' => $p->id, 'stock' => 6, 'warehouse_id' => $this->wa->id])->assertOk();
        $this->assertEquals([0.0, 4.0, 2.0], $this->left($o, $a, $b));
        $this->assertSame([[$o->id, 4.0, 1000.0], [$b->id, 2.0, 3000.0]], $this->cuts('adjust'));
        $this->assertEquals(10000, $this->net('5-2202'));

        // lingkup agregat (Semua Gudang): Saldo Awal dulu, lalu B terbaru (di gudang lain)
        [$q, $qo, $qa, $qb] = $this->scenario('Kampas Q', $this->wb);
        $this->postJson('/api/warehouse/stock-adjust', ['product_id' => $q->id, 'stock' => 6])->assertOk();
        $this->assertEquals([0.0, 4.0, 2.0], $this->left($qo, $qa, $qb));
    }

    // ───────────── hpp_method di semua jalur buat/ubah produk ─────────────

    private function productPayload(array $over = []): array
    {
        return array_merge([
            'name' => 'Baru ' . uniqid(), 'sku' => 'SKU-' . uniqid(), 'category_id' => $this->cat->id, 'base_unit_id' => $this->unit->id,
            'product_type' => 'product', 'price_tier_1' => 1000, 'price_tier_2' => 1000, 'price_tier_3' => 1000, 'price_tier_4' => 1000,
        ], $over);
    }

    public function test_every_product_creation_and_update_path_ends_with_lifo(): void
    {
        // tambah / tambah cepat / duplikasi: semuanya POST /api/products
        $id = $this->postJson('/api/products', $this->productPayload())->assertCreated()->json('id');
        $this->assertSame('lifo', Product::findOrFail($id)->hpp_method);
        $this->postJson('/api/products', $this->productPayload(['name' => 'Salinan', 'hpp_method' => 'lifo']))->assertCreated();
        $this->assertSame('lifo', Product::where('name', 'Salinan')->firstOrFail()->hpp_method);

        // metode lain ditolak (fifo/average) saat tambah dan ubah
        $this->postJson('/api/products', $this->productPayload(['hpp_method' => 'fifo']))->assertStatus(422)->assertJsonValidationErrors('hpp_method');
        $this->putJson("/api/products/{$id}", ['hpp_method' => 'average'])->assertStatus(422)->assertJsonValidationErrors('hpp_method');
        $this->putJson("/api/products/{$id}", ['name' => 'Diubah', 'hpp_method' => 'lifo'])->assertOk();
        $this->assertSame('lifo', Product::findOrFail($id)->hpp_method);

        // paket bundling (BundleController membuat produk maya dengan base_unit_id = 1)
        if (! Unit::find(1)) {
            Unit::unguarded(fn () => Unit::create(['id' => 1, 'name' => 'Satuan K124', 'abbreviation' => 'k124']));
        }
        $this->postJson('/api/bundles', ['name' => 'Paket Baru', 'category_id' => $this->cat->id, 'components' => [['product_id' => $id, 'quantity' => 1]]])->assertSuccessful();
        $this->assertSame('lifo', Product::where('name', 'Paket Baru')->firstOrFail()->hpp_method);
    }

    public function test_master_import_create_and_update_store_lifo_and_default_is_lifo(): void
    {
        $book = new Spreadsheet();
        $s = $book->getActiveSheet();
        $s->fromArray(['KODE ITEM', 'NAMA ITEM', 'JENIS', 'MERK', 'TIPE ITEM', 'SISTEM HPP', 'STOK MINIMUM',
            'STATUS JUAL', 'JUDUL ITEM', 'BARCODE', 'KEMASAN', 'HARGA MODAL', 'HARGA HET', 'HARGA JUAL'], null, 'A1');
        $rows = [
            ['K124A', 'Impor Kosong', 'Oli', 'Honda', 'product', '', 1, 'dijual', 'Impor Kosong', 8991240000001, 'Pcs', 1000, 2000, 3000],
            ['K124B', 'Impor Fifo Lama', 'Oli', 'Honda', 'product', 'fifo', 1, 'dijual', 'Impor Fifo Lama', 8991240000002, 'Pcs', 1000, 2000, 3000],
        ];
        foreach ($rows as $i => $r) {
            foreach ($r as $c => $v) {
                $s->setCellValue([$c + 1, $i + 2], $v);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'k124_') . '.xlsx';
        (new Xlsx($book))->save($path);
        $file = fn () => File::createWithContent('t.xlsx', file_get_contents($path))->mimeType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $prev = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $file()])->assertOk();
        $this->assertSame([], array_values(array_filter($prev->json('masalah') ?? [], fn ($m) => ! empty($m['fatal']))), json_encode($prev->json('masalah')));
        $this->postJson('/api/warehouse/import-excel', ['import_token' => $prev->json('import_token')])->assertOk();
        $this->assertSame('lifo', Product::where('sku', 'K124A')->firstOrFail()->hpp_method);
        $this->assertSame('lifo', Product::where('sku', 'K124B')->firstOrFail()->hpp_method);

        // impor ulang menimpa produk yang (secara hipotetis) masih bermetode lain
        Product::where('sku', 'K124A')->update(['hpp_method' => 'fifo']);
        $prev2 = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $file()])->assertOk();
        $this->postJson('/api/warehouse/import-excel', ['import_token' => $prev2->json('import_token')])->assertOk();
        $this->assertSame('lifo', Product::where('sku', 'K124A')->firstOrFail()->hpp_method);
    }
}
