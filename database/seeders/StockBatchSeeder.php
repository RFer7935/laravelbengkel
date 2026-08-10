<?php

namespace Database\Seeders;

use App\Models\Entity;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\StockBatch;
use App\Models\GoodsReceiving;
use App\Models\User;
use Illuminate\Database\Seeder;

class StockBatchSeeder extends Seeder
{
    public function run(): void
    {
        $andi = Entity::where('name', 'Andi')->first();
        $budi = Entity::where('name', 'Budi')->first();
        $ceci = Entity::where('name', 'Ceci')->first();

        // Fallback to EntitySeeder if they are not found
        if (!$andi || !$budi || !$ceci) {
            return;
        }

        $supplier = Supplier::first();
        if (!$supplier) {
            return;
        }

        $pcs = Unit::where('name', 'Pcs')->first();
        if (!$pcs) {
            return;
        }

        $user = User::first();
        if (!$user) {
            return;
        }

        // Create a dummy goods receiving to link our stock batches to
        $receiving = GoodsReceiving::firstOrCreate(
            ['receipt_number' => 'GR-INIT-001'],
            [
                'entity_id' => $budi->id,
                'supplier_id' => $supplier->id,
                'received_by' => $user->id,
                'received_date' => now()->subDays(10),
                'notes' => 'Initial inventory seeding',
            ]
        );

        // If batches already exist for this receiving, skip to avoid duplicates
        if (StockBatch::where('receiving_id', $receiving->id)->exists()) {
            return;
        }

        $products = Product::where('product_type', 'product')->get();

        foreach ($products as $product) {
            $hpp = $product->hpp ? (float) $product->hpp : 10000;

            // Batch 1 (Oldest, owned by Budi)
            StockBatch::create([
                'product_id' => $product->id,
                'entity_id' => $budi->id,
                'supplier_id' => $supplier->id,
                'receiving_id' => $receiving->id,
                'purchase_price' => $hpp,
                'quantity_received' => 10,
                'quantity_remaining' => 10,
                'unit_id' => $pcs->id,
                'received_at' => now()->subDays(10),
            ]);

            // Batch 2 (Newer, owned by Andi)
            StockBatch::create([
                'product_id' => $product->id,
                'entity_id' => $andi->id,
                'supplier_id' => $supplier->id,
                'receiving_id' => $receiving->id,
                'purchase_price' => $hpp * 1.05,
                'quantity_received' => 10,
                'quantity_remaining' => 10,
                'unit_id' => $pcs->id,
                'received_at' => now()->subDays(5),
            ]);

            // Batch 3 (Newest, owned by Ceci)
            StockBatch::create([
                'product_id' => $product->id,
                'entity_id' => $ceci->id,
                'supplier_id' => $supplier->id,
                'receiving_id' => $receiving->id,
                'purchase_price' => $hpp * 1.10,
                'quantity_received' => 10,
                'quantity_remaining' => 10,
                'unit_id' => $pcs->id,
                'received_at' => now()->subDays(2),
            ]);
        }
    }
}
