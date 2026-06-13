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
        ]);

        $superAdmin = Role::where('name', 'super_admin')->first();
        $kasir = Role::where('name', 'kasir')->first();
        $gudang = Role::where('name', 'gudang')->first();
        $montir = Role::where('name', 'montir')->first();

        User::updateOrCreate(
            ['username' => 'admin_bengkel'],
            [
                'name' => 'Budi Santoso',
                'email' => 'admin@bengkelpro.local',
                'password' => Hash::make('password123'),
                'role_id' => $superAdmin->id,
                'is_active' => true,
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
            ['username' => 'montir_bengkel'],
            [
                'name' => 'Andi Pratama',
                'email' => 'montir@bengkelpro.local',
                'password' => Hash::make('password123'),
                'role_id' => $montir->id,
                'is_active' => true,
            ]
        );

        $this->call([
            StockBatchSeeder::class,
        ]);
    }
}
