<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * K217: samakan harga varian utama (is_default, kalau tidak ada id terkecil) dengan harga produk aktif.
     * Tabel products dan varian lain tidak disentuh. Harga varian lama dicatat di log. Aman diulang.
     */
    public function up(): void
    {
        $tiers = ['price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4'];

        DB::table('products')->whereNull('deleted_at')->select(['id', ...$tiers])->chunkById(500, function ($products) use ($tiers) {
            $main = DB::table('product_details')->whereIn('product_id', $products->pluck('id'))
                ->orderByDesc('is_default')->orderBy('id')->get(['id', 'product_id', ...$tiers])
                ->unique('product_id')->keyBy('product_id');

            foreach ($products as $p) {
                $d = $main->get($p->id);
                if (!$d) continue;
                $price = $old = [];
                foreach ($tiers as $t) {
                    $price[$t] = $p->{$t};
                    $old[$t] = $d->{$t};
                }
                if (array_map('floatval', $price) === array_map('floatval', $old)) continue;

                Log::info('K217: harga varian utama disamakan dengan produk', ['product_id' => $p->id, 'detail_id' => $d->id] + $old);
                DB::table('product_details')->where('id', $d->id)->update($price + ['updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        // sengaja kosong: harga lama varian adalah salinan basi (nilainya ada di log)
    }
};
