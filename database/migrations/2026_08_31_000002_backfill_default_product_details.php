<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Beri tiap produk existing satu baris product_details default, menyalin
     * price_tier_* dan hpp_encrypted dari master. Termasuk produk yang sudah
     * soft-deleted (query builder langsung, bukan Eloquent, jadi tidak kena
     * global scope SoftDeletes) supaya barcode mereka tidak yatim.
     */
    public function up(): void
    {
        $now = now();

        DB::table('products')->orderBy('id')->chunkById(500, function ($products) use ($now) {
            $rows = $products->map(fn ($product) => [
                'product_id' => $product->id,
                'is_default' => true,
                'price_tier_1' => $product->price_tier_1,
                'price_tier_2' => $product->price_tier_2,
                'price_tier_3' => $product->price_tier_3,
                'price_tier_4' => $product->price_tier_4,
                'hpp_encrypted' => $product->hpp_encrypted,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if (!empty($rows)) {
                DB::table('product_details')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        DB::table('product_details')->where('is_default', true)->delete();
    }
};
