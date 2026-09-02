<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Backfill: 1:1 dari entities yang ada -> warehouses.
     * - Untuk setiap entity (urut id), buat 1 gudang dengan code WH-01/WH-02/... urut id.
     * - Isi warehouse_id di kelima tabel stok dari peta entity_id -> warehouse_id.
     *
     * Idempotent: aman dijalankan berulang (gunakan firstOrCreate / skip existing).
     */
    public function up(): void
    {
        // Build entity_id -> warehouse_id mapping (idempotent)
        $entityToWarehouse = [];

        if (Schema::hasTable('warehouses')) {
            // Re-build mapping from warehouses that already exist (linked to their entity_id)
            $existing = DB::table('warehouses')
                ->whereNotNull('entity_id')
                ->pluck('id', 'entity_id');

            $existing->each(function ($whId, $entityId) use (&$entityToWarehouse) {
                $entityToWarehouse[$entityId] = $whId;
            });
        }

        if (Schema::hasTable('entities')) {
            $entities = DB::table('entities')->orderBy('id')->get();

            $seq = 1;
            foreach ($entities as $entity) {
                $entityId = $entity->id;

                if (!isset($entityToWarehouse[$entityId])) {
                    // Generate code WH-01, WH-02 ... (ensure uniqueness vs existing codes)
                    $code = $this->nextCode($seq);
                    $seq++;

                    $whId = DB::table('warehouses')->insertGetId([
                        'entity_id'  => $entityId,
                        'name'       => $entity->name,
                        'code'       => $code,
                        'address'    => null,
                        'is_active'  => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $entityToWarehouse[$entityId] = $whId;
                } else {
                    $seq++;
                }
            }
        }

        // Apply warehouse_id to all stock tables that still have entity_id but NULL warehouse_id
        $stockTables = [
            'stock_batches',
            'goods_receivings',
            'stock_opnames',
            'physical_stock_logs',
            'rack_locations',
        ];

        foreach ($stockTables as $table) {
            if (!Schema::hasColumn($table, 'warehouse_id')) {
                continue;
            }

            foreach ($entityToWarehouse as $entityId => $warehouseId) {
                // Only fill rows where warehouse_id is still NULL and entity_id matches
                DB::table($table)
                    ->where('entity_id', $entityId)
                    ->whereNull('warehouse_id')
                    ->update(['warehouse_id' => $warehouseId]);
            }
        }
    }

    public function down(): void
    {
        // Reset warehouse_id back to NULL on stock tables (we cannot reverse the mapping reliably,
        // and entity_id is preserved as the original source of truth).
        $stockTables = [
            'stock_batches',
            'goods_receivings',
            'stock_opnames',
            'physical_stock_logs',
            'rack_locations',
        ];

        foreach ($stockTables as $table) {
            if (Schema::hasColumn($table, 'warehouse_id')) {
                DB::table($table)->whereNotNull('warehouse_id')->update(['warehouse_id' => null]);
            }
        }

        // Remove backfilled warehouses (those created by this migration: linked to entities).
        if (Schema::hasTable('warehouses')) {
            DB::table('warehouses')->whereNotNull('entity_id')->delete();
        }
    }

    /**
     * Generate the next sequential WH-NN code avoiding collisions with existing codes.
     */
    private function nextCode(int $startAt): string
    {
        $seq = $startAt;
        do {
            $code = 'WH-' . sprintf('%02d', $seq);
            $exists = DB::table('warehouses')->where('code', $code)->exists();
            $seq++;
        } while ($exists);

        return $code;
    }
};