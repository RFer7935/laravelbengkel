<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Bundle;
use App\Models\BundleComponent;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\PhysicalStockLog;
use App\Models\Product;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\StockDocument;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockCardService;
use App\Services\StockDocumentService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class K170SevenRevisionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Warehouse $wh;
    private Entity $entity;
    private Unit $unit;
    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create([
            'name' => 'Operator Uji',
            'role_id' => Role::where('name', 'super_admin')->value('id'),
            'is_active' => true,
        ]);
        $this->entity = Entity::where('code', 'MSY')->firstOrFail();
        $this->wh = Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Utama',
            'code' => 'GU',
            'is_active' => true,
        ]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->cat = Category::firstOrCreate(['name' => 'Sparepart']);
    }

    private function makeProduct(array $attrs = []): Product
    {
        return Product::create($attrs + [
            'sku' => 'SKU-' . uniqid(),
            'name' => 'Produk Uji ' . uniqid(),
            'category_id' => $this->cat->id,
            'base_unit_id' => $this->unit->id,
            'price_tier_1' => 100000,
            'het_price' => 120000,
            'product_type' => 'product',
        ]);
    }

    public function test_rev1_stock_card_includes_user_name_and_receiving_destroy_enforces_usage(): void
    {
        $this->actingAs($this->admin);
        $p = $this->makeProduct(['name' => 'Kampas Rem']);
        $sup = Supplier::create(['name' => 'Supplier A']);

        // 1. Receiving
        $rcv = GoodsReceiving::create([
            'receipt_number' => 'BON-UJI-1',
            'supplier_id' => $sup->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->wh->id,
            'received_by' => $this->admin->id,
            'received_date' => now()->toDateString(),
            'arrival_date' => now()->toDateString(),
            'total_akhir' => 50000,
        ]);
        GoodsReceivingItem::create([
            'receiving_id' => $rcv->id,
            'product_id' => $p->id,
            'unit_id' => $this->unit->id,
            'quantity' => 5,
            'quantity_in_base_unit' => 5,
            'purchase_price' => 10000,
            'subtotal' => 50000,
        ]);
        $batch = StockBatch::create([
            'product_id' => $p->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->wh->id,
            'supplier_id' => $sup->id,
            'receiving_id' => $rcv->id,
            'purchase_price' => 10000,
            'unit_cost' => 10000,
            'quantity_received' => 5,
            'quantity_remaining' => 4,
            'unit_id' => $this->unit->id,
            'received_at' => now()->subHours(3),
        ]);

        // 2. Sale
        $sale = Sale::create([
            'invoice_number' => 'INV-UJI-1',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'tax_mode' => 'none',
            'tax_rate' => 0,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->admin->id,
            'created_by' => $this->admin->id,
        ]);
        $si = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $p->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'tax_amount' => 0,
            'tax_rate' => 0,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);
        $si->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 10000,
        ]);

        // 3. Stock Document Out
        $docOut = app(StockDocumentService::class)->create([
            'type' => 'out',
            'doc_date' => now()->toDateString(),
            'warehouse_id' => $this->wh->id,
            'note' => 'Keluar uji',
            'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], $this->admin->id);

        $card = (new StockCardService())->getStockCard($p->id, $this->wh->id);
        $ledger = collect($card['ledger']);

        $this->assertSame('Operator Uji', $ledger->firstWhere('type', 'Penerimaan Bon')['user_name']);
        $this->assertSame('Operator Uji', $ledger->firstWhere('type', 'Penjualan POS')['user_name']);
        $outRow = $ledger->firstWhere('source_type', 'stock_document');
        $this->assertNotNull($outRow);
        $this->assertSame($docOut->id, $outRow['source_id']);
        $this->assertSame('out', $outRow['doc_type']);
        $this->assertSame('Operator Uji', $outRow['user_name']);

        // Deleting receiving whose batch is partially sold must fail 422
        $this->deleteJson('/api/warehouse/receiving/' . $rcv->id)
            ->assertStatus(422);

        // Unused receiving can be deleted cleanly
        $rcv2 = GoodsReceiving::create([
            'receipt_number' => 'BON-UJI-2',
            'supplier_id' => $sup->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->wh->id,
            'received_by' => $this->admin->id,
            'received_date' => now()->toDateString(),
            'arrival_date' => now()->toDateString(),
            'total_akhir' => 20000,
        ]);
        GoodsReceivingItem::create([
            'receiving_id' => $rcv2->id,
            'product_id' => $p->id,
            'unit_id' => $this->unit->id,
            'quantity' => 2,
            'quantity_in_base_unit' => 2,
            'purchase_price' => 10000,
            'subtotal' => 20000,
        ]);
        StockBatch::create([
            'product_id' => $p->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->wh->id,
            'supplier_id' => $sup->id,
            'receiving_id' => $rcv2->id,
            'purchase_price' => 10000,
            'unit_cost' => 10000,
            'quantity_received' => 2,
            'quantity_remaining' => 2,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        // Paid receiving also blocked
        $pay = SupplierPayment::create([
            'goods_receiving_id' => $rcv2->id,
            'amount' => 10000,
            'paid_at' => now(),
            'account_code' => '1-1101',
            'created_by' => $this->admin->id,
        ]);
        $this->deleteJson('/api/warehouse/receiving/' . $rcv2->id)->assertStatus(422);
        $pay->delete();

        $this->deleteJson('/api/warehouse/receiving/' . $rcv2->id)
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertDatabaseMissing('goods_receivings', ['id' => $rcv2->id]);
        $this->assertDatabaseMissing('stock_batches', ['receiving_id' => $rcv2->id]);

        $stockReportHtml = file_get_contents(resource_path('views/warehouse/stock-report.blade.php'));
        $this->assertStringContainsString('<th class="p-3">Pengguna</th>', $stockReportHtml);
        $this->assertStringContainsString('openStockDocDetail(', $stockReportHtml);
        $this->assertStringContainsString('deleteCardReceiving(', $stockReportHtml);
        $this->assertStringContainsString('deleteCardSale(', $stockReportHtml);
        $this->assertStringContainsString('deleteCardStockDoc(', $stockReportHtml);
        $this->assertStringContainsString('openLedgerRowDetail(', $stockReportHtml);
    }

    public function test_rev2_and_rev3_brand_icons_and_warehouse_merk_column(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin);

        // Brand create with image upload
        $file = UploadedFile::fake()->image('honda.png', 100, 100);
        $created = $this->post('/api/brands', [
            'name' => 'Honda Ori',
            'image' => $file,
        ], ['Accept' => 'application/json'])->assertCreated();

        $brandId = $created->json('id');
        $this->assertNotNull($created->json('image_url'));
        $this->assertStringContainsString('/media/brands/', $created->json('image_url'));
        $this->get($created->json('image_url'))->assertOk();

        // Brand update with URL then remove_image
        $this->putJson("/api/brands/{$brandId}", [
            'name' => 'Honda Ori',
            'image_path' => 'https://example.com/honda.png',
        ])->assertOk()->assertJsonPath('image_url', 'https://example.com/honda.png');

        $this->putJson("/api/brands/{$brandId}", [
            'name' => 'Honda Ori',
            'remove_image' => true,
        ])->assertOk()->assertJsonPath('image_url', null);

        // Warehouse search includes brand_image
        $brand = Brand::find($brandId);
        $brand->update(['image_path' => 'https://example.com/honda-logo.png']);
        $p = $this->makeProduct(['name' => 'Termostat Vario', 'brand_id' => $brand->id]);

        $whSearch = $this->getJson('/api/warehouse/search-products?ids[]=' . $p->id)->assertOk()->json();
        $this->assertSame('Honda Ori', $whSearch[0]['brand']);
        $this->assertSame('https://example.com/honda-logo.png', $whSearch[0]['brand_image']);

        $whBlade = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('<th class="px-3 py-2">Merk</th>', $whBlade);
        $this->assertStringContainsString("'Merk'", $whBlade);

        $cardJs = file_get_contents(public_path('js/product-card.js'));
        $this->assertStringContainsString('o.brandImage', $cardJs);
        $this->assertStringContainsString('text-black', $cardJs);
        $this->assertStringContainsString('text-slate-950', $cardJs);

        $mdBlade = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('id="brand-edit-modal"', $mdBlade);
        $this->assertStringContainsString('id="add-brand-image"', $mdBlade);
        $this->assertStringContainsString('id="edit-brand-remove-image"', $mdBlade);
    }

    public function test_rev4_bundles_ordered_by_name_and_master_data_renders_bullet_list(): void
    {
        $this->actingAs($this->admin);
        $p1 = $this->makeProduct(['name' => 'Spakbor Depan']);
        $b1 = $this->makeProduct(['name' => 'Paket Z']);
        $b2 = $this->makeProduct(['name' => 'Paket A']);
        $bundleZ = Bundle::create(['product_id' => $b1->id, 'name' => 'Paket Z']);
        $bundleA = Bundle::create(['product_id' => $b2->id, 'name' => 'Paket A']);
        BundleComponent::create(['bundle_id' => $bundleZ->id, 'component_product_id' => $p1->id, 'quantity' => 1]);
        BundleComponent::create(['bundle_id' => $bundleA->id, 'component_product_id' => $p1->id, 'quantity' => 2]);

        $names = collect($this->getJson('/api/bundles')->assertOk()->json())->pluck('name')->all();
        $this->assertSame(['Paket A', 'Paket Z'], $names);

        $mdBlade = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('toggleBundleSort()', $mdBlade);
        $this->assertStringContainsString('bundleSortDir', $mdBlade);
        $this->assertStringContainsString('- ${escapeHtml(q)}x ${name}', $mdBlade);
    }

    public function test_rev5_rev6_rev7_pos_bon_het_rak_independent_phone_and_detail_spec_persamaan(): void
    {
        $this->actingAs($this->admin);
        $rack = RackLocation::create(['code' => 'RE-9', 'warehouse_id' => $this->wh->id]);
        $p = $this->makeProduct([
            'name' => 'Laher CVT',
            'het_price' => 85500,
            'rack_location_id' => $rack->id,
            'specification' => 'Ukuran 6002',
        ]);
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $this->wh->id, 'rack_location_id' => $rack->id]);
        StockBatch::create([
            'product_id' => $p->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->wh->id,
            'purchase_price' => 50000,
            'unit_cost' => 50000,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        $customer = Customer::create([
            'name' => 'Bengkel Maju',
            'phone' => '0811111111',
            'price_tier' => 2,
        ]);

        $sale = Sale::create([
            'invoice_number' => 'INV-POS-UJI',
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => '0899999999',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'tax_mode' => 'none',
            'tax_rate' => 0,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'pending',
            'cashier_id' => $this->admin->id,
        ]);
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $p->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'tax_amount' => 0,
            'tax_rate' => 0,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);

        // Rev 5: SaleController::show includes het_price & rack_code
        $saleJson = $this->getJson('/api/sales/' . $sale->id)->assertOk();
        $this->assertEquals(85500, $saleJson->json('items.0.het_price'));
        $this->assertSame('RE-9', $saleJson->json('items.0.rack_code'));

        // Rev 6: updateItems persists independent customer_phone even when customer_id is set
        $this->putJson("/api/sales/{$sale->id}/items", [
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => '0877777777',
            'items' => [[
                'product_id' => $p->id,
                'quantity' => 1,
                'unit_price' => 100000,
            ]],
        ])->assertOk();
        $this->assertSame('0877777777', $sale->fresh()->customer_phone);

        // UI checks in pos-transaction.blade.php for Rev 5, 6, 7
        $posBlade = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString("th('Rak')", $posBlade);
        $this->assertStringContainsString("th('HET', 1)", $posBlade);
        $this->assertStringContainsString("ppmRow('Spesifikasi'", $posBlade);
        $this->assertStringContainsString("ppmRow('Persamaan'", $posBlade);
        $this->assertStringContainsString('specification: p.specification ||', $posBlade);
        // selectCustomer & clearCustomer must NOT wipe/overwrite pos-phone
        $this->assertDoesNotMatchRegularExpression('/function selectCustomer\(id\).*?pos-phone.*?switchPriceTier/s', $posBlade);
        $this->assertDoesNotMatchRegularExpression('/function clearCustomer\(\).*?pos-phone.*?switchPriceTier/s', $posBlade);
    }
}
