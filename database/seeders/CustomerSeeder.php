<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $customers = [
            [
                'name'          => 'Budi Santoso',
                'phone'         => '0812998877',
                'address'       => 'Jl. Merdeka No. 10',
                'business_type' => 'retail',
                'price_tier'    => 1,
            ],
            [
                'name'          => 'Doni Nugroho',
                'phone'         => '0857112233',
                'address'       => 'Jl. Pemuda No. 4',
                'business_type' => 'retail',
                'price_tier'    => 1,
            ],
            [
                'name'          => 'CV Motor Mandiri',
                'phone'         => '021776655',
                'address'       => 'Kawasan Industri BSD Blok D',
                'business_type' => 'dealer',
                'price_tier'    => 4,
            ],
            [
                'name'          => 'Sinar Abadi Motor',
                'phone'         => '0811224455',
                'address'       => 'Jl. Raya Serpong Ruko 3B',
                'business_type' => 'bengkel',
                'price_tier'    => 2,
            ],
            [
                'name'          => 'PT Sentosa Jaya',
                'phone'         => '0818223344',
                'address'       => 'Gd. Sentosa Lt. 4, Karawaci',
                'business_type' => 'langganan',
                'price_tier'    => 3,
            ],
        ];

        foreach ($customers as $cust) {
            Customer::updateOrCreate(
                ['phone' => $cust['phone']],
                $cust
            );
        }
    }
}
