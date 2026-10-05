<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Entity;
use App\Models\Unit;
use App\Models\JournalEntry;
use App\Services\SaleReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Database\Seeders\ChartOfAccountsPdfSeeder;

/**
 * Tests for sale-level global discount in returns.
 * tests dir .gitignored; git add -f required.
 */
class SaleReturnGlobalDiscountTest extends TestCase
{
    use RefreshDatabase;

    protected SaleReturnService $returnService;
    protected User $user;
    protected Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Auth::login($this->user);

        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->entity   = Entity::create(['name' => 'Gudang Utama', 'type' => 'warehouse']);
        $this->returnService = app(SaleReturnService::class);
    }

    protected function createProduct(float $price): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs', 'abbreviation' => 'P']);

        $product = Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $unit->id,
            'price_tier_1'  => $price,
            'is_tax_exempt' => false,
            'product_type'  => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => null,
            'purchase_price' => round($price / 1.1, 2),
            'unit_cost' => round($price / 1.1, 2),
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    /**
     * Create a sale with two lines, a sale-level global discount, 11% VAT exclusive.
     *
     * Line A: unit_price 380,000, qty 1
     * Line B: unit_price 285,000, qty 1
     * Subtotal (pre-discount) = 665,000
     * Global discount = 50,000 (fixed or percentage)
     * Taxable = 615,000
     * VAT 11% = 67,650
     * Grand total = 682,650
     */
    protected function makeSaleWithGlobalDiscount(string $discountType): Sale
    {
        $productA = $this->createProduct(380000);
        $productB = $this->createProduct(285000);

        $unitPriceA = 380000;
        $unitPriceB = 285000;
        $qty = 1;
        $taxRate = 11;
        $subtotal = 665000;

        // Global discount amount
        $rawDiscount = 50000;
        if ($discountType === 'percentage') {
            // percentage such that 665,000 * pct/100 ≈ 50,000
            // column is decimal(15,2), so store 2-dp value 7.52
            $rawDiscount = 7.52;
        }

        // Compute consistent discount, tax and grand_total
        // NOTE: SaleJournalService recomputes discount from subtotal * pct/100
        if ($discountType === 'percentage') {
            $discount = $subtotal * ($rawDiscount / 100);
        } else {
            $discount = $rawDiscount;
        }
        $taxable = $subtotal - $discount;
        $taxAmount = round($taxable * $taxRate / 100, 2);
        $grandTotal = round($taxable + $taxAmount, 2);

        $sale = Sale::create([
            'invoice_number'      => 'INV-' . uniqid(),
            'customer_id'         => null,
            'subtotal'            => $subtotal,
            'discount_amount'     => $rawDiscount,
            'discount_type'       => $discountType,
            'tax_mode'            => 'exclude',
            'tax_rate'            => $taxRate,
            'tax_amount'          => $taxAmount,
            'grand_total'         => $grandTotal,
            'payment_method'      => 'cash',
            'cash_received'       => $grandTotal,
            'change_amount'       => 0,
            'status'              => Sale::STATUS_COMPLETED,
            'bon_status'          => 'lunas',
            'mode'                => 'purchase',
            'cashier_id'          => $this->user->id,
        ]);

        // Line A
        $itemA = SaleItem::create([
            'sale_id'         => $sale->id,
            'product_id'      => $productA->id,
            'quantity'        => $qty,
            'unit_price'      => $unitPriceA,
            'subtotal'        => $unitPriceA * $qty,
            'tax_amount'      => round($unitPriceA * $qty * $taxRate / 100, 2),
            'tax_rate'        => $taxRate,
            'discount_amount' => 0,
            'discount_type'   => 'fixed',
        ]);

        $batchA = $productA->stockBatches()->first();
        $batchA->update(['quantity_remaining' => $batchA->quantity_remaining - $qty]);
        $itemA->itemBatches()->create([
            'stock_batch_id'   => $batchA->id,
            'quantity_deducted' => $qty,
            'hpp_at_sale'       => $batchA->purchase_price,
        ]);

        // Line B
        $itemB = SaleItem::create([
            'sale_id'         => $sale->id,
            'product_id'      => $productB->id,
            'quantity'        => $qty,
            'unit_price'      => $unitPriceB,
            'subtotal'        => $unitPriceB * $qty,
            'tax_amount'      => round($unitPriceB * $qty * $taxRate / 100, 2),
            'tax_rate'        => $taxRate,
            'discount_amount' => 0,
            'discount_type'   => 'fixed',
        ]);

        $batchB = $productB->stockBatches()->first();
        $batchB->update(['quantity_remaining' => $batchB->quantity_remaining - $qty]);
        $itemB->itemBatches()->create([
            'stock_batch_id'   => $batchB->id,
            'quantity_deducted' => $qty,
            'hpp_at_sale'       => $batchB->purchase_price,
        ]);

        // Create journal for the sale
        $this->app->make(\App\Services\SaleJournalService::class)->createForCompletedSale($sale);

        return $sale->fresh();
    }

    /**
     * Extract a journal line debit by account code.
     */
    protected function debitFor(JournalEntry $journal, string $code): ?float
    {
        $line = $journal->lines->firstWhere('account.code', $code);
        return $line ? (float) $line->debit : null;
    }

    protected function creditFor(JournalEntry $journal, string $code): ?float
    {
        $line = $journal->lines->firstWhere('account.code', $code);
        return $line ? (float) $line->credit : null;
    }

    // ===================================================================
    // (a) Return only the 380,000 line with fixed global discount
    // ===================================================================
    public function test_return_one_line_with_fixed_global_discount(): void
    {
        $sale = $this->makeSaleWithGlobalDiscount('fixed');
        $itemA = $sale->items[0]; // 380,000 line

        $result = $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $itemA->id, 'quantity' => 1],
        ], 'Test retur satu baris');

        $journal = $result['journal']->load('lines.account');

        // 4-1600 RETUR JUAL debit = 351,428.57 (380,000 - 50,000 * 380k/665k)
        $salesValue = $this->debitFor($journal, '4-1600');
        $this->assertNotNull($salesValue, 'Journal must have 4-1600 line');
        $this->assertEqualsWithDelta(351428.57, $salesValue, 0.01,
            "4-1600 debit should be 351,428.57 (net after global discount share)");

        // 2-4110 PPN KELUARAN debit = 38,657.14 (11% of 351,428.57)
        $taxValue = $this->debitFor($journal, '2-4110');
        $this->assertNotNull($taxValue, 'Journal must have 2-4110 line');
        $this->assertEqualsWithDelta(38657.14, $taxValue, 0.01,
            "2-4110 debit should be 38,657.14 (11% tax on net sales value)");

        // 1-1110 KAS KREDIT = 390,085.71 (sales + tax)
        $cashCredit = $this->creditFor($journal, '1-1110');
        $this->assertNotNull($cashCredit, 'Journal must have cash credit line');
        $this->assertEqualsWithDelta(390085.71, $cashCredit, 0.01,
            "Cash credit should be 390,085.71 (net value + tax)");

        // Journal must be balanced
        $totalDr = $journal->lines->sum('debit');
        $totalCr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $totalDr - $totalCr, 0.01,
            "Journal must be balanced");
    }

    // ===================================================================
    // (b) Return both lines: total refunded must equal 682,650 exactly
    // ===================================================================
    public function test_return_both_lines_refunds_exactly_grand_total(): void
    {
        $sale = $this->makeSaleWithGlobalDiscount('fixed');
        $items = $sale->items;

        $result = $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $items[0]->id, 'quantity' => 1],
            ['sale_item_id' => $items[1]->id, 'quantity' => 1],
        ], 'Test retur semua');

        $journal = $result['journal']->load('lines.account');

        $totalDr = $journal->lines->sum('debit');
        $totalCr = $journal->lines->sum('credit');

        // Total refunded (cash credit) must equal 682,650 exactly
        $cashCredit = $this->creditFor($journal, '1-1110');
        $this->assertNotNull($cashCredit);
        $this->assertEqualsWithDelta(682650.00, $cashCredit, 0.01,
            "Total refund must equal grand_total 682,650 (no rounding drift from discount)");

        // Journal must be balanced
        $this->assertEqualsWithDelta(0, $totalDr - $totalCr, 0.01,
            "Journal must be balanced");
    }

    // ===================================================================
    // (c) Same sale with percentage discount produces proportionally correct numbers
    // ===================================================================
    public function test_return_with_percentage_global_discount_same_numbers(): void
    {
        $sale = $this->makeSaleWithGlobalDiscount('percentage');
        $itemA = $sale->items[0]; // 380,000 line

        // Get the actual discount computed by SaleJournalService
        // (percentage 7.52 stored in decimal(15,2) gives discount = 665,000 * 7.52 / 100 = 50,008)
        $actualDiscount = 665000 * 7.52 / 100;  // 50,008

        $result = $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $itemA->id, 'quantity' => 1],
        ], 'Test retur persen');

        $journal = $result['journal']->load('lines.account');

        $salesValue = $this->debitFor($journal, '4-1600');
        $taxValue = $this->debitFor($journal, '2-4110');
        $cashCredit = $this->creditFor($journal, '1-1110');

        $this->assertNotNull($salesValue);
        $this->assertNotNull($taxValue);
        $this->assertNotNull($cashCredit);

        // With percentage discount (7.52%): discount = 50,008
        // Discount share for line A (380,000 of 665,000) = 50,008 * 380,000 / 665,000
        // After rounding and last-line remainder allocation
        $expectedDiscountShare = round($actualDiscount * 380000 / 665000, 2);
        $expectedNetValue = 380000 - $expectedDiscountShare;
        $expectedSalesValue = round($expectedNetValue, 2);
        $expectedTax = round($expectedNetValue * 0.11, 2);
        $expectedCash = round($expectedNetValue + $expectedTax, 2);

        $this->assertEqualsWithDelta($expectedSalesValue, $salesValue, 0.01,
            "4-1600 debit should be $expectedSalesValue (net after percentage discount share)");
        $this->assertEqualsWithDelta($expectedTax, $taxValue, 0.01,
            "2-4110 debit should be $expectedTax (11% of net value)");
        $this->assertEqualsWithDelta($expectedCash, $cashCredit, 0.01,
            "Cash credit should be $expectedCash (net value + tax)");

        // Percentage discount must reduce the refund below the pre-discount value (380,000 + 41,800 = 421,800)
        $this->assertLessThan(421800, $cashCredit,
            "Percentage discount must reduce refund below pre-discount total");
    }

    // ===================================================================
    // (c-alt) Percentage discount total matches grand_total when all lines returned
    // ===================================================================
    public function test_return_all_lines_percentage_matches_grand_total(): void
    {
        $sale = $this->makeSaleWithGlobalDiscount('percentage');
        $items = $sale->items;

        $result = $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $items[0]->id, 'quantity' => 1],
            ['sale_item_id' => $items[1]->id, 'quantity' => 1],
        ], 'Test retur persen all');

        $journal = $result['journal']->load('lines.account');

        $totalDr = $journal->lines->sum('debit');
        $totalCr = $journal->lines->sum('credit');

        $cashCredit = $this->creditFor($journal, '1-1110');
        $grandTotal = (float) $sale->grand_total;

        $this->assertEqualsWithDelta($grandTotal, (float) $cashCredit, 0.01,
            "Total refund must equal grand_total for percentage discount");

        $this->assertEqualsWithDelta(0, $totalDr - $totalCr, 0.01,
            "Journal must be balanced");
    }

    // ===================================================================
    // (d) Sale with no global discount still returns the old correct amounts
    // ===================================================================
    public function test_return_without_global_discount_uses_old_values(): void
    {
        $productA = $this->createProduct(380000);
        $productB = $this->createProduct(285000);

        $unitPriceA = 380000;
        $unitPriceB = 285000;
        $qty = 1;
        $taxRate = 11;

        // No global discount
        $sale = Sale::create([
            'invoice_number'      => 'INV-' . uniqid(),
            'customer_id'         => null,
            'subtotal'            => 665000,
            'discount_amount'     => 0,
            'discount_type'       => null,
            'tax_mode'            => 'exclude',
            'tax_rate'            => $taxRate,
            'tax_amount'          => 73150,
            'grand_total'         => 738150,
            'payment_method'      => 'cash',
            'cash_received'       => 738150,
            'change_amount'       => 0,
            'status'              => Sale::STATUS_COMPLETED,
            'bon_status'          => 'lunas',
            'mode'                => 'purchase',
            'cashier_id'          => $this->user->id,
        ]);

        // Line A
        $itemA = SaleItem::create([
            'sale_id'         => $sale->id,
            'product_id'      => $productA->id,
            'quantity'        => $qty,
            'unit_price'      => $unitPriceA,
            'subtotal'        => $unitPriceA * $qty,
            'tax_amount'      => round($unitPriceA * $qty * $taxRate / 100, 2),
            'tax_rate'        => $taxRate,
            'discount_amount' => 0,
            'discount_type'   => 'fixed',
        ]);
        $batchA = $productA->stockBatches()->first();
        $batchA->update(['quantity_remaining' => $batchA->quantity_remaining - $qty]);
        $itemA->itemBatches()->create([
            'stock_batch_id'   => $batchA->id,
            'quantity_deducted' => $qty,
            'hpp_at_sale'       => $batchA->purchase_price,
        ]);

        // Line B
        $itemB = SaleItem::create([
            'sale_id'         => $sale->id,
            'product_id'      => $productB->id,
            'quantity'        => $qty,
            'unit_price'      => $unitPriceB,
            'subtotal'        => $unitPriceB * $qty,
            'tax_amount'      => round($unitPriceB * $qty * $taxRate / 100, 2),
            'tax_rate'        => $taxRate,
            'discount_amount' => 0,
            'discount_type'   => 'fixed',
        ]);
        $batchB = $productB->stockBatches()->first();
        $batchB->update(['quantity_remaining' => $batchB->quantity_remaining - $qty]);
        $itemB->itemBatches()->create([
            'stock_batch_id'   => $batchB->id,
            'quantity_deducted' => $qty,
            'hpp_at_sale'       => $batchB->purchase_price,
        ]);

        $this->app->make(\App\Services\SaleJournalService::class)->createForCompletedSale($sale);

        // Return only the 380,000 line — no global discount, so old math applies
        $result = $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $itemA->id, 'quantity' => 1],
        ], 'Test retur tanpa diskon');

        $journal = $result['journal']->load('lines.account');

        // No global discount → net value = 380,000, tax = 41,800, cash = 421,800
        $salesValue = $this->debitFor($journal, '4-1600');
        $taxValue = $this->debitFor($journal, '2-4110');
        $cashCredit = $this->creditFor($journal, '1-1110');

        $this->assertNotNull($salesValue);
        $this->assertNotNull($taxValue);
        $this->assertNotNull($cashCredit);

        $this->assertEqualsWithDelta(380000.00, $salesValue, 0.01,
            "4-1600 debit should be 380,000 (no global discount)");
        $this->assertEqualsWithDelta(41800.00, $taxValue, 0.01,
            "2-4110 debit should be 41,800 (11% of 380,000)");
        $this->assertEqualsWithDelta(421800.00, $cashCredit, 0.01,
            "Cash credit should be 421,800 (old correct value)");
    }
}
