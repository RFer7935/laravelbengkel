<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** K224: tanda "-" di Harga Modal Faktur bisa diklik untuk membuka riwayat faktur (termasuk yang stoknya habis). */
class K224StripModalFakturTest extends TestCase
{
    /** hpp-toggle.js asli dijalankan di node. */
    public function test_strip_jadi_tombol_riwayat_hanya_saat_terbuka(): void
    {
        $node = (new ExecutableFinder)->find('node');
        if (! $node) {
            $this->markTestSkipped('node tidak tersedia');
        }
        $js = <<<'JS'
const assert = require('assert');
var window = {};
/*SCRIPT*/
const f = window.HppAccess.renderFaktur;
const teks = html => html.replace(/<[^>]*>/g, '');
for (const state of [{}, { hppCanUnlock: true, hppUnlocked: true }]) {
    window.BengkelPro = state;
    for (const val of [null, undefined, '']) {
        const html = f(val, { productId: 7 });
        assert.ok(html.startsWith('<button type="button"'), html);
        assert.ok(html.includes('onclick="event.stopPropagation();window.openModalFaktur&&window.openModalFaktur(7)"'), html);
        assert.ok(html.includes("onkeydown=\"if(event.key!=='Escape')event.stopPropagation()\""), html);
        assert.ok(html.includes('title="Lihat riwayat faktur"') && html.includes('aria-label="Lihat riwayat faktur"'), html);
        assert.strictEqual(teks(html), '-');
        // tanpa perluasan ke atas: di daftar kasir tombol mata Harga Modal tepat di atas "-"
        assert.ok(html.includes('style="padding:0 10px 8px;margin:0 -10px -8px"'), html);
        assert.ok(!f(val, {}).includes('<button'));
        assert.strictEqual(teks(f(val, {})), '-');
    }
    for (const [val, rp] of [[51745, 'Rp 51.745'], [0, 'Rp 0']]) {
        const html = f(val, { productId: 7 });
        assert.strictEqual(teks(html), rp);
        assert.ok(html.includes('title="Lihat asal angka ini"') && !html.includes('riwayat'), html);
    }
}
for (const [state, locked] of [[{ hppCanUnlock: true, hppUnlocked: false }, false], [{ hppCanUnlock: true, hppUnlocked: true }, true]]) {
    window.BengkelPro = state;
    const html = f(null, { productId: 7, locked });
    assert.strictEqual(teks(html), '••••••');
    assert.ok(!html.includes('<button') && !html.includes('openModalFaktur'), html);
}
console.log('ok');
JS;
        $process = new Process([$node]);
        $process->setInput(str_replace('/*SCRIPT*/', file_get_contents(public_path('js/hpp-toggle.js')), $js));
        $process->run();

        $this->assertSame('ok', trim($process->getOutput()), $process->getErrorOutput());
    }

    public function test_riwayat_memuat_faktur_yang_stoknya_habis(): void
    {
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]));
        $entity = Entity::create(['name' => 'MSY', 'is_active' => true, 'kind' => 'owner']);
        $wh = Warehouse::create(['entity_id' => $entity->id, 'name' => 'Gudang A', 'code' => 'WH-A', 'is_active' => true]);
        $supplier = Supplier::create(['name' => 'Supplier Satu']);
        $pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        [$p, $tanpaBon] = array_map(fn ($sku) => Product::create([
            'sku' => $sku, 'name' => $sku, 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $pcs->id, 'product_type' => 'product', 'price_tier_1' => 80000,
        ]), ['SKU-K224', 'SKU-K224-B']);

        $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'K224-1', 'supplier_id' => $supplier->id, 'entity_id' => $entity->id,
            'warehouse_id' => $wh->id, 'received_date' => '2026-12-01', 'tax_mode' => 'non',
            'items' => [['product_id' => $p->id, 'unit_id' => $pcs->id, 'quantity' => 4, 'purchase_price' => 10000]],
        ])->assertOk();
        StockBatch::where('product_id', $p->id)->update(['quantity_remaining' => 0]);
        StockBatch::create([ // Item Masuk: ada stok, tanpa faktur
            'product_id' => $p->id, 'entity_id' => $entity->id, 'warehouse_id' => $wh->id, 'purchase_price' => 12000,
            'unit_cost' => 12000, 'quantity_received' => 5, 'quantity_remaining' => 5, 'unit_id' => $pcs->id, 'received_at' => now(),
        ]);

        $row = collect($this->getJson('/api/products?per_page=50')->assertOk()->json('data'))->firstWhere('id', $p->id);
        $this->assertNull($row['harga_modal_faktur']);

        $h = $this->getJson("/api/warehouse/products/{$p->id}/harga-modal-faktur")->assertOk()->json();
        $this->assertNull($h['cost']);
        $this->assertNull($h['calculation']);
        $this->assertCount(1, $h['layers']);
        $layer = $h['layers'][0];
        $this->assertSame(
            ['01/12/2026', 'K224-1', 'Supplier Satu', 'Gudang A'],
            [$layer['received_date'], $layer['no_faktur'], $layer['supplier'], $layer['warehouse']]
        );
        $this->assertEquals([4, 0, 10000], [$layer['qty_in'], $layer['qty_left'], $layer['modal']]);

        $this->assertSame([], $this->getJson("/api/warehouse/products/{$tanpaBon->id}/harga-modal-faktur")->assertOk()->json('layers'));
    }
}
