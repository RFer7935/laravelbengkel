<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\ChartOfAccount;
use App\Models\Category;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\StockDocument;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K103b: dokumen Item Masuk / Item Keluar / Pindah Gudang berisi banyak barang, bisa diubah dan dibalik persis. */
class K103bStockDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudang;
    protected Warehouse $wa;
    protected Warehouse $wb;
    protected Unit $unit;
    protected Entity $blm;
    protected Entity $msy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id, 'is_active' => true]);
        $this->wa = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $this->wb = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->blm = Entity::where('code', 'BLM')->firstOrFail();
        $this->msy = Entity::where('code', 'MSY')->firstOrFail();
    }

    private function product(string $name = 'Kampas', ?string $sku = null): Product
    {
        return Product::create([
            'name' => $name, 'sku' => $sku ?? strtoupper(substr(md5($name), 0, 8)),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 80000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
    }

    private function batch(Product $p, Warehouse $w, float $qty, float $cost, $at, ?Entity $owner = null): StockBatch
    {
        return StockBatch::create([
            'product_id' => $p->id, 'entity_id' => ($owner ?? $this->msy)->id, 'warehouse_id' => $w->id,
            'purchase_price' => $cost, 'unit_cost' => $cost, 'quantity_received' => $qty, 'quantity_remaining' => $qty,
            'unit_id' => $this->unit->id, 'received_at' => $at,
        ]);
    }

    private function stock(Product $p, Warehouse $w): float
    {
        return (float) StockBatch::where('product_id', $p->id)->where('warehouse_id', $w->id)->sum('quantity_remaining');
    }

    private function body(string $type, array $items, array $over = []): array
    {
        return array_merge([
            'type' => $type, 'doc_date' => '2026-12-06', 'warehouse_id' => $this->wa->id, 'note' => 'uji',
            'items' => $items,
        ], $type === 'transfer' ? ['to_warehouse_id' => $this->wb->id] : [], $over);
    }

    private function postDoc(array $body)
    {
        return $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-documents', $body);
    }

    private function putDoc(int $id, array $body)
    {
        return $this->actingAs($this->gudang)->putJson('/api/warehouse/stock-documents/' . $id, $body);
    }

    private function net(string $code): float
    {
        $id = ChartOfAccount::where('code', $code)->value('id');

        return round((float) JournalLine::where('account_id', $id)->sum('debit') - (float) JournalLine::where('account_id', $id)->sum('credit'), 2);
    }

    private function assertAllJournalsBalanced(): void
    {
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta($e->lines->sum('debit'), $e->lines->sum('credit'), 0.01, 'jurnal ' . $e->entry_number . ' tidak seimbang');
        }
    }

    public function test_multi_line_item_masuk_creates_batches_one_journal_and_number(): void
    {
        $a = $this->product('Kampas A');
        $b = $this->product('Kampas B');
        $res = $this->postDoc($this->body('in', [
            ['product_id' => $a->id, 'qty' => 5, 'unit_price' => 1000],
            ['product_id' => $b->id, 'qty' => 2, 'unit_price' => 2500],
            ['product_id' => $a->id, 'qty' => 1, 'unit_price' => 1200],
        ], ['entity_id' => $this->blm->id]))->assertOk()->assertJsonPath('success', true);

        $this->assertMatchesRegularExpression('/^MSK-20261206-001$/', $res->json('number'));
        $doc = StockDocument::findOrFail($res->json('id'));
        $this->assertCount(3, $doc->items);
        $this->assertSame(3, StockBatch::where('stock_document_id', $doc->id)->count());
        $this->assertEquals(6, $this->stock($a, $this->wa));
        $this->assertEquals(2, $this->stock($b, $this->wa));
        $this->assertSame(\App\Models\Entity::opening()->id, (int) StockBatch::where('stock_document_id', $doc->id)->first()->entity_id); // K126: selalu Saldo Awal

        // satu jurnal per dokumen per pemilik: Dr 1-2010 / Cr 5-2201 = 5*1000 + 2*2500 + 1*1200
        $this->assertSame(1, JournalEntry::where('reference_type', StockDocument::class)->where('reference_id', $doc->id)->count());
        $this->assertEquals(11200, $this->net('1-2010'));
        $this->assertEquals(-11200, $this->net('5-2201'));
        $this->assertAllJournalsBalanced();

        // nomor berikutnya di hari yang sama naik satu
        $this->postDoc($this->body('in', [['product_id' => $a->id, 'qty' => 1, 'unit_price' => 1000]]))->assertOk()
            ->assertJsonPath('number', 'MSK-20261206-002');
    }

    public function test_multi_line_item_keluar_uses_lifo_and_posts_journal(): void
    {
        $a = $this->product('Kampas A');
        $b = $this->product('Kampas B');
        $this->batch($a, $this->wa, 10, 1000, '2026-12-01');
        $this->batch($a, $this->wa, 10, 2000, '2026-12-03'); // terbaru: dipotong dulu (LIFO)
        $this->batch($b, $this->wa, 4, 500, '2026-12-02');

        $res = $this->postDoc($this->body('out', [
            ['product_id' => $a->id, 'qty' => 12],
            ['product_id' => $b->id, 'qty' => 4],
        ]))->assertOk();

        $this->assertStringStartsWith('KLR-20261206-', $res->json('number'));
        $this->assertEquals(8, $this->stock($a, $this->wa));
        $this->assertEquals(0, $this->stock($b, $this->wa));
        // 10 @2000 + 2 @1000 + 4 @500
        $this->assertEquals(24000, $this->net('5-2202'));
        $this->assertEquals(-24000, $this->net('1-2010'));
        $this->assertAllJournalsBalanced();
    }

    public function test_one_bad_line_rejects_whole_document_and_names_the_row(): void
    {
        $a = $this->product('Kampas A');
        $b = $this->product('Kampas B');
        $this->batch($a, $this->wa, 10, 1000, '2026-12-01');
        $this->batch($b, $this->wa, 1, 1000, '2026-12-01');

        $res = $this->postDoc($this->body('out', [
            ['product_id' => $a->id, 'qty' => 3],
            ['product_id' => $b->id, 'qty' => 5], // stok kurang
        ]))->assertStatus(422)->assertJsonPath('success', false);

        $this->assertSame(1, $res->json('rows.0.row'));
        $this->assertSame('Kampas B', $res->json('rows.0.product'));
        $this->assertStringContainsString('tidak mencukupi', $res->json('rows.0.message'));
        $this->assertEquals(10, $this->stock($a, $this->wa), 'baris yang benar tidak boleh ikut terpotong');
        $this->assertSame(0, StockDocument::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_same_product_twice_is_checked_cumulatively(): void
    {
        $a = $this->product('Kampas A');
        $this->batch($a, $this->wa, 5, 1000, '2026-12-01');

        $res = $this->postDoc($this->body('out', [
            ['product_id' => $a->id, 'qty' => 3],
            ['product_id' => $a->id, 'qty' => 3],
        ]))->assertStatus(422);

        $this->assertSame([1], array_column($res->json('rows'), 'row'));
        $this->assertEquals(5, $this->stock($a, $this->wa));
    }

    public function test_bundle_service_and_non_inventory_lines_are_rejected(): void
    {
        $a = $this->product('Kampas A');
        $bundle = $this->product('Paket X');
        Bundle::create(['product_id' => $bundle->id, 'name' => 'Paket X']);
        $non = $this->product('Baut');
        $non->update(['product_type' => 'non_inventory']);

        $res = $this->postDoc($this->body('in', [
            ['product_id' => $a->id, 'qty' => 1, 'unit_price' => 100],
            ['product_id' => $bundle->id, 'qty' => 1, 'unit_price' => 100],
            ['product_id' => $non->id, 'qty' => 1, 'unit_price' => 100],
        ]))->assertStatus(422);

        $this->assertSame([1, 2], array_column($res->json('rows'), 'row'));
        $this->assertSame(Product::BUNDLE_NO_STOCK_MESSAGE, $res->json('rows.0.message'));
        $this->assertSame(0, StockBatch::count());
    }

    public function test_item_masuk_without_price_and_without_history_names_the_row(): void
    {
        $a = $this->product('Kampas A');
        $res = $this->postDoc($this->body('in', [['product_id' => $a->id, 'qty' => 1]]))->assertStatus(422);
        $this->assertSame('Harga beli wajib diisi.', $res->json('rows.0.message'));
    }

    public function test_transfer_multi_line_keeps_owner_received_at_and_has_no_journal(): void
    {
        $a = $this->product('Kampas A');
        $b = $this->product('Kampas B');
        $this->batch($a, $this->wa, 5, 1000, '2026-11-20 08:00:00', $this->blm);
        $this->batch($a, $this->wa, 5, 1500, '2026-12-02 09:00:00', $this->msy);
        $this->batch($b, $this->wa, 3, 700, '2026-11-25 10:00:00', $this->blm);

        $res = $this->postDoc($this->body('transfer', [
            ['product_id' => $a->id, 'qty' => 7], // 5 @1500 (MSY) + 2 @1000 (BLM)
            ['product_id' => $b->id, 'qty' => 3],
        ]))->assertOk();

        $this->assertStringStartsWith('TRF-20261206-', $res->json('number'));
        $this->assertEquals(3, $this->stock($a, $this->wa));
        $this->assertEquals(7, $this->stock($a, $this->wb));
        $dest = StockBatch::where('warehouse_id', $this->wb->id)->where('product_id', $a->id)->orderBy('id')->get();
        $this->assertSame([$this->msy->id, $this->blm->id], $dest->pluck('entity_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['2026-12-02 09:00:00', '2026-11-20 08:00:00'], $dest->map(fn ($d) => $d->received_at->format('Y-m-d H:i:s'))->all());
        $this->assertSame(0, JournalEntry::count());

        // riwayat transfer lama (per baris log) tetap terbaca
        $this->actingAs($this->gudang)->getJson('/api/warehouse/transfer-history?per_page=10')->assertOk()->assertJsonPath('total', 2);
    }

    public function test_transfer_to_same_warehouse_is_rejected(): void
    {
        $a = $this->product('Kampas A');
        $this->batch($a, $this->wa, 5, 1000, '2026-12-01');
        $this->postDoc($this->body('transfer', [['product_id' => $a->id, 'qty' => 1]], ['to_warehouse_id' => $this->wa->id]))
            ->assertStatus(422)->assertJsonPath('message', 'Gudang asal dan tujuan tidak boleh sama.');
    }

    public function test_edit_item_keluar_reverses_stock_and_journal_then_reapplies(): void
    {
        $a = $this->product('Kampas A');
        $this->batch($a, $this->wa, 10, 1000, '2026-12-01');
        $id = $this->postDoc($this->body('out', [['product_id' => $a->id, 'qty' => 4]]))->assertOk()->json('id');
        $this->assertEquals(6, $this->stock($a, $this->wa));
        $this->assertEquals(4000, $this->net('5-2202'));

        $this->putDoc($id, $this->body('out', [['product_id' => $a->id, 'qty' => 2]], ['note' => 'diubah']))->assertOk();

        $this->assertEquals(8, $this->stock($a, $this->wa));
        $this->assertSame('diubah', StockDocument::find($id)->note);
        $this->assertSame(1, StockDocument::find($id)->items()->count());
        // jurnal lama dibalik, jurnal baru hanya untuk 2 unit: bersih = 2000 dan semua jurnal seimbang
        $this->assertEquals(2000, $this->net('5-2202'));
        $this->assertEquals(-2000, $this->net('1-2010'));
        $this->assertSame(1, JournalEntry::where('reference_type', StockDocument::class)->where('reference_id', $id)->count());
        $this->assertSame(1, JournalEntry::where('reference_type', StockDocument::class . ':diganti')->count());
        $this->assertAllJournalsBalanced();
        $this->assertDatabaseHas('audit_logs', ['module' => 'Dokumen Stok', 'action' => 'update', 'subject_id' => $id]);
    }

    public function test_edit_item_masuk_replaces_batches_and_journal(): void
    {
        $a = $this->product('Kampas A');
        $id = $this->postDoc($this->body('in', [['product_id' => $a->id, 'qty' => 5, 'unit_price' => 1000]], ['entity_id' => $this->blm->id]))->assertOk()->json('id');

        $this->putDoc($id, $this->body('in', [['product_id' => $a->id, 'qty' => 8, 'unit_price' => 1500]], ['entity_id' => $this->msy->id]))->assertOk();

        $this->assertEquals(8, $this->stock($a, $this->wa));
        $this->assertSame(1, StockBatch::where('stock_document_id', $id)->count());
        $this->assertSame(\App\Models\Entity::opening()->id, (int) StockBatch::where('stock_document_id', $id)->value('entity_id')); // K126
        $this->assertEquals(12000, $this->net('1-2010'));
        $this->assertEquals(-12000, $this->net('5-2201'));
        $this->assertAllJournalsBalanced();
    }

    public function test_edit_item_masuk_is_refused_when_its_stock_was_already_consumed(): void
    {
        $a = $this->product('Kampas A');
        $id = $this->postDoc($this->body('in', [['product_id' => $a->id, 'qty' => 5, 'unit_price' => 1000]], ['entity_id' => $this->msy->id]))->assertOk()->json('id');
        $this->postDoc($this->body('out', [['product_id' => $a->id, 'qty' => 2]]))->assertOk();

        $res = $this->putDoc($id, $this->body('in', [['product_id' => $a->id, 'qty' => 9, 'unit_price' => 1000]], ['entity_id' => $this->msy->id]))->assertStatus(422);
        $this->assertStringContainsString("'Kampas A'", $res->json('message'));
        $this->assertStringContainsString('sudah terpakai', $res->json('message'));
        $this->assertEquals(3, $this->stock($a, $this->wa), 'stok tidak berubah');
        $this->assertSame(1, StockBatch::where('stock_document_id', $id)->count());
        $this->actingAs($this->gudang)->getJson('/api/warehouse/stock-documents/' . $id)->assertOk()->assertJsonPath('blocked_reason', fn ($v) => str_contains($v, 'Kampas A'));
    }

    public function test_edit_with_bad_line_rolls_back_the_reversal_too(): void
    {
        $a = $this->product('Kampas A');
        $this->batch($a, $this->wa, 10, 1000, '2026-12-01');
        $id = $this->postDoc($this->body('out', [['product_id' => $a->id, 'qty' => 4]]))->assertOk()->json('id');

        $this->putDoc($id, $this->body('out', [['product_id' => $a->id, 'qty' => 50]]))->assertStatus(422)->assertJsonPath('rows.0.row', 0);

        $this->assertEquals(6, $this->stock($a, $this->wa), 'pembalikan dibatalkan bersama transaksi');
        $this->assertEquals(4, (float) StockDocument::find($id)->items()->first()->qty);
        $this->assertEquals(4000, $this->net('5-2202'));
    }

    public function test_edit_transfer_moves_back_and_reapplies_and_is_refused_when_destination_used(): void
    {
        $a = $this->product('Kampas A');
        $this->batch($a, $this->wa, 10, 1000, '2026-12-01', $this->blm);
        $id = $this->postDoc($this->body('transfer', [['product_id' => $a->id, 'qty' => 6]]))->assertOk()->json('id');
        $this->assertEquals(4, $this->stock($a, $this->wa));
        $this->assertEquals(6, $this->stock($a, $this->wb));

        $this->putDoc($id, $this->body('transfer', [['product_id' => $a->id, 'qty' => 2]]))->assertOk();
        $this->assertEquals(8, $this->stock($a, $this->wa));
        $this->assertEquals(2, $this->stock($a, $this->wb));
        $this->assertSame(1, StockBatch::where('stock_document_id', $id)->count());
        $this->assertSame(2, \App\Models\PhysicalStockLog::where('stock_document_id', $id)->count(), 'log transfer lama dihapus, log baru ada');

        // stok di gudang tujuan dipakai (Item Keluar dari B) -> dokumen transfer tak bisa dibalik
        $this->postDoc($this->body('out', [['product_id' => $a->id, 'qty' => 1]], ['warehouse_id' => $this->wb->id]))->assertOk();
        $this->putDoc($id, $this->body('transfer', [['product_id' => $a->id, 'qty' => 1]]))->assertStatus(422);
        $this->assertEquals(8, $this->stock($a, $this->wa));
    }

    public function test_cancel_document_restores_stock_and_blocks_further_edit(): void
    {
        $a = $this->product('Kampas A');
        $this->batch($a, $this->wa, 10, 1000, '2026-12-01');
        $id = $this->postDoc($this->body('out', [['product_id' => $a->id, 'qty' => 4]]))->assertOk()->json('id');

        $this->actingAs($this->gudang)->postJson("/api/warehouse/stock-documents/{$id}/cancel")->assertOk();
        $this->assertEquals(10, $this->stock($a, $this->wa));
        $this->assertSame('cancelled', StockDocument::find($id)->status);
        $this->assertEquals(0, $this->net('5-2202'));
        $this->assertAllJournalsBalanced();
        $this->putDoc($id, $this->body('out', [['product_id' => $a->id, 'qty' => 1]]))->assertStatus(422);
        $this->actingAs($this->gudang)->postJson("/api/warehouse/stock-documents/{$id}/cancel")->assertStatus(422);
    }

    public function test_history_list_filters_and_detail_shows_lines_and_batches(): void
    {
        $a = $this->product('Kampas Depan');
        $b = $this->product('Oli Mesin');
        $this->batch($a, $this->wa, 10, 1000, '2026-12-01');
        $in = $this->postDoc($this->body('in', [['product_id' => $b->id, 'qty' => 3, 'unit_price' => 900]], ['entity_id' => $this->msy->id]))->assertOk()->json('id');
        $this->postDoc($this->body('out', [['product_id' => $a->id, 'qty' => 2]]))->assertOk();

        $u = $this->actingAs($this->gudang);
        $this->assertSame(1, $u->getJson('/api/warehouse/stock-documents?type=in')->assertOk()->json('total'));
        $this->assertSame(2, $u->getJson('/api/warehouse/stock-documents')->json('total'));
        $this->assertSame(1, $u->getJson('/api/warehouse/stock-documents?q=Oli')->json('total'));
        $this->assertSame(0, $u->getJson('/api/warehouse/stock-documents?date_from=2027-01-01')->json('total'));
        $this->assertSame(0, $u->getJson('/api/warehouse/stock-documents?warehouse_id=' . $this->wb->id)->json('total'));

        $d = $u->getJson('/api/warehouse/stock-documents/' . $in)->assertOk();
        $d->assertJsonPath('items.0.name', 'Oli Mesin')->assertJsonPath('batches.0.type', 'in_stock')->assertJsonPath('warehouse', 'Gudang A');
        $this->assertEquals(3, $d->json('items.0.qty'));
        $this->assertEquals(3, $d->json('batches.0.batch_remaining'));
    }

    public function test_single_item_endpoint_still_works(): void
    {
        $a = $this->product('Kampas A');
        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $a->id, 'quantity' => 2, 'purchase_price' => 1000, 'to_warehouse_id' => $this->wa->id, 'entity_id' => $this->msy->id,
        ])->assertOk();
        $this->assertEquals(2, $this->stock($a, $this->wa));
    }

    public function test_300_line_document_saves_in_one_go(): void
    {
        $items = [];
        for ($i = 1; $i <= 300; $i++) {
            $p = $this->product('Barang ' . $i, 'SKU-' . $i);
            $items[] = ['product_id' => $p->id, 'qty' => $i % 7 + 1, 'unit_price' => 1000 + $i];
        }
        $res = $this->postDoc($this->body('in', $items, ['entity_id' => $this->msy->id]))->assertOk();
        $this->assertSame(300, StockBatch::where('stock_document_id', $res->json('id'))->count());
        $this->assertSame(300, StockDocument::find($res->json('id'))->items()->count());
        $expected = array_sum(array_map(fn ($it) => $it['qty'] * $it['unit_price'], $items));
        $this->assertEquals($expected, $this->net('1-2010'));

        $out = collect($items)->map(fn ($it) => ['product_id' => $it['product_id'], 'qty' => $it['qty']])->all();
        $this->postDoc($this->body('out', $out))->assertOk();
        $this->assertEquals(0, StockBatch::sum('quantity_remaining'));
        $this->assertEquals(0, $this->net('1-2010'));
        $this->assertAllJournalsBalanced();
    }

    public function test_pages_mount_the_document_component_and_keep_opname_form(): void
    {
        $dash = $this->actingAs($this->gudang)->get('/dashboard-warehouse')->assertOk()->getContent();
        $this->assertStringContainsString('id="sd-in"', $dash);
        $this->assertStringContainsString('id="sd-out"', $dash);
        $this->assertStringContainsString('id="sd-transfer"', $dash);
        $this->assertStringContainsString('js/stock-document.js', $dash);
        $this->assertStringContainsString('id="mv-form-fields"', $dash); // formulir satu barang tinggal untuk Stock Opname
        $tr = $this->actingAs($this->gudang)->get('/warehouse/transfer')->assertOk()->getContent();
        $this->assertStringContainsString("StockDocument.mount(document.getElementById('sd-transfer'), { type: 'transfer' })", $tr);
    }
}
