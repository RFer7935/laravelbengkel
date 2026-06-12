<?php

namespace Database\Seeders;

use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        $suppliers = [
            [
                'name' => 'PT Astra Otoparts',
                'contact_person' => 'Hendro',
                'phone' => '021-12345678',
                'address' => 'Jl. Raya Bekasi Km 12, Jakarta Timur',
            ],
            [
                'name' => 'Sinar Jaya Motor',
                'contact_person' => 'Agus',
                'phone' => '0812-3456-7890',
                'address' => 'Jl. Merdeka No. 45, Bandung',
            ],
            [
                'name' => 'Yamaha Genuine Parts',
                'contact_person' => 'Rina',
                'phone' => '0274-11223344',
                'address' => 'Jl. Ring Road Utara, Yogyakarta',
            ],
        ];

        foreach ($suppliers as $s) {
            Supplier::updateOrCreate(['name' => $s['name']], $s);
        }
    }
}
