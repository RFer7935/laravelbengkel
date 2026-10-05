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

    public function test_cashier_dashboard_excludes_voided_sales_from_count_and_omset(): void
    {
        $this->makeSale('INV-001', 500000, Sale::STATUS_COMPLETED);
        $this->makeSale('INV-002', 421800, Sale::STATUS_VOIDED);
        $this->makeSale('INV-003', 600000, Sale::STATUS_COMPLETED);
        $this->makeSale('INV-004', 714915, Sale::STATUS_COMPLETED);

        $response = $this->actingAs($this->kasirUser)
            ->getJson('/api/sales?date=' . $this->testDate);

        $response->assertStatus(200);

        $salesArray = is_array($response->json()) ? $response->json() : ($response->json('data') ?? []);

        $this->assertCount(3, $salesArray, 'Endpoint must return only 3 non-voided sales for kasir');

        $hasVoided = collect($salesArray)->contains(fn($s) => ($s['status'] ?? '') === 'voided');
        $this->assertFalse($hasVoided, 'Endpoint must not return voided sales to kasir');

        $omset = collect($salesArray)->sum(fn($s) => (float)($s['grand_total'] ?? 0));
        $this->assertEquals(1814915, $omset, 'Omzet must be sum of 3 completed sales only (1814915)');
    }

    public function test_voided_sales_remain_visible_to_admin(): void
    {
        $superAdminRole = Role::where('name', 'super_admin')->first();
        $superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);

        $voidedSale = $this->makeSale('INV-VOID-001', 100000, Sale::STATUS_VOIDED, $superAdmin);

        $response = $this->actingAs($superAdmin)
            ->getJson('/api/sales?date=' . $this->testDate);

        $response->assertStatus(200);

        $salesArray = is_array($response->json()) ? $response->json() : ($response->json('data') ?? []);

        $voidedInResponse = collect($salesArray)->firstWhere('id', $voidedSale->id);
        $this->assertNotNull($voidedInResponse, 'Admin should still see voided sale in /api/sales for audit');
        $this->assertEquals('voided', $voidedInResponse['status']);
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
