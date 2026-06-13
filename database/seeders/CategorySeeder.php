<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Oli Mesin', 'description' => 'Pelumas mesin motor 2-tak & 4-tak'],
            ['name' => 'Ban & Velg', 'description' => 'Ban luar, ban dalam, dan velg'],
            ['name' => 'Kampas Rem', 'description' => 'Kampas rem depan & belakang'],
            ['name' => 'Transmisi & Rantai', 'description' => 'Rantai, gear, dan komponen transmisi'],
            ['name' => 'Kelistrikan', 'description' => 'Aki, busi, kabel, dan komponen elektrik'],
            ['name' => 'Suku Cadang', 'description' => 'Filter udara, filter oli, dan suku cadang lainnya'],
        ];

        foreach ($categories as $cat) {
            Category::updateOrCreate(['name' => $cat['name']], $cat);
        }
    }
}
