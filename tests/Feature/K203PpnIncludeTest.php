<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Support\ReceiptSettings;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * K203b: PPN "Include" di bon POS. Keluhan Ko 21 Des: kolom PPN bon penjualan janggal, PPN tidak tampil di preview/cetak,
 * dan Rekap Penjualan PPN = 0 padahal sudah diset incl. Penjaga: include mengekstrak PPN dari harga (total tetap),
 * tax_amount tersimpan > 0 di semua jalur tulis, terbaca laporan, dan baris PPN ber-label mode tampil di preview/cetak/PDF.
 */
class K203PpnIncludeTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kasir;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);

        $entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->product = Product::create([
            'name' => 'P ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $entity->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 20, 'quantity_remaining' => 20,
            'unit_id' => $this->product->base_unit_id, 'received_at' => now(),
        ]);
    }

    /** Checkout persis seperti layar kasir: tax_mode dikirim, harga tier 100.000 per unit. */
    protected function sell(string $taxMode, int $qty = 1): Sale
    {
        $r = $this->actingAs($this->kasir)->postJson('/api/sales', [
            'tax_mode' => $taxMode,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
            'payment_method' => 'cash', 'cash_received' => 1000000, 'bon_status' => 'lunas',
        ]);
        $r->assertStatus(201);

        return Sale::findOrFail($r->json('data.id'));
    }

    public function test_include_checkout_extracts_ppn_from_price_and_keeps_total(): void
    {
        $sale = $this->sell('include', 2);

        $this->assertSame('include', $sale->tax_mode);
        $this->assertEquals(200000, $sale->subtotal);
        $this->assertEquals(200000, $sale->grand_total);          // total tidak berubah
        $this->assertEquals(19819.82, $sale->tax_amount);          // 200.000 x 11/111
        $this->assertGreaterThan(0, (float) $sale->items()->first()->tax_amount);
        $this->assertEquals(19819.82, (float) $sale->items()->sum('tax_amount'));

        // Tersimpan di DB (bukan hanya di respons).
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'tax_mode' => 'include']);
        $this->assertEquals(19819.82, (float) DB::table('sales')->where('id', $sale->id)->value('tax_amount'));
    }

    public function test_exclude_and_none_are_unchanged(): void
    {
        $ex = $this->sell('exclude');
        $this->assertEquals(11000, $ex->tax_amount);
        $this->assertEquals(111000, $ex->grand_total);

        $none = $this->sell('none');
        $this->assertEquals(0, $none->tax_amount);
        $this->assertEquals(100000, $none->grand_total);
    }

    public function test_switching_a_bon_to_include_via_ubah_bon_sets_tax_amount_and_keeps_total(): void
    {
        $sale = $this->sell('none');
        $this->assertEquals(0, $sale->tax_amount);

        $this->actingAs($this->admin)->putJson("/api/sales/{$sale->id}/items", [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100000]],
            'tax_mode' => 'include',
        ])->assertOk();

        $sale->refresh();
        $this->assertSame('include', $sale->tax_mode);
        $this->assertEquals(9909.91, $sale->tax_amount);
        $this->assertEquals(100000, $sale->grand_total);
    }

    public function test_sales_recap_reads_real_tax_amount_for_include_sales(): void
    {
        $this->sell('include', 2);
        $this->sell('none');
        $today = now()->toDateString();

        $res = $this->actingAs($this->admin)->getJson("/api/reports/sales-recap?from={$today}&to={$today}&group=day")->assertOk();

        $row = $res->json('recap.0');
        $this->assertSame(2, $row['transactions']);
        $this->assertEquals(19819.82, $row['tax']);
        $this->assertGreaterThan(0, $row['tax']);
    }

    public function test_history_list_and_detail_carry_mode_and_tax_for_the_ppn_column_and_preview(): void
    {
        $sale = $this->sell('include');
        $today = now()->toDateString();

        $row = collect($this->actingAs($this->kasir)->getJson("/api/sales?date_from={$today}&date_to={$today}")->assertOk()->json())->firstWhere('id', $sale->id);
        $this->assertSame('include', $row['tax_mode']);
        $this->assertEquals(9909.91, $row['tax_amount']);

        $this->actingAs($this->kasir)->getJson("/api/sales/{$sale->id}")->assertOk()
            ->assertJsonPath('tax_mode', 'include')->assertJsonPath('tax_amount', '9909.91')->assertJsonPath('tax_rate', '11.00');
    }

    public function test_pdf_receipt_has_own_ppn_line_with_mode_label_only_when_ppn_exists(): void
    {
        $render = fn (Sale $s) => view('exports.sale-receipt-pdf', [
            'sale' => $s->load(['customer', 'cashier', 'items.product.barcodes']),
            'cfg' => ReceiptSettings::all(),
            'outstanding' => null,
        ])->render();

        $incl = $render($this->sell('include'));
        $this->assertStringContainsString('PPN Include (11%):', $incl);
        $this->assertStringContainsString('Rp9.910', $incl);

        $excl = $render($this->sell('exclude'));
        $this->assertStringContainsString('PPN Exclude (11%):', $excl);
        $this->assertStringContainsString('Rp11.000', $excl);

        $none = $render($this->sell('none'));
        $this->assertStringNotContainsString('PPN', $none);

        // Endpoint PDF sungguhan tetap jalan.
        $this->actingAs($this->kasir)->get('/api/sales/' . Sale::first()->id . '/pdf')->assertOk();
    }

    public function test_pos_screen_has_mode_labelled_ppn_line_on_preview_and_print_and_keeps_tab_tax_mode_on_reload(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));

        // Satu fungsi label dipakai keranjang/struk pratinjau (taxLabelText) dan nota riwayat + cetak ulang (buildSaleReceiptHtml).
        $this->assertStringContainsString('function ppnLabel(mode, rate)', $src);
        $this->assertStringContainsString('PPN Include (${r}%):', $src);
        $this->assertStringContainsString('return ppnLabel(taxMode, taxRate);', $src);
        $this->assertStringContainsString('${ppnLabel(sale.tax_mode, sale.tax_rate)}', $src);
        $this->assertStringContainsString('Number(sale.tax_amount) > 0', $src);

        // Muat ulang halaman: mode tab yang tersimpan tidak boleh diganti bawaan "none" sebelum disinkronkan.
        $this->assertStringContainsString('(window.POS && window.POS.taxMode) || t.taxMode || defaultTaxMode', $src);

        // PPN nol padahal mode dipilih dijelaskan di keranjang.
        $this->assertStringContainsString('id="cart-tax-hint"', $src);
    }
}
