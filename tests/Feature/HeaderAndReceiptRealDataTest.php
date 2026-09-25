<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

/**
 * Tests for header dates and receipt cashier showing real user data.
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

    /** @test */
    public function dashboard_headers_show_real_date_not_literal(): void
    {
        // Travel to a fixed date: Friday, 25 September 2026, 14:30 WIB
        Carbon::setTestNow(Carbon::create(2026, 9, 25, 14, 30, 0, 'Asia/Jakarta'));

        // 25 Mei 2026 and 24 Okt 2023 are the LITERAL demo dates that should NOT appear
        $failingDate = '25 Mei 2026';
        $failingDate2 = '24 Okt 2023';

        // Expected date strings
        $fullDateFormat = 'Jumat, 25 September 2026';
        $compactDateFormat = '25 Sep 2026 | 14:30 WIB';

        // === Dashboard Pegawai ===
        $pegawai = $this->getUserWithRole('pegawai');
        $this->actingAs($pegawai);
        $response = $this->get('/dashboard-pegawai');
        $response->assertStatus(200);
        $response->assertDontSee($failingDate);
        $response->assertDontSee($failingDate2);
        $response->assertSee($fullDateFormat);
        $response->assertSee($compactDateFormat);

        // === Dashboard Cashier ===
        $kasir = $this->getUserWithRole('kasir');
        $response = $this->get('/dashboard-cashier');
        $response->assertStatus(200);
        $response->assertDontSee($failingDate);
        $response->assertDontSee($failingDate2);
        $response->assertSee($fullDateFormat);
        $response->assertSee($compactDateFormat);

        // === Dashboard Warehouse ===
        $gudang = $this->getUserWithRole('gudang');
        $response = $this->get('/dashboard-warehouse');
        $response->assertStatus(200);
        $response->assertDontSee($failingDate);
        $response->assertDontSee($failingDate2);
        $response->assertSee($fullDateFormat);
        $response->assertSee($compactDateFormat);

        // === Dashboard Admin ===
        $admin = $this->getUserWithRole('super_admin');
        $response = $this->get('/dashboard-admin');
        $response->assertStatus(200);
        $response->assertDontSee($failingDate);
        $response->assertDontSee($failingDate2);
        $response->assertSee($fullDateFormat);

        Carbon::setTestNow();
    }

    /** @test */
    public function pos_transaction_receipt_shows_real_cashier_not_literal(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 25, 14, 30, 0, 'Asia/Jakarta'));

        $kasirName = 'Rian Hidayat';
        $kasir = User::factory()->create([
            'name' => $kasirName,
            'role_id' => Role::where('name', 'kasir')->first()->id,
        ]);

        $this->actingAs($kasir);
        $response = $this->get('/pos-transaction');
        $response->assertStatus(200);

        // Literal 'Budi Santoso' should NOT appear in receipt markup
        $response->assertDontSee('Budi Santoso');

        // The receipt cashier span should exist (id="rec-cashier")
        $response->assertSee('id="rec-cashier"', false); // raw HTML attribute check
        $response->assertSee('<span id="rec-cashier" class="font-bold">-</span>', false); // initial value

        // Initial date should be "-" not literal
        $response->assertDontSee('24 Okt 2023 10:45');

        Carbon::setTestNow();
    }

    /** @test */
    public function admin_employee_payslip_signature_shows_real_user(): void
    {
        Carbon::setTestNow();

        $adminName = 'Ahmad Hidayat';
        $admin = User::factory()->create([
            'name' => $adminName,
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);

        $this->actingAs($admin);
        $response = $this->get('/admin/employee');
        $response->assertStatus(200);

        // Literal 'Budi Santoso' should NOT appear in signature block
        $response->assertDontSee('Budi Santoso');

        // The signature div should contain the real admin name
        $response->assertSee($adminName);

        Carbon::setTestNow();
    }
}