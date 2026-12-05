<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * K102a: paket bundling tidak boleh punya batch stok sendiri (stok mengikuti komponen). Stok yang terlanjur
 * ada (mis. dari opname uji Koko, jurnal Dr 1-2010 / Cr 5-2201) dinolkan: quantity_remaining = 0, mutasi
 * batch keluar dicatat, dan dijurnal balik Dr 5-2202 ITEM KELUAR / Cr 1-2010 PERSEDIAAN per pemilik batch
 * (jurnal yang sama dengan opname "kurang") supaya neraca tetap seimbang.
 * Idempotent (batch yang sudah nol tidak disentuh) dan tidak pernah melempar: satu paket yang gagal dijurnal
 * dibatalkan seluruhnya (batch tidak berubah), dicatat di log, dan paket lain tetap diproses.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bundles') || ! Schema::hasTable('stock_batches')) {
            return;
        }

        try {
            $productIds = DB::table('stock_batches')
                ->whereIn('product_id', DB::table('bundles')->select('product_id'))
                ->where('quantity_remaining', '>', 0)
                ->distinct()->pluck('product_id');
        } catch (\Throwable $e) {
            Log::warning('K102a zero_bundle_own_stock: gagal membaca batch paket: ' . $e->getMessage());

            return;
        }

        foreach ($productIds as $productId) {
            try {
                DB::transaction(function () use ($productId) {
                    $outByOwner = [];
                    $batches = DB::table('stock_batches')->where('product_id', $productId)
                        ->where('quantity_remaining', '>', 0)->lockForUpdate()->get();
                    foreach ($batches as $b) {
                        $qty = (float) $b->quantity_remaining;
                        $cost = (float) ($b->unit_cost ?? 0) > 0 ? (float) $b->unit_cost : (float) ($b->purchase_price ?? 0);
                        $value = round($qty * $cost, 2);
                        if ($value > 0) {
                            $outByOwner[(int) $b->entity_id] = ($outByOwner[(int) $b->entity_id] ?? 0) + $value;
                        }
                        DB::table('stock_batches')->where('id', $b->id)->update(['quantity_remaining' => 0, 'updated_at' => now()]);
                        if (Schema::hasTable('batch_movements')) {
                            DB::table('batch_movements')->insert([
                                'stock_batch_id' => $b->id, 'product_id' => $b->product_id, 'entity_id' => $b->entity_id,
                                'warehouse_id' => $b->warehouse_id, 'qty' => -$qty, 'unit_cost' => $cost,
                                'type' => 'out_bundle_fix', 'reference_type' => null, 'reference_id' => null,
                                'user_id' => null, 'moved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                            ]);
                        }
                    }
                    if ($outByOwner) {
                        // Gagal jurnal (akun/periode tertutup) -> JournalException -> transaksi paket ini dibatalkan.
                        app(\App\Services\StockAdjustmentJournalService::class)->postByOwner(
                            'BundleStockFix', (int) $productId, [], $outByOwner, now()->format('Y-m-d'), null,
                            'Koreksi stok paket bundling (paket tidak punya stok sendiri)'
                        );
                    }
                    Log::info('K102a zero_bundle_own_stock: paket produk ' . $productId . ' dinolkan, nilai ' . json_encode($outByOwner));
                });
            } catch (\Throwable $e) {
                Log::warning('K102a zero_bundle_own_stock: paket produk ' . $productId . ' dilewati: ' . $e->getMessage());
            }
        }
    }

    public function down(): void
    {
        // Koreksi data satu arah.
    }
};
