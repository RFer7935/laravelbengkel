<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Employee;
use App\Models\Kasbon;
use App\Models\Debt;
use App\Models\Payroll;
use App\Models\Sale;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Carbon\Carbon;

/**
 * Tests untuk journal payroll, kasbon, dan hutang pegawai (defect A2).
 * tests dir .gitignored; git add -f required.
 */
class PayrollJournalTest extends TestCase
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

        // Seed company-level accounts including 1-1230 PIUTANG KARYAWAN
        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->employee = Employee::create([
            'name' => 'Test Pegawai',
            'position' => 'Mekanik',
            'base_salary' => 3500000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $this->customer = Customer::create(['name' => 'Customer Test']);
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn (JournalLine $line) => $line->account?->code === $code);
    }

    // (a) Kasbon approved → Dr 1-1230 / Cr 1-1110
    public function test_kasbon_approval_creates_journal_dr_1230_cr_1110(): void
    {
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount'      => 500000,
            'reason'      => 'Test kasbon',
            'status'      => 'pending',
            'requested_by' => $this->user->id,
        ]);

        $res = $this->postJson("/api/kasbons/{$kasbon->id}/approve");

        $res->assertOk();
        $this->assertEquals('approved', $kasbon->fresh()->status);

        // Verify journal was created
        $journal = JournalEntry::where('reference_type', Kasbon::class)
            ->where('reference_id', $kasbon->id)
            ->first();
        $this->assertNotNull($journal, 'Journal entry should be created for approved kasbon');

        $drLine = $this->lineFor($journal, '1-1230');
        $crLine = $this->lineFor($journal, '1-1110');

        $this->assertNotNull($drLine, 'Dr 1-1230 line should exist');
        $this->assertNotNull($crLine, 'Cr 1-1110 line should exist');
        $this->assertEquals(500000, $drLine->debit, 'Dr 1-1230 = kasbon amount');
        $this->assertEquals(500000, $crLine->credit, 'Cr 1-1110 = kasbon amount');
    }

    // (b) Employee debt created → Dr 1-1230 / Cr 1-1110
    public function test_debt_store_creates_journal_dr_1230_cr_1110(): void
    {
        $debtData = [
            'employee_id'       => $this->employee->id,
            'total_amount'      => 1200000,
            'installment_count' => 12,
            'description'       => 'Test hutang',
            'start_date'        => '2026-09-01',
        ];

        $res = $this->postJson('/api/debts', $debtData);

        $res->assertCreated();

        $debt = Debt::where('employee_id', $this->employee->id)->first();
        $this->assertNotNull($debt);

        // Verify journal was created
        $journal = JournalEntry::where('reference_type', Debt::class)
            ->where('reference_id', $debt->id)
            ->first();
        $this->assertNotNull($journal, 'Journal entry should be created for debt');

        $drLine = $this->lineFor($journal, '1-1230');
        $crLine = $this->lineFor($journal, '1-1110');

        $this->assertNotNull($drLine, 'Dr 1-1230 line should exist');
        $this->assertNotNull($crLine, 'Cr 1-1110 line should exist');
        $this->assertEquals(1200000, $drLine->debit, 'Dr 1-1230 = total_amount');
        $this->assertEquals(1200000, $crLine->credit, 'Cr 1-1110 = total_amount');
    }

    // (c) Payroll with base 3,500,000, commission 5,000, kasbon 500,000
    //    → Dr 6-3001 3,500,000 + Dr 6-3020 5,000 / Cr 1-1110 3,005,000 + Cr 1-1230 500,000
    //    balanced; 1-1230 balance = 0 for employee flow
    public function test_payroll_journal_balanced_with_base_commission_and_kasbon(): void
    {
        // Create a sale with service_fee for September 2026 to generate commission
        // service_fee = 50,000 → commission = 5,000 (10%)
        $sale = Sale::create([
            'invoice_number' => 'INV-TEST-001',
            'customer_id' => $this->customer->id,
            'cashier_id' => $this->user->id,
            'mechanic_id' => $this->employee->id,
            'mode' => 'install',
            'subtotal' => 100000,
            'service_fee' => 50000,
            'status' => 'completed',
            'payment_method' => 'cash',
            'cash_received' => 150000,
            'change_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 150000,
        ]);
        $sale->created_at = Carbon::create(2026, 9, 15, 10, 0, 0);
        $sale->save();

        // Approve a kasbon for the employee
        $kasbon = Kasbon::create([
            'employee_id' => $this->employee->id,
            'amount'      => 500000,
            'reason'      => 'Test kasbon',
            'status'      => 'pending',
            'requested_by' => $this->user->id,
        ]);
        $this->postJson("/api/kasbons/{$kasbon->id}/approve");

        // Create payroll for this employee for September 2026
        $res = $this->postJson('/api/payrolls', [
            'employee_id' => $this->employee->id,
            'month'       => '2026-09',
        ]);

        $res->assertCreated();

        $payrollData = $res->json('data');
        $payrollId = $payrollData['id'];

        // Verify payroll values
        $this->assertEquals(3500000, $payrollData['base_salary']);
        $this->assertEquals(5000, $payrollData['commission_amount']);
        $this->assertEquals(500000, $payrollData['kasbon_deduction']);
        $this->assertEquals(0, $payrollData['debt_deduction']);
        $this->assertEquals(3005000, $payrollData['net_salary']);

        // Verify journal was created
        $journal = JournalEntry::where('reference_type', Payroll::class)
            ->where('reference_id', $payrollId)
            ->first();
        $this->assertNotNull($journal, 'Journal entry should be created for payroll');

        // Check journal lines
        $drBiayaGaji = $this->lineFor($journal, '6-3001');
        $drBiayaKomisi = $this->lineFor($journal, '6-3020');
        $crKas = $this->lineFor($journal, '1-1110');
        $crPiutang = $this->lineFor($journal, '1-1230');

        // Verify Debit lines
        $this->assertNotNull($drBiayaGaji, 'Dr 6-3001 should exist');
        $this->assertEquals(3500000, $drBiayaGaji->debit, 'Dr 6-3001 = base_salary 3,500,000');

        $this->assertNotNull($drBiayaKomisi, 'Dr 6-3020 should exist');
        $this->assertEquals(5000, $drBiayaKomisi->debit, 'Dr 6-3020 = commission 5,000');

        // Verify Credit lines
        $this->assertNotNull($crKas, 'Cr 1-1110 should exist');
        $this->assertEquals(3005000, $crKas->credit, 'Cr 1-1110 = net_salary 3,005,000');

        $this->assertNotNull($crPiutang, 'Cr 1-1230 should exist');
        $this->assertEquals(500000, $crPiutang->credit, 'Cr 1-1230 = kasbon_deduction 500,000');

        // Verify journal is balanced
        $totalDr = $journal->lines->sum('debit');
        $totalCr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $totalDr - $totalCr, 0.01, 'Journal must be balanced');

        // Verify 1-1230 balance = 0 for this employee flow
        // Kasbon: Dr 1-1230 500,000
        // Payroll: Cr 1-1230 500,000
        // Net = 0
        $kasbonJournal = JournalEntry::where('reference_type', Kasbon::class)
            ->where('reference_id', $kasbon->id)->first();
        $payrollJournal = JournalEntry::where('reference_type', Payroll::class)
            ->where('reference_id', $payrollId)->first();

        $totalDr1230 = 0;
        $totalCr1230 = 0;

        if ($kasbonJournal) {
            $line = $this->lineFor($kasbonJournal, '1-1230');
            if ($line) {
                $totalDr1230 += $line->debit - $line->credit;
            }
        }

        if ($payrollJournal) {
            $line = $this->lineFor($payrollJournal, '1-1230');
            if ($line) {
                $totalDr1230 += $line->debit - $line->credit;
            }
        }

        $this->assertEqualsWithDelta(0, $totalDr1230, 0.01, '1-1230 net balance should be 0');
    }

    // (d) Missing account 1-1230 → payroll status NOT paid (transaction rolls back)
    public function test_payroll_not_paid_when_account_1230_missing(): void
    {
        // Delete account 1-1230 to simulate it being missing
        $account = \DB::table('chart_of_accounts')
            ->where('code', '1-1230')
            ->where('entity_id', null)
            ->first();

        $accountId = $account->id ?? null;

        if ($accountId) {
            \DB::table('chart_of_accounts')->where('id', $accountId)->delete();
        }

        // Attempt to create payroll - should fail with 500
        $res = $this->postJson('/api/payrolls', [
            'employee_id' => $this->employee->id,
            'month'       => '2026-09',
        ]);

        // Should return 500 because journal fails
        $res->assertStatus(500);
        $this->assertArrayHasKey('error_code', $res->json());
        $this->assertEquals('journal_failed', $res->json('error_code'));

        // Verify payroll status is NOT 'paid' (transaction rolled back)
        $payroll = Payroll::where('employee_id', $this->employee->id)
            ->where('period_month', '2026-09')->first();

        // Either payroll doesn't exist, or status is not 'paid'
        if ($payroll) {
            $this->assertNotEquals('paid', $payroll->status, 'Payroll status should NOT be paid');
        }

        // Restore account (in case of test cleanup issues)
        if ($accountId) {
            \DB::table('chart_of_accounts')->insert([
                'id'           => $accountId,
                'code'         => '1-1230',
                'name'         => 'PIUTANG KARYAWAN',
                'type'         => 'asset',
                'node_type'    => 'detail',
                'currency'     => 'IDR',
                'is_cash_bank' => false,
                'group_code'   => 1,
                'normal_balance' => 'debit',
                'is_active'    => true,
                'entity_id'    => null,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }
    }
}