<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Payroll;
use App\Models\Sale;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Carbon\Carbon;

/**
 * Tests for optional PPh 21 withholding on payroll (K10).
 * tests dir is git-ignored; git add -f required.
 */
class PayrollPph21Test extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Employee $employee;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $role = Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($this->user);

        $this->employee = Employee::create([
            'name' => 'Test Pegawai',
            'position' => 'Mekanik',
            'base_salary' => 5000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $this->customer = Customer::create(['name' => 'Customer Test']);

        // 37,500 * 10% = 3,750 commission
        $sale = Sale::create([
            'invoice_number' => 'INV-PPH21-001',
            'customer_id' => $this->customer->id,
            'cashier_id' => $this->user->id,
            'mechanic_id' => $this->employee->id,
            'mode' => 'install',
            'subtotal' => 100000,
            'service_fee' => 37500,
            'status' => 'completed',
            'payment_method' => 'cash',
            'cash_received' => 137500,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 137500,
        ]);
        $sale->created_at = Carbon::create(2026, 9, 15, 10, 0, 0);
        $sale->save();

        // Approve kasbon 232,000 → enters as approved, will be deducted on payroll
        Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount' => 232000,
            'reason' => 'Test kasbon',
            'status' => 'approved',
            'requested_by' => $this->user->id,
            'approved_by' => $this->user->id,
            'approved_at' => Carbon::create(2026, 9, 10, 10, 0, 0),
        ]);
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn (JournalLine $line) => $line->account?->code === $code);
    }

    protected function debitFor(JournalEntry $journal, string $code): ?float
    {
        $line = $this->lineFor($journal, $code);
        return $line ? (float) $line->debit : null;
    }

    protected function creditFor(JournalEntry $journal, string $code): ?float
    {
        $line = $this->lineFor($journal, $code);
        return $line ? (float) $line->credit : null;
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $this->loadJournalLines($journal);
        $totalDr = $journal->lines->sum('debit');
        $totalCr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $totalDr - $totalCr, 0.01, 'Journal must be balanced');
    }

    protected function loadJournalLines(JournalEntry $journal): void
    {
        $journal->loadMissing('lines.account');
    }

    // (a) Pay with pph21_amount 200,000: stores 200,000, net 4,571,750, balanced journal with 2-4130
    public function test_pay_salary_with_pph21_amount_stores_row_and_jurnal(): void
    {
        $res = $this->postJson('/api/payrolls', [
            'employee_id' => $this->employee->id,
            'month' => '2026-09',
            'pph21_amount' => '200000',
        ]);

        $res->assertCreated();

        $payrollData = $res->json('data');

        $this->assertEquals(5000000, $payrollData['base_salary']);
        $this->assertEquals(3750, $payrollData['commission_amount']);
        $this->assertEquals(232000, $payrollData['kasbon_deduction']);
        $this->assertEquals(200000, $payrollData['pph21_amount']);
        $this->assertEquals(4571750, $payrollData['net_salary']);

        $payroll = Payroll::find($payrollData['id']);
        $this->assertEquals(200000, (float) $payroll->pph21_amount);
        $this->assertEquals(4571750, (float) $payroll->net_salary);

        // Verify journal: Dr 6-3001 5,000,000 + Dr 6-3020 3,750 / Cr 1-1110 4,571,750 + Cr 1-1230 232,000 + Cr 2-4130 200,000
        $journal = JournalEntry::where('reference_type', Payroll::class)
            ->where('reference_id', $payroll->id)
            ->first();
        $this->assertNotNull($journal, 'Journal entry should be created for payroll');

        $this->assertEquals(5000000, $this->debitFor($journal, '6-3001'), 'Dr 6-3001 = base_salary');
        $this->assertEquals(3750, $this->debitFor($journal, '6-3020'), 'Dr 6-3020 = commission');
        $this->assertEquals(4571750, $this->creditFor($journal, '1-1110'), 'Cr 1-1110 = net_salary');
        $this->assertEquals(232000, $this->creditFor($journal, '1-1230'), 'Cr 1-1230 = kasbon_deduction');
        $this->assertEquals(200000, $this->creditFor($journal, '2-4130'), 'Cr 2-4130 = pph21_amount');

        $this->assertJournalBalanced($journal);
    }

    // (b) Same without the field: net 4,771,750, no 2-4130 line
    public function test_pay_salary_without_pph21_is_identical_to_today(): void
    {
        $res = $this->postJson('/api/payrolls', [
            'employee_id' => $this->employee->id,
            'month' => '2026-09',
        ]);

        $res->assertCreated();

        $payrollData = $res->json('data');
        $this->assertEquals(4771750, $payrollData['net_salary']);

        $payroll = Payroll::find($payrollData['id']);
        $this->assertEquals(0, (float) $payroll->pph21_amount);

        $journal = JournalEntry::where('reference_type', Payroll::class)
            ->where('reference_id', $payroll->id)
            ->first();
        $this->assertNotNull($journal);

        $this->assertNull($this->lineFor($journal, '2-4130'), 'No 2-4130 line when no PPh 21');

        $this->assertJournalBalanced($journal);
    }

    // (c) pph21_amount so large deductions exceed gross: HTTP 422, nothing saved, no journal
    public function test_pay_salary_with_pph21_exceeding_gross_returns_422_no_save_no_journal(): void
    {
        $initialPayrollCount = Payroll::count();
        $initialJournalCount = JournalEntry::count();

        $res = $this->postJson('/api/payrolls', [
            'employee_id' => $this->employee->id,
            'month' => '2026-09',
            'pph21_amount' => '4800000',
        ]);

        $res->assertStatus(422);

        $this->assertEquals($initialPayrollCount, Payroll::count(), 'No payroll saved on validation failure');
        $this->assertEquals($initialJournalCount, JournalEntry::count(), 'No journal on validation failure');
    }

    // (d) negative amount: HTTP 422
    public function test_pay_salary_with_negative_pph21_returns_422(): void
    {
        $res = $this->postJson('/api/payrolls', [
            'employee_id' => $this->employee->id,
            'month' => '2026-09',
            'pph21_amount' => '-100000',
        ]);

        $res->assertStatus(422);
    }

    // (e) preview with pph21_amount returns recalculated net
    public function test_preview_with_pph21_returns_recalculated_net(): void
    {
        $res = $this->getJson('/api/payrolls/preview?employee_id=' . $this->employee->id . '&month=2026-09&pph21_amount=200000');

        $res->assertOk();
        $data = $res->json();

        $this->assertEquals(200000, $data['pph21_amount']);
        $this->assertEquals(4571750, $data['net_salary']);
    }
}
