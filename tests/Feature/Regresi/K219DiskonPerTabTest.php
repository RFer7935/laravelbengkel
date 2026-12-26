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

/** K219: Diskon Global kasir melekat pada tab order masing-masing; bon baru mulai 0 dan %. */
class K219DiskonPerTabTest extends TestCase
{
    use RefreshDatabase;

    private function bladeKasir(): string
    {
        return file_get_contents(resource_path('views/pos-transaction.blade.php'));
    }

    /** Badan fungsi JS: dari "function nama(" sampai kurung tutup pada indentasi yang sama. */
    private function fn(string $name): string
    {
        preg_match('/^( +)(?:async )?function ' . $name . '\(.*?^\1\}$/ms', $this->bladeKasir(), $m);
        $this->assertNotEmpty($m, "fungsi $name tidak ditemukan");

        return $m[0];
    }

    public function test_setiap_jalur_tab_menangani_diskon_global(): void
    {
        foreach (['_resetGlobals', 'clearCart', 'triggerVoid', 'submitAppendItems'] as $f) {
            $this->assertStringContainsString('setGlobalDiscount();', $this->fn($f), $f);
        }
        $this->assertStringContainsString('setGlobalDiscount(t.globalDiscount, t.globalDiscountType)', $this->fn('_syncGlobals'));
        $this->assertStringContainsString('t.globalDiscount = ', $this->fn('_collect'));
        $this->assertStringContainsString('t.globalDiscountType = ', $this->fn('_collect'));
        $this->assertStringContainsString('globalDiscount: 0, globalDiscountType: "percentage"', $this->fn('openTab'));
        $this->assertStringContainsString('t.globalDiscount = 0; t.globalDiscountType = "percentage"', $this->fn('resetActiveTab'));
        // muat ulang halaman: browser tak boleh mengembalikan isian lama ke tab lain
        foreach (['cart-global-discount', 'cart-global-discount-type'] as $id) {
            $this->assertStringContainsString('id="' . $id . '" autocomplete="off"', $this->bladeKasir());
        }
    }

