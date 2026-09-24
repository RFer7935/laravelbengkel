<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guards for PUT /api/sales/{sale} (SaleController::update), added for the
 * click-to-edit rollout on pos-transaction.blade.php's #sales-today-body table.
 *
 * Covers: safe header fields are editable regardless of status, payment_method
 * is locked to draft/in_progress (server-side, not just hidden in the UI), and
 * the role:super_admin,kasir middleware on this specific route.
 */
class SaleUpdateGuardTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasirUser;
    protected User $gudangUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $gudangRole = Role::where('name', 'gudang')->first();

        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);
        $this->gudangUser = User::factory()->create(['role_id' => $gudangRole->id]);
    }

    private function makeSale(string $status): Sale
    {
        return Sale::create([
            'invoice_number' => 'INV-TEST-' . uniqid(),
            'cashier_id' => $this->kasirUser->id,
            'mode' => 'purchase',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'grand_total' => 100000,
            'service_fee' => 0,
            'payment_method' => 'cash',
            'cash_received' => 100000,
            'change_amount' => 0,
            'status' => $status,
            'bon_status' => 'lunas',
        ]);
    }

    public function test_safe_header_fields_are_editable_regardless_of_status()
    {
        $sale = $this->makeSale(Sale::STATUS_COMPLETED);

        $res = $this->actingAs($this->kasirUser)->putJson("/api/sales/{$sale->id}", [
            'customer_name' => 'Budi Santoso',
        ]);

        $res->assertOk();
        $this->assertEquals('Budi Santoso', $sale->fresh()->customer_name);
    }

    public function test_safe_header_fields_editable_even_when_voided()
    {
        $sale = $this->makeSale('voided');

        $res = $this->actingAs($this->kasirUser)->putJson("/api/sales/{$sale->id}", [
            'notes' => 'Catatan tambahan',
            'plate_number' => 'B 1234 XYZ',
            'motorcycle_type' => 'Honda Beat',
        ]);

        $res->assertOk();
        $sale->refresh();
        $this->assertEquals('Catatan tambahan', $sale->notes);
        $this->assertEquals('B 1234 XYZ', $sale->plate_number);
    }

    public function test_void_reason_is_editable_per_the_final_semua_editable_decision()
    {
        // See the comment on SaleController::update(): the user's final "semua data
        // harus bisa diedit" decision explicitly includes void_reason, accepting that
        // this means the Log Transaksi Void table can no longer be trusted as an
        // immutable record of what a kasir typed at void time.
        $sale = $this->makeSale('voided');
        $sale->update(['void_reason' => 'Salah input jumlah']);

        $res = $this->actingAs($this->kasirUser)->putJson("/api/sales/{$sale->id}", [
            'void_reason' => 'Alasan diperbaiki setelah dicek ulang',
        ]);

        $res->assertOk();
        $this->assertEquals('Alasan diperbaiki setelah dicek ulang', $sale->fresh()->void_reason);
    }

    public function test_payment_method_editable_while_in_progress()
    {
        $sale = $this->makeSale(Sale::STATUS_IN_PROGRESS);

        $res = $this->actingAs($this->kasirUser)->putJson("/api/sales/{$sale->id}", [
            'payment_method' => 'qris',
        ]);

        $res->assertOk();
        $this->assertEquals('qris', $sale->fresh()->payment_method);
    }

    public function test_payment_method_blocked_when_completed()
    {
        $sale = $this->makeSale(Sale::STATUS_COMPLETED);

        $res = $this->actingAs($this->kasirUser)->putJson("/api/sales/{$sale->id}", [
            'payment_method' => 'qris',
        ]);

        $res->assertStatus(422);
        $this->assertEquals('cash', $sale->fresh()->payment_method);
    }

    public function test_payment_method_blocked_when_voided()
    {
        $sale = $this->makeSale('voided');

        $res = $this->actingAs($this->kasirUser)->putJson("/api/sales/{$sale->id}", [
            'payment_method' => 'debit',
        ]);

        $res->assertStatus(422);
        $this->assertEquals('cash', $sale->fresh()->payment_method);
    }

    public function test_role_without_access_is_rejected()
    {
        $sale = $this->makeSale(Sale::STATUS_COMPLETED);

        $res = $this->actingAs($this->gudangUser)->putJson("/api/sales/{$sale->id}", [
            'customer_name' => 'Percobaan Tanpa Akses',
        ]);

        $res->assertStatus(403);
        $this->assertNotEquals('Percobaan Tanpa Akses', $sale->fresh()->customer_name);
    }

    public function test_guest_is_rejected()
    {
        $sale = $this->makeSale(Sale::STATUS_COMPLETED);

        $res = $this->putJson("/api/sales/{$sale->id}", [
            'customer_name' => 'Tanpa Login',
        ]);

        // Auth middleware catches unauthenticated guests first (401), before
        // role middleware returns 403 for authenticated users with wrong role.
        $res->assertStatus(401);
    }
}
