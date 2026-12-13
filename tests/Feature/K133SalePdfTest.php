<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K133: tombol "Simpan PDF" di Preview Nota POS (GET /api/sales/{id}/pdf) + tampilan daftar POS tanpa geser datar. */
class K133SalePdfTest extends TestCase
{
    use RefreshDatabase;

    protected Sale $sale;
    protected User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);

        $entity = Entity::create(['name' => 'Toko Utama', 'is_active' => true]);
        $supplier = Supplier::create(['name' => 'Supplier Test']);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $product = Product::create([
            'sku' => 'SKU-PDF-01', 'name' => 'Laher Bak CVT', 'category_id' => Category::create(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::create(['name' => 'BrandA'])->id, 'base_unit_id' => $unit->id, 'product_type' => 'product',
            'price_tier_1' => 100000, 'hpp' => 87654,
        ]);
        $batch = StockBatch::create([
            'product_id' => $product->id, 'entity_id' => $entity->id, 'supplier_id' => $supplier->id, 'unit_id' => $unit->id,
            'quantity_received' => 10, 'quantity_remaining' => 10, 'purchase_price' => 76543, 'unit_cost' => 76543, 'received_at' => now(),
        ]);
        $this->sale = Sale::create([
            'invoice_number' => 'INV-20261212-PDF001', 'customer_name' => 'Budi Santoso', 'plate_number' => 'B 1234 ABC', 'cashier_id' => $this->kasir->id,
            'subtotal' => 200000, 'discount_amount' => 0, 'tax_mode' => 'exclude', 'tax_amount' => 0, 'grand_total' => 200000,
            'payment_method' => 'cash', 'split_payments' => [['method' => 'cash', 'amount' => 100000], ['method' => 'qris', 'amount' => 100000]],
            'cash_received' => 200000, 'change_amount' => 0, 'status' => Sale::STATUS_COMPLETED, 'bon_status' => 'lunas', 'notes' => 'Catatan uji',
        ]);
        $item = SaleItem::create(['sale_id' => $this->sale->id, 'product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100000, 'subtotal' => 200000]);
        $item->itemBatches()->create(['stock_batch_id' => $batch->id, 'quantity_deducted' => 2, 'hpp_at_sale' => 76543]);
    }

    public function test_kasir_and_admin_download_pdf_named_after_invoice(): void
    {
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        foreach ([$this->kasir, $admin] as $user) {
            $r = $this->actingAs($user)->get("/api/sales/{$this->sale->id}/pdf");
            $r->assertOk();
            $this->assertStringContainsString('application/pdf', $r->headers->get('Content-Type'));
            $this->assertStringContainsString('INV-20261212-PDF001.pdf', $r->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }
    }

    public function test_pdf_requires_login_and_pos_access(): void
    {
        $this->getJson("/api/sales/{$this->sale->id}/pdf")->assertStatus(401);
        $gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id]);
        $this->actingAs($gudang)->get("/api/sales/{$this->sale->id}/pdf")->assertForbidden();
    }

    public function test_pdf_source_has_nota_content_and_no_cost(): void
    {
        $this->sale->load(['customer', 'cashier', 'items.product.barcodes']);
        $html = view('exports.sale-receipt-pdf', ['sale' => $this->sale, 'cfg' => \App\Support\ReceiptSettings::all(), 'outstanding' => null])->render();
        foreach (['INV-20261212-PDF001', 'Budi Santoso', 'B 1234 ABC', 'Laher Bak CVT', 'Rp200.000', 'QRIS', 'Tunai', 'Lunas', 'Catatan uji', \App\Support\ReceiptSettings::all()['footer']] as $must) {
            $this->assertStringContainsString($must, $html);
        }
        foreach (['hpp', '87654', '87.654', '76543', '76.543', 'unit_cost', 'purchase_price'] as $never) {
            $this->assertStringNotContainsString($never, strtolower($html));
        }
    }

    public function test_pos_view_has_pdf_buttons_and_compact_list(): void
    {
        $html = $this->actingAs($this->kasir)->get('/pos-transaction')->assertOk()->getContent();
        foreach (['id="sale-preview-pdf"', 'savePreviewSalePdf', "/pdf`", 'Simpan PDF', 'showDenyButton'] as $hook) {
            $this->assertStringContainsString($hook, $html);
        }
        $a = strpos($html, 'function renderCatalogList');
        $list = substr($html, $a, strpos($html, 'function renderCatalog()') - $a);
        $this->assertStringNotContainsString('whitespace-nowrap">\'', $list);
        $this->assertStringNotContainsString("th('Kode Item')", $list);
        $this->assertStringContainsString('Stok per Gudang', $list);
        $this->assertStringContainsString('flex-col', $list);
    }

    public function test_cart_goes_above_catalog_on_mobile_only(): void
    {
        $html = $this->actingAs($this->kasir)->get('/pos-transaction')->assertOk()->getContent();
        $this->assertStringContainsString('id="pos-cart-part" class="max-lg:order-first ', $html);
        $this->assertStringNotContainsString('pos-cart-part" class="lg:order', $html); // desktop tidak berubah
        $this->assertStringContainsString('py-12 max-lg:py-3', $html); // keranjang kosong ringkas di HP
    }
}
