<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** K221: total kasir tidak pernah minus karena diskon global, kolom diskon terbaca 7 digit, nama tab tidak kembar. */
class K221DiskonTidakMinusTest extends TestCase
{
    use RefreshDatabase;

    private function bladeKasir(): string
    {
        return file_get_contents(resource_path('views/pos-transaction.blade.php'));
    }

    /** Fungsi JS satu baris, atau dari "function nama(" sampai kurung tutup pada indentasi yang sama. */
    private function fn(string $name): string
    {
        $head = '^( +)(?:async )?function ' . $name . '\(';
        preg_match('/' . $head . '[^\n]*\}$/m', $this->bladeKasir(), $m)
            || preg_match('/' . $head . '.*?^\1\}$/ms', $this->bladeKasir(), $m);
        $this->assertNotEmpty($m, "fungsi $name tidak ditemukan");

        return $m[0];
    }

    /** Isi atribut event pada elemen yang tag-nya memuat $penanda. */
    private function atribut(string $penanda, string $event): string
    {
        preg_match('/' . preg_quote($penanda, '/') . '[^\n]*? ' . $event . '="([^"]*)"/', $this->bladeKasir(), $m);
        $this->assertNotEmpty($m, "atribut $event pada $penanda tidak ditemukan");

        return $m[1];
    }

    public function test_kolom_diskon_lebar_dan_penjaga_dipanggil(): void
    {
        preg_match('/<input[^>]*id="cart-global-discount"[^\n]*class="([^"]*)"/', $this->bladeKasir(), $m);
        $this->assertStringContainsString('w-24', $m[1]);
        $this->assertDoesNotMatchRegularExpression('/\bw-1[24]\b/', $m[1]);
        $this->assertSame(1, preg_match('/fitGlobalDiscount\(\);\s+updateTotals\(\);\s+\}$/', $this->fn('renderCart')));
        $this->assertSame(1, preg_match('/\{\s+fitGlobalDiscount\(\);[^\n]*\s+if \(isEditingSale\(\)\)/', $this->fn('processCheckout')));
    }

