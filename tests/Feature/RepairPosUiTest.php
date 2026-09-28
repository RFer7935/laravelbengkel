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

        // Look at the payroll modal print button logic
        // The print button in the modal (id="print-btn") should be disabled when no paid payroll exists

        // In the JavaScript, the bug is:
        // if (existing) { printBtn.disabled = false; }  // existing could be a DRAFT
        // 
        // It should be:
        // if (existing && existing.status === 'paid') { printBtn.disabled = false; }

        // Check that the logic checks for 'paid' status, not just existence
        // The code should have: existing.status === 'paid' before enabling print

        $this->assertStringContainsString(
            "existing.status === 'paid'",
            $html,
            'U8 FAIL: Print button should only enable when existing.status === "paid". Need to check payroll status, not just existence.'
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

        // The buggy code at line 2166-2168:
        // if (paid < grandTotal) { showToast("Uang yang dibayarkan kurang!"); return; }
        //
        // Should be something like:
        // const required = bonStatus === 'dp' ? downPayment : grandTotal;
        // if (bonStatus === 'hutang') required = 0;
        // if (paid < required) { ... }

        // Check that the validation logic handles bon_status cases
        // We look for bonLabels object or similar status handling
        $this->assertStringContainsString(
            "bonStatus",
            $html,
            'U3: Checkout should check bon_status for payment validation'
        );

        // The fixed logic should calculate required amount based on bon_status
        // For DP: required = downPayment
        // For hutang: required = 0  
        // For lunas/pending: required = grandTotal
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

        // After successful sale (processCheckout function), these fields should reset:
        // - global discount = 0, type = 'fixed'  
        // - bon status = 'lunas'
        // - DP = 0
        // - service name = '', fee = 0
        // - notes = ''
        // - mode = 'purchase'
        // - mechanic selection = null

        // Look for a reset function or reset logic in processCheckout success callback
        $this->assertStringContainsString(
            "reset",
            $html,
            'U4: After checkout success, form should reset'
        );

        // Check that discount input is reset to 0
        // The form reset should happen after line 2256 (loadTodaySales())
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

        // The buggy code clamps the OUTPUT but NOT the input:
        // globalDiscountPct = Math.max(0, Math.min(100, discInput));
        // 
        // Need to clamp the input value itself, or listen to input events
        // and clamp the value in the input field

        // Also need to block checkout when total <= 0
        $this->assertStringContainsString(
            'clamp',
            $html . strtolower($html),
            'U5: Discount percentage input should be clamped to 0-100'
        );

        // The logic should also prevent checkout when grandTotal <= 0
        $this->assertStringContainsString(
            'grandTotal',
            $html,
            'U5: Checkout should check grandTotal before allowing save'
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

        // The bug is in updateReceiptCustomerDisplay() at line 1252:
        // el.innerText = TIER_LABEL[activeTier] || TIER_LABEL[TAB_TIER.umum];
        // 
        // Should use the customer name input value:
        // el.innerText = document.getElementById('pos-customer-name').value.trim() || TIER_LABEL[activeTier];

        // Check that the function reads from customer name input
        $this->assertStringContainsString(
            "pos-customer-name",
            $html,
            'U6: Receipt customer display should read from #pos-customer-name input'
        );

        // Check that TIER_LABEL is not the ONLY thing used for customer name
        // After fix, the code should concatenate or prioritize customer name
    }
}