<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Employee;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tests for POS UI defects found in real UI testing (A6 wave).
 * U1: Void button condition inverted
 * U2: Status badge shows wrong label for in_progress jobs
 * U7: Void PIN placeholder leaks default PIN
 * U8: Cetak Slip enabled before paying
 * 
 * tests dir .gitignored; git add -f required.
 */
class RepairPosUiTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected User $superAdmin;
    protected User $pegawai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $this->superAdmin = User::factory()->create([
            'role_id' => $superAdminRole->id,
            'is_active' => true,
        ]);
        // Set void PIN for super admin
        $this->superAdmin->update(['void_pin' => '7429']);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasir = User::factory()->create(['role_id' => $kasirRole->id]);

        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $this->pegawai = User::factory()->create(['role_id' => $pegawaiRole->id]);
    }

    // ==========================================
    // U1: Void button should show for completed sales
    // ==========================================

    /**
     * Test that the Void button is shown for completed sales (not for voided sales).
     * Current bug: Void button only shows when sale is already void (condition inverted).
     */
    public function test_void_button_shown_for_completed_sales_not_voided(): void
    {
        // Get POS page HTML as kasir
        $response = $this->actingAs($this->kasir)->get('/pos-transaction');
        $response->assertStatus(200);

        $html = $response->getContent();

        // The current buggy logic at line 778 is:
        // ${(s.status === 'void' || s.status === 'voided') ? 'Void' : ''}
        // This shows Void button for VOIDED sales when it should be for COMPLETED sales

        // We test the JavaScript template structure. There are two patterns:
        // 1. Void button template: showing condition for when to show Void button
        // 2. The template should check for completed status, not void status

        // Extract the void button template pattern from the response
        // Looking for the inline JS that renders the void button in the sales table

        // The correct pattern should be:
        // For completed status, the void button should be available
        // The template should have logic like: s.status === 'completed' ? 'Void' : ''

        // Check that the template DOES NOT have the buggy pattern
        // (void or voided status enabling void button)
        $this->assertStringNotContainsString(
            "(s.status === 'void' || s.status === 'voided')",
            $html,
            'U1 FAIL: Void button template incorrectly checks for void status. Should check for completed status.'
        );

        // Check that the template HAS the correct pattern for showing Void button on completed sales
        // After fix, it should check if NOT void/voided AND NOT in_progress
        $this->assertStringContainsString(
            "s.status === 'completed'",
            $html,
            'U1 FIX: Void button template should check for completed status'
        );
    }

    // ==========================================
    // U2: Status badge should show "Dikerjakan" for in_progress
    // ==========================================

    /**
     * Test that the status badge shows correct labels:
     * - "Dikerjakan" (amber) for in_progress
     * - "Selesai" (green) for completed  
     * - "Void" (rose) for void/voided
     * 
     * Current bug: Shows "Selesai" for anything not void (includes in_progress).
     */
    public function test_status_badge_shows_dikerjakan_for_in_progress(): void
    {
        $response = $this->actingAs($this->kasir)->get('/pos-transaction');
        $response->assertStatus(200);

        $html = $response->getContent();

        // Current buggy line 771: ${(s.status === 'void' || s.status === 'voided') ? 'Void' : 'Selesai'}
        // This always shows "Selesai" for non-void statuses, including in_progress

        // Check that the badge logic handles three statuses correctly
        // After fix, there should be ternary/swich for all three cases

        // The fixed code should have "Dikerjakan" for in_progress
        $this->assertStringContainsString(
            "'Dikerjakan'",
            $html,
            'U2 FAIL: Badge should show "Dikerjakan" for in_progress status. Found the word "Dikerjakan" in badge logic.'
        );

        // Check amber color class for Dikerjakan badge
        $this->assertStringContainsString(
            'bg-amber-100 text-amber-700',
            $html,
            'U2: "Dikerjakan" badge should have amber styling (bg-amber-100 text-amber-700)'
        );
    }

    // ==========================================
    // U7: Void PIN placeholder should not leak default PIN
    // ==========================================

    /**
     * Test that the void PIN input placeholder does not contain the default PIN "1234".
     * Current bug: placeholder="PIN Otorisasi (Default: 1234)" leaks a PIN.
     */
    public function test_void_pin_placeholder_does_not_leak_default_pin(): void
    {
        $response = $this->actingAs($this->kasir)->get('/pos-transaction');
        $response->assertStatus(200);

        $html = $response->getContent();

        // The placeholder should say "PIN otorisasi admin" and NOT contain "1234"
        $this->assertStringNotContainsString(
            'Default: 1234',
            $html,
            'U7 FAIL: Void PIN placeholder should not contain default PIN "1234"'
        );

        $this->assertStringContainsString(
            'PIN otorisasi admin',
            $html,
            'U7 FIX: Void PIN placeholder should be "PIN otorisasi admin"'
        );
    }

    // ==========================================
    // U8: Cetak Slip disabled before paying
    // ==========================================

    /**
     * Test that the "Cetak Slip" (print payroll slip) button is disabled
     * for employees who have not been paid this month.
     * 
     * Current bug: Print button is enabled when a draft payroll exists (but not paid).
     */
    public function test_print_slip_disabled_before_payroll_paid(): void
    {
        // Access the employee view as super admin
        $response = $this->actingAs($this->superAdmin)->get('/admin/employee');
        $response->assertStatus(200);

        $html = $response->getContent();

        // There are two UI issues for U8:
        // 1. In showPayrollModal(): if (existing) should be if (existing && existing.status === 'paid')
        // 2. In printSlip(): should not auto-pay when not paid

        // Check fix #1: payroll modal print button only enables for already_paid
        // K22: replaced `if (existing && existing.status === 'paid')` with new already_paid logic
        $this->assertStringContainsString(
            "!!data.already_paid",
            $html,
            'U8 FAIL: Payroll modal check should use !!data.already_paid'
        );
        $this->assertStringContainsString(
            "if (alreadyPaid && data.payroll_id && data.paid_at)",
            $html,
            'U8 FAIL: Payroll modal print button should only enable when alreadyPaid && data.payroll_id && data.paid_at'
        );

        // Check fix #2: printSlip should show error message for unpaid payroll and return, not auto-pay
        $this->assertStringContainsString(
            "showToast('Slip belum dibayar. Bayar gaji terlebih dahulu.')",
            $html,
            'U8 FIX: printSlip should show message and return when payroll not paid (not auto-pay)'
        );

        // Verify printSlip does NOT call doPaySalary when not paid
        // The old buggy code had else branches that called doPaySalary
        $this->assertStringNotContainsString(
            "payroll = await doPaySalary(selectedEmployee, month)",
            $html,
            'U8 FAIL: printSlip should NOT auto-pay - must require manual payment first'
        );
    }

    // ==========================================
    // U3: DP checkout should accept down payment amount
    // ==========================================

    /**
     * Test that DP checkout validates paid amount against down payment,
     * not grand total.
     * Current bug: check paid < grandTotal rejects valid DP payment.
     */
    public function test_dp_checkout_accepts_down_payment_amount(): void
    {
        $response = $this->actingAs($this->kasir)->get('/pos-transaction');
        $response->assertStatus(200);

        $html = $response->getContent();

        // The fixed code should calculate required payment based on bon status:
        // const required = bonStatus === 'dp' ? downPayment : (bonStatus === 'hutang' ? 0 : grandTotal);
        // Then validate: if (paid < required) instead of if (paid < grandTotal)

        // Check that required amount is computed from bon_status
        $this->assertStringContainsString(
            "bonStatus === 'dp' ? downPayment",
            $html,
            'U3 FAIL: Checkout should calculate required from DP amount when bon_status is dp'
        );

        $this->assertStringContainsString(
            "bonStatus === 'hutang' ? 0",
            $html,
            'U3: For hutang status, required payment should be 0'
        );

        // Check that the validation uses 'required' not 'grandTotal'
        $this->assertStringNotContainsString(
            'paid < grandTotal',
            $html,
            'U3 FAIL: Should not validate paid < grandTotal (should use required amount based on bon_status)'
        );
    }

    // ==========================================
    // U4: Form should reset after successful checkout
    // ==========================================

    /**
     * Test that after successful sale, the form is reset properly.
     * Current bug: global_discount, bon_status, down_payment, service_name/fee, notes, 
     * mode, mechanic selection carry over to next transaction.
     */
    public function test_form_resets_after_successful_checkout(): void
    {
        $response = $this->actingAs($this->kasir)->get('/pos-transaction');
        $response->assertStatus(200);

        $html = $response->getContent();

        // After successful sale, the form should reset these fields:
        // - global discount = 0, type = 'fixed'
        // - bon status = 'lunas'
        // - DP = 0
        // - service name = '', fee = 0
        // - notes = ''
        // - mode = 'purchase'
        // - mechanic selection = null
        // - customer name = ''
        // - plate number = ''
        // - motor type = ''
        // - phone = ''

        // R4: after a successful checkout a "Transaksi tersimpan" SweetAlert (with "Cetak Struk"/"Tutup")
        // is shown instead of a toast, and the cart/tab reset is silent so no toast replaces that dialog.
        $this->assertStringContainsString(
            "title: 'Transaksi tersimpan'",
            $html,
            'R4: After checkout, the "Transaksi tersimpan" dialog should be shown'
        );
        $this->assertStringContainsString(
            'showSavedSaleDialog(savedSaleId, serverInvoice)',
            $html,
            'R4: Checkout success should open the saved-sale dialog with the real invoice number'
        );
        $this->assertStringContainsString(
            'window.resetActiveTab(true)',
            $html,
            'R4: Post-checkout cart reset must be silent so it does not close the saved dialog'
        );

        // Check that discount is reset to 0
        $this->assertStringContainsString(
            'document.getElementById("cart-global-discount").value = 0',
            $html,
            'U4 FIX: Discount should be reset to 0 after checkout'
        );

        // Check that bon_status is reset to 'lunas'
        $this->assertStringContainsString(
            'document.getElementById("pos-bon-status").value = \'lunas\'',
            $html,
            'U4: Bon status should reset to "lunas" after checkout'
        );

        // Check that posMode is reset
        // R5: mode is reset through setMode('purchase') (updates posMode AND the mode UI)
        $this->assertStringContainsString(
            "setMode('purchase'); // R5",
            $html,
            'U4: Mode should reset to "purchase" after checkout'
        );
    }

    // ==========================================
    // U5: Percentage discount clamped to 0..100 in UI
    // ==========================================

    /**
     * Test that percentage discount input is clamped to 0-100 range in the UI,
     * and checkout is blocked when total <= 0.
     * Current bug: Input accepts >100 but clamping only happens in calculation,
     * leading to total=0 and failed save.
     */
    public function test_percentage_discount_clamped_in_input(): void
    {
        $response = $this->actingAs($this->kasir)->get('/pos-transaction');
        $response->assertStatus(200);

        $html = $response->getContent();

        // The fixed code should have clampGlobalDiscount function that clamps
        // percentage to 0-100 and fixed to 0-subtotal in the input field itself.
        // oninput should call clampGlobalDiscount(this) BEFORE updateTotals()

        // Check that the discount input calls clampGlobalDiscount
        $this->assertStringContainsString(
            'clampGlobalDiscount(this)',
            $html,
            'U5 FAIL: Discount input should call clampGlobalDiscount oninput'
        );

        // Check that the function exists and clamps percentage to 0..100
        $this->assertStringContainsString(
            'Math.max(0, Math.min(100, val))',
            $html,
            'U5: Percentage discount should be clamped to 0-100 with Math.max(0, Math.min(100, val))'
        );

        // Check that checkout is blocked when grandTotal <= 0
        $this->assertStringContainsString(
            'grandTotal <= 0',
            $html,
            'U5: Checkout should be blocked when grandTotal <= 0'
        );
    }

    // ==========================================
    // U6: Receipt shows typed customer name
    // ==========================================

    /**
     * Test that the receipt displays the typed customer name,
     * not the hardcoded "Umum (Eceran)".
     * Current bug: updateReceiptCustomerDisplay() sets customer to tier label.
     */
    public function test_receipt_shows_typed_customer_name(): void
    {
        $response = $this->actingAs($this->kasir)->get('/pos-transaction');
        $response->assertStatus(200);

        $html = $response->getContent();

        // The fix: updateReceiptCustomerDisplay() should read customer name
        // from #pos-customer-name input before falling back to TIER_LABEL

        // Check that the function reads from customer name input first
        $this->assertStringContainsString(
            "pos-customer-name",
            $html,
            'U6: Receipt customer display should read from #pos-customer-name input'
        );

        // Check that customerNameInput is read before TIER_LABEL fallback
        // The fixed code should have:
        // const customerNameInput = document.getElementById('pos-customer-name')?.value?.trim();
        // el.innerText = customerNameInput || TIER_LABEL[activeTier] || TIER_LABEL[TAB_TIER.umum];
        $this->assertStringContainsString(
            'customerNameInput',
            $html,
            'U6 FIX: Function should read customer name from input before falling back to TIER_LABEL'
        );

        // The old buggy code had TIER_LABEL as the primary (only) value:
        // el.innerText = TIER_LABEL[activeTier] || TIER_LABEL[TAB_TIER.umum];
        // This has been replaced with customerNameInput || TIER_LABEL...

        // Also check the printReceipt function uses rec-customer (which is now set correctly)
        $this->assertStringContainsString(
            "getElementById('rec-customer')",
            $html,
            'U6: Receipt print function should use rec-customer element'
        );
    }
}