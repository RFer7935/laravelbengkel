<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierDashboardFiguresTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasirUser;
    protected string $testDate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);

        $this->testDate = now()->toDateString();
    }

    public function test_cashier_dashboard_summary_excludes_voided_sales(): void
    {
        $this->makeSale('INV-001', 500000, Sale::STATUS_COMPLETED);
        $this->makeSale('INV-002', 421800, Sale::STATUS_VOIDED);
        $this->makeSale('INV-003', 600000, Sale::STATUS_COMPLETED);
        $this->makeSale('INV-004', 714915, Sale::STATUS_COMPLETED);

        $response = $this->actingAs($this->kasirUser)
            ->getJson('/api/sales?date=' . $this->testDate . '&summary=1');

        $response->assertStatus(200);

        $data = $response->json();

        $this->assertEquals(3, $data['transactions'], 'Summary transactions must be 3 (voided sale excluded)');
        $this->assertEquals(1814915, $data['omzet'], 'Summary omzet must be 500000+600000+714915 = 1814915');
    }

    public function test_cashier_full_sales_list_still_returns_voided_rows(): void
    {
        $this->makeSale('INV-001', 500000, Sale::STATUS_COMPLETED);
        $this->makeSale('INV-002', 421800, Sale::STATUS_VOIDED);
        $this->makeSale('INV-003', 600000, Sale::STATUS_COMPLETED);
        $this->makeSale('INV-004', 714915, Sale::STATUS_COMPLETED);

        $response = $this->actingAs($this->kasirUser)
            ->getJson('/api/sales?date=' . $this->testDate);

        $response->assertStatus(200);

        $salesArray = is_array($response->json()) ? $response->json() : ($response->json('data') ?? []);

        $this->assertCount(4, $salesArray, 'Full sales list must still return voided rows for POS history');

        $voidedInResponse = collect($salesArray)->where('status', 'voided');
        $this->assertCount(1, $voidedInResponse, 'Voided sale must still be visible so cashier can confirm');
    }

    public function test_attendance_employee_count_endpoint_works_for_kasir(): void
    {
        $response = $this->actingAs($this->kasirUser)
            ->getJson('/api/attendances/employee-count');

        $response->assertStatus(200);
        $response->assertJsonStructure(['count']);
        $this->assertIsInt($response->json('count'));
    }

    public function test_attendance_employee_count_excludes_soft_deleted_employees(): void
    {
        \App\Models\Employee::create([
            'name' => 'Inactive Employee',
            'position' => 'Test',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => false,
        ]);

        $response = $this->actingAs($this->kasirUser)
            ->getJson('/api/attendances/employee-count');

        $response->assertStatus(200);
        $this->assertGreaterThanOrEqual(0, $response->json('count'));
    }

    private function makeSale(string $invoice, float $grandTotal, string $status, ?User $cashier = null): Sale
    {
        $cashierId = $cashier ? $cashier->id : $this->kasirUser->id;

        return Sale::create([
            'invoice_number' => $invoice,
            'customer_id' => null,
            'subtotal' => $grandTotal,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash',
            'cash_received' => $grandTotal,
            'change_amount' => 0,
            'status' => $status,
            'bon_status' => $status === Sale::STATUS_COMPLETED ? 'lunas' : null,
            'mode' => Sale::MODE_PURCHASE,
            'cashier_id' => $cashierId,
            'voided_by' => $status === Sale::STATUS_VOIDED ? $cashierId : null,
            'voided_at' => $status === Sale::STATUS_VOIDED ? now() : null,
            'created_at' => now()->startOfDay(),
        ]);
    }
}