    /** Mesin tab asli dijalankan di node dengan DOM dan sessionStorage tiruan. */
    public function test_diskon_tidak_pindah_ke_tab_atau_bon_lain(): void
    {
        $node = (new ExecutableFinder)->find('node');
        if (! $node) {
            $this->markTestSkipped('node tidak tersedia');
        }
        preg_match('/^ +\(function \(\) \{\s+const MAX_TABS.*?^ +\}\)\(\);$/ms', $this->bladeKasir(), $engine);
        $this->assertNotEmpty($engine, 'mesin multi-tab tidak ditemukan');
        $functions = implode("\n", array_map(fn ($f) => $this->fn($f), ['setGlobalDiscount', 'clearCart', 'triggerVoid']));

        $js = <<<'JS'
const assert = require('assert');
const els = {}, store = {};
const el = () => ({ value: '', checked: true, classList: { add() {}, toggle() {} } });
var window = globalThis;
var document = { getElementById: id => id === 'tab-headers' ? null : (els[id] ||= el()) };
var sessionStorage = { getItem: k => store[k] ?? null, setItem: (k, v) => { store[k] = v; } };
var CURRENT_USER_ID = 1, TAB_TIER = { umum: 1 }, TIER_LABEL = {}, defaultTaxMode = 'none';
var cart = [], selectedCustomer = null, selectedMechanic = null, selectedCashierId = 1, activeTier = 1, taxMode = 'none', posMode = 'purchase';
var effTier = x => x, normalizeTaxMode = x => x;
var resetServiceState = () => {}, setMode = () => {}, renderMechanicSelect = () => {}, renderCashierSelect = () => {}, renderCart = () => {};
var togglePlateRequired = () => {}, updateReceiptCustomerDisplay = () => {}, updateTabVisuals = () => {}, recalculateCartPrices = () => {}, showToast = () => {};
const value = () => document.getElementById('cart-global-discount').value;
const type = () => document.getElementById('cart-global-discount-type').value;
const give = (v, t = 'percentage') => { document.getElementById('cart-global-discount').value = String(v); document.getElementById('cart-global-discount-type').value = t; };
const shows = (v, t, msg) => assert.deepStrictEqual([String(value()), type()], [String(v), t], msg);
function boot() {
    for (const k in els) delete els[k];
    give(0); cart = []; window.POS = undefined;
/*ENGINE*/
}
/*FUNCTIONS*/
boot();
const a = getActiveTabId();
cart = ['A']; give(10); const b = openTab();
shows(0, 'percentage', 'tab baru');
cart = ['B']; give(5000, 'fixed'); switchTab(a);
shows(10, 'percentage', 'kembali ke tab 1');
switchTab(b); shows(5000, 'fixed', 'kembali ke tab 2');

// ubah bon berdiskon (startEditSale: openTab, isi kolom, saveTab), lalu pindah ke tab baru, lalu Batal/simpan (closeTab)
const edit = openTab('Ubah'); give(15); cart = ['X']; saveTab();
const baru = openTab(); shows(0, 'percentage', 'tab baru setelah ubah bon');
switchTab(edit); shows(15, 'percentage', 'tab ubah bon');
closeTab(edit); shows(5000, 'fixed', 'tutup tab ubah bon (Batal/simpan)');
closeTab(baru); switchTab(b); shows(5000, 'fixed', 'tab tetangga tetap');
closeTab(b); shows(10, 'percentage', 'tutup tab aktif');

clearCart(); shows(0, 'percentage', 'Bersihkan');
cart = ['A']; give(10); triggerVoid(); shows(0, 'percentage', 'Void');
give(10); resetActiveTab(true); shows(0, 'percentage', 'reset tab (checkout/pending)');
give(10); closeTab(a); shows(0, 'percentage', 'tutup tab terakhir');

// muat ulang: tab yang dikosongkan mulai 0, tab lain menyimpan diskonnya sendiri
cart = ['A']; give(10); const c = openTab(); cart = ['C']; give(20); switchTab(a); switchTab(c);
boot();
assert.strictEqual(getActiveTabId(), a); shows(0, 'percentage', 'tab aktif setelah muat ulang');
switchTab(c); shows(20, 'percentage', 'diskon tab lain bertahan');
switchTab(a); shows(0, 'percentage', 'tab yang dikosongkan muat ulang');

// sessionStorage lama tanpa kunci diskon
store['pos_tabs_u1'] = JSON.stringify({ tabs: [{ id: 'x', cart: [] }, { id: 'y', cart: [] }], active: 'x' });
boot(); give(10); switchTab('y'); shows(0, 'percentage', 'tab lama di sessionStorage');
console.log('ok');
JS;
        $process = new Process([$node]);
        $process->setInput(str_replace(['/*ENGINE*/', '/*FUNCTIONS*/'], [$engine[0], $functions], $js));
        $process->run();

        $this->assertSame('ok', trim($process->getOutput()), $process->getErrorOutput());
    }

    public function test_ubah_bon_berdiskon_persen_tanpa_menyentuh_diskon_tidak_mengubah_total(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]));
        $p = Product::create([
            'name' => 'Oli K219', 'sku' => 'SKU-K219', 'category_id' => Category::create(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::create(['name' => 'Pcs', 'abbreviation' => 'P'])->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => Entity::firstOrCreate(['name' => 'Gudang Utama'])->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $p->base_unit_id, 'received_at' => now(),
        ]);
        $items = [['product_id' => $p->id, 'quantity' => 2]];
        $id = $this->postJson('/api/sales', [
            'customer_id' => Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1])->id,
            'items' => $items, 'payment_method' => 'cash', 'bon_status' => 'pending',
            'discount_amount' => 10, 'discount_type' => 'percentage',
        ])->assertStatus(201)->json('data.id');

        $before = $this->getJson("/api/sales/{$id}")->assertOk();
        $this->assertEquals(10, $before->json('discount_amount'));
        $this->assertSame('percentage', $before->json('discount_type'));

        $this->putJson("/api/sales/{$id}/items", ['items' => $items, 'discount_amount' => 10, 'discount_type' => 'percentage'])->assertOk();
        $after = $this->getJson("/api/sales/{$id}")->assertOk();
        $this->assertEquals($before->json('grand_total'), $after->json('grand_total'));
        $this->assertEquals($before->json('tax_amount'), $after->json('tax_amount'));
        $this->assertGreaterThan(0, $after->json('grand_total'));
    }
}
