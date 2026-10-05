<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Test the UPGRADE path for missing permissions.
 *
 * On a live database, the four permissions (module_produk, module_pajak_baca,
 * module_antrean, module_stok_pegawai) may be absent because they were only
 * ever created by PermissionSeeder (runs on migrate:fresh --seed, i.e. tests
 * and brand-new installs). The old migration 2026_09_29 only looked them up
 * with Permission::where(...)->first() → got null → did nothing.
 *
 * This test simulates the upgrade: delete the 4 permissions to recreate the
 * live gap, then run the new migration and verify it creates them additively
 * without wiping existing role_permission rows.
 */
class PermissionUpgradePathTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /**
     * Simulate the upgrade gap and verify the migration fixes it additively.
     */
    public function test_upgrade_creates_missing_permissions_and_assigns_them(): void
    {
        $kasirRole  = Role::where('name', 'kasir')->first();
        $gudangRole = Role::where('name', 'gudang')->first();
        $pegawaiRole = Role::where('name', 'pegawai')->first();

        // --- Simulate upgrade scenario: owner has custom permissions assigned
        // --- that must survive the migration (must NOT be wiped by sync()).
        $customPerm = Permission::create([
            'name' => 'custom_owner_permission',
            'label' => 'Custom Owner Permission',
            'group' => 'Custom',
        ]);
        $kasirRole->permissions()->attach($customPerm->id);

        // --- Recreate the live gap: delete the 4 target permissions.
        // --- This also removes any role_permission pivot rows for them
        // --- (cascade on delete).
        $targetNames = ['module_produk', 'module_pajak_baca', 'module_antrean', 'module_stok_pegawai'];
        foreach ($targetNames as $name) {
            Permission::where('name', $name)->delete();
        }

        // Confirm they are gone
        foreach ($targetNames as $name) {
            $this->assertNull(Permission::where('name', $name)->first(),
                "Permission $name should be absent to simulate upgrade gap");
        }

        // --- Now run the new migration (item 3's file).
        $migrationFile = database_path('migrations/2026_10_05_000000_create_missing_module_permissions.php');
        $this->assertFileExists($migrationFile, 'The new migration file must exist (item 3)');

        /** @var \Database\Migrations\Migration $migration */
        $migration = require $migrationFile;
        $migration->up();

        // --- (a) All four permissions now exist with correct name/label/group
        $moduleProduk = Permission::where('name', 'module_produk')->first();
        $this->assertNotNull($moduleProduk, 'module_produk should exist after migration');
        $this->assertEquals('Produk', $moduleProduk->label);
        $this->assertEquals('Operasional', $moduleProduk->group);

        $modulePajakBaca = Permission::where('name', 'module_pajak_baca')->first();
        $this->assertNotNull($modulePajakBaca, 'module_pajak_baca should exist after migration');
        $this->assertEquals('Pembacaan Pajak/PPN', $modulePajakBaca->label);
        $this->assertEquals('Sistem', $modulePajakBaca->group);

        $moduleAntrean = Permission::where('name', 'module_antrean')->first();
        $this->assertNotNull($moduleAntrean, 'module_antrean should exist after migration');
        $this->assertEquals('Antrean Servis', $moduleAntrean->label);
        $this->assertEquals('Operasional', $moduleAntrean->group);

        $moduleStokPegawai = Permission::where('name', 'module_stok_pegawai')->first();
        $this->assertNotNull($moduleStokPegawai, 'module_stok_pegawai should exist after migration');
        $this->assertEquals('Cek Stok Pegawai', $moduleStokPegawai->label);
        $this->assertEquals('Operasional', $moduleStokPegawai->group);

        // --- (b) Cashier has module_produk and module_pajak_baca
        $kasirRole->refresh();
        $this->assertTrue(
            $kasirRole->permissions()->where('name', 'module_produk')->exists(),
            'Cashier should have module_produk'
        );
        $this->assertTrue(
            $kasirRole->permissions()->where('name', 'module_pajak_baca')->exists(),
            'Cashier should have module_pajak_baca'
        );

        // --- (c) Employee has module_antrean, module_stok_pegawai, module_pajak_baca
        $pegawaiRole->refresh();
        $this->assertTrue(
            $pegawaiRole->permissions()->where('name', 'module_antrean')->exists(),
            'Employee should have module_antrean'
        );
        $this->assertTrue(
            $pegawaiRole->permissions()->where('name', 'module_stok_pegawai')->exists(),
            'Employee should have module_stok_pegawai'
        );
        $this->assertTrue(
            $pegawaiRole->permissions()->where('name', 'module_pajak_baca')->exists(),
            'Employee should have module_pajak_baca'
        );

        // --- (d) Owner's previously assigned permission still assigned (nothing wiped)
        $kasirRole->refresh();
        $this->assertTrue(
            $kasirRole->permissions()->where('name', 'custom_owner_permission')->exists(),
            'Owner-configured permission custom_owner_permission must survive migration — no sync() wipe'
        );

        // --- Warehouse also gets module_produk + module_pajak_baca
        $gudangRole->refresh();
        $this->assertTrue(
            $gudangRole->permissions()->where('name', 'module_produk')->exists(),
            'Warehouse should have module_produk'
        );
        $this->assertTrue(
            $gudangRole->permissions()->where('name', 'module_pajak_baca')->exists(),
            'Warehouse should have module_pajak_baca'
        );
    }
}
