<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Entity;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Role;
use App\Services\SaleReturnService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

/**
 * E-32: Sales recap and cashier dashboard omzet net of returns.
 * tests dir is git-ignored; git add -f required.
 */
class K21RecapNetOfReturnsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $gudang;
    protected Product $product;
    protected StockBatch $stockBatch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $superAdminRole = Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $superAdminRole->id]);
        Auth::login($this->user);

        // Create entity and product
        $this->gudang = Entity::create(['name' => 'Gudang A', 'is_active' => true, 'kind' => 'owner']);
        $category = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $supplier = Supplier::create(['name' => 'Supplier Test', 'phone' => '08123456789', 'address' => 'Test']);

        $this->product = Product::create([
            'name' => 'Test Product',
            'sku' => 'SKU-TEST-NETOFRETURNS',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'price_tier_1' => 100000,
        ]);

        $this->stockBatch = StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->gudang->id,
            'supplier_id' => $supplier->id,
            'purchase_price' => 50000,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        $this->saleReturnService = app(SaleReturnService::class);
    }

    protected function createSale(float $grandTotal, string $status = 'completed', float $serviceFee = 0): Sale
    {
        $subtotal = $grandTotal - $serviceFee;

        $sale = Sale::create([
            'invoice_number' => 'INV-NETRET-' . uniqid(),
            'customer_id' => null,
            'subtotal' => $subtotal,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => $grandTotal,
            'service_fee' => $serviceFee,
            'service_tax_amount' => 0,
            'payment_method' => 'cash',
            'cash_received' => $grandTotal,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'status' => $status,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => $subtotal,
            'subtotal' => $subtotal,
            'tax_amount' => 0,
        ]);

        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $this->stockBatch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        return $sale;
    }

    /**
     * One sale + one partial return → recap net = sale total − return refund.
     */
    public function test_sales_recap_net_of_partial_return(): void
    {
        $sale = $this->createSale(100000); // grand_total = 100000

        // Create a partial return of 30000 (refund 30% of sale value)
        $this->saleReturnService->processReturn($sale->id, [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 0.3], // 30% return
        ], 'Test partial return');

        $response = $this->getJson('/api/reports/sales-recap?from=' . now()->startOfMonth()->format('Y-m-d'));
        $response->assertStatus(200);

        $data = $response->json();
        $recap = $data['recap'] ?? [];

        $this->assertNotEmpty($recap, 'Sales recap should have rows');
        $row = collect($recap)->firstWhere('period', now()->format('Y-m-d'));
        $this->assertNotNull($row, 'Should have row for today');

        // gross = 100000 (subtotal + service_fee, includes service_fee)
        $this->assertEquals(100000, $row['gross'], 'Gross should equal sale total');
        $this->assertEquals(30000, $row['returns'], 'Returns column should show refunded amount');
        // net = grand_total - returns = 100000 - 30000 = 70000
        $this->assertEquals(70000, $row['net'], 'Net should be sale total minus returns');
    }

    /**
     * Fully returned bon contributes 0 to recap.
     */
    public function test_fully_returned_sale_contributes_zero_to_recap(): void
    {
        $sale = $this->createSale(100000);

        // Full return
        $this->saleReturnService->processReturn($sale->id, [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1],
        ], 'Test full return');

        $response = $this->getJson('/api/reports/sales-recap?from=' . now()->startOfMonth()->format('Y-m-d'));
        $response->assertStatus(200);

        $data = $response->json();
        $recap = $data['recap'] ?? [];

        $row = collect($recap)->firstWhere('period', now()->format('Y-m-d'));
        $this->assertNotNull($row, 'Should have row');

        // For a fully returned bon: gross = 100000 (not reduced by returns), returns = 100000, net = 0
        $this->assertEquals(100000, $row['gross'], 'Gross shows total sales before returns');
        $this->assertEquals(100000, $row['returns'], 'Full return of 100000');
        $this->assertEquals(0, $row['net'], 'Fully returned bon net should be 0');
    }

    /**
     * Cashier dashboard omzet subtracts returns.
     */
    public function test_cashier_dashboard_omzet_net_of_returns(): void
    {
        $sale = $this->createSale(100000);

        // Full return
        $this->saleReturnService->processReturn($sale->id, [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1],
        ], 'Test return');

        $response = $this->getJson('/api/sales?date=' . now()->format('Y-m-d') . '&summary=1');
        $response->assertStatus(200);

        $data = $response->json();

        // omzet should be reduced by return amount (fully returned → 0)
        $this->assertEquals(0, $data['omzet'], 'Fully returned sale should contribute 0 to omzet');
    }

    /**
     * DP bon (credit sale) with partial return: recap and dashboard omzet
     * subtract the RETURNED VALUE (sales value + PPN), not just actual cash refunded.
     * This ensures bon_status='dp' or 'hutang' returns are properly accounted for
     * even when no cash is refunded or only partial cash is refunded.
     */
    public function test_dp_bon_partial_return_subtracts_returned_value(): void
    {
        // Create a DP bon sale with 10% PPN tax
        $sale = $this->createSaleWithTax(100000, 'dp');

        // Partial return of 40% of the sale
        $this->saleReturnService->processReturn($sale->id, [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 0.4],
        ], 'Test DP return');

        // Sales recap should show full returned value (sales value + PPN)
        $recapResponse = $this->getJson('/api/reports/sales-recap?from=' . now()->startOfMonth()->format('Y-m-d'));
        $recapResponse->assertStatus(200);

        $recapData = $recapResponse->json();
        $recapRow = collect($recapData['recap'] ?? [])->firstWhere('period', now()->format('Y-m-d'));

        $this->assertNotNull($recapRow, 'Should have recap row for today');

        // Returned value = 40% of subtotal (90909.09) + 40% of tax (9090.91) = 36363.64 + 3636.36 = 40000
        $expectedReturnedValue = 40000;
        $this->assertEquals($expectedReturnedValue, $recapRow['returns'],
            'Returns should equal returned sales value + PPN from journal debits (4-1600 + 2-4110)');

        // Net = grand_total - returns = 100000 - 40000 = 60000
        $this->assertEquals(60000, $recapRow['net'],
            'Net should be sale grand_total minus returned value');

        // Cashier dashboard omzet should also decrease by the returned value
        $dashboardResponse = $this->getJson('/api/sales?date=' . now()->format('Y-m-d') . '&summary=1');
        $dashboardResponse->assertStatus(200);

        $dashboardData = $dashboardResponse->json();

        // omzet = grossOmzet - totalRefunds = 100000 - 40000 = 60000
        $this->assertEquals(60000, $dashboardData['omzet'],
            'Dashboard omzet should decrease by returned value, not just cash refunded');
    }

    protected function createSaleWithTax(float $grandTotal, string $bonStatus = 'lunas'): Sale
    {
        $subtotal = $grandTotal / 1.11; // Remove PPN from grand total
        $taxAmount = $grandTotal - $subtotal;

        $sale = Sale::create([
            'invoice_number' => 'INV-NETRET-TAX-' . uniqid(),
            'customer_id' => null,
            'subtotal' => round($subtotal, 2),
            'discount_amount' => 0,
            'tax_rate' => 11,
            'tax_amount' => round($taxAmount, 2),
            'grand_total' => $grandTotal,
            'service_fee' => 0,
            'service_tax_amount' => 0,
            'payment_method' => 'cash',
            'cash_received' => $grandTotal,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'status' => 'completed',
            'bon_status' => $bonStatus,
            'down_payment' => $bonStatus === 'dp' ? $grandTotal * 0.5 : 0,
            'cashier_id' => $this->user->id,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => round($subtotal, 2),
            'subtotal' => round($subtotal, 2),
            'tax_amount' => round($taxAmount, 2),
            'tax_rate' => 11,
        ]);

        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $this->stockBatch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => 50000,
        ]);

        return $sale;
    }
}