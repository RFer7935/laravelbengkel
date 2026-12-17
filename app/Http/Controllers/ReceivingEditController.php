<?php

namespace App\Http\Controllers;

use App\Exceptions\JournalException;
use App\Models\AuditLog;
use App\Models\BatchMovement;
use App\Models\DamagedItem;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\GoodsReturn;
use App\Models\Product;
use App\Models\ReceivingAttachment;
use App\Models\SaleItemBatch;
use App\Models\StockBatch;
use App\Models\SupplierPayment;
use App\Models\Warehouse;
use App\Services\GoodsReceivingJournalService;
use App\Services\ReceivingArrivalService;
use App\Services\SupplierPaymentJournalService;
use App\Services\UnitConversionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * K92c: ubah bon masuk (PUT) + foto bon. Dipisah dari WarehouseController agar merge dengan K92d/K92e mudah.
 */
class ReceivingEditController extends Controller
{
    /** Pesan 422 yang dilempar di dalam transaksi lalu dibalas apa adanya. */
    private function fail(string $msg): never
    {
        throw new \InvalidArgumentException($msg);
    }

    public function __construct(
        protected GoodsReceivingJournalService $journal,
        protected SupplierPaymentJournalService $payments,
        protected UnitConversionService $units,
    ) {
    }

    // ── PUT: ubah seluruh bon masuk (header + item) ──
    public function update(Request $request, GoodsReceiving $receiving)
    {
        if ($b = \App\Models\ClosedPeriod::blocked($receiving->received_date)) { // K97a
            return $b;
        }
        if ($request->filled('arrival_date') && ($b = \App\Models\ClosedPeriod::blocked($request->arrival_date))) { // K105a
            return $b;
        }
        $request->validate([
            'supplier_id'                     => 'required|exists:suppliers,id',
            'warehouse_id'                    => 'nullable|exists:warehouses,id',
            'entity_id'                       => ['nullable', Rule::exists('entities', 'id')->where('kind', 'owner')], // K95g: Entitas Faktur
            'received_date'                   => 'required|date',
            'arrival_date'                    => 'nullable|date', // K105a
            'items'                           => 'required|array|min:1',
            'items.*.id'                      => 'nullable|integer',
            'items.*.product_id'              => 'required|exists:products,id',
            'items.*.quantity'                => 'required|numeric|min:0.0001',
            'items.*.unit_id'                 => 'required|exists:units,id',
            'items.*.purchase_price'          => 'required|numeric|min:0',
            'items.*.discount_percent'        => 'nullable|numeric|min:0|max:100',
            'items.*.second_discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.third_discount_percent'  => 'nullable|numeric|min:0|max:100',
            'items.*.fourth_discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.sort_order'              => 'nullable|integer|min:0',
            'no_faktur'                       => 'nullable|string|max:100',
            'notes'                           => 'nullable|string|max:500',
            'pot_faktur'                      => 'nullable|numeric|min:0',
            'pajak_persen'                    => 'nullable|numeric|min:0|max:100',
            'pajak_nominal'                   => 'nullable|numeric|min:0',
            'biaya_lain'                      => 'nullable|numeric|min:0',
            'tax_mode'                        => 'nullable|in:non,include,exclude',
        ]);

        try {
            DB::beginTransaction();

            $receiving = GoodsReceiving::whereKey($receiving->id)->lockForUpdate()->firstOrFail();
            // K92d: bon CBD/COD yang masih di jalan belum punya batch stok; ubah setelah barang tiba.
            if (($receiving->arrival_status ?? 'arrived') === 'in_transit') {
                $this->fail('Bon ini masih dalam perjalanan. Ubah setelah barang tiba.');
            }
            $old = $receiving->only(['supplier_id', 'warehouse_id', 'received_date', 'arrival_date', 'no_faktur', 'pot_faktur', 'biaya_lain', 'tax_mode', 'total_akhir']);

            $oldItems = $receiving->items()->orderBy('id')->get()->keyBy('id');
            // Pasangan item ↔ batch: item ke-n sebuah produk memakai batch ke-n produk itu (dibuat berurutan saat simpan).
            $batchPool = StockBatch::where('receiving_id', $receiving->id)->orderBy('id')->get()->groupBy('product_id');
            $batchOf = [];
            foreach ($oldItems as $it) {
                $batchOf[$it->id] = $batchPool->get($it->product_id)?->shift();
            }

            // ── Gudang ──
            $warehouseId = $request->filled('warehouse_id') ? (int) $request->warehouse_id : (int) $receiving->warehouse_id;
            $entityId = (int) $receiving->entity_id;
            $warehouseMoved = $receiving->warehouse_id && $warehouseId !== (int) $receiving->warehouse_id; // bon lama tanpa gudang: cukup diisi
            // K95g: pemilik (Entitas Faktur) bebas dari gudang; ubah gudang atau entitas hanya bila stok bon belum terpakai.
            $entityMoved = $request->filled('entity_id') && (int) $request->entity_id !== $entityId;
            if ($entityMoved) {
                $entityId = (int) $request->entity_id;
            }
            if ($warehouseMoved || $entityMoved) {
                foreach ($batchOf as $b) {
                    if ($b && round((float) $b->quantity_received - (float) $b->quantity_remaining, 4) > 0) {
                        $this->fail(($warehouseMoved ? 'Gudang' : 'Entitas Faktur') . ' tidak bisa dipindah: sebagian barang bon ini sudah terjual/keluar.');
                    }
                }
            }

            // ── Pass 1: hitung tiap baris + cek stok yang sudah terpakai ──
            $payloadIds = [];
            $products = Product::whereIn('id', array_unique(array_column($request->items, 'product_id')))->get()->keyBy('id');
            $potFaktur    = (float) ($request->pot_faktur ?? 0);
            $biayaLain    = (float) ($request->biaya_lain ?? 0);
            $pajakPersen  = (float) ($request->pajak_persen ?? 0);
            $pajakNominal = (float) ($request->pajak_nominal ?? 0);

            $rows = [];
            $totalPriceSum = 0.0;
            foreach ($request->items as $in) {
                $existingId = !empty($in['id']) ? (int) $in['id'] : null;
                if ($existingId !== null) {
                    if (!$oldItems->has($existingId) || isset($payloadIds[$existingId])) {
                        $this->fail('Item bon tidak valid (bukan milik bon ini atau terkirim dua kali).');
                    }
                    $payloadIds[$existingId] = true;
                }
                $product = $products[$in['product_id']];
                if (!$existingId && $product->isBundle()) { // K102a
                    $this->fail(Product::BUNDLE_NO_STOCK_MESSAGE);
                }
                $qty = (float) $in['quantity'];
                $price = (float) $in['purchase_price'];
                $d = [
                    (float) ($in['discount_percent'] ?? 0), (float) ($in['second_discount_percent'] ?? 0),
                    (float) ($in['third_discount_percent'] ?? 0), (float) ($in['fourth_discount_percent'] ?? 0),
                ];
                $factor = $this->units->factorToBase($product, (int) $in['unit_id']);
                $baseQty = $qty * $factor;
                $subtotal = $qty * $price;
                $totalPrice = $subtotal * (1 - $d[0] / 100) * (1 - $d[1] / 100) * (1 - $d[2] / 100) * (1 - $d[3] / 100);

                $batch = $existingId ? $batchOf[$existingId] : null;
                // K98a: item Non-Inventaris memang tidak punya batch stok.
                $wasNonInv = $existingId && Product::withTrashed()->whereKey($oldItems[$existingId]->product_id)->value('product_type') === Product::TYPE_NON_INVENTORY;
                if ($existingId && !$batch && !$wasNonInv) {
                    $this->fail('Stok batch untuk "' . $product->name . '" tidak ditemukan; bon ini tidak bisa diubah.');
                }
                if ($batch) {
                    $consumed = round((float) $batch->quantity_received - (float) $batch->quantity_remaining, 4);
                    if ($consumed > 0 && round($baseQty, 4) < $consumed) {
                        $this->fail('Jumlah "' . $product->name . '" tidak boleh kurang dari ' . $consumed . ' (sudah terjual/keluar sebanyak itu).');
                    }
                    if ($consumed > 0 && (int) $product->id !== (int) $batch->product_id) {
                        $this->fail('Produk "' . $product->name . '" tidak bisa diganti karena stoknya sudah terpakai.');
                    }
                }
                $rows[] = [
                    'existing' => $existingId ? $oldItems[$existingId] : null,
                    'batch'    => $batch,
                    'product'  => $product,
                    'qty' => $qty, 'unit_id' => (int) $in['unit_id'], 'price' => $price, 'd' => $d,
                    'factor' => $factor, 'base_qty' => $baseQty,
                    'total_price' => round($totalPrice, 2),
                    'discount_amount' => round($subtotal - $totalPrice, 2),
                    'sort_order' => $in['sort_order'] ?? count($rows),
                ];
                $totalPriceSum += end($rows)['total_price'];
            }

            // ── Item yang dibuang dari bon ──
            foreach ($oldItems as $id => $it) {
                if (isset($payloadIds[$id])) {
                    continue;
                }
                $b = $batchOf[$id];
                if ($b && round((float) $b->quantity_received - (float) $b->quantity_remaining, 4) > 0) {
                    $this->fail('Item "' . ($it->product?->name ?? $it->product_id) . '" tidak bisa dihapus: sebagian stoknya sudah terjual/keluar.');
                }
            }

            // ── Total (rumus sama dengan storeReceiving) ──
            $taxMode = $request->input('tax_mode') ?: 'exclude';
            $taxable = $totalPriceSum - $potFaktur + $biayaLain;
            if ($taxMode === 'non') {
                $pajakPersen = 0.0;
                $pajakNominal = 0.0;
                $totalAkhir = $taxable;
            } elseif ($taxMode === 'include') {
                $pajakNominal = round($taxable * $pajakPersen / (100 + $pajakPersen), 2);
                $totalAkhir = $taxable;
            } else {
                $totalAkhir = $taxable + $pajakNominal;
            }
            $totalAkhir = round($totalAkhir, 2);

            // Buang item yang dihapus (batch belum terpakai).
            foreach ($oldItems as $id => $it) {
                if (!isset($payloadIds[$id])) {
                    $batchOf[$id]?->delete();
                    $it->delete();
                }
            }

            $receiving->update([
                'supplier_id'   => (int) $request->supplier_id,
                'warehouse_id'  => $warehouseId,
                'entity_id'     => $entityId,
                'received_date' => $request->received_date,
                // K105a: bon yang barangnya belum datang tidak punya Tanggal Barang Datang; bila tak dikirim, tanggal lama dipertahankan.
                'arrival_date'  => $receiving->arrival_status === 'in_transit' ? null : ($request->arrival_date ?: ($receiving->arrival_date?->toDateString() ?? $request->received_date)),
                'notes'         => $request->notes,
                'no_faktur'     => $request->no_faktur,
                'pot_faktur'    => $potFaktur,
                'pajak_persen'  => $pajakPersen,
                'pajak_nominal' => $pajakNominal,
                'biaya_lain'    => $biayaLain,
                'total_akhir'   => $totalAkhir,
                'tax_mode'      => $taxMode,
                'updated_by'    => Auth::id(),
            ]);

            // K105a: Tanggal Barang Datang berubah -> batch dan mutasi masuk bon ini ikut pindah tanggal (jam asli dipertahankan).
            if ($receiving->wasChanged('arrival_date') && $receiving->arrival_date) {
                foreach (StockBatch::where('receiving_id', $receiving->id)->get() as $sb) {
                    $sb->update(['received_at' => $sb->received_at->copy()->setDateFrom($receiving->arrival_date)]);
                }
                BatchMovement::where('type', 'in_receiving')->where('reference_type', GoodsReceiving::class)->where('reference_id', $receiving->id)
                    ->get()->each(fn ($mv) => $mv->update(['moved_at' => $mv->moved_at->copy()->setDateFrom($receiving->arrival_date)]));
            }

            // ── Pass 2: tulis item + batch dengan unit_cost teralokasi (sama dengan storeReceiving) ──
            $target = $totalAkhir - $pajakNominal;
            $potSoFar = 0.0;
            $biayaSoFar = 0.0;
            $persediaanSum = 0.0;
            $last = count($rows) - 1;
            foreach ($rows as $idx => $r) {
                $weight = $totalPriceSum > 0 ? $r['total_price'] / $totalPriceSum : 0;
                $alokasiPot = $idx === $last ? round($potFaktur - $potSoFar, 2) : round($potFaktur * $weight, 2);
                $alokasiBiaya = $idx === $last ? round($biayaLain - $biayaSoFar, 2) : round($biayaLain * $weight, 2);
                $potSoFar += $alokasiPot;
                $biayaSoFar += $alokasiBiaya;

                $base = $r['base_qty'];
                if ($idx === $last) {
                    $unitCost = $base > 0 ? (float) round(($target - $persediaanSum) / $base, 6) : $r['price'] / $r['factor'];
                } else {
                    $unitCost = $base > 0 ? (float) round(($r['total_price'] - $alokasiPot + $alokasiBiaya) / $base, 6) : $r['price'] / $r['factor'];
                }
                $persediaanSum += $base * $unitCost;

                $isNonInv = $r['product']->isNonInventory();
                $itemFields = [
                    // K98a: unit_cost item hanya terisi untuk Non-Inventaris (dasar jurnal 5-1310) pada bon yang sudah datang
                    'unit_cost' => $isNonInv ? $unitCost : null,
                    'product_id' => $r['product']->id, 'quantity' => $r['qty'], 'unit_id' => $r['unit_id'],
                    'quantity_in_base_unit' => $base, 'purchase_price' => $r['price'],
                    'discount_percent' => $r['d'][0], 'second_discount_percent' => $r['d'][1],
                    'third_discount_percent' => $r['d'][2], 'fourth_discount_percent' => $r['d'][3],
                    'discount_amount' => $r['discount_amount'], 'total_price' => $r['total_price'],
                    'sort_order' => $r['sort_order'],
                ];
                $batchFields = [
                    'product_id' => $r['product']->id, 'entity_id' => $entityId, 'warehouse_id' => $warehouseId,
                    'supplier_id' => (int) $request->supplier_id,
                    'purchase_price' => $r['price'] / $r['factor'], 'unit_cost' => $unitCost,
                    'discount_amount' => $r['discount_amount'],
                    'quantity_received' => $base,
                    'unit_id' => $r['product']->base_unit_id ?? $r['unit_id'],
                ];

                if ($isNonInv) {
                    // K98a: tanpa batch stok; batch lama (bila item dulu barang stok dan belum terpakai) dibuang.
                    if ($r['existing']) {
                        $r['existing']->update($itemFields);
                        $r['batch']?->delete();
                    } else {
                        GoodsReceivingItem::create($itemFields + ['receiving_id' => $receiving->id]);
                    }
                    if (! $r['product']->owner_entity_id) {
                        $r['product']->update(['owner_entity_id' => $entityId]);
                    }
                    continue;
                }

                if ($r['existing'] && ! $r['batch']) {
                    // K98a: item dulu Non-Inventaris, kini barang stok: buat batch baru.
                    $r['existing']->update($itemFields);
                    app(ReceivingArrivalService::class)->stockIn(
                        $receiving, $r['product']->id, $base, $unitCost, $r['price'] / $r['factor'],
                        $r['discount_amount'], $batchFields['unit_id'], null
                    );
                } elseif ($r['existing']) {
                    $r['existing']->update($itemFields);
                    $b = $r['batch'];
                    // remaining ikut selisih qty (yang sudah terpakai tetap terpakai)
                    $delta = $base - (float) $b->quantity_received;
                    $batchFields['quantity_remaining'] = max(0, (float) $b->quantity_remaining + $delta);
                    // K95g: pindah pemilik = keluar dari pemilik lama + masuk ke pemilik baru di buku mutasi (selisih qty ikut tercatat).
                    $ownerChanged = (int) $b->entity_id !== $entityId;
                    if ($ownerChanged && (float) $b->quantity_remaining > 0) {
                        BatchMovement::record($b, -(float) $b->quantity_remaining, 'adjust', $receiving);
                    }
                    $b->update($batchFields);
                    $mv = $ownerChanged ? (float) $b->quantity_remaining : $delta;
                    if (abs($mv) > 0.0001) {
                        BatchMovement::record($b, $mv, 'adjust', $receiving);
                    }
                } else {
                    GoodsReceivingItem::create($itemFields + ['receiving_id' => $receiving->id]);
                    // K92i: batch item baru dibuat lewat service yang sama dengan penerimaan/kedatangan CBD.
                    app(ReceivingArrivalService::class)->stockIn(
                        $receiving, $r['product']->id, $base, $unitCost, $r['price'] / $r['factor'],
                        $r['discount_amount'], $batchFields['unit_id'], null
                    );
                }
            }

            AuditLog::create([
                'user_id'      => Auth::id(),
                'action'       => 'Ubah Bon Masuk',
                'module'       => 'Warehouse',
                'subject_type' => GoodsReceiving::class,
                'subject_id'   => $receiving->id,
                'old_values'   => json_encode($old),
                'new_values'   => json_encode([
                    'supplier_id' => (int) $request->supplier_id, 'warehouse_id' => $warehouseId,
                    'received_date' => $request->received_date, 'arrival_date' => $receiving->arrival_date?->toDateString(), 'no_faktur' => $request->no_faktur,
                    'pot_faktur' => $potFaktur, 'biaya_lain' => $biayaLain, 'tax_mode' => $taxMode,
                    'total_akhir' => $totalAkhir, 'items' => count($rows),
                ]),
                'ip_address' => $request->ip(),
            ]);

            // Jurnal: batalkan yang lama, posting ulang sesuai bon baru (satu transaksi; gagal = semua batal).
            $this->journal->supersedeForEdit($receiving);
            $this->journal->createForReceiving($receiving->fresh());

            // Pembayaran/retur yang sudah ada tetap; total baru tidak boleh lebih kecil dari itu.
            $os = $this->payments->outstandingFor($receiving->fresh());
            if ((float) $os['outstanding'] < -0.01) {
                $this->fail('Total baru (Rp ' . number_format($totalAkhir, 0, ',', '.') . ') lebih kecil dari yang sudah dibayar/diretur (Rp '
                    . number_format((float) $os['paid'] + (float) $os['returned'], 0, ',', '.') . ').');
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Bon masuk berhasil diubah',
                'data'    => ['receiving_id' => $receiving->id, 'receipt_number' => $receiving->receipt_number, 'total_akhir' => $totalAkhir],
            ]);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('updateReceiving journal failed: ' . $e->getMessage());
            return response()->json([
                'success' => false, 'message' => 'Perubahan dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed', 'details' => $e->getMessage(),
            ], 500);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('updateReceiving: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    // ── DELETE: hapus bon masuk yang stoknya belum terpakai & belum dibayar/retur ──
    public function destroy(GoodsReceiving $receiving)
    {
        if ($b = \App\Models\ClosedPeriod::blocked($receiving->stockDate() ?? $receiving->received_date)) {
            return $b;
        }

        try {
            DB::beginTransaction();

            $receiving = GoodsReceiving::whereKey($receiving->id)->lockForUpdate()->firstOrFail();

            if (SupplierPayment::where('goods_receiving_id', $receiving->id)->exists()) {
                $this->fail('Bon masuk sudah memiliki pembayaran supplier dan tidak bisa dihapus.');
            }
            if (GoodsReturn::where('receiving_id', $receiving->id)->exists()) {
                $this->fail('Bon masuk sudah memiliki dokumen retur dan tidak bisa dihapus.');
            }
            $os = $this->payments->outstandingFor($receiving);
            if ((float) $os['paid'] > 0.0001 || (float) $os['returned'] > 0.0001) {
                $this->fail('Bon masuk sudah memiliki pembayaran atau retur dan tidak bisa dihapus.');
            }

            $batches = StockBatch::where('receiving_id', $receiving->id)->lockForUpdate()->get();
            foreach ($batches as $batch) {
                if ((float) $batch->quantity_remaining < (float) $batch->quantity_received - 0.0001
                    || SaleItemBatch::where('stock_batch_id', $batch->id)->exists()
                    || BatchMovement::where('stock_batch_id', $batch->id)->where('qty', '<', 0)->exists()) {
                    $this->fail('Sebagian stok dari bon masuk ini sudah keluar/terjual sehingga tidak bisa dihapus.');
                }
            }

            $this->journal->supersedeForEdit($receiving);

            $batchIds = $batches->pluck('id');
            if ($batchIds->isNotEmpty()) {
                BatchMovement::whereIn('stock_batch_id', $batchIds)->delete();
            }
            BatchMovement::where('reference_type', GoodsReceiving::class)
                ->where('reference_id', $receiving->id)
                ->delete();
            DamagedItem::where('receiving_id', $receiving->id)->update(['receiving_id' => null]);

            foreach ($receiving->attachments()->get() as $att) {
                if ($att->path) {
                    Storage::disk('public')->delete($att->path);
                }
                $att->delete();
            }

            StockBatch::where('receiving_id', $receiving->id)->delete();
            $receiving->items()->delete();

            AuditLog::create([
                'user_id'      => Auth::id(),
                'action'       => 'Hapus Bon Masuk',
                'module'       => 'Warehouse',
                'subject_type' => GoodsReceiving::class,
                'subject_id'   => $receiving->id,
                'old_values'   => json_encode($receiving->only(['receipt_number', 'supplier_id', 'warehouse_id', 'received_date', 'arrival_date', 'total_akhir'])),
                'new_values'   => null,
                'ip_address'   => request()->ip(),
            ]);

            $receiving->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Bon masuk berhasil dihapus.',
            ]);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('destroyReceiving journal failed: ' . $e->getMessage());

            return response()->json([
                'success'    => false,
                'message'    => 'Penghapusan dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('destroyReceiving: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    // ── Foto bon ──
    public static function attachmentRows(GoodsReceiving $receiving)
    {
        return $receiving->attachments()->orderBy('id')->get()
            ->map(fn ($a) => ['id' => $a->id, 'url' => $a->url, 'name' => $a->original_name, 'size' => (int) $a->size]);
    }

    /** Pembuat bon boleh melampirkan foto di bonnya sendiri; selain itu butuh ubah_bon_masuk. */
    public function uploadAttachments(Request $request, GoodsReceiving $receiving)
    {
        $user = Auth::user();
        if (!$user->hasPermission('ubah_bon_masuk') && (int) $receiving->received_by !== (int) $user->id) {
            abort(403, 'Anda tidak memiliki akses ke modul ini.');
        }
        $request->validate([
            'photos'   => 'required|array|min:1|max:10',
            'photos.*' => 'file|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        if (ReceivingAttachment::where('goods_receiving_id', $receiving->id)->count() + count($request->file('photos')) > 20) {
            return response()->json(['success' => false, 'message' => 'Maksimal 20 foto per bon.'], 422);
        }

        foreach ($request->file('photos') as $f) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($f, 'receipts/bon/' . $receiving->id);
            ReceivingAttachment::create([
                'goods_receiving_id' => $receiving->id,
                'path'               => $path,
                'original_name'      => mb_substr($f->getClientOriginalName(), 0, 255),
                'size'               => Storage::disk('public')->size($path),
                'uploaded_by'        => $user->id,
            ]);
        }

        return response()->json(['success' => true, 'attachments' => self::attachmentRows($receiving)]);
    }

    // Route-nya sudah dibatasi ubah_bon_masuk.
    public function deleteAttachment(ReceivingAttachment $attachment)
    {
        Storage::disk('public')->delete($attachment->path);
        $attachment->delete();

        return response()->json(['success' => true]);
    }
}
