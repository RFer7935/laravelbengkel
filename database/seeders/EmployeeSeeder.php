<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Seeder;

class EmployeeSeeder extends Seeder
{
    /**
     * Seed the application's employees.
     */
    public function run(): void
    {
        // Cari user yang akan ditautkan ke employee (jika ada)
        $adminUser = User::where('username', 'admin_bengkel')->first();
        $kasirUser = User::where('username', 'kasir_bengkel')->first();
        $pegawaiUser = User::where('username', 'pegawai_bengkel')->first();

        // Daftar pegawai dengan data yang stabil (key: name)
        $employees = [
            [
                'name' => 'Pak Suparno',
                'position' => 'Kepala Mekanik',
                'base_salary' => 5000000,
                'commission_percent' => 5.00,
                'is_active' => true,
                'user_id' => null,
            ],
            [
                'name' => 'Ujang Wases',
                'position' => 'Montir',
                'base_salary' => 3500000,
                'commission_percent' => 10.00,
                'is_active' => true,
                'user_id' => null,
            ],
            [
                'name' => 'Sari Lintas',
                'position' => 'Montir',
                'base_salary' => 3200000,
                'commission_percent' => 12.00,
                'is_active' => true,
                'user_id' => null,
            ],
            // Budi Santoso = admin_bengkel (user yang sama, dihubungkan untuk konsistensi data)
            [
                'name' => 'Budi Santoso',
                'position' => 'Admin/Kasir',
                'base_salary' => 4000000,
                'commission_percent' => 3.00,
                'is_active' => true,
                'user_id' => $adminUser ? $adminUser->id : null,
            ],
            // Rian Hidayat = kasir_bengkel (user yang sama, dihubungkan untuk konsistensi data)
            [
                'name' => 'Rian Hidayat',
                'position' => 'Kasir Bengkel',
                'base_salary' => 3800000,
                'commission_percent' => 2.50,
                'is_active' => true,
                'user_id' => $kasirUser ? $kasirUser->id : null,
            ],
            // Pegawai yang terhubung ke user pegawai_bengkel untuk testing "riwayat pekerjaan saya"
            // updateOrCreate akan menemukan & memperbarui baris 'Pegawai Bengkel' yang sudah ada
            [
                'name' => 'Pegawai Bengkel',
                'position' => 'Montir',
                'base_salary' => 4500000,
                'commission_percent' => 4.00,
                'is_active' => true,
                'user_id' => $pegawaiUser ? $pegawaiUser->id : null,
            ],
        ];

        foreach ($employees as $employee) {
            Employee::updateOrCreate(
                ['name' => $employee['name']],
                [
                    'position' => $employee['position'],
                    'base_salary' => $employee['base_salary'],
                    'commission_percent' => $employee['commission_percent'],
                    'is_active' => $employee['is_active'],
                    'user_id' => $employee['user_id'],
                ]
            );
        }
    }
}