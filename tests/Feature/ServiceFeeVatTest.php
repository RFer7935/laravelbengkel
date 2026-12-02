<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Sale;
use App\Models\User;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\Role;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\SaleJournalService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;

class ServiceFeeVatTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected SaleJournalService $journalService;
    protected User $kasir;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        // TestCase already seeds ChartOfAccountsPdfSeeder, RoleSeeder, PermissionSeeder
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        \App\Models\Setting::set('service_revenue_split', 'abc'); // K95h: tes ini memeriksa jurnal satu buku ABC

        $this->entity   = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'Supplier Test']);
        $this->unit     = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasir = User::factory()->create([
            'role_id' => $kasirRole->id,
            'is_active' => true,
        ]);

        $this->journalService = app(SaleJournalService::class);
    }

    protected function createProduct(float $price, float $stock = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test Produk ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $this->unit->id,
            'price_tier_1'  => $price,
            'is_tax_exempt' => false,
            'product_type'  => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => round($price / 2, 2),
            'unit_cost' => round($price / 2, 2),
            'quantity_received' => $stock,
            'quantity_remaining' => $stock,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = (float) $journal->lines->sum('debit');
        $cr = (float) $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01,
            "Jurnal tidak seimbang: debit={$dr}, credit={$cr}");
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn ($l) => $l->account?->code === $code);
    }

    protected function loginKasir(): void
    {
        \Illuminate\Support\Facades\Auth::login($this->kasir);
    }

    public function test_exclude_service_taxable_true(): void
    {
        $this->loginKasir();

        $product = $this->createProduct(100000, 10);
        $employee = \App\Models\Employee::firstOrCreate(['name' => 'Montir Test'], ['position' => 'Mechanic']);

        $response = $this->postJson('/api/sales', [
            'mode' => 'install',
            'tax_mode' => 'exclude',
            'service_fee' => 50000,
            'service_name' => 'Pasang',
            'service_taxable' => true,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'mechanic_id' => $employee->id,
            'plate_number' => 'B1234',
            'motorcycle_type' => 'Honda',
            'payment_method' => 'cash',
            'cash_received' => 200000,
        ]);

        $response->assertCreated();
        $sale = Sale::first();
        $this->assertEquals(5500.00, $sale->service_tax_amount);
        $this->assertEquals(16500.00, $sale->tax_amount);
        $this->assertEquals(166500.00, $sale->grand_total);

        $sale->update(['status' => Sale::STATUS_COMPLETED]);
        $sale->loadMissing('items.itemBatches');
        $journal = $this->journalService->createForCompletedSale($sale);

        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $taxLine = $this->lineFor($journal, '2-4110');
        $this->assertNotNull($taxLine, 'Cr 2-4110 must exist');
        $this->assertEqualsWithDelta(16500.00, $taxLine->credit, 0.01, 'Cr 2-4110 = tax_amount = 16.500');

        $serviceLine = $this->lineFor($journal, '4-2000');
        $this->assertNotNull($serviceLine, 'Cr 4-2000 must exist');
        $this->assertEqualsWithDelta(50000.00, $serviceLine->credit, 0.01, 'Cr 4-2000 = service_fee = 50.000');
    }

    public function test_exclude_service_taxable_false(): void
    {
        $this->loginKasir();

        $product = $this->createProduct(100000, 10);
        $employee = \App\Models\Employee::firstOrCreate(['name' => 'Montir Test'], ['position' => 'Mechanic']);

        $response = $this->postJson('/api/sales', [
            'mode' => 'install',
            'tax_mode' => 'exclude',
            'service_fee' => 50000,
            'service_name' => 'Pasang',
            'service_taxable' => false,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'mechanic_id' => $employee->id,
            'plate_number' => 'B1234',
            'motorcycle_type' => 'Honda',
            'payment_method' => 'cash',
            'cash_received' => 161000,
        ]);

        $response->assertCreated();
        $sale = Sale::first();
        $this->assertEquals(161000.00, $sale->grand_total);
        $this->assertEquals(11000.00, $sale->tax_amount);
        $this->assertEquals(0.00, $sale->service_tax_amount);

        $sale->update(['status' => Sale::STATUS_COMPLETED]);
        $sale->loadMissing('items.itemBatches');
        $journal = $this->journalService->createForCompletedSale($sale);

        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $taxLine = $this->lineFor($journal, '2-4110');
        $this->assertNotNull($taxLine);
        $this->assertEqualsWithDelta(11000.00, $taxLine->credit, 0.01);
    }

    public function test_include_service_taxable_true(): void
    {
        $this->loginKasir();

        $product = $this->createProduct(100000, 10);
        $employee = \App\Models\Employee::firstOrCreate(['name' => 'Montir Test'], ['position' => 'Mechanic']);

        $response = $this->postJson('/api/sales', [
            'mode' => 'install',
            'tax_mode' => 'include',
            'service_fee' => 50000,
            'service_name' => 'Pasang',
            'service_taxable' => true,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'mechanic_id' => $employee->id,
            'plate_number' => 'B1234',
            'motorcycle_type' => 'Honda',
            'payment_method' => 'cash',
            'cash_received' => 150000,
        ]);

        $response->assertCreated();
        $sale = Sale::first();
        $expectedServiceTax = round(50000 * 11 / 111, 2);
        $this->assertEquals(round($expectedServiceTax, 2), $sale->service_tax_amount);
        $this->assertEquals(150000.00, $sale->grand_total);

        $sale->update(['status' => Sale::STATUS_COMPLETED]);
        $sale->loadMissing('items.itemBatches');
        $journal = $this->journalService->createForCompletedSale($sale);

        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $serviceLine = $this->lineFor($journal, '4-2000');
        $this->assertNotNull($serviceLine);
        $expectedServiceRevenue = round(50000 - $expectedServiceTax, 2);
        $this->assertEqualsWithDelta($expectedServiceRevenue, $serviceLine->credit, 0.01, 'Cr 4-2000 = fee - service_tax_amount');

        $taxLine = $this->lineFor($journal, '2-4110');
        $this->assertNotNull($taxLine);
    }

    public function test_service_taxable_field_omitted_behaves_like_false(): void
    {
        $this->loginKasir();

        $product = $this->createProduct(100000, 10);
        $employee = \App\Models\Employee::firstOrCreate(['name' => 'Montir Test'], ['position' => 'Mechanic']);

        $response = $this->postJson('/api/sales', [
            'mode' => 'install',
            'tax_mode' => 'exclude',
            'service_fee' => 50000,
            'service_name' => 'Pasang',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'mechanic_id' => $employee->id,
            'plate_number' => 'B1234',
            'motorcycle_type' => 'Honda',
            'payment_method' => 'cash',
            'cash_received' => 161000,
        ]);

        $response->assertCreated();
        $sale = Sale::first();
        $this->assertEquals(0.00, $sale->service_tax_amount);
        $this->assertEquals(11000.00, $sale->tax_amount);
        $this->assertEquals(161000.00, $sale->grand_total);
    }

    public function test_none_tax_mode_no_vat_on_service(): void
    {
        $this->loginKasir();

        $product = $this->createProduct(100000, 10);
        $employee = \App\Models\Employee::firstOrCreate(['name' => 'Montir Test'], ['position' => 'Mechanic']);

        $response = $this->postJson('/api/sales', [
            'mode' => 'install',
            'tax_mode' => 'none',
            'service_fee' => 50000,
            'service_name' => 'Pasang',
            'service_taxable' => true,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1],
            ],
            'mechanic_id' => $employee->id,
            'plate_number' => 'B1234',
            'motorcycle_type' => 'Honda',
            'payment_method' => 'cash',
            'cash_received' => 150000,
        ]);

        $response->assertCreated();
        $sale = Sale::first();
        $this->assertEquals(0.00, $sale->tax_amount);
        $this->assertEquals(0.00, $sale->service_tax_amount);
        $this->assertEquals(150000.00, $sale->grand_total);
    }
}