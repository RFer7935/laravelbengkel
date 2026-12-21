<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnitConversion;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceCostService;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * K204: "Harga Modal Faktur" = modal per pcs dari faktur pembelian saja (lapisan faktur tertua yang masih ada stok),
 * ikut buka-tutup Harga Modal; kolom Modal / pcs di form + Detail Bon; cari faktur lewat nama produk / barcode.
 */
class K204HargaModalFakturTest extends TestCase
{
    private User $admin;
    private Entity $entity;
    private Warehouse $wh;
    private Supplier $supplier;
    private Unit $pcs;
    private Unit $dus;
    private Product $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true, 'password' => Hash::make('admin-pass-123'),
        ]);
        $this->entity = Entity::create(['name' => 'MSY', 'is_active' => true, 'kind' => 'owner']);
        $this->wh = Warehouse::create(['entity_id' => $this->entity->id, 'name' => 'Gudang A', 'code' => 'WH-A', 'is_active' => true]);
        $this->supplier = Supplier::create(['name' => 'Supplier Satu']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $this->dus = Unit::create(['name' => 'Dus', 'abbreviation' => 'Dus']);
        $this->p = $this->product('Oli Mesin 1L', 'SKU-OLI');
    }

    private function product(string $name, string $sku, ?string $barcode = null): Product
    {
        $p = Product::create([
            'sku' => $sku, 'name' => $name,
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'Honda'])->id,
            'base_unit_id' => $this->pcs->id, 'product_type' => 'product', 'price_tier_1' => 50000,
        ]);
        if ($barcode) {
            ProductBarcode::create(['product_id' => $p->id, 'barcode' => $barcode]);
        }

        return $p;
    }

    /** Simpan bon lewat endpoint asli (batch + jurnal dibuat seperti di toko). */
    private function bon(array $items, array $extra = []): int
    {
        static $n = 0;
        $n++;
        $payload = array_merge([
            'receipt_number' => 'K204-' . $n, 'supplier_id' => $this->supplier->id, 'entity_id' => $this->entity->id,
            'warehouse_id' => $this->wh->id, 'received_date' => '2026-12-01', 'tax_mode' => 'non',
            'items' => array_map(fn ($i) => $i + ['product_id' => $this->p->id, 'unit_id' => $this->pcs->id], $items),
        ], $extra);

        return $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', $payload)->assertOk()->json('data.receiving_id');
    }

    private function cost(?Product $p = null): ?float
    {
        $p ??= $this->p;

        return app(InvoiceCostService::class)->activeCosts([$p->id])[$p->id];
    }

    private function batches(int $receivingId)
    {
        return StockBatch::where('receiving_id', $receivingId)->orderBy('id')->get();
    }

    // ───── lapisan faktur ─────

    public function test_no_invoice_is_null_and_never_falls_back_to_het_or_manual_modal(): void
    {
        $this->p->hpp = 99999;
        $this->p->het_price = 88888;
        $this->p->save();

        $this->assertNull($this->cost());
        $this->assertNull(app(InvoiceCostService::class)->productHistory($this->p->id)['cost']);
    }

    public function test_opening_stock_and_item_masuk_batches_are_excluded(): void
    {
        $opening = Entity::opening();
        // Saldo Awal impor, Item Masuk (stock_document), dan batch bon yang entitasnya Modal Awal: tidak ada yang boleh terhitung.
        foreach ([['batch_code' => 'STOK-AWAL'], ['batch_code' => null]] as $extra) {
            StockBatch::create($extra + [
                'product_id' => $this->p->id, 'entity_id' => $opening->id, 'warehouse_id' => $this->wh->id,
                'purchase_price' => 5000, 'unit_cost' => 5000, 'quantity_received' => 10, 'quantity_remaining' => 10, 'unit_id' => $this->pcs->id, 'received_at' => now(),
            ]);
        }
        StockBatch::create([
            'product_id' => $this->p->id, 'entity_id' => $this->entity->id, 'warehouse_id' => $this->wh->id,
            'purchase_price' => 6000, 'unit_cost' => 6000, 'quantity_received' => 4, 'quantity_remaining' => 4, 'unit_id' => $this->pcs->id, 'received_at' => now(),
        ]); // tanpa receiving_id (opname lebih / penyesuaian)

        $this->assertNull($this->cost());

        $id = $this->bon([['quantity' => 10, 'purchase_price' => 12000]]);
        $this->assertSame(12000.0, $this->cost()); // hanya lapisan faktur, bukan 5000/6000
        $this->assertCount(1, app(InvoiceCostService::class)->productHistory($this->p->id)['layers']);
        $this->assertNotNull($id);
    }

    public function test_invoice_then_partly_sold_still_uses_that_layer(): void
    {
        $id = $this->bon([['quantity' => 10, 'purchase_price' => 10000]]);
        $this->assertSame(10000.0, $this->cost());

        $this->batches($id)->first()->update(['quantity_remaining' => 3]); // sebagian terjual
        $this->assertSame(10000.0, $this->cost());
    }

    public function test_oldest_invoice_date_wins_then_next_layer_when_sold_out_then_null(): void
    {
        $newer = $this->bon([['quantity' => 5, 'purchase_price' => 12000]], ['received_date' => '2026-12-05']);
        $older = $this->bon([['quantity' => 5, 'purchase_price' => 10000]], ['received_date' => '2026-12-01']); // id lebih besar, tanggal faktur lebih lama

        $this->assertSame(10000.0, $this->cost()); // tertua menurut tanggal faktur, bukan id

        $this->batches($older)->first()->update(['quantity_remaining' => 0]);
        $this->assertSame(12000.0, $this->cost());

        $this->batches($newer)->first()->update(['quantity_remaining' => 0]);
        $this->assertNull($this->cost()); // semua habis: bukan faktur lama yang sudah habis
    }

    public function test_two_lines_of_same_product_in_one_bon_pair_by_order(): void
    {
        $id = $this->bon([
            ['quantity' => 5, 'purchase_price' => 10000],
            ['quantity' => 5, 'purchase_price' => 20000],
        ]);
        $this->assertSame(10000.0, $this->cost());

        $this->batches($id)->first()->update(['quantity_remaining' => 0]);
        $this->assertSame(20000.0, $this->cost());
    }

    public function test_transferred_invoice_stock_keeps_its_invoice_layer(): void
    {
        $id = $this->bon([['quantity' => 6, 'purchase_price' => 10000]]);
        $src = $this->batches($id)->first();
        $wh2 = Warehouse::create(['entity_id' => $this->entity->id, 'name' => 'Gudang B', 'code' => 'WH-B', 'is_active' => true]);
        // sama dengan StockDocumentService::applyTransfer: batch tujuan ber-batch_code TRF-<id sumber>, tanpa receiving_id
        $src->update(['quantity_remaining' => 0]);
        $dest = StockBatch::create([
            'product_id' => $this->p->id, 'entity_id' => $src->entity_id, 'warehouse_id' => $wh2->id, 'supplier_id' => $src->supplier_id,
            'purchase_price' => $src->purchase_price, 'unit_cost' => $src->unit_cost, 'batch_code' => 'TRF-' . $src->id,
            'quantity_received' => 6, 'quantity_remaining' => 6, 'unit_id' => $src->unit_id, 'received_at' => $src->received_at,
        ]);

        $this->assertSame(10000.0, $this->cost());
        $layers = collect(app(InvoiceCostService::class)->productHistory($this->p->id)['layers']);
        $this->assertTrue($layers->firstWhere('batch_id', $dest->id)['active']); // lapisan hasil pindah gudang = lapisan faktur yang sama
        $this->assertEquals(10000, $layers->firstWhere('batch_id', $dest->id)['modal']);

        // pindah dari Saldo Awal tetap bukan faktur
        $other = $this->product('Busi', 'SKU-BUSI');
        $o = StockBatch::create([
            'product_id' => $other->id, 'entity_id' => Entity::opening()->id, 'warehouse_id' => $this->wh->id, 'purchase_price' => 1, 'unit_cost' => 1,
            'quantity_received' => 0, 'quantity_remaining' => 0, 'unit_id' => $this->pcs->id, 'received_at' => now(),
        ]);
        StockBatch::create([
            'product_id' => $other->id, 'entity_id' => Entity::opening()->id, 'warehouse_id' => $wh2->id, 'purchase_price' => 1, 'unit_cost' => 1, 'batch_code' => 'TRF-' . $o->id,
            'quantity_received' => 3, 'quantity_remaining' => 3, 'unit_id' => $this->pcs->id, 'received_at' => now(),
        ]);
        $this->assertNull($this->cost($other));
    }

    // ───── rumus ─────

    public function test_ppn_include_exclude_non(): void
    {
        $non = $this->bon([['quantity' => 10, 'purchase_price' => 10000]], ['tax_mode' => 'non']);
        $this->assertSame(10000.0, $this->cost());
        $this->batches($non)->first()->update(['quantity_remaining' => 0]);

        // exclude: harga 10.000 + PPN 11% ditambahkan = 11.100
        $ex = $this->bon([['quantity' => 10, 'purchase_price' => 10000]], ['tax_mode' => 'exclude', 'pajak_persen' => 11, 'pajak_nominal' => 11000]);
        $this->assertSame(11100.0, $this->cost());
        $this->batches($ex)->first()->update(['quantity_remaining' => 0]);

        // include: harga 11.100 sudah memuat PPN, TIDAK ditambah lagi
        $this->bon([['quantity' => 10, 'purchase_price' => 11100]], ['tax_mode' => 'include', 'pajak_persen' => 11]);
        $this->assertSame(11100.0, $this->cost());
    }

    public function test_multi_level_discount_applies_all_four_levels(): void
    {
        // 100.000 x 2 pcs, potongan 10% + 5% + 10% + 10% = 100000 x .9 x .95 x .9 x .9 = 69.255 per pcs
        $this->bon([['quantity' => 2, 'purchase_price' => 100000, 'discount_percent' => 10, 'second_discount_percent' => 5, 'third_discount_percent' => 10, 'fourth_discount_percent' => 10]]);
        $this->assertEqualsWithDelta(69255.0, $this->cost(), 0.001);
    }

    public function test_unit_conversion_dus_to_pcs(): void
    {
        ProductUnitConversion::create(['product_id' => $this->p->id, 'from_unit_id' => $this->dus->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 12]);
        $this->bon([['quantity' => 2, 'unit_id' => $this->dus->id, 'purchase_price' => 120000]]); // 2 dus = 24 pcs, 240.000

        $this->assertSame(10000.0, $this->cost()); // per PCS, bukan per dus
        $this->assertEquals(24, StockBatch::where('product_id', $this->p->id)->value('quantity_received'));
    }

    public function test_biaya_lain_is_split_equally_per_pcs_and_pot_faktur_by_value_and_total_reconciles(): void
    {
        $b = $this->product('Busi NGK', 'SKU-BUSI');
        $id = $this->bon([
            ['product_id' => $this->p->id, 'quantity' => 10, 'purchase_price' => 10000],   // 100.000
            ['product_id' => $b->id, 'quantity' => 30, 'purchase_price' => 20000],        // 600.000
        ], ['pot_faktur' => 70000, 'biaya_lain' => 4000, 'tax_mode' => 'non']);

        // Biaya lain 4.000 / 40 pcs = 100 per pcs (rata, bukan menurut nilai); Pot Faktur 70.000 menurut nilai: 1.000 dan 2.000 per pcs.
        $this->assertSame(10000 - 1000 + 100.0, $this->cost($this->p));
        $this->assertSame(20000 - 2000 + 100.0, $this->cost($b));

        $rec = GoodsReceiving::findOrFail($id);
        $rows = app(InvoiceCostService::class)->forReceiving($rec);
        $sum = collect($rows)->sum(fn ($r) => $r['modal'] * $r['pcs']);
        $this->assertEqualsWithDelta((float) $rec->total_akhir, $sum, 0.01); // 634.000 = total_akhir bon
    }

    public function test_total_reconciles_with_exclude_ppn_and_pot_faktur(): void
    {
        $b = $this->product('Kampas', 'SKU-KAM');
        $id = $this->bon([
            ['product_id' => $this->p->id, 'quantity' => 7, 'purchase_price' => 13333, 'discount_percent' => 7],
            ['product_id' => $b->id, 'quantity' => 3, 'purchase_price' => 45000],
        ], ['pot_faktur' => 5000, 'biaya_lain' => 7777, 'tax_mode' => 'exclude', 'pajak_persen' => 11, 'pajak_nominal' => 25000]);

        $rec = GoodsReceiving::findOrFail($id);
        $rows = app(InvoiceCostService::class)->forReceiving($rec);
        $sum = collect($rows)->sum(fn ($r) => $r['modal'] * $r['pcs']);
        $this->assertEqualsWithDelta((float) $rec->total_akhir, $sum, 0.01);
        foreach ($rows as $r) { // langkah hitung selalu menjumlah ke modal
            $this->assertEqualsWithDelta($r['modal'], $r['harga'] - $r['diskon'] - $r['pot'] + $r['biaya'] + $r['ppn'], 0.001);
        }
    }

    public function test_receiving_detail_has_modal_per_pcs_and_live_preview_matches_it(): void
    {
        $id = $this->bon([
            ['quantity' => 10, 'purchase_price' => 10000, 'discount_percent' => 5],
        ], ['pot_faktur' => 1000, 'biaya_lain' => 500, 'tax_mode' => 'exclude', 'pajak_persen' => 11, 'pajak_nominal' => 10000]);

        $detail = $this->getJson("/api/warehouse/receiving-detail/{$id}")->assertOk()->json('items.0');
        $this->assertNotNull($detail['modal_per_pcs']);

        $rec = GoodsReceiving::findOrFail($id);
        $item = $rec->items()->first();
        $preview = $this->postJson('/api/warehouse/receiving-modal-preview', [
            'lines' => [['total' => (float) $item->total_price, 'pcs' => (float) $item->quantity_in_base_unit]],
            'pot_faktur' => 1000, 'biaya_lain' => 500, 'tax_mode' => 'exclude', 'pajak_nominal' => 10000,
        ])->assertOk()->json('modal.0');

        $this->assertEqualsWithDelta($detail['modal_per_pcs'], $preview, 0.0001); // satu rumus: form = detail bon
        $this->postJson('/api/warehouse/receiving-modal-preview', ['lines' => 'x'])->assertStatus(422);
    }

    // ───── buka-tutup Harga Modal ─────

    public function test_figure_follows_the_same_unlock_as_harga_modal(): void
    {
        $this->bon([['quantity' => 10, 'purchase_price' => 10000]]);
        $url = '/api/warehouse/search-products?ids[]=' . $this->p->id;
        $one = fn () => collect(json_decode($this->getJson($url)->assertOk()->getContent(), true))->firstWhere('id', $this->p->id);

        // super admin langsung melihat
        $this->actingAs($this->admin);
        $this->assertSame(10000.0, (float) $one()['harga_modal_faktur']);

        foreach (['kasir', 'gudang'] as $role) {
            $u = User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
            $this->actingAs($u);
            $hist = "/api/warehouse/products/{$this->p->id}/harga-modal-faktur";
            $inWarehouse = $role === 'gudang'; // kasir tidak punya akses layar Gudang (kecuali saklar Item Masuk/Keluar); ia melihatnya lewat /api/products

            if ($inWarehouse) {
                $row = $one();
                $this->assertArrayNotHasKey('harga_modal_faktur', $row, $role . ' terkunci');
                $this->assertTrue($row['hpp_locked']);
                $this->getJson($hist)->assertForbidden();
            }
            $this->getJson("/api/products/{$this->p->id}")->assertOk()->assertJsonMissingPath('harga_modal_faktur');

            $this->postJson('/api/hpp/unlock', ['password' => 'admin-pass-123'])->assertOk();
            if ($inWarehouse) {
                $this->assertSame(10000.0, (float) $one()['harga_modal_faktur'], $role . ' terbuka');
                $this->getJson($hist)->assertOk()->assertJsonPath('cost', 10000);
            }
            $this->assertSame(10000.0, (float) $this->getJson("/api/products/{$this->p->id}")->json('harga_modal_faktur'));

            $this->postJson('/api/hpp/lock')->assertOk();
            if ($inWarehouse) {
                $this->assertArrayNotHasKey('harga_modal_faktur', $one(), $role . ' dikunci lagi');
                $this->getJson($hist)->assertForbidden();
            }
            $this->getJson("/api/products/{$this->p->id}")->assertOk()->assertJsonMissingPath('harga_modal_faktur');
        }

        // pegawai tidak pernah melihat
        $pegawai = User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id, 'is_active' => true]);
        $this->actingAs($pegawai);
        $this->getJson("/api/warehouse/products/{$this->p->id}/harga-modal-faktur")->assertForbidden();
        $this->assertStringNotContainsString('harga_modal_faktur', $this->getJson($url)->getContent());
    }

    public function test_popup_payload_marks_active_layer_and_shows_steps(): void
    {
        $this->bon([['quantity' => 4, 'purchase_price' => 10000]], ['received_date' => '2026-12-01', 'no_faktur' => 'FK-A']);
        $this->bon([['quantity' => 6, 'purchase_price' => 12000]], ['received_date' => '2026-12-05', 'no_faktur' => 'FK-B']);

        $d = $this->actingAs($this->admin)->getJson("/api/warehouse/products/{$this->p->id}/harga-modal-faktur")->assertOk()->json();
        $this->assertEquals(10000, $d['cost']);
        $this->assertCount(2, $d['layers']);
        $this->assertTrue($d['layers'][0]['active']);
        $this->assertFalse($d['layers'][1]['active']);
        $this->assertSame('FK-A', $d['layers'][0]['no_faktur']);
        $this->assertSame('01/12/2026', $d['layers'][0]['received_date']);
        $this->assertSame('Supplier Satu', $d['layers'][0]['supplier']);
        $this->assertEquals(4, $d['layers'][0]['qty_in']);
        $this->assertEquals(12000, $d['layers'][1]['modal']);
        $last = end($d['calculation']['steps']);
        $this->assertSame('=', $last['sign']);
        $this->assertEquals(10000, $last['value']);
    }

    public function test_figure_does_not_touch_stock_batches_or_manual_modal(): void
    {
        $this->p->hpp = 77000;
        $this->p->save();
        $this->bon([['quantity' => 10, 'purchase_price' => 10000]], ['tax_mode' => 'exclude', 'pajak_persen' => 11, 'pajak_nominal' => 11000]);
        $before = StockBatch::where('product_id', $this->p->id)->get(['id', 'unit_cost', 'purchase_price', 'quantity_received', 'quantity_remaining'])->toArray();

        $this->assertSame(11100.0, $this->cost());
        $this->actingAs($this->admin)->getJson("/api/warehouse/products/{$this->p->id}/harga-modal-faktur")->assertOk();
        $this->getJson('/api/warehouse/search-products?ids[]=' . $this->p->id)->assertOk();

        $this->assertSame($before, StockBatch::where('product_id', $this->p->id)->get(['id', 'unit_cost', 'purchase_price', 'quantity_received', 'quantity_remaining'])->toArray());
        $this->assertEquals(10000, StockBatch::where('product_id', $this->p->id)->value('unit_cost')); // HPP penjualan (LIFO) tanpa PPN, tetap
        $this->assertEquals(77000, Product::find($this->p->id)->hpp); // Harga Modal manual tetap
    }

    // ───── pencarian bon ─────

    public function test_receiving_history_searches_product_name_and_barcode_of_lines(): void
    {
        $oli = $this->product('Oli Yamalube Super', 'SKU-YL', '8991234500011');
        $busi = $this->product('Busi Iridium', 'SKU-BI', '8995555000099');
        $a = $this->bon([['product_id' => $oli->id, 'quantity' => 2, 'purchase_price' => 50000]]);
        $b = $this->bon([['product_id' => $busi->id, 'quantity' => 2, 'purchase_price' => 70000]]);

        $ids = fn (string $q) => collect($this->actingAs($this->admin)->getJson('/api/warehouse/receiving-history?q=' . urlencode($q))->assertOk()->json())->pluck('id')->all();

        $this->assertSame([$a], $ids('yamalube'));          // nama produk
        $this->assertSame([$b], $ids('IRIDIUM'));           // tidak peka huruf besar/kecil
        $this->assertSame([$a], $ids('8991234500011'));     // barcode
        $this->assertSame([$b], $ids('8995555'));           // sebagian barcode
        $this->assertSame([], $ids('tidak-ada-produk-ini'));
        $this->assertSame([$a], $ids(GoodsReceiving::find($a)->receipt_number)); // pencarian lama tetap jalan
    }

    // ───── tampilan ─────

    public function test_views_carry_the_new_columns_and_popup(): void
    {
        $create = $this->actingAs($this->admin)->get('/warehouse/receiving/create')->assertOk();
        $create->assertSee('Modal / pcs', false)->assertSee('row_modal_', false)->assertSee('/api/warehouse/receiving-modal-preview', false);

        $this->get('/warehouse/receiving')->assertOk()
            ->assertSee('Modal Produk / pcs', false)->assertSee('modal_per_pcs', false)->assertSee('nama produk, barcode', false);

        $wh = $this->get('/dashboard-warehouse')->assertOk();
        $wh->assertSee('openModalFaktur', false)->assertSee('mf-modal', false)->assertSee('Harga Modal Faktur', false)->assertSee('showModalFaktur: true', false);

        $js = file_get_contents(public_path('js/hpp-toggle.js'));
        $this->assertStringContainsString('renderFaktur', $js);
        $this->assertStringContainsString('Lihat asal angka ini', $js);
        $this->assertStringContainsString('showModalFaktur', file_get_contents(public_path('js/product-card.js')));
    }
}
