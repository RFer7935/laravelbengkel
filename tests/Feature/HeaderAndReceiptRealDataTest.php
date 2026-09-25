<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Carbon\Carbon;

/**
 * Tests for header dates and receipt cashier / payslip signature showing real data.
 * tests dir .gitignored; git add -f required.
 */
class HeaderAndReceiptRealDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    protected function getUserWithRole(string $roleName): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();
        return User::factory()->create([
            'name' => 'Test ' . ucfirst($roleName),
            'role_id' => $role->id,
        ]);
    }

    public function test_dashboard_headers_show_real_date_not_literal(): void
    {
        // Travel to a fixed date: Friday, 25 September 2026, 14:30 WIB
        Carbon::setTestNow(Carbon::create(2026, 9, 25, 14, 30, 0, 'Asia/Jakarta'));

        // These LITERAL demo dates must NOT appear on any header.
        $failingDate = '25 Mei 2026';
        $failingDate2 = '24 Okt 2023';

        $fullDateFormat = 'Jumat, 25 September 2026';
        $compactDateFormat = '25 Sep 2026 | 14:30 WIB';

        // === Dashboard Pegawai (header-pegawai → compact date only) ===
        $this->actingAs($this->getUserWithRole('pegawai'));
        $response = $this->get('/dashboard-pegawai');
        $response->assertStatus(200);
        $response->assertDontSee($failingDate);
        $response->assertDontSee($failingDate2);
        $response->assertSee($compactDateFormat);

        // === Dashboard Cashier (header-cashier non-POS → full date only) ===
        $this->actingAs($this->getUserWithRole('kasir'));
        $response = $this->get('/dashboard-cashier');
        $response->assertStatus(200);
        $response->assertDontSee($failingDate);
        $response->assertDontSee($failingDate2);
        $response->assertSee($fullDateFormat);

        // === Dashboard Warehouse (header-warehouse → compact date only) ===
        $this->actingAs($this->getUserWithRole('gudang'));
        $response = $this->get('/dashboard-warehouse');
        $response->assertStatus(200);
        $response->assertDontSee($failingDate);
        $response->assertDontSee($failingDate2);
        $response->assertSee($compactDateFormat);

        // === Dashboard Admin (header-admin → full date only) ===
        $this->actingAs($this->getUserWithRole('super_admin'));
        $response = $this->get('/dashboard-admin');
        $response->assertStatus(200);
        $response->assertDontSee($failingDate);
        $response->assertDontSee($failingDate2);
        $response->assertSee($fullDateFormat);

        Carbon::setTestNow();
    }

    public function test_pos_transaction_receipt_has_no_literal_cashier_or_date(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 25, 14, 30, 0, 'Asia/Jakarta'));

        // === POS transaction receipt ===
        $kasir = User::factory()->create([
            'name' => 'Rian Hidayat',
            'role_id' => Role::where('name', 'kasir')->first()->id,
        ]);

        $this->actingAs($kasir);
        $response = $this->get('/pos-transaction');
        $response->assertStatus(200);

        // Scope the literal-cashier / literal-date checks to the receipt markup only.
        $content = $response->getContent();
        $pos = strpos($content, 'id="receipt-print-area"');
        $receiptSection = $pos !== false ? substr($content, $pos, 4000) : '';

        $this->assertNotFalse($pos, 'receipt markup section located');
        // No literal demo cashier inside the receipt markup
        $this->assertStringNotContainsString('Budi Santoso', $receiptSection, 'receipt markup must not contain literal cashier');
        // Receipt cashier element present with initial "-"
        $response->assertSee('id="rec-cashier"', false);
        $response->assertSee('<span id="rec-cashier" class="font-bold">-</span>', false);

        // No literal old date on the receipt
        $this->assertStringNotContainsString('24 Okt 2023 10:45', $receiptSection);

        Carbon::setTestNow();
    }

    public function test_admin_employee_payslip_signature_shows_real_user(): void
    {
        $admin = User::factory()->create([
            'name' => 'Ahmad Hidayat',
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);

        $this->actingAs($admin);
        $response = $this->get('/admin/employee');
        $response->assertStatus(200);

        // No literal owner name in signature block
        $response->assertDontSee('Budi Santoso');

        // Real signer name present
        $response->assertSee($admin->name);
    }
}
