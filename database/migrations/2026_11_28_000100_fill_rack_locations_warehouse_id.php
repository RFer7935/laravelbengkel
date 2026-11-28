<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // K42: rak live hanya punya entity_id; isi warehouse_id (gudang ber-id terkecil pada entitas itu).
        DB::table('rack_locations')->whereNull('warehouse_id')->whereNotNull('entity_id')->orderBy('id')
            ->get(['id', 'entity_id'])->each(function ($r) {
                $wid = DB::table('warehouses')->where('entity_id', $r->entity_id)->orderBy('id')->value('id');
                if ($wid) {
                    DB::table('rack_locations')->where('id', $r->id)->update(['warehouse_id' => $wid]);
                }
            });

        // Ulangi backfill product_racks (idempoten) untuk rak yang kini punya gudang.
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
    }
};
