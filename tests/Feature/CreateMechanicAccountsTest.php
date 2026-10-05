<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateMechanicAccountsTest extends TestCase
{
    use RefreshDatabase;

    public const TEST_PASSWORD = 'secret1234';

    protected Role $pegawaiRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->pegawaiRole = Role::where('name', 'pegawai')->first();
    }

    private function createMechanic(string $name, string $position): Employee
    {
        return Employee::create([
            'name' => $name,
            'position' => $position,
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
            'user_id' => null,
        ]);
    }

    public function test_dry_run_creates_nothing(): void
    {
        $this->createMechanic('Pak Suparno', 'mekanik');
        $this->createMechanic('Ujang Wases', 'montir');
        $this->createMechanic('Sari Lintas', 'mekanik');
        Employee::create([
            'name' => 'Pak Kasir',
            'position' => 'kasir',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
            'user_id' => null,
        ]);

        $this->artisan('employees:create-mechanic-accounts --password=' . self::TEST_PASSWORD . ' --dry-run')
            ->assertExitCode(0);

        $this->assertEquals(0, User::count(), 'Dry-run must not create any users');
        $mechanicCount = Employee::whereNull('user_id')
            ->whereIn('position', ['mekanik', 'montir'])
            ->count();
        $this->assertEquals(3, $mechanicCount, 'Dry-run must not link any user_id');
    }

    public function test_real_run_creates_three_pegawai_users_with_expected_usernames_and_links_employee(): void
    {
        $suparno = $this->createMechanic('Pak Suparno', 'mekanik');
        $ujang = $this->createMechanic('Ujang Wases', 'montir');
        $sari = $this->createMechanic('Sari Lintas', 'mekanik');

        $cashier = Employee::create([
            'name' => 'Pak Kasir',
            'position' => 'kasir',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
            'user_id' => null,
        ]);

        $this->artisan('employees:create-mechanic-accounts', ['--password' => self::TEST_PASSWORD])
            ->assertExitCode(0);

        $this->assertEquals(3, User::where('role_id', $this->pegawaiRole->id)->count(),
            'Must create exactly three pegawai users');

        $suparnoUser = User::where('username', 'suparno_bengkel')->first();
        $ujangUser = User::where('username', 'ujang_bengkel')->first();
        $sariUser = User::where('username', 'sari_bengkel')->first();

        $this->assertNotNull($suparnoUser, 'suparno_bengkel must exist');
        $this->assertNotNull($ujangUser, 'ujang_bengkel must exist');
        $this->assertNotNull($sariUser, 'sari_bengkel must exist');

        $this->assertEquals($suparnoUser->id, $suparno->fresh()->user_id);
        $this->assertEquals($ujangUser->id, $ujang->fresh()->user_id);
        $this->assertEquals($sariUser->id, $sari->fresh()->user_id);

        $this->assertNull($cashier->fresh()->user_id, 'Cashier employee must not get an account');

        foreach ([$suparnoUser, $ujangUser, $sariUser] as $user) {
            $this->assertTrue(
                Hash::check(self::TEST_PASSWORD, $user->password),
                'Password must be hashed (bcrypt) and verify for the given password'
            );
            $this->assertTrue((bool) $user->is_active, 'Account must be active');
            $this->assertEquals($this->pegawaiRole->id, $user->role_id);
            $this->assertEquals($user->name, $user->employee->name,
                'User name must match employee name');
        }
    }

    public function test_second_run_creates_nothing(): void
    {
        $this->createMechanic('Pak Suparno', 'mekanik');
        $this->createMechanic('Ujang Wases', 'montir');
        $this->createMechanic('Sari Lintas', 'mekanik');

        $this->artisan('employees:create-mechanic-accounts', ['--password' => self::TEST_PASSWORD])
            ->assertExitCode(0);

        $countAfterFirst = User::count();
        $this->assertEquals(3, $countAfterFirst);

        $this->artisan('employees:create-mechanic-accounts', ['--password' => self::TEST_PASSWORD])
            ->expectsOutputToContain('0 dibuat')
            ->assertExitCode(0);

        $this->assertEquals($countAfterFirst, User::count(),
            'Second run must create zero additional users');
    }

    public function test_running_without_password_fails(): void
    {
        $this->createMechanic('Pak Suparno', 'mekanik');

        $this->artisan('employees:create-mechanic-accounts')
            ->assertExitCode(1);

        $this->assertEquals(0, User::count(), 'No users must be created when --password is missing');
    }

    public function test_pegawai_sees_only_own_in_progress_sale(): void
    {
        $suparno = $this->createMechanic('Pak Suparno', 'mekanik');

        $this->artisan('employees:create-mechanic-accounts', ['--password' => self::TEST_PASSWORD])
            ->assertExitCode(0);

        $suparnoUser = User::where('username', 'suparno_bengkel')->first();
        $this->actingAs($suparnoUser);

        $mySale = Sale::create([
            'invoice_number' => 'INV-MY-001',
            'customer_id' => null,
            'customer_name' => 'Umum',
            'subtotal' => 500000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => 500000,
            'payment_method' => 'cash',
            'cash_received' => 500000,
            'change_amount' => 0,
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'lunas',
            'mode' => Sale::MODE_INSTALL,
            'cashier_id' => $suparnoUser->id,
            'mechanic_id' => $suparno->id,
            'tax_mode' => 'exclude',
            'tax_rate' => 0,
        ]);

        $otherEmployee = Employee::create([
            'name' => 'Ujang Wases',
            'position' => 'montir',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
            'user_id' => null,
        ]);

        $otherUser = User::create([
            'role_id' => $this->pegawaiRole->id,
            'name' => 'Ujang Wases',
            'username' => 'ujang_bengkel',
            'email' => 'ujang@bengkel.test',
            'password' => Hash::make(self::TEST_PASSWORD),
            'is_active' => true,
        ]);

        Sale::create([
            'invoice_number' => 'INV-OTHER-001',
            'customer_id' => null,
            'customer_name' => 'Umum',
            'subtotal' => 300000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => 300000,
            'payment_method' => 'cash',
            'cash_received' => 300000,
            'change_amount' => 0,
            'status' => Sale::STATUS_IN_PROGRESS,
            'bon_status' => 'lunas',
            'mode' => Sale::MODE_INSTALL,
            'cashier_id' => $otherUser->id,
            'mechanic_id' => $otherEmployee->id,
            'tax_mode' => 'exclude',
            'tax_rate' => 0,
        ]);

        $response = $this->actingAs($suparnoUser)->getJson('/api/sales?status=in_progress');

        $response->assertStatus(200);
        $sales = is_array($response->json()) ? $response->json() : ($response->json('data') ?? []);

        $this->assertCount(1, $sales,
            'Pegawai must see only the in_progress sale assigned to their own employee');
        $this->assertEquals($mySale->id, $sales[0]['id']);
    }
}