    /** Fungsi asli dijalankan di node dengan DOM tiruan. */
    public function test_total_tidak_minus_dan_nama_tab_tidak_kembar(): void
    {
        $node = (new ExecutableFinder)->find('node');
        if (! $node) {
            $this->markTestSkipped('node tidak tersedia');
        }
        preg_match('/^ +\(function \(\) \{\s+const MAX_TABS.*?^ +\}\)\(\);$/ms', $this->bladeKasir(), $engine);
        $this->assertNotEmpty($engine, 'mesin multi-tab tidak ditemukan');
        $functions = implode("\n", array_map(fn ($f) => $this->fn($f), [
            'itemDiscountRp', 'itemSubtotalRp', 'itemTaxable', 'lineTaxable', 'calcTax', 'hitungTotal',
            'setGlobalDiscount', 'fitGlobalDiscount', 'clampGlobalDiscount', 'cartFactor', 'changeQty',
            'removeFromCart', 'bundleLines', 'removeBundle', 'changeBundleQty', 'updateItemPrice', 'updateItemDiscount',
        ]));
        $attributes = json_encode([
            'jenis' => $this->atribut('id="cart-global-discount-type"', 'oninput'),
            'harga' => $this->atribut('data-cart-price="${index}"', 'onblur'),
            'diskonBaris' => $this->atribut('data-cart-discount="${index}"', 'onblur'),
        ]);

        $js = <<<'JS'
const assert = require('assert');
const els = {}, store = {};
const el = () => ({ value: '', checked: true, classList: { add() {}, toggle() {} } });
var window = globalThis;
var document = { getElementById: id => id === 'tab-headers' ? null : (els[id] ||= el()), querySelector: () => null };
var sessionStorage = { getItem: k => store[k] ?? null, setItem: (k, v) => { store[k] = v; } };
var CURRENT_USER_ID = 1, TAB_TIER = { umum: 1 }, TIER_LABEL = {}, defaultTaxMode = 'none';
var cart = [], selectedCustomer = null, selectedMechanic = null, selectedCashierId = 1, activeTier = 1, taxMode = 'none', taxRate = 11, posMode = 'purchase';
var pkpPrev = { shares: [], service: 1 }, pkpFresh = () => false;
var effTier = x => x, normalizeTaxMode = x => x, itemSubtotalFmt = x => x;
var resetServiceState = () => {}, setMode = () => {}, renderMechanicSelect = () => {}, renderCashierSelect = () => {};
var togglePlateRequired = () => {}, updateReceiptCustomerDisplay = () => {}, updateTabVisuals = () => {}, recalculateCartPrices = () => {}, showToast = () => {};
var updateTotals = () => {};
var renderCart = () => { fitGlobalDiscount(); updateTotals(); };
/*FUNCTIONS*/
/*ENGINE*/
const ATTR = /*ATTR*/;
const run = (name, self) => new Function(ATTR[name]).call(self);
const field = () => document.getElementById('cart-global-discount');
const type = () => document.getElementById('cart-global-discount-type').value;
const give = (v, t = 'fixed') => { field().value = String(v); document.getElementById('cart-global-discount-type').value = t; };
const item = (price, qty = 1, more = {}) => ({ product: { name: 'P', stock: 99 }, price, qty, discount: 0, discountType: 'fixed', ...more });
const state = () => { const t = hitungTotal(); return [Number(field().value), type(), t.discountAmt, t.grandTotal]; };
const is = (v, t, disc, total, msg) => assert.deepStrictEqual(state(), [v, t, disc, total], msg);

// hitungTotal: diskon Rp dibatasi subtotal; biaya jasa tetap tertagih
cart = [item(30000)];
for (const mode of ['none', 'exclude', 'include']) {
    taxMode = mode; window.posServiceFee = 0; give(50000);
    let t = hitungTotal(); assert.deepStrictEqual([t.discountAmt, t.grandTotal, t.taxAmt], [30000, 0, 0], mode);
    window.posServiceFee = 10000;
    t = hitungTotal(); assert.strictEqual(t.grandTotal, mode === 'exclude' ? 11100 : 10000, 'jasa ' + mode);
}
window.posServiceFee = 0;
for (const [mode, fixed, pct] of [['none', 25000, 27000], ['exclude', 27750, 29970], ['include', 25000, 27000]]) {
    taxMode = mode;
    give(5000); assert.strictEqual(hitungTotal().grandTotal, fixed, 'Rp sah ' + mode);
    give(10, 'percentage'); assert.strictEqual(hitungTotal().grandTotal, pct, '% ' + mode);
}
taxMode = 'none';

// jumlah diturunkan, barang dihapus
cart = [item(30000, 2), item(10000)]; give(50000);
changeQty(0, -1); is(40000, 'fixed', 40000, 0, 'qty turun');
removeFromCart(1); is(30000, 'fixed', 30000, 0, 'hapus barang');
give(5000); changeQty(0, 1); is(5000, 'fixed', 5000, 55000, 'diskon sah tidak disentuh');
removeFromCart(0); is(0, 'percentage', 0, 0, 'barang terakhir');
cart = [item(10000)]; give(8000); changeQty(0, -1); is(0, 'percentage', 0, 0, 'tombol - sampai habis');
const grup = { key: 'b1', name: 'Paket', qty: 2 };
cart = [item(20000, 2, { bundle: grup, bundlePer: 1 }), item(5000)]; give(45000);
changeBundleQty('b1', -1); is(25000, 'fixed', 25000, 0, 'jumlah paket');
removeBundle('b1'); is(5000, 'fixed', 5000, 0, 'hapus paket');
cart = [item(20000, 1, { bundle: grup, bundlePer: 1 })]; removeBundle('b1'); is(0, 'percentage', 0, 0, 'paket terakhir');

// mengetik harga: diskon tidak hilang di angka antara, diturunkan saat keluar dari kolom
cart = [item(200000)]; give(100000);
for (const typed of ['', '1', '15', '150', '1500', '15000', '150000']) {
    updateItemPrice(0, { value: typed });
    assert.strictEqual(Number(field().value), 100000, 'sedang mengetik ' + typed);
    assert.ok(hitungTotal().grandTotal >= 0);
}
run('harga'); is(100000, 'fixed', 100000, 50000, 'harga baru masih di atas diskon');
updateItemPrice(0, { value: '40000' }); run('harga'); is(40000, 'fixed', 40000, 0, 'harga turun');
cart = [item(50000)]; give(50000); updateItemDiscount(0, { value: '20000' }); run('diskonBaris'); is(30000, 'fixed', 30000, 0, 'diskon baris');

// subtotal pecahan: kolom dibulatkan ke bawah, tidak pernah di atas subtotal
cart = [item(1001, 1, { discount: 0.05, discountType: 'percentage' })]; give(5000); fitGlobalDiscount();
is(1000, 'fixed', 1000, hitungTotal().subtotal - 1000, 'pecahan');
give(0); field().value = '9999'; clampGlobalDiscount(field()); assert.strictEqual(Number(field().value), 1000, 'ketik di atas subtotal');

// jenis diganti kasir
cart = [item(100000)]; give(50000); document.getElementById('cart-global-discount-type').value = 'percentage';
run('jenis'); is(0, 'percentage', 0, 100000, 'ganti jenis');

// ganti tab lewat tab kosong: diskon tab lain bertahan
cart = [item(100000)]; give(50000);
const a = getActiveTabId() || openTab(); cart = [item(100000)]; give(50000);
const b = openTab(); is(0, 'percentage', 0, 0, 'tab baru');
switchTab(a); is(50000, 'fixed', 50000, 50000, 'kembali ke tab');

// nama tab
const names = () => JSON.parse(store['pos_tabs_u1']).tabs.map(t => t.name);
const unik = msg => { saveTab(); const n = names().map(x => x.trim().toLowerCase()); assert.strictEqual(new Set(n).size, n.length, msg + ': ' + names()); };
const c = openTab(); unik('tiga tab'); closeTab(b); openTab(); unik('tutup tengah lalu buka');
closeTab(c);
const kasir = openTab('  order 5 '); openTab(); unik('nama ketikan kasir');
saveTab(); assert.ok(names().includes('  order 5 '), 'nama ketikan tidak disentuh');
console.log('ok');
JS;
        $process = new Process([$node]);
        $process->setInput(str_replace(['/*ENGINE*/', '/*FUNCTIONS*/', '/*ATTR*/'], [$engine[0], $functions, $attributes], $js));
        $process->run();

        $this->assertSame('ok', trim($process->getOutput()), $process->getErrorOutput());
    }

    /** Batas atas kolom (= subtotal) diterima server; di atasnya ditolak sudah dijaga K15bServerDataTest. */
    public function test_diskon_rp_sebesar_subtotal_diterima_server_dengan_total_yang_sama(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]));
        $p = Product::create([
            'name' => 'Oli K221', 'sku' => 'SKU-K221', 'category_id' => Category::create(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::create(['name' => 'Pcs', 'abbreviation' => 'P'])->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => Entity::firstOrCreate(['name' => 'Gudang Utama'])->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $p->base_unit_id, 'received_at' => now(),
        ]);
        $id = $this->postJson('/api/sales', [
            'customer_id' => Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1])->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payment_method' => 'cash', 'bon_status' => 'pending',
            'tax_mode' => 'exclude', 'service_fee' => 15000, 'service_name' => 'Pasang', 'service_taxable' => false,
            'discount_amount' => 100000, 'discount_type' => 'fixed',
        ])->assertStatus(201)->json('data.id');

        $this->assertEquals(15000, $this->getJson("/api/sales/{$id}")->assertOk()->json('grand_total'));
    }
}
