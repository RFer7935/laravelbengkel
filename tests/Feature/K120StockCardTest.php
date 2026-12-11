<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FifoStockService;
use App\Services\StockCardService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K120: kartu stok harus memuat SETIAP gerakan stok tepat sekali (item keluar/masuk tanpa faktur,
 * dokumen stok, penyesuaian, nol Saldo Awal, void), dan saldo akhir kartu = stok fisik.
 */
class K120StockCardTest extends TestCase
{
    use RefreshDatabase;

    protected User $gudang;
    protected Warehouse $wa;
    protected Warehouse $wb;
    protected Unit $unit;
    protected Entity $msy;
    protected Entity $opening;
    protected Product $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id, 'is_active' => true]);
        $this->wa = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $this->wb = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->msy = Entity::where('code', 'MSY')->firstOrFail();
        $this->opening = Entity::opening();
        $this->p = Product::create([
            'name' => 'Ban 130/70-13', 'sku' => 'BAN-1', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 80000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
    }

    private function batch(Entity $owner, Warehouse $w, float $qty, $at, array $extra = []): StockBatch
    {
        return StockBatch::create($extra + [
            'product_id' => $this->p->id, 'entity_id' => $owner->id, 'warehouse_id' => $w->id,
            'purchase_price' => 1000, 'unit_cost' => 1000, 'quantity_received' => $qty, 'quantity_remaining' => $qty,
            'unit_id' => $this->unit->id, 'received_at' => $at,
        ]);
    }

    private function move(array $body)
    {
        return $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-move', $body);
    }

    private function card(?Warehouse $w = null, ?string $from = null): array
    {
        return (new StockCardService())->getStockCard($this->p->id, $w?->id, $from);
    }

    /** Kartu harus selaras dengan stok fisik dan tiap baris punya jenis. */
    private function assertReconciled(array $card, float $physical): void
    {
        $this->assertEqualsWithDelta($physical, $card['actual_stock'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $card['variance'], 0.0001, 'kartu stok tidak sama dengan stok fisik');
    }

    private function types(array $card): array
    {
        return collect($card['ledger'])->pluck('type')->all();
    }

    // ── Tes penjaga: event baru wajib diklasifikasikan ──

    public function test_every_event_type_written_in_app_is_classified_by_stock_card(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($files as $f) {
            if ($f->getExtension() !== 'php' || $f->getFilename() === 'StockCardService.php') {
                continue;
            }
            $src = file_get_contents($f->getPathname());
            // 'event_type' => <ekspresi sebaris>
            if (preg_match_all("/'event_type'\\s*=>\\s*([^\\n]+)/", $src, $m)) {
                foreach ($m[1] as $expr) {
                    $expr = preg_replace("/,\\s*'[a-z_]+'\\s*=>.*/", '', $expr); // buang kolom berikutnya di baris yang sama
                    preg_match_all("/'([a-z]+(?:_[a-z]+)+)'/", $expr, $q);
                    $found = array_merge($found, $q[1]);
                }
            }
            // $this->log($doc, $p, ..., 'stock_move_out', ...)
            if (preg_match_all("/->log\\([^;\\n]*?'((?:[a-z]+_)+[a-z]+)'/", $src, $m)) {
                $found = array_merge($found, $m[1]);
            }
            // [$event, $wid, $chg, $note] daftar: ['transfer_out', $x, -$y, "..."]
            if (preg_match_all("/\\[\\s*'([a-z]+(?:_[a-z]+)+)',\\s*\\$[^,]+,\\s*-?\\$[^,]+,\\s*[\"']/", $src, $m)) {
                $found = array_merge($found, $m[1]);
            }
            // shortcut: awalan 'stock_move_' . $type, jenis yang mungkin = in/out (opname ditulis sebagai opname_*)
            if (str_contains($src, "'stock_move_' .")) {
                $found = array_merge($found, ['stock_move_in', 'stock_move_out']);
            }
        }
        $found = array_values(array_diff(array_unique($found), ['event_type'])); // 'event_type' = kunci array di PhysicalStockLog::record, bukan nilai
        $this->assertContains('stock_move_out', $found, 'pemindai tidak menemukan event yang pasti ada');
        $this->assertContains('transfer_in', $found);
        $this->assertContains('adjust_shortage', $found);

        $known = array_merge(StockCardService::MUTASI_EVENTS, StockCardService::INFO_EVENTS, StockCardService::BATCH_EVENTS);
        $this->assertSame([], array_values(array_diff($found, $known)),
            'physical_stock_logs.event_type belum diklasifikasikan di StockCardService (tampilkan di MUTASI_EVENTS/INFO_EVENTS, atau BATCH_EVENTS bila sudah terwakili stock_batches)');
    }

    // ── Item keluar (laporan klien 11 Des) ──

    public function test_item_keluar_auto_cuts_newer_stock_first_and_shows_on_card(): void
    {
        // Kasus foto klien: Stok Awal 1 + penerimaan bon 2, lalu Item Keluar 1.
        $open = $this->batch($this->opening, $this->wa, 1, now()->subMonths(3), ['batch_code' => 'STOK-AWAL']);
        $rcv = $this->batch($this->msy, $this->wa, 2, now()->subDay());

        $this->move(['type' => 'out', 'product_id' => $this->p->id, 'quantity' => 1, 'from_warehouse_id' => $this->wa->id, 'opening_mode' => 'auto', 'notes' => 'pakai sendiri'])->assertOk();

        $this->assertEquals(1, $open->fresh()->quantity_remaining, 'LIFO: Saldo Awal paling akhir');
        $this->assertEquals(1, $rcv->fresh()->quantity_remaining);
        $card = $this->card($this->wa);
        $this->assertContains('Item Keluar', $this->types($card));
        $this->assertEquals(2, $card['ending_stock']);
        $this->assertReconciled($card, 2);
        $this->assertReconciled($this->card(), 2);
    }

    public function test_item_keluar_skip_opening_shows_zeroing_and_out_rows(): void
    {
        $this->batch($this->opening, $this->wa, 3, now()->subMonths(3));
        $this->batch($this->msy, $this->wa, 5, now()->subDay());

        $this->move(['type' => 'out', 'product_id' => $this->p->id, 'quantity' => 2, 'from_warehouse_id' => $this->wa->id, 'opening_mode' => 'skip_opening'])->assertOk();

        $card = $this->card($this->wa);
        $this->assertContains('Saldo Awal Dinolkan', $this->types($card));
        $this->assertContains('Item Keluar', $this->types($card));
        $this->assertReconciled($card, 3);
    }

    public function test_item_keluar_before_date_from_is_in_beginning_balance(): void
    {
        $this->batch($this->msy, $this->wa, 5, now()->subDays(10));
        $this->move(['type' => 'out', 'product_id' => $this->p->id, 'quantity' => 2, 'from_warehouse_id' => $this->wa->id])->assertOk();
        \App\Models\PhysicalStockLog::query()->update(['created_at' => now()->subDays(5)]);

        $card = $this->card($this->wa, now()->subDay()->toDateString());
        $this->assertEquals(3, $card['beginning_stock']);
        $this->assertReconciled($card, 3);
    }

    // ── Item masuk tanpa faktur: tepat sekali ──

    public function test_item_masuk_without_invoice_appears_once(): void
    {
        $this->move(['type' => 'in', 'product_id' => $this->p->id, 'quantity' => 4, 'to_warehouse_id' => $this->wa->id, 'purchase_price' => 1000, 'entity_id' => $this->msy->id])->assertOk();

        $card = $this->card($this->wa);
        $this->assertCount(1, $card['ledger']);
        $this->assertEquals(4, $card['ending_stock']);
        $this->assertReconciled($card, 4);
    }

    public function test_item_masuk_document_is_labelled_with_its_number_not_opname(): void
    {
        $this->doc('in', [['product_id' => $this->p->id, 'qty' => 2, 'unit_price' => 1000]], ['entity_id' => $this->msy->id, 'note' => 'titipan'])->assertOk();
        $number = \App\Models\StockDocument::firstOrFail()->number;

        $row = collect($this->card($this->wa)['ledger'])->firstWhere('type', 'Item Masuk');
        $this->assertNotNull($row, 'baris dokumen Item Masuk harus berlabel Item Masuk');
        $this->assertSame($number, $row['document_no']);
        $this->assertStringContainsString('titipan', $row['description']);
        $this->assertStringNotContainsString('Opname', $row['type']);
    }

    public function test_batch_without_source_is_stok_masuk_and_opname_surplus_is_opname_lebih(): void
    {
        $this->batch($this->msy, $this->wa, 5, now()->subDay());
        $this->assertContains('Stok Masuk', $this->types($this->card($this->wa)));

        $this->move(['type' => 'opname', 'product_id' => $this->p->id, 'quantity' => 8, 'warehouse_id' => $this->wa->id])->assertOk();
        $this->assertContains('Opname Lebih', $this->types($this->card($this->wa)));
    }

    public function test_stock_opname_via_stock_move_surplus_and_shortage(): void
    {
        $this->batch($this->msy, $this->wa, 5, now()->subDay());

        $this->move(['type' => 'opname', 'product_id' => $this->p->id, 'quantity' => 8, 'warehouse_id' => $this->wa->id])->assertOk();
        $card = $this->card($this->wa);
        $this->assertCount(2, $card['ledger'], 'surplus: batch sekali, log tidak diulang');
        $this->assertReconciled($card, 8);

        $this->move(['type' => 'opname', 'product_id' => $this->p->id, 'quantity' => 6, 'warehouse_id' => $this->wa->id])->assertOk();
        $card = $this->card($this->wa);
        $this->assertContains('Opname Shortage', $this->types($card));
        $this->assertReconciled($card, 6);
    }

    public function test_stock_adjust_surplus_and_shortage(): void
    {
        $this->batch($this->msy, $this->wa, 5, now()->subDay());

        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-adjust', ['product_id' => $this->p->id, 'warehouse_id' => $this->wa->id, 'stock' => 7, 'reason' => 'koreksi'])->assertOk();
        $this->assertReconciled($this->card($this->wa), 7);

        $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-adjust', ['product_id' => $this->p->id, 'warehouse_id' => $this->wa->id, 'stock' => 4, 'reason' => 'koreksi'])->assertOk();
        $card = $this->card($this->wa);
        $this->assertContains('Penyesuaian Stok (Kurang)', $this->types($card));
        $this->assertReconciled($card, 4);
    }

    // ── Dokumen stok ──

    private function doc(string $type, array $items, array $over = [])
    {
        return $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-documents', array_merge([
            'type' => $type, 'doc_date' => now()->toDateString(), 'warehouse_id' => $this->wa->id, 'note' => 'uji', 'items' => $items,
        ], $type === 'transfer' ? ['to_warehouse_id' => $this->wb->id] : [], $over));
    }

    public function test_stock_documents_in_out_transfer_appear_and_reconcile(): void
    {
        $this->doc('in', [['product_id' => $this->p->id, 'qty' => 6, 'unit_price' => 1000]], ['entity_id' => $this->msy->id])->assertOk();
        $this->doc('out', [['product_id' => $this->p->id, 'qty' => 2]])->assertOk();
        $this->doc('transfer', [['product_id' => $this->p->id, 'qty' => 1]])->assertOk();

        $a = $this->card($this->wa);
        $this->assertContains('Item Keluar', $this->types($a));
        $this->assertContains('Transfer Keluar', $this->types($a));
        $this->assertReconciled($a, 3);
        $b = $this->card($this->wb);
        $this->assertContains('Transfer Masuk', $this->types($b));
        $this->assertReconciled($b, 1);
        $this->assertReconciled($this->card(), 4);
    }

    public function test_stock_document_out_skip_opening_logs_zeroing_and_reverse_removes_rows(): void
    {
        $this->batch($this->opening, $this->wa, 3, now()->subMonths(3));
        $this->batch($this->msy, $this->wa, 5, now()->subDay());

        $id = $this->doc('out', [['product_id' => $this->p->id, 'qty' => 2, 'opening_mode' => 'skip_opening']])->assertOk()->json('id');
        $card = $this->card($this->wa);
        $this->assertContains('Saldo Awal Dinolkan', $this->types($card));
        $this->assertReconciled($card, 3);

        $this->actingAs($this->gudang)->postJson("/api/warehouse/stock-documents/{$id}/cancel")->assertOk();
        $card = $this->card($this->wa);
        $this->assertNotContains('Item Keluar', $this->types($card));
        $this->assertNotContains('Saldo Awal Dinolkan', $this->types($card));
        $this->assertReconciled($card, 8);
    }

    // ── Void penjualan ──

    public function test_voided_sale_nets_to_zero_on_card(): void
    {
        $b = $this->batch($this->msy, $this->wa, 5, now()->subDay());
        $sale = Sale::create([
            'invoice_number' => 'INV-K120', 'subtotal' => 80000, 'tax_amount' => 0, 'grand_total' => 80000, 'payment_method' => 'cash',
            'cash_received' => 80000, 'change_amount' => 0, 'tax_mode' => 'exclude', 'tax_rate' => 0,
            'status' => Sale::STATUS_COMPLETED, 'bon_status' => 'lunas', 'cashier_id' => $this->gudang->id,
        ]);
        $item = SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $this->p->id, 'quantity' => 2, 'unit_price' => 40000, 'subtotal' => 80000,
            'tax_amount' => 0, 'tax_rate' => 0, 'discount_amount' => 0, 'discount_type' => 'fixed',
        ]);
        $b->decrement('quantity_remaining', 2);
        $item->itemBatches()->create(['stock_batch_id' => $b->id, 'quantity_deducted' => 2, 'hpp_at_sale' => 1000]);
        $this->assertReconciled($this->card($this->wa), 3);

        // urutan nyata void: status 'voided' dulu, baru stok dikembalikan
        $sale->update(['status' => Sale::STATUS_VOIDED]);
        app(FifoStockService::class)->voidSale($sale->fresh());

        $card = $this->card($this->wa);
        $this->assertReconciled($card, 5);
        $this->assertEquals(5, $card['ending_stock']);
    }

    // ── CBD dalam perjalanan ──

    public function test_cbd_not_arrived_shows_info_row_without_changing_balance_then_normal_row_after_arrival(): void
    {
        $sup = Supplier::create(['name' => 'Sup CBD']);
        $this->batch($this->msy, $this->wa, 2, now()->subDay());
        $super = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin'])->id, 'is_active' => true]);
        $this->actingAs($super);
        $id = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'CBD-K120', 'supplier_id' => $sup->id, 'entity_id' => $this->msy->id, 'warehouse_id' => $this->wa->id,
            'received_date' => now()->toDateString(), 'tax_mode' => 'non', 'arrival_status' => 'in_transit',
            'items' => [['product_id' => $this->p->id, 'quantity' => 7, 'unit_id' => $this->unit->id, 'purchase_price' => 1000]],
        ])->assertOk()->json('data.receiving_id');

        $card = $this->card($this->wa);
        $row = collect($card['ledger'])->firstWhere('type', 'Dalam Perjalanan');
        $this->assertNotNull($row);
        $this->assertTrue($row['is_info']);
        $this->assertEquals(7, $row['info_qty']);
        $this->assertSame('CBD-K120', $row['document_no']);
        $this->assertSame($id, $row['source_id']);
        $this->assertStringContainsString('Sup CBD', $row['description']);
        $this->assertEquals(2, $card['ending_stock'], 'barang belum datang tidak mengubah saldo');
        $this->assertEquals(2, $card['total_in']);
        $this->assertReconciled($card, 2);

        $this->postJson("/api/warehouse/receiving/{$id}/arrive")->assertOk();
        $card = $this->card($this->wa);
        $this->assertNotContains('Dalam Perjalanan', $this->types($card));
        $this->assertContains('Penerimaan Bon', $this->types($card));
        $this->assertEquals(9, $card['ending_stock']);
        $this->assertReconciled($card, 9);
    }

    // ── Popup ──

    public function test_popup_offers_auto_lifo_and_skip_opening_only(): void
    {
        $html = file_get_contents(resource_path('views/partials/k95-stock-owner.blade.php'));
        $this->assertStringContainsString("return 'auto'", $html);
        $this->assertStringContainsString('potong stok 2027 dulu, Saldo Awal paling akhir', $html);
        $this->assertStringContainsString('nolkan Saldo Awal, potong stok 2027', $html);
        $this->assertStringNotContainsString("return 'opening_first'", $html);
    }
}
