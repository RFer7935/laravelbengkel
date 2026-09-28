<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            EntitySeeder::class,
            // M2-A: Reference/Lookup Tables
            CategorySeeder::class,
            BrandSeeder::class,
            MotorcycleTypeSeeder::class,
            RackLocationSeeder::class,
            SupplierSeeder::class,
            UnitSeeder::class,
            // M2-B: Products
            ProductSeeder::class,
            // M4: Customer Management
            CustomerSeeder::class,
            // M10: Accounting
            AccountingSeeder::class,
            // Revisi #12: standarisasi COA sesuai PDF resmi (menonaktifkan 21 akun lama di atas)
            ChartOfAccountsPdfSeeder::class,
        ]);

        $superAdmin = Role::where('name', 'super_admin')->first();
        $kasir = Role::where('name', 'kasir')->first();
        $gudang = Role::where('name', 'gudang')->first();
        $pegawai = Role::where('name', 'pegawai')->first();

        // C10: super_admin void PIN for demo generator (hashed '1234')
        User::updateOrCreate(
            ['username' => 'admin_bengkel'],
            [
                'name' => 'Budi Santoso',
                'email' => 'admin@bengkelpro.local',
                'password' => Hash::make('password123'),
                'role_id' => $superAdmin->id,
                'is_active' => true,
                'void_pin' => Hash::make('1234'),
            ]
        );

        User::updateOrCreate(
            ['username' => 'kasir_bengkel'],
            [
                'name' => 'Rian Hidayat',
                'email' => 'kasir@bengkelpro.local',
                'password' => Hash::make('password123'),
                'role_id' => $kasir->id,
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['username' => 'gudang_bengkel'],
            [
                'name' => 'Slamet Riadi',
                'email' => 'gudang@bengkelpro.local',
                'password' => Hash::make('password123'),
                'role_id' => $gudang->id,
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['username' => 'pegawai_bengkel'],
            [
                'name' => 'Pegawai Bengkel',
                'email' => 'pegawai@bengkelpro.local',
                'password' => Hash::make('password123'),
                'role_id' => $pegawai->id,
                'is_active' => true,
            ]
        );

        // Employee seeder perlu dijalankan setelah user dibuat (butuh mencari user by username)
        $this->call([
            EmployeeSeeder::class,
        ]);
    }
}
