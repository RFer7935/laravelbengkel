<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */


    
    public function run(): void
    {
        Role::updateOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);
        Role::updateOrCreate(['name' => 'kasir'], ['label' => 'Kasir / Frontdesk']);
        Role::updateOrCreate(['name' => 'gudang'], ['label' => 'Staf Gudang']);
        Role::updateOrCreate(['name' => 'pegawai'], ['label' => 'Pegawai']);
    }
}
