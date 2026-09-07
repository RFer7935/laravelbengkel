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
        $gudangA = Entity::where('name', 'Gudang A')->first();
        $gudangB = Entity::where('name', 'Gudang B')->first();
        $gudangC = Entity::where('name', 'Gudang C')->first();

        // Fallback to EntitySeeder if they are not found
        if (!$gudangA || !$gudangB || !$gudangC) {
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
                'entity_id' => $gudangB->id,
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
                'entity_id' => $gudangB->id,
                'supplier_id' => $supplier->id,
                'receiving_id' => $receiving->id,
                'purchase_price' => $hpp,
                'unit_cost' => $hpp, // unit_cost = purchase_price (tanpa diskon)
                'quantity_received' => 10,
                'quantity_remaining' => 10,
                'unit_id' => $pcs->id,
                'received_at' => now()->subDays(10),
            ]);

            // Batch 2 (Newer, owned by Gudang A)
            StockBatch::create([
                'product_id' => $product->id,
                'entity_id' => $gudangA->id,
                'supplier_id' => $supplier->id,
                'receiving_id' => $receiving->id,
                'purchase_price' => $hpp * 1.05,
                'unit_cost' => $hpp * 1.05,
                'quantity_received' => 10,
                'quantity_remaining' => 10,
                'unit_id' => $pcs->id,
                'received_at' => now()->subDays(5),
            ]);

            // Batch 3 (Newest, owned by Gudang C)
            StockBatch::create([
                'product_id' => $product->id,
                'entity_id' => $gudangC->id,
                'supplier_id' => $supplier->id,
                'receiving_id' => $receiving->id,
                'purchase_price' => $hpp * 1.1,
                'unit_cost' => $hpp * 1.1,
                'quantity_received' => 10,
                'quantity_remaining' => 10,
                'unit_id' => $pcs->id,
                'received_at' => now(),
            ]);
        }
    }
}
