<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Attendance;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class PayrollCommissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->superAdmin = User::factory()->create(['role_id' => \App\Models\Role::where('name', 'super_admin')->first()->id]);
        $this->actingAs($this->superAdmin);

        $this->mechanic = Employee::create([
            'name' => 'Montir A',
            'position' => 'Mekanik',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $this->otherMechanic = Employee::create([
            'name' => 'Montir B',
            'position' => 'Mekanik',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $this->customer = Customer::create(['name' => 'Customer Test']);
    }

    // (a) commission = service_fee × % for completed sales of that mechanic in the month

    public function test_commission_calculation_uses_service_fee_from_completed_sales()
    {
        // Create sale with service_fee for Sept 2026
        $sale1 = Sale::create([
            'invoice_number' => 'INV-001',
            'customer_id' => $this->customer->id,
            'cashier_id' => $this->superAdmin->id,
            'mechanic_id' => $this->mechanic->id,
            'mode' => 'install',
            'subtotal' => 200000,
            'service_fee' => 50000,
            'status' => 'completed',
            'payment_method' => 'cash',
            'cash_received' => 250000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 250000,
        ]);
        $sale1->created_at = Carbon::create(2026, 9, 15, 10, 0, 0);
        $sale1->save();

        // Another sale for same mechanic in Sept
        $sale2 = Sale::create([
            'invoice_number' => 'INV-002',
            'customer_id' => $this->customer->id,
            'cashier_id' => $this->superAdmin->id,
            'mechanic_id' => $this->mechanic->id,
            'mode' => 'install',
            'subtotal' => 100000,
            'service_fee' => 30000,
            'status' => 'completed',
            'payment_method' => 'cash',
            'cash_received' => 130000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 130000,
        ]);
        $sale2->created_at = Carbon::create(2026, 9, 20, 14, 0, 0);
        $sale2->save();

        // Voided sale - should NOT count
        $sale3 = Sale::create([
            'invoice_number' => 'INV-003',
            'customer_id' => $this->customer->id,
            'cashier_id' => $this->superAdmin->id,
            'mechanic_id' => $this->mechanic->id,
            'mode' => 'install',
            'subtotal' => 150000,
            'service_fee' => 40000,
            'status' => 'voided',
            'payment_method' => 'cash',
            'cash_received' => 190000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 190000,
        ]);
        $sale3->created_at = Carbon::create(2026, 9, 25, 11, 0, 0);
        $sale3->save();

        // Sale in another month - should NOT count
        $sale4 = Sale::create([
            'invoice_number' => 'INV-004',
            'customer_id' => $this->customer->id,
            'cashier_id' => $this->superAdmin->id,
            'mechanic_id' => $this->mechanic->id,
            'mode' => 'install',
            'subtotal' => 100000,
            'service_fee' => 20000,
            'status' => 'completed',
            'payment_method' => 'cash',
            'cash_received' => 120000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 120000,
        ]);
        $sale4->created_at = Carbon::create(2026, 8, 10, 9, 0, 0);
        $sale4->save();

        // Sale by different mechanic - should NOT count
        $sale5 = Sale::create([
            'invoice_number' => 'INV-005',
            'customer_id' => $this->customer->id,
            'cashier_id' => $this->superAdmin->id,
            'mechanic_id' => $this->otherMechanic->id,
            'mode' => 'install',
            'subtotal' => 100000,
            'service_fee' => 25000,
            'status' => 'completed',
            'payment_method' => 'cash',
            'cash_received' => 125000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 125000,
        ]);
        $sale5->created_at = Carbon::create(2026, 9, 18, 16, 0, 0);
        $sale5->save();

        $res = $this->getJson('/api/payrolls/preview?employee_id=' . $this->mechanic->id . '&month=2026-09');

        $res->assertOk();
        $data = $res->json();

        // commission = (50000 + 30000) * 10 / 100 = 8000.00
        $this->assertEquals(8000.00, $data['commission_amount']);
        $this->assertEquals(3000000, $data['base_salary']); // base salary
        $this->assertEquals(3000000 + 8000, $data['net_salary']); // base + commission
    }

    // (b) payroll preview includes that commission
    public function test_payroll_preview_includes_commission_from_service_fee()
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-001',
            'customer_id' => $this->customer->id,
            'cashier_id' => $this->superAdmin->id,
            'mechanic_id' => $this->mechanic->id,
            'mode' => 'install',
            'subtotal' => 200000,
            'service_fee' => 75000,
            'status' => 'completed',
            'payment_method' => 'cash',
            'cash_received' => 275000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 275000,
        ]);
        $sale->created_at = Carbon::create(2026, 9, 10, 10, 0, 0);
        $sale->save();

        $res = $this->getJson('/api/payrolls/preview?employee_id=' . $this->mechanic->id . '&month=2026-09');

        $res->assertOk();
        $data = $res->json();

        // 75000 * 10 / 100 = 7500.00
        $this->assertEquals(7500.00, $data['commission_amount']);

        // Verify other fields exist
        $this->assertArrayHasKey('base_salary', $data);
        $this->assertArrayHasKey('kasbon_deduction', $data);
        $this->assertArrayHasKey('debt_deduction', $data);
        $this->assertArrayHasKey('net_salary', $data);
    }

    // (c) attendances?month=2026-09 returns rows from other days of September
    public function test_attendance_month_filter_returns_all_days_in_month()
    {
        // Create attendances on different days in September 2026
        foreach (['10', '15', '20', '25'] as $day) {
            Attendance::create([
                'employee_id' => $this->mechanic->id,
                'date' => "2026-09-{$day}",
                'status' => 'Hadir',
                'recorded_by' => $this->superAdmin->id,
            ]);
        }

        // Create attendance in another month
        Attendance::create([
            'employee_id' => $this->mechanic->id,
            'date' => '2026-08-15',
            'status' => 'Hadir',
            'recorded_by' => $this->superAdmin->id,
        ]);

        $res = $this->getJson('/api/attendances?month=2026-09&employee_id=' . $this->mechanic->id);
        $res->assertOk();

        $data = $res->json();
        $this->assertCount(4, $data); // 4 days in September, excluding October

        // Verify all dates are in September
        foreach ($data as $row) {
            $this->assertEquals('2026-09', substr($row['date'], 0, 7));
        }
    }

    // (d) kasbon approve changes status to approved
    public function test_kasbon_approve_changes_status_to_approved()
    {
        $kasbon = Kasbon::create([
            'employee_id' => $this->mechanic->id,
            'amount' => 500000,
            'reason' => 'Test kasbon',
            'status' => 'pending',
            'requested_by' => $this->superAdmin->id,
        ]);

        $this->assertEquals('pending', $kasbon->status);

        $res = $this->postJson("/api/kasbons/{$kasbon->id}/approve");
        $res->assertOk();

        $kasbon->refresh();
        $this->assertEquals('approved', $kasbon->status);
        $this->assertNotNull($kasbon->approved_by);
        $this->assertNotNull($kasbon->approved_at);
    }

    public function test_kasbon_reject_changes_status_to_rejected()
    {
        $kasbon = Kasbon::create([
            'employee_id' => $this->mechanic->id,
            'amount' => 300000,
            'reason' => 'Test kasbon',
            'status' => 'pending',
            'requested_by' => $this->superAdmin->id,
        ]);

        $this->assertEquals('pending', $kasbon->status);

        $res = $this->postJson("/api/kasbons/{$kasbon->id}/reject");
        $res->assertOk();

        $kasbon->refresh();
        $this->assertEquals('rejected', $kasbon->status);
    }

    public function test_attendance_without_month_or_date_defaults_to_today()
    {
        $today = now()->format('Y-m-d');
        Attendance::create([
            'employee_id' => $this->mechanic->id,
            'date' => $today,
            'status' => 'Hadir',
            'recorded_by' => $this->superAdmin->id,
        ]);

        $res = $this->getJson('/api/attendances');
        $res->assertOk();

        $data = $res->json();
        $this->assertCount(1, $data);
        $this->assertEquals($today, $data[0]['date']);
    }

    public function test_kasbon_index_filters_by_status()
    {
        Kasbon::create([
            'employee_id' => $this->mechanic->id,
            'amount' => 100000,
            'reason' => 'Pending',
            'status' => 'pending',
            'requested_by' => $this->superAdmin->id,
        ]);

        Kasbon::create([
            'employee_id' => $this->mechanic->id,
            'amount' => 200000,
            'reason' => 'Approved',
            'status' => 'approved',
            'requested_by' => $this->superAdmin->id,
        ]);

        $res = $this->getJson('/api/kasbons?status=pending');
        $res->assertOk();

        $data = $res->json();
        $this->assertCount(1, $data);
        $this->assertEquals('pending', $data[0]['status']);
    }
}