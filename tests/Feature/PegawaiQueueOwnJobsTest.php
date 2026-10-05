<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PegawaiQueueOwnJobsTest extends TestCase
{
    use RefreshDatabase;

    protected User $pegawaiUser;
    protected Employee $myEmployee;
    protected Employee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $this->pegawaiUser = User::factory()->create(['role_id' => $pegawaiRole->id]);

        $this->myEmployee = Employee::create([
            'name' => 'My Mechanic',
            'position' => 'Mechanic',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
            'user_id' => $this->pegawaiUser->id,
        ]);

        $this->otherEmployee = Employee::create([
            'name' => 'Other Mechanic',
            'position' => 'Mechanic',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);
    }

    public function test_pegawai_sees_own_in_progress_sales_only(): void
    {
        $mySale = Sale::create([
            'invoice_number' => 'INV-MY-001',
            'customer_id' => null,
            'subtotal' => 300000,
            'grand_total' => 300000,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'payment_method' => 'cash',
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'pending',
            'mode' => Sale::MODE_INSTALL,
            'cashier_id' => $this->pegawaiUser->id,
            'mechanic_id' => $this->myEmployee->id,
            'created_at' => now(),
        ]);

        $otherSale = Sale::create([
            'invoice_number' => 'INV-OTHER-001',
            'customer_id' => null,
            'subtotal' => 500000,
            'grand_total' => 500000,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'payment_method' => 'cash',
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'pending',
            'mode' => Sale::MODE_INSTALL,
            'cashier_id' => $this->pegawaiUser->id,
            'mechanic_id' => $this->otherEmployee->id,
            'created_at' => now(),
        ]);

        $response = $this->actingAs($this->pegawaiUser)
            ->getJson('/api/sales?status=in_progress');

        $response->assertStatus(200);

        $salesArray = is_array($response->json()) ? $response->json() : ($response->json('data') ?? []);

        $this->assertCount(1, $salesArray, 'Pegawai should see only their own in_progress jobs');

        $this->assertEquals($mySale->id, $salesArray[0]['id'], 'Should see the job assigned to their own employee record');
        $this->assertNotEquals($otherSale->id, $salesArray[0]['id'], 'Must NOT see another mechanic job');
    }

    public function test_pegawai_sees_empty_list_when_no_jobs_assigned(): void
    {
        $response = $this->actingAs($this->pegawaiUser)
            ->getJson('/api/sales?status=in_progress');

        $response->assertStatus(200);

        $salesArray = is_array($response->json()) ? $response->json() : ($response->json('data') ?? []);

        $this->assertCount(0, $salesArray, 'Pegawai with no assigned jobs should get empty list (not 403)');
    }
}
