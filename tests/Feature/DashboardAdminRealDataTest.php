<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\StockBatch;
use App\Models\Entity;
use App\Services\SaleJournalService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

class DashboardAdminRealDataTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Employee $employee;
    protected SaleJournalService $journalService;
    protected Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create([
            'role_id' => $superAdminRole->id,
            'name' => 'Admin Test',
        ]);
        Auth::login($this->user);

        $this->employee = Employee::create([
            'name' => 'Andi Pratama',
            'position' => 'Mechanic',
            'base_salary' => 5000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->journalService = app(SaleJournalService::class);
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

    protected function makeSaleWithJournal(float $price, string $invoicePrefix, string $createdDate): Sale
    {
        $product = $this->createProduct($price, 10);
        $subtotal = $price;
        $sale = Sale::create([
            'invoice_number' => $invoicePrefix . '-' . uniqid(),
            'customer_id' => null,
            'subtotal' => $subtotal,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => $subtotal,
            'payment_method' => 'cash',
            'cash_received' => $subtotal,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'status' => 'completed',
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);
        $sale->created_at = $createdDate;
        $sale->save();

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

    // ========== TEST 1: kasbon_berjalan excludes paid status ==========

    public function test_kasbon_berjalan_excludes_paid_status(): void
    {
        // Create 1 approved kasbon: this should count
        $kasbonApproved = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 100000,
            'reason' => 'Test approved kasbon',
            'status' => 'approved',
            'requested_by' => $this->employee->user_id ?? $this->user->id,
        ]);

        // Create 1 paid kasbon: this should NOT count (paid = deducted from payroll)
        $kasbonPaid = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 50000,
            'reason' => 'Test paid kasbon',
            'status' => 'paid',
            'requested_by' => $this->employee->user_id ?? $this->user->id,
        ]);

        // GET dashboard stats
        $response = $this->getJson('/api/reports/dashboard-stats');
        $response->assertStatus(200);

        $data = $response->json();

        // kasbon_berjalan should only be 100000 (approved only), NOT 150000
        $this->assertEquals(100000, $data['kasbon_berjalan'],
            'kasbon_berjalan harus menghitung hanya kasbon dengan status approved, bukan paid');
    }

    // ========== TEST 2: Dashboard page does not show hardcoded static content ==========

    public function test_dashboard_admin_does_not_show_static_hardcoded_feed_content(): void
    {
        // Create pending expense with expense_date in past to avoid date filtering issues
        Expense::create([
            'entity_id' => null,
            'description' => 'Bensin Pertamax',
            'category' => 'Bensin',
            'amount' => 150000,
            'status' => 'pending',
            'expense_date' => now()->toDateString(),
            'allocation_type' => 'entity',
            'created_by' => $this->user->id,
        ]);

        // Create pending kasbon
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 70000,
            'reason' => 'Test kasbon',
            'status' => 'pending',
            'requested_by' => $this->user->id,
        ]);

        // GET dashboard-admin page as super_admin
        $response = $this->get(route('dashboard.admin'));
        $response->assertStatus(200);

        // Assert that the static hardcoded texts are NOT present
        $response->assertDontSee('Andi Pratama mengajukan kasbon', 'Page tidak boleh menampilkan hardcoded text kasbon');
        $response->assertDontSee('Bensin Pertamax Rp 150.000', 'Page tidak boleh menampilkan hardcoded text expense');
    }

    // ========== TEST 3: Growth badge calculation is correct (same-period comparison) ==========

    public function test_dashboard_growth_badge_calculates_vs_same_period_last_month(): void
    {
        // Create completed sales with journal entries so omzet() sees them.
        $sale1 = $this->makeSaleWithJournal(300000, 'INV-GROWTH-01', now()->startOfDay()->toDateTimeString());

        // Create sales in same period last month (1..today-1month)
        $sale2 = $this->makeSaleWithJournal(200000, 'INV-GROWTH-02', now()->subMonth()->startOfDay()->toDateTimeString());

        // Expected growth: (300000 - 200000) / 200000 * 100 = 50%
        $expectedGrowth = round((300000 - 200000) / 200000 * 100, 1);

        $response = $this->getJson('/api/reports/dashboard-stats');
        $response->assertStatus(200);

        $data = $response->json();

        $this->assertArrayHasKey('growth', $data, 'Response harus memiliki field growth untuk badge');
        $this->assertEquals($expectedGrowth, $data['growth'],
            'Growth harus dihitung dari periode yang sama (1..hari_ini) vs bulan lalu (1..hari_sama_bulan_lalu)');
    }

    public function test_dashboard_growth_hidden_when_last_month_period_is_zero(): void
    {
        // No sales at all - growth should be null (hidden)
        $response = $this->getJson('/api/reports/dashboard-stats');
        $data = $response->json();

        $this->assertNull($data['growth'], 'Growth harus null (hidden) ketika omzet periode lalu adalah 0');
    }

    // ========== TEST 4: Dashboard page shows real kasbon_berjalan value ==========

    public function test_dashboard_shows_real_kasbon_berjalan_value(): void
    {
        $kasbon1 = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 150000,
            'status' => 'approved',
            'requested_by' => $this->user->id,
        ]);

        $kasbon2 = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 75000,
            'status' => 'approved',
            'requested_by' => $this->user->id,
        ]);

        $response = $this->getJson('/api/reports/dashboard-stats');
        $data = $response->json();

        $this->assertEquals(225000, $data['kasbon_berjalan'], 'kasbon_berjalan should sum all approved kasbons');
    }
}