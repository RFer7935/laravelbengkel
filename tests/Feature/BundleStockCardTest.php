<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Entity;
use App\Models\Warehouse;
use App\Models\StockBatch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Bundle;
use App\Models\BundleComponent;
use App\Services\StockCardService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

/**
 * Tests for F-36: Bundle stock card movements.
 * Selling a bundle should show outgoing movements in Kartu Stok for each component.
 *
 * tests dir .gitignored; git add -f required.
 */
class BundleStockCardTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(\Database\Seeders\RoleSeeder::class);

        $adminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create([
            'role_id' => $adminRole->id,
        ]);

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true]);
        $this->warehouse = Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Utama',
            'code' => 'GU',
            'is_active' => true,
        ]);
        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    protected function createComponentProduct(string $sku, float $price, int $initialStock = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'sku' => $sku,
            'name' => 'Component ' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => $price,
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'purchase_price' => $price / 2,
            'quantity_received' => $initialStock,
            'quantity_remaining' => $initialStock,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    protected function createBundleProduct(string $name, array $components): Product
    {
        // $components = [['product_id' => $id, 'quantity' => 2], ...]

        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        // Create virtual bundle product
        $bundleProduct = Product::create([
            'sku' => 'BNDL-' . strtoupper(uniqid()),
            'name' => $name,
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'product_type' => 'product',
            'price_tier_1' => 0,
        ]);

        // Create bundle and components
        $bundle = Bundle::create([
            'product_id' => $bundleProduct->id,
            'name' => $name,
        ]);

        foreach ($components as $comp) {
            BundleComponent::create([
                'bundle_id' => $bundle->id,
                'component_product_id' => $comp['product_id'],
                'quantity' => $comp['quantity'],
            ]);
        }

        // Set bundle price
        $tiers = $bundle->calculatePrice();
        $bundleProduct->update($tiers);

        return $bundleProduct;
    }

    protected function sellBundle(Product $bundleProduct, int $quantity = 1): Sale
    {
        $bundleProduct->load('bundle.components.componentProduct');

        $unitPrice = $bundleProduct->price_tier_1;
        $grandTotal = $unitPrice * $quantity;

        $sale = Sale::create([
            'invoice_number' => 'INV-BUNDLE-' . uniqid(),
            'subtotal' => $grandTotal,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash',
            'cash_received' => $grandTotal,
            'change_amount' => 0,
            'tax_mode' => 'none',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        // Create sale item for the bundle
        $itemData = [
            'product_id' => $bundleProduct->id,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'subtotal' => $grandTotal,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
        ];

        $saleItem = $sale->items()->create($itemData);

        // Deduct stock for components via FifoStockService
        $fifoService = app(\App\Services\FifoStockService::class);
        $fifoService->deductStock($bundleProduct, $quantity, $saleItem);

        // Create journal
        app(\App\Services\SaleJournalService::class)->createForCompletedSale($sale);

        return $sale;
    }

    /**
     * Test: Sell 2 bundles → component stock card shows -qty_out movements, card balance = actual stock.
     */
    public function test_bundle_sale_shows_in_component_stock_card(): void
    {
        // Create 2 component products with 10 each
        $componentA = $this->createComponentProduct('CMP-A-' . uniqid(), 100000, 10);
        $componentB = $this->createComponentProduct('CMP-B-' . uniqid(), 100000, 10);

        // Create bundle: 2 x componentA + 3 x componentB
        $bundle = $this->createBundleProduct('Bundle Test', [
            ['product_id' => $componentA->id, 'quantity' => 2],
            ['product_id' => $componentB->id, 'quantity' => 3],
        ]);

        // Calculate expected prices
        $expectedPrice = 2 * 100000 + 3 * 100000; // 500000
        $this->assertEquals($expectedPrice, $bundle->price_tier_1, 'Bundle price should sum components');

        // Sell 2 bundles
        $sale = $this->sellBundle($bundle, 2);

        // Component A: 10 - (2 bundles × 2) = 10 - 4 = 6 remaining
        // Component B: 10 - (2 bundles × 3) = 10 - 6 = 4 remaining

        // Check StockCardService for component A
        $service = new StockCardService();
        $cardA = $service->getStockCard($componentA->id, $this->warehouse->id);

        // Expected: no date filter, so beginning=0, but movements include receipt (qty_in=10) and sale (qty_out=4)
        // Ending = 0 + 10 - 4 = 6
        $this->assertEquals(6, $cardA['ending_stock'], 'Ending stock (card) should be 6');
        $this->assertEquals(6, $cardA['actual_stock'], 'Actual stock should match card ending');
        $this->assertEquals(0, $cardA['variance'], 'Variance should be 0');

        // Verify movements include the outgoing sale
        $outMovements = collect($cardA['ledger'])->where('qty_out', '>', 0);
        $totalOut = $outMovements->sum('qty_out');
        $this->assertEquals(4, $totalOut, 'Component A should show 4 outgoing from bundle sales');

        // Check StockCardService for component B
        $cardB = $service->getStockCard($componentB->id, $this->warehouse->id);

        // Expected: ending = 10 - 6 = 4
        $this->assertEquals(4, $cardB['ending_stock'], 'Component B ending stock should be 4');
        $this->assertEquals(4, $cardB['actual_stock'], 'Component B actual stock');
        $this->assertEquals(0, $cardB['variance'], 'Component B variance should be 0');

        $outMovementsB = collect($cardB['ledger'])->where('qty_out', '>', 0);
        $this->assertEquals(6, $outMovementsB->sum('qty_out'), 'Component B should show 6 outgoing from bundle sales');
    }

    /**
     * Test: Void the bundle sale → card balance returns to physical stock.
     */
    public function test_bundle_void_restores_component_stock_in_card(): void
    {
        $componentA = $this->createComponentProduct('CMP-VOID-' . uniqid(), 100000, 10);
        $componentB = $this->createComponentProduct('CMP-VOID-B-' . uniqid(), 100000, 10);

        $bundle = $this->createBundleProduct('Bundle Void Test', [
            ['product_id' => $componentA->id, 'quantity' => 2],
            ['product_id' => $componentB->id, 'quantity' => 3],
        ]);

        $sale = $this->sellBundle($bundle, 2);

        // Verify stock reduced
        $service = new StockCardService();
        $cardA1 = $service->getStockCard($componentA->id, $this->warehouse->id);
        $this->assertEquals(6, $cardA1['ending_stock'], 'After sale: component A = 6');

        // Void the sale
        app(\App\Services\FifoStockService::class)->voidSale($sale);

        // Reload and check card again
        $cardA2 = $service->getStockCard($componentA->id, $this->warehouse->id);
        $this->assertEquals(10, $cardA2['ending_stock'], 'After void: component A should be back to 10');
        $this->assertEquals(10, $cardA2['actual_stock'], 'Actual stock should match');
        $this->assertEquals(0, $cardA2['variance'], 'Variance should be 0 after void');

        $cardB2 = $service->getStockCard($componentB->id, $this->warehouse->id);
        $this->assertEquals(10, $cardB2['ending_stock'], 'After void: component B should be back to 10');
        $this->assertEquals(0, $cardB2['variance'], 'Variance should be 0');
    }
}