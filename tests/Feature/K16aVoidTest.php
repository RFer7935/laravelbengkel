<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Entity;
use App\Models\StockBatch;
use App\Models\JournalEntry;
use App\Models\ChartOfAccount;
use App\Services\SaleJournalService;
use App\Services\CustomerPaymentJournalService;
use App\Services\SaleReturnService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class K16aVoidTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected User $superAdmin;
    protected Entity $entity;
    protected SaleJournalService $journalService;
    protected CustomerPaymentJournalService $paymentJournalService;
    protected SaleReturnService $returnService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $this->kasir = User::factory()->create([
            'role_id' => Role::where('name', 'kasir')->first()->id,
        ]);
        $this->superAdmin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
            'void_pin' => Hash::make('1234'),
        ]);
        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->journalService = app(SaleJournalService::class);
        $this->paymentJournalService = app(CustomerPaymentJournalService::class);
        $this->returnService = app(SaleReturnService::class);
    }

    protected function createProduct(float $price, float $stock = 10): Product
    {
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $product = Product::create([
            'name' => 'Test ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => $cat->id, 'base_unit_id' => $unit->id,
            'price_tier_1' => $price, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $product->id, 'entity_id' => $this->entity->id,
            'purchase_price' => round($price / 2, 2), 'unit_cost' => round($price / 2, 2),
            'quantity_received' => $stock, 'quantity_remaining' => $stock,
            'unit_id' => $unit->id, 'received_at' => now(),
        ]);
        return $product;
    }

    protected function makeSale(float $price, ?float $downPayment = null): Sale
    {
        $product = $this->createProduct($price, 10);
        $subtotal = $price;
        $tax = round($subtotal * 0.11, 2);
        $grandTotal = $subtotal + $tax;
        $dp = $downPayment ?? 0;
        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(), 'subtotal' => $subtotal,
            'discount_amount' => 0, 'discount_type' => 'fixed',
            'tax_rate' => 11, 'tax_amount' => $tax, 'grand_total' => $grandTotal,
            'payment_method' => 'cash', 'cash_received' => $dp, 'change_amount' => 0,
            'mode' => 'purchase', 'status' => Sale::STATUS_COMPLETED,
            'bon_status' => $dp > 0 ? 'dp' : 'lunas', 'down_payment' => $dp,
            'cashier_id' => $this->kasir->id,
        ]);
        $item = SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $product->id,
            'quantity' => 1, 'unit_price' => $price, 'subtotal' => $subtotal,
            'discount_amount' => 0, 'discount_type' => 'fixed',
        ]);
        $batch = $product->stockBatches()->first();
        $batch->update(['quantity_remaining' => $batch->quantity_remaining - 1]);
        $item->itemBatches()->create([
            'stock_batch_id' => $batch->id, 'quantity_deducted' => 1,
            'hpp_at_sale' => $batch->purchase_price,
        ]);
        $this->journalService->createForCompletedSale($sale);
        return $sale;
    }

    protected function voidSale(Sale $sale): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->kasir)->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'Test void', 'pin' => '1234',
        ]);
    }

    protected function getKasBalance(): float
    {
        $acct = ChartOfAccount::where('code', '1-1110')->whereNull('entity_id')->first();
        $r = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $acct->id)
            ->selectRaw('COALESCE(SUM(debit),0) as dr, COALESCE(SUM(credit),0) as cr')->first();
        return (float)$r->dr - (float)$r->cr;
    }

    // (i) Sale with return → 422
    public function test_sale_with_return_rejected_422(): void
    {
        Auth::login($this->superAdmin);
        $sale = $this->makeSale(100000);
        $item = $sale->items->first();
        $this->returnService->processReturn($sale->id, [
            ['sale_item_id' => $item->id, 'quantity' => 1],
        ], 'Test retur');

        $response = $this->voidSale($sale);
        $response->assertStatus(422)->assertJson([
            'message' => 'Transaksi ini sudah diretur sebagian. Gunakan Retur untuk sisa barang.',
        ]);
        $this->assertEquals(Sale::STATUS_COMPLETED, $sale->fresh()->status);
    }

    // (ii) DP sale + settlement + void → all reversed
    public function test_void_dp_sale_with_settlement_reverses_all(): void
    {
        Auth::login($this->superAdmin);
        $kasBeforeSale = $this->getKasBalance();  // pre-sale level (0)
        $sale = $this->makeSale(100000, 40000); // grand=111000, dp=40000, AR=71000
        $batch = $sale->items->first()->itemBatches->first()->stockBatch;
        $stockBefore = $batch->quantity_remaining;

        // Settle the AR
        $payment = CustomerPayment::create([
            'sale_id' => $sale->id, 'amount' => 71000,
            'outstanding_before' => 71000, 'paid_at' => now()->toDateString(),
            'account_code' => '1-1110', 'is_card_settlement' => false,
            'created_by' => $this->superAdmin->id,
        ]);
        $this->paymentJournalService->createForPayment($payment);

        $response = $this->voidSale($sale);
        $response->assertStatus(200);
        $sale->refresh();
        $this->assertEquals('voided', $sale->status);

        // Collect all journal entries for this sale's lifecycle
        $saleJournalIds = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)->pluck('id');
        $paymentJournalIds = JournalEntry::where('reference_type', CustomerPayment::class)
            ->where('reference_id', $payment->id)->pluck('id');
        $reverseIds = $saleJournalIds->merge($paymentJournalIds);

        $entries = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->orWhere('reference_type', CustomerPayment::class)
            ->where('reference_id', $payment->id)
            ->orWhere('reference_type', JournalEntry::class)
            ->whereIn('reference_id', $reverseIds)
            ->with('lines')->get();

        // (1) sum(debit) == sum(credit) over all journal entries
        $totalDr = (float) $entries->flatMap(fn($e) => $e->lines)->sum('debit');
        $totalCr = (float) $entries->flatMap(fn($e) => $e->lines)->sum('credit');
        $this->assertEqualsWithDelta($totalDr, $totalCr, 1, "All journals must balance");

        // (2) 1-1210 balance = 0 for this sale
        $arDr = 0; $arCr = 0;
        foreach ($entries as $entry) {
            foreach ($entry->lines as $line) {
                if ($line->account->code === '1-1210') {
                    $arDr += (float) $line->debit;
                    $arCr += (float) $line->credit;
                }
            }
        }
        $this->assertEqualsWithDelta($arDr, $arCr, 1, "1-1210 must net to 0");

        // (3) Kas balance restored to pre-sale level
        $this->assertEqualsWithDelta($kasBeforeSale, $this->getKasBalance(), 1, "Kas restored to pre-sale");

        // (4) Payment voided
        $this->assertNotNull($payment->fresh()->voided_at);

        // (5) Stock restored exactly once
        $this->assertEquals($stockBefore + 1, $batch->fresh()->quantity_remaining, "Stock restored once");
    }

    // (iii) Plain sale void still works
    public function test_plain_sale_void_still_works(): void
    {
        $sale = $this->makeSale(100000);
        $response = $this->voidSale($sale);
        $response->assertStatus(200);
        $this->assertEquals('voided', $sale->fresh()->status);
        $this->assertNotNull($sale->fresh()->voided_at);
    }
}
