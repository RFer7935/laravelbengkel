<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Kode + deskripsi persis dari RackLocationSeeder; rak klien bernama sama tak ikut terhapus.
    private const DEMO = [
        'Rak A-1' => 'Rak Depan Display Oli Mesin & Cairan Pelumas',
        'Rak A-2' => 'Rak Tengah Kampas Rem, Belt & Suku Cadang Mesin',
        'Rak B-1' => 'Rak Belakang Ban Tubeless & Velg Racing',
        'Rak C-1' => 'Rak Aksesoris, Lampu LED & Peralatan Kelistrikan',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('rack_locations')) {
            return;
        }
        foreach (self::DEMO as $code => $desc) {
            $id = DB::table('rack_locations')->where('code', $code)->where('description', $desc)->value('id');
            if (!$id) {
                continue;
            }
            $used = DB::table('products')->where('rack_location_id', $id)->exists()
                || (Schema::hasTable('product_racks') && DB::table('product_racks')->where('rack_location_id', $id)->exists())
                || (Schema::hasTable('physical_stock_logs') && DB::table('physical_stock_logs')->where('rack_id', $id)->exists());
            if (!$used) {
                DB::table('rack_locations')->where('id', $id)->delete();
            }
        }
    }

    public function down(): void
    {
    }
};
