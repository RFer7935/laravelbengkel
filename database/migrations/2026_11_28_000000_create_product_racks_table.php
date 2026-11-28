<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('product_racks')) {
            Schema::create('product_racks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->foreignId('rack_location_id')->nullable()->constrained('rack_locations')->nullOnDelete();
                $table->timestamps();
                $table->unique(['product_id', 'warehouse_id']);
            });
        }

        // K36: rak lama (satu per produk) disalin ke gudang pemilik raknya; kolom lama tidak diubah.
        DB::table('products')
            ->join('rack_locations', 'rack_locations.id', '=', 'products.rack_location_id')
            ->whereNotNull('rack_locations.warehouse_id')
            ->select('products.id as pid', 'rack_locations.id as rid', 'rack_locations.warehouse_id as wid')
            ->orderBy('products.id')
            ->chunk(1000, function ($rows) {
                DB::table('product_racks')->insertOrIgnore($rows->map(fn ($r) => [
                    'product_id' => $r->pid, 'warehouse_id' => $r->wid, 'rack_location_id' => $r->rid,
                    'created_at' => now(), 'updated_at' => now(),
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_racks');
    }
};
