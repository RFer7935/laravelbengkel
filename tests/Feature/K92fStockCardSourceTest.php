<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\PhysicalStockLog;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K92f: kartu stok mengembalikan source_type + source_id per baris (untuk tombol Lihat/Ubah). */
class K92fStockCardSourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_ledger_rows_carry_source_type_and_id(): void
    {
        $user = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin'])->id]);
        $this->actingAs($user);
        $entity = Entity::create(['name' => 'Gudang', 'is_active' => true, 'kind' => 'owner']);
        $wh = Warehouse::create(['entity_id' => $entity->id, 'name' => 'WH', 'code' => 'W1', 'is_active' => true]);
        $sup = Supplier::create(['name' => 'Sup']);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $product = Product::create([
            'name' => 'P', 'sku' => 'SKU-K92F', 'category_id' => Category::firstOrCreate(['name' => 'Sp'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 100000, 'product_type' => 'product',
        ]);
        $rcv = GoodsReceiving::create([
            'receipt_number' => 'REC-K92F', 'supplier_id' => $sup->id, 'entity_id' => $entity->id,
            'warehouse_id' => $wh->id, 'received_by' => $user->id, 'received_date' => now()->toDateString(),
        ]);
        $batch = StockBatch::create([
            'product_id' => $product->id, 'entity_id' => $entity->id, 'warehouse_id' => $wh->id,
            'supplier_id' => $sup->id, 'receiving_id' => $rcv->id, 'purchase_price' => 50000, 'unit_cost' => 50000,
            'quantity_received' => 5, 'quantity_remaining' => 4, 'unit_id' => $unit->id, 'received_at' => now()->subDay(),
        ]);
        $sale = Sale::create([
            'invoice_number' => 'INV-K92F', 'subtotal' => 100000, 'tax_amount' => 0, 'grand_total' => 100000,
            'payment_method' => 'cash', 'cash_received' => 100000, 'change_amount' => 0, 'tax_mode' => 'exclude',
            'tax_rate' => 0, 'status' => Sale::STATUS_COMPLETED, 'bon_status' => 'lunas', 'cashier_id' => $user->id,
        ]);
        $item = SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100000,
            'subtotal' => 100000, 'tax_amount' => 0, 'tax_rate' => 0, 'discount_amount' => 0, 'discount_type' => 'fixed',
        ]);
        $item->itemBatches()->create(['stock_batch_id' => $batch->id, 'quantity_deducted' => 1, 'hpp_at_sale' => 50000]);
        PhysicalStockLog::record([
            'product_id' => $product->id, 'warehouse_id' => $wh->id, 'event_type' => 'opname_shortage',
            'reference_type' => 'StockOpname', 'qty_before' => 4, 'qty_change' => -1, 'qty_after' => 3,
        ]);

        $ledger = collect($this->getJson("/api/warehouse/stock-card?product_id={$product->id}&warehouse_id={$wh->id}")
            ->assertOk()->json('data.ledger'));

        $in = $ledger->firstWhere('type', 'Penerimaan Bon');
        $this->assertSame('receiving', $in['source_type']);
        $this->assertSame($rcv->id, $in['source_id']);
        $out = $ledger->firstWhere('type', 'Penjualan POS');
        $this->assertSame('sale', $out['source_type']);
        $this->assertSame($sale->id, $out['source_id']);
        $this->assertSame('opname', $ledger->firstWhere('type', 'Opname Shortage')['source_type']);
    }

    public function test_blade_has_buttons_gated_by_permission_flags(): void
    {
        $html = file_get_contents(resource_path('views/warehouse/stock-report.blade.php'));
        $this->assertStringContainsString("hasPermission('ubah_bon_penjualan')", $html);
        $this->assertStringContainsString("hasPermission('ubah_bon_masuk')", $html);
        // K92i D1: Lihat bon penjualan = pratinjau di halaman; Ubah hanya bila punya module_pos + ubah_bon_penjualan
        $this->assertStringContainsString('/api/sales/${id}/preview', $html);
        $this->assertStringContainsString("hasPermission('module_pos')", $html);
        $this->assertStringContainsString('/pos-transaction?edit_sale=', $html);
        $this->assertStringContainsString('/warehouse/receiving/create?edit=', $html);
    }
}
