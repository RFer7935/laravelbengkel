<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Backfill data untuk tabel master:
     * 1. product_details.title ← products.name (+ kemasan bila ada)
     * 2. product_barcodes dengan product_detail_id NULL → arahkan ke detail:
     *    - Barcode pertama → detail is_default yang ada
     *    - Barcode berikutnya → buat detail baru (untuk produk dengan >1 barcode)
     */
    public function up(): void
    {
        $now = now();

        // 1. Backfill product_details.title
        // title = products.name, atau products.name + ' - ' + kemasan bila kemasan ada
        DB::table('product_details')
            ->whereNull('title')
            ->get()
            ->each(function ($detail) use ($now) {
                $product = DB::table('products')->where('id', $detail->product_id)->first();
                if (!$product) {
                    return;
                }

                $title = $product->name;
                if (!empty($detail->kemasan)) {
                    $title .= ' - ' . $detail->kemasan;
                }

                DB::table('product_details')
                    ->where('id', $detail->id)
                    ->update(['title' => $title]);
            });

        // 2. Backfill product_barcodes.product_detail_id untuk yang NULL
        // Ambil semua produk yang punya barcode dengan detail_id NULL
        $productsWithNullBarcodes = DB::table('product_barcodes')
            ->whereNull('product_detail_id')
            ->pluck('product_id')
            ->unique()
            ->toArray();

        foreach ($productsWithNullBarcodes as $productId) {
            $nullBarcodes = DB::table('product_barcodes')
                ->where('product_id', $productId)
                ->whereNull('product_detail_id')
                ->orderBy('id')
                ->get();

            // Dapatkan detail default untuk produk ini
            $defaultDetail = DB::table('product_details')
                ->where('product_id', $productId)
                ->where('is_default', true)
                ->first();

            if (!$defaultDetail) {
                continue; // tidak ada detail default, skip
            }

            if ($nullBarcodes->count() === 1) {
                // Hanya 1 barcode → arahkan ke detail default
                DB::table('product_barcodes')
                    ->where('product_id', $productId)
                    ->whereNull('product_detail_id')
                    ->update(['product_detail_id' => $defaultDetail->id]);
            } else {
                // Lebih dari 1 barcode
                // Barcode pertama → detail default
                $firstBarcode = $nullBarcodes->first();
                DB::table('product_barcodes')
                    ->where('id', $firstBarcode->id)
                    ->update(['product_detail_id' => $defaultDetail->id]);

                // Barcode berikutnya → buat detail baru
                $defaultDetailRecord = DB::table('product_details')->where('id', $defaultDetail->id)->first();
                $product = DB::table('products')->where('id', $productId)->first();
                $productName = $product ? $product->name : 'Unknown';

                foreach ($nullBarcodes->skip(1) as $barcode) {
                    // Buat detail baru
                    $newDetailId = DB::table('product_details')->insertGetId([
                        'product_id' => $productId,
                        'is_default' => false,
                        'price_tier_1' => $defaultDetailRecord->price_tier_1,
                        'price_tier_2' => $defaultDetailRecord->price_tier_2,
                        'price_tier_3' => $defaultDetailRecord->price_tier_3,
                        'price_tier_4' => $defaultDetailRecord->price_tier_4,
                        'hpp_encrypted' => $defaultDetailRecord->hpp_encrypted,
                        'supplier_id' => $defaultDetailRecord->supplier_id,
                        'kemasan' => $defaultDetailRecord->kemasan,
                        'title' => $productName,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    // Arahkan barcode ke detail baru
                    DB::table('product_barcodes')
                        ->where('id', $barcode->id)
                        ->update(['product_detail_id' => $newDetailId]);
                }
            }
        }
    }

    public function down(): void
    {
        // Kembalikan title product_details ke NULL (hanya untuk baris yang pernah diupdate)
        // Kita tidak bisa pulihkan data sempurna, jadi hanya set ke NULL
        DB::table('product_details')->whereNotNull('title')->update(['title' => null]);

        // Catat: down migration tidak akan mengembalikan barcode detail_id ke NULL
        // karena detail baru yang dibuat tidak bisa disentuh lagi
    }
};