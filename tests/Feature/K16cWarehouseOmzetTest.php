<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\StockBatch;
use App\Models\Entity;
use App\Models\User;
use App\Services\SaleJournalService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K16cWarehouseOmzetTest extends TestCase
{
    use RefreshDatabase;

    protected SaleJournalService $journalService;
    protected Entity $entity1;
    protected Entity $entity2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->entity1 = Entity::firstOrCreate(['name' => 'Gudang A'], ['kind' => 'owner']);
        $this->entity2 = Entity::firstOrCreate(['name' => 'Gudang B'], ['kind' => 'owner']);
        $this->journalService = app(SaleJournalService::class);

        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create([
            'role_id' => $superAdminRole->id,
        ]);
    }

    protected function createProductWithStock(float $price, Entity $entity): Product
    {
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $product = Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $cat->id,
            'base_unit_id' => $unit->id,
            'price_tier_1' => $price,
            'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $entity->id,
            'purchase_price' => round($price / 2, 2),
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_cost' => round($price / 2, 2),
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);
        return $product;
    }

    public function test_per_warehouse_omzet_double_count_fix(): void
    {
        \Illuminate\Support\Facades\Auth::login($this->user);

        $product = $this->createProductWithStock(100000, $this->entity1);

        $sale = Sale::create([
            'invoice_number' => 'INV-OMZET-TEST',
            'customer_id' => null,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ]);

        $batch1 = $product->stockBatches()->where('entity_id', $this->entity1->id)->first();
        $batch2 = StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity2->id,
            'purchase_price' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_cost' => 50000,
            'unit_id' => $batch1->unit_id,
            'received_at' => now(),
        ]);

        $batch1->update(['quantity_remaining' => $batch1->quantity_remaining - 1]);
        $batch2->update(['quantity_remaining' => $batch2->quantity_remaining - 1]);

        $saleItem->itemBatches()->create([
            'stock_batch_id' => $batch1->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => $batch1->purchase_price,
        ]);
        $saleItem->itemBatches()->create([
            'stock_batch_id' => $batch2->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => $batch2->purchase_price,
        ]);

        $this->journalService->createForCompletedSale($sale);

        $response = $this->getJson('/api/reports/profit-loss?from=' . now()->startOfMonth()->format('Y-m-d') . '&to=' . now()->endOfMonth()->format('Y-m-d'));
        $response->assertOk();

        $data = $response->json();

        $this->assertArrayHasKey('internal_breakdown', $data, 'Response should have internal_breakdown');
        $totalRevenue = collect($data['internal_breakdown'])->sum('prod_revenue');
        $this->assertEquals(100000, $totalRevenue, 'Total revenue across warehouses must equal sale subtotal (not double-counted)');
    }
}