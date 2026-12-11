<?php

namespace App\Services;

use App\Exceptions\StockDocumentException;
use App\Models\AuditLog;
use App\Models\BatchMovement;
use App\Models\ClosedPeriod;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\PhysicalStockLog;
use App\Models\Product;
use App\Models\SaleItemBatch;
use App\Models\StockBatch;
use App\Models\StockDocument;
use App\Models\StockDocumentItem;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * K103b: Item Masuk / Item Keluar / Pindah Gudang sebagai dokumen berisi banyak baris.
 *
 * Satu transaksi untuk seluruh daftar (semua atau tidak sama sekali). Ubah dokumen = balik efek lama PERSIS
 * (batch yang dibuat dihapus, batch yang dipotong dikembalikan lewat batch_movements berreferensi baris dokumen,
 * log stok dihapus, jurnal dibalik dengan jurnal pembalik) lalu terapkan baris baru.
 * Batch dokumen Item Masuk / Pindah Gudang yang sudah terpakai (terjual/keluar/pindah/diretur) tidak bisa dibalik: ditolak.
 */
class StockDocumentService
{
    public function __construct(
        protected FifoStockService $fifo,
        protected StockAdjustmentJournalService $journal,
        protected JournalService $journalService,
    ) {
    }

    // ───────────────────────── simpan / ubah / batal ─────────────────────────

    /**
     * @param array{type?:string,doc_date:string,warehouse_id:int,to_warehouse_id?:?int,entity_id?:?int,note?:?string,items:array} $data
     */
    public function create(array $data, ?int $userId): StockDocument
    {
        return DB::transaction(function () use ($data, $userId) {
            ClosedPeriod::assertOpen($data['doc_date']);
            $this->assertHeader($data);
            $doc = $this->createHeader($data, $userId);
            $this->apply($doc, $data['items'], $userId);
            $this->audit('create', $doc, null, $this->snapshot($doc), $userId);

            return $doc->fresh('items');
        });
    }

    public function update(StockDocument $doc, array $data, ?int $userId): StockDocument
    {
        return DB::transaction(function () use ($doc, $data, $userId) {
            $doc = StockDocument::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($doc);
            ClosedPeriod::assertOpen($data['doc_date']);
            $data['type'] = $doc->type; // jenis dokumen tidak bisa diganti
            $this->assertHeader($data);

            $old = $this->snapshot($doc);
            $this->reverse($doc);
            $doc->update([
                'doc_date' => $data['doc_date'],
                'warehouse_id' => $data['warehouse_id'],
                'to_warehouse_id' => $doc->type === 'transfer' ? $data['to_warehouse_id'] : null,
                'entity_id' => $doc->type === 'in' ? ($data['entity_id'] ?? null) : null,
                'note' => $data['note'] ?? null,
                'updated_by' => $userId,
            ]);
            $doc->items()->delete();
            $this->apply($doc, $data['items'], $userId);
            $this->audit('update', $doc, $old, $this->snapshot($doc), $userId);

            return $doc->fresh('items');
        });
    }

    /** Batalkan dokumen: balik semua efek tanpa menerapkan baris baru. Baris tetap tersimpan sebagai riwayat. */
    public function cancel(StockDocument $doc, ?int $userId): StockDocument
    {
        return DB::transaction(function () use ($doc, $userId) {
            $doc = StockDocument::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($doc);
            $old = $this->snapshot($doc);
            $this->reverse($doc);
            $doc->update(['status' => 'cancelled', 'cancelled_by' => $userId, 'cancelled_at' => now(), 'updated_by' => $userId]);
            $this->audit('Batal Dokumen Stok', $doc, $old, ['status' => 'cancelled'], $userId);

            return $doc->fresh('items');
        });
    }

    /** Pesan alasan dokumen tidak bisa diubah/dibatalkan (stok hasil dokumen sudah terpakai), atau null bila bisa. */
    public function blockedReason(StockDocument $doc): ?string
    {
        if ($doc->isCancelled()) {
            return 'Dokumen ini sudah dibatalkan.';
        }
        $created = StockBatch::where('stock_document_id', $doc->id)->get();
        if ($created->isEmpty()) {
            return null;
        }
        $names = Product::withTrashed()->whereIn('id', $created->pluck('product_id'))->pluck('name', 'id');
        $used = SaleItemBatch::whereIn('stock_batch_id', $created->pluck('id'))->pluck('stock_batch_id')
            ->merge(DB::table('goods_return_items')->whereIn('stock_batch_id', $created->pluck('id'))->pluck('stock_batch_id'))
            ->flip();
        foreach ($created as $b) {
            if (round((float) $b->quantity_received - (float) $b->quantity_remaining, 4) > 0 || $used->has($b->id)) {
                return "Stok '" . ($names[$b->product_id] ?? '#' . $b->product_id) . "' dari dokumen ini sudah terpakai (terjual/keluar/dipindah), jadi dokumen tidak bisa diubah atau dibatalkan.";
            }
        }

        return null;
    }

    // ───────────────────────── header ─────────────────────────

    private function assertHeader(array $data): void
    {
        $type = $data['type'];
        if (! isset(StockDocument::TYPES[$type])) {
            throw new StockDocumentException('Jenis dokumen tidak dikenal.');
        }
        $to = $type === 'transfer' ? (int) ($data['to_warehouse_id'] ?? 0) : 0;
        if ($type === 'transfer') {
            if (! $to) {
                throw new StockDocumentException('Gudang tujuan wajib diisi.');
            }
            if ($to === (int) $data['warehouse_id']) {
                throw new StockDocumentException('Gudang asal dan tujuan tidak boleh sama.');
            }
        }
        $target = $type === 'in' ? (int) $data['warehouse_id'] : $to; // gudang yang menerima stok harus aktif
        if ($target && ! Warehouse::where('id', $target)->where('is_active', true)->exists()) {
            throw new StockDocumentException('Gudang ' . ($type === 'in' ? '' : 'tujuan ') . 'nonaktif, pilih gudang lain.');
        }
        if (empty($data['items'])) {
            throw new StockDocumentException('Daftar barang masih kosong.');
        }
    }

    private function createHeader(array $data, ?int $userId): StockDocument
    {
        $type = $data['type'];
        for ($try = 1; ; $try++) {
            try {
                return StockDocument::create([
                    'type' => $type,
                    'number' => $this->nextNumber($type, $data['doc_date']),
                    'doc_date' => $data['doc_date'],
                    'warehouse_id' => $data['warehouse_id'],
                    'to_warehouse_id' => $type === 'transfer' ? $data['to_warehouse_id'] : null,
                    'entity_id' => $type === 'in' ? ($data['entity_id'] ?? null) : null,
                    'note' => $data['note'] ?? null,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            } catch (QueryException $e) {
                if ($try >= 3 || ! str_contains($e->getMessage(), 'number')) { // tabrakan nomor balapan: coba lagi
                    throw $e;
                }
            }
        }
    }

    private function nextNumber(string $type, string $date): string
    {
        $prefix = StockDocument::PREFIX[$type] . '-' . Carbon::parse($date)->format('Ymd') . '-';
        $last = StockDocument::where('number', 'like', $prefix . '%')->orderByDesc('number')->value('number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }

    private function assertEditable(StockDocument $doc): void
    {
        if ($doc->isCancelled()) {
            throw new StockDocumentException('Dokumen ini sudah dibatalkan dan tidak bisa diubah.');
        }
    }

    // ───────────────────────── terapkan baris ─────────────────────────

    private function apply(StockDocument $doc, array $lines, ?int $userId): void
    {
        $products = Product::whereIn('id', collect($lines)->pluck('product_id')->unique())->with('bundle')->get()->keyBy('id');
        $errors = [];
        $items = [];

        // Validasi semua baris lebih dulu (pesan per baris), termasuk produk yang sama muncul berulang.
        $avail = $this->availability($doc, $lines);
        foreach ($lines as $i => $line) {
            $p = $products->get($line['product_id']);
            $qty = (float) $line['qty'];
            $err = null;
            if (! $p) {
                $err = 'Produk tidak ditemukan.';
            } elseif ($p->isBundle()) {
                $err = Product::BUNDLE_NO_STOCK_MESSAGE;
            } elseif ($p->product_type !== 'product') {
                $err = 'Bukan barang stok (jasa / Non-Inventaris tidak punya stok).';
            } elseif ($qty <= 0) {
                $err = 'Jumlah harus lebih dari 0.';
            } elseif ($doc->type !== 'in') {
                $left = $avail[$p->id] ?? 0.0;
                if ($qty > $left + 0.0001) {
                    $err = 'Stok di ' . Warehouse::whereKey($doc->warehouse_id)->value('name') . " tidak mencukupi. Dibutuhkan: {$qty}, Tersedia: " . max(0, round($left, 4)) . '.';
                } else {
                    $avail[$p->id] = $left - $qty;
                }
            }
            if ($err) {
                $errors[] = ['row' => $i, 'product' => $p->name ?? '#' . $line['product_id'], 'message' => $err];
            }
        }
        if ($errors) {
            $this->fail($errors);
        }

        $inBy = [];
        $outBy = [];
        $date = Carbon::parse($doc->doc_date)->format('Y-m-d');
        $at = Carbon::parse($date)->setTimeFrom($doc->created_at ?? now()); // jam dokumen dipertahankan saat diubah: urutan LIFO batch tidak loncat
        $whFrom = Warehouse::whereKey($doc->warehouse_id)->first();
        $whTo = $doc->to_warehouse_id ? Warehouse::whereKey($doc->to_warehouse_id)->first() : null;
        $logNote = $doc->number . ($doc->note ? ' - ' . $doc->note : '');

        foreach ($lines as $i => $line) {
            $p = $products[$line['product_id']];
            $qty = (float) $line['qty'];
            $mode = in_array($line['opening_mode'] ?? null, ['opening_first', 'skip_opening'], true) ? $line['opening_mode'] : null;
            $item = StockDocumentItem::create([
                'stock_document_id' => $doc->id,
                'product_id' => $p->id,
                'qty' => $qty,
                'unit_price' => $doc->type === 'in' && ($line['unit_price'] ?? null) !== null && $line['unit_price'] !== '' ? (float) $line['unit_price'] : null,
                'opening_mode' => $doc->type === 'in' ? null : $mode,
                'note' => $line['note'] ?? null,
                'sort_order' => $i,
            ]);

            try {
                match ($doc->type) {
                    'in' => $this->applyIn($doc, $item, $p, $qty, $at, $inBy, $logNote, $userId),
                    'out' => $this->applyOut($doc, $item, $p, $qty, $mode ?? 'auto', $outBy, $logNote, $userId),
                    'transfer' => $this->applyTransfer($doc, $item, $p, $qty, $mode ?? 'auto', $whFrom, $whTo, $logNote, $userId),
                };
            } catch (\RuntimeException|\InvalidArgumentException|\Illuminate\Validation\ValidationException $e) {
                if ($e instanceof StockDocumentException) {
                    throw $e;
                }
                $msg = $e instanceof \Illuminate\Validation\ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
                $errors[] = ['row' => $i, 'product' => $p->name, 'message' => $msg];
            }
        }
        if ($errors) {
            $this->fail($errors);
        }

        if ($doc->type !== 'transfer') {
            $this->journal->postByOwner(
                StockDocument::class, $doc->id, $inBy, $outBy, $date, $userId,
                StockDocument::TYPES[$doc->type] . ' ' . $doc->number . ($doc->note ? ' - ' . $doc->note : '')
            );
        }
    }

    /** Stok tersedia per produk di gudang asal (satu query) untuk validasi baris out/transfer. */
    private function availability(StockDocument $doc, array $lines): array
    {
        if ($doc->type === 'in') {
            return [];
        }

        return StockBatch::where('warehouse_id', $doc->warehouse_id)
            ->whereIn('product_id', collect($lines)->pluck('product_id')->unique())
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity_remaining) AS qty')
            ->pluck('qty', 'product_id')->map(fn ($v) => (float) $v)->all();
    }

    private function applyIn(StockDocument $doc, StockDocumentItem $item, Product $p, float $qty, Carbon $at, array &$inBy, string $logNote, ?int $userId): void
    {
        $unitCost = (float) ($item->unit_price ?? 0);
        $purchase = $unitCost;
        if ($unitCost <= 0) {
            // K118: tanpa faktur beli, harga kosong/0 diisi HET produk; baru modal terakhir bila HET belum ada.
            $het = (float) ($p->het_price ?? 0);
            [$unitCost, $purchase] = $het > 0 ? [$het, $het] : $this->lastKnownCost($p);
            if ($unitCost <= 0) {
                throw new \InvalidArgumentException('Harga beli wajib diisi.');
            }
        }
        $batch = StockBatch::create([
            'product_id' => $p->id,
            'entity_id' => $this->resolveBatchOwnerId($p, $doc->entity_id),
            'warehouse_id' => $doc->warehouse_id,
            'supplier_id' => null,
            'purchase_price' => $purchase,
            'unit_cost' => $unitCost,
            'quantity_received' => $qty,
            'quantity_remaining' => $qty,
            'unit_id' => $p->base_unit_id,
            'received_at' => $at,
            'stock_document_id' => $doc->id,
        ]);
        BatchMovement::record($batch, $qty, 'in_stock', $item, $at);
        $inBy[(int) $batch->entity_id] = round(($inBy[(int) $batch->entity_id] ?? 0) + round($qty * $unitCost, 2), 2);
        $this->log($doc, $p, $batch->entity_id, $doc->warehouse_id, 'stock_move_in', $qty, $logNote, $userId);
    }

    private function applyOut(StockDocument $doc, StockDocumentItem $item, Product $p, float $qty, string $mode, array &$outBy, string $logNote, ?int $userId): void
    {
        if ($mode === 'skip_opening') {
            $ex = $this->fifo->exhaustOpeningBatches($p->id, $doc->warehouse_id, $item);
            if ($ex['qty'] > 0) {
                $oid = Entity::opening()->id;
                $outBy[$oid] = round(($outBy[$oid] ?? 0) + $ex['value'], 2);
            }
        }
        try {
            $slices = $this->fifo->consumeBatches($p->id, $qty, $doc->warehouse_id, $mode, null, 'out', $item);
        } catch (\RuntimeException $e) {
            throw new \InvalidArgumentException($mode === 'skip_opening' ? 'Saldo Awal dianggap habis, tapi stok 2027 di gudang ini tidak cukup. ' . $e->getMessage() : $e->getMessage());
        }
        foreach ($this->fifo->valueByOwner($slices) as $owner => $v) {
            $outBy[$owner] = round(($outBy[$owner] ?? 0) + $v, 2);
        }
        $this->log($doc, $p, $slices[0]['batch']->entity_id ?? null, $doc->warehouse_id, 'stock_move_out', -$qty, $logNote, $userId);
    }

    private function applyTransfer(StockDocument $doc, StockDocumentItem $item, Product $p, float $qty, string $mode, ?Warehouse $from, ?Warehouse $to, string $logNote, ?int $userId): void
    {
        $mode = $mode === 'skip_opening' ? 'auto' : $mode; // memindah saldo awal bukan menghabiskannya
        try {
            $slices = $this->fifo->consumeBatches($p->id, $qty, $doc->warehouse_id, $mode, null, 'transfer_out', $item);
        } catch (\RuntimeException $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
        // Batch tujuan dibuat PER potongan sumber dengan pemilik, received_at, unit_cost, purchase_price sama (aturan K95).
        foreach ($slices as $s) {
            $src = $s['batch'];
            $dest = StockBatch::create([
                'product_id' => $p->id,
                'entity_id' => $src->entity_id,
                'warehouse_id' => $doc->to_warehouse_id,
                'supplier_id' => $src->supplier_id,
                'purchase_price' => $src->purchase_price,
                'unit_cost' => $src->unit_cost ?? $src->purchase_price,
                'discount_amount' => $src->discount_amount ?? 0,
                'batch_code' => 'TRF-' . $src->id, // kartu stok membaca transfer dari log, bukan dari batch ini
                'quantity_received' => $s['qty'],
                'quantity_remaining' => $s['qty'],
                'unit_id' => $src->unit_id ?? $p->base_unit_id,
                'received_at' => $src->received_at,
                'stock_document_id' => $doc->id,
            ]);
            BatchMovement::record($dest, $s['qty'], 'transfer_in', $item);
        }

        $outLog = null;
        foreach ([
            ['transfer_out', $doc->warehouse_id, -$qty, 'Transfer ke ' . $to?->name],
            ['transfer_in', $doc->to_warehouse_id, $qty, 'Transfer dari ' . $from?->name],
        ] as [$event, $wid, $chg, $note]) {
            $log = PhysicalStockLog::record([
                'product_id' => $p->id, 'entity_id' => Warehouse::where('id', $wid)->value('entity_id'),
                'warehouse_id' => $wid, 'reference_type' => 'StockTransfer', 'reference_id' => $outLog?->id,
                'event_type' => $event, 'qty_change' => $chg, 'notes' => $note . ' | ' . $logNote, 'user_id' => $userId,
                'stock_document_id' => $doc->id,
            ]);
            $outLog ??= $log; // log IN menunjuk id log OUT: pasangan itu dibaca riwayat transfer
        }
    }

    private function log(StockDocument $doc, Product $p, $entityId, $warehouseId, string $event, float $change, string $note, ?int $userId): void
    {
        PhysicalStockLog::record([
            'product_id' => $p->id, 'entity_id' => $entityId, 'warehouse_id' => $warehouseId,
            'reference_type' => 'StockDocument', 'reference_id' => $doc->id, 'event_type' => $event,
            'qty_change' => $change, 'notes' => $note, 'user_id' => $userId, 'stock_document_id' => $doc->id,
        ]);
    }

    // ───────────────────────── balik efek dokumen ─────────────────────────

    private function reverse(StockDocument $doc): void
    {
        if ($reason = $this->blockedReason($doc)) {
            throw new StockDocumentException($reason);
        }
        $itemIds = StockDocumentItem::where('stock_document_id', $doc->id)->pluck('id');

        // 1. Kembalikan stok yang dipotong dokumen (Item Keluar, sumber Pindah Gudang, saldo awal yang dinolkan).
        $moves = BatchMovement::where('reference_type', StockDocumentItem::class)
            ->whereIn('reference_id', $itemIds)->where('qty', '<', 0)->get();
        foreach ($moves->groupBy('stock_batch_id') as $batchId => $group) {
            $batch = StockBatch::lockForUpdate()->find($batchId);
            if (! $batch) {
                throw new StockDocumentException('Batch asal stok dokumen ini sudah tidak ada, dokumen tidak bisa diubah.');
            }
            $back = round(-$group->sum('qty'), 4);
            $batch->quantity_remaining = (float) $batch->quantity_remaining + $back;
            $batch->save();
            BatchMovement::record($batch, $back, 'doc_reversal', $doc);
        }

        // 2. Hapus batch yang dibuat dokumen (riwayat mutasinya ikut terhapus; riwayat dokumen ada di baris dokumen + audit).
        StockBatch::where('stock_document_id', $doc->id)->delete();
        PhysicalStockLog::where('stock_document_id', $doc->id)->delete();

        // 3. Jurnal: pembalik di tanggal asli, lalu jurnal lama digeser referensinya supaya referensi utama bebas.
        $types = [StockDocument::class];
        foreach (Entity::pluck('id') as $id) {
            $types[] = StockDocument::class . ':own' . $id;
        }
        $entries = JournalEntry::with('lines')->whereIn('reference_type', $types)->where('reference_id', $doc->id)->get();
        foreach ($entries as $e) {
            $lines = [];
            foreach ($e->lines as $n => $l) {
                $lines[] = ['account_id' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit,
                    'memo' => 'Pembalik ubah/batal dokumen stok ' . $doc->number, 'sort_order' => $n + 1];
            }
            $this->journalService->createEntry([
                'entity_id' => $e->entity_id,
                'reference_type' => JournalEntry::class,
                'reference_id' => $e->id,
                'entry_date' => $e->entry_date->format('Y-m-d'),
                'posting_period' => $e->posting_period,
                'description' => 'Pembalik dokumen stok ' . $doc->number,
                'created_by' => auth()->id(),
            ], $lines);
            $e->update(['reference_type' => $e->reference_type . ':diganti', 'reference_id' => $e->id]);
        }
    }

    // ───────────────────────── pembantu ─────────────────────────

    private function fail(array $rows): never
    {
        $first = $rows[0];
        throw new StockDocumentException(
            count($rows) === 1 ? "Baris " . ($first['row'] + 1) . " ({$first['product']}): {$first['message']}"
                : count($rows) . ' baris bermasalah, perbaiki yang ditandai merah. Pertama: baris ' . ($first['row'] + 1) . " ({$first['product']}): {$first['message']}",
            $rows
        );
    }

    private function snapshot(StockDocument $doc): array
    {
        return [
            'number' => $doc->number, 'doc_date' => $doc->doc_date->format('Y-m-d'), 'warehouse_id' => $doc->warehouse_id,
            'to_warehouse_id' => $doc->to_warehouse_id, 'entity_id' => $doc->entity_id, 'note' => $doc->note,
            'items' => StockDocumentItem::where('stock_document_id', $doc->id)->orderBy('sort_order')
                ->get(['product_id', 'qty', 'unit_price', 'opening_mode'])->toArray(),
        ];
    }

    private function audit(string $action, StockDocument $doc, ?array $old, ?array $new, ?int $userId): void
    {
        AuditLog::create([
            'user_id' => $userId, 'action' => $action, 'module' => 'Dokumen Stok',
            'subject_type' => StockDocument::class, 'subject_id' => $doc->id,
            'old_values' => $old, 'new_values' => $new, 'ip_address' => request()?->ip(),
        ]);
    }

    /** Sama dengan WarehouseController::lastKnownCost: [unit_cost, purchase_price] batch terakhir, lalu HPP produk. */
    private function lastKnownCost(Product $product): array
    {
        $b = StockBatch::where('product_id', $product->id)
            ->whereRaw('COALESCE(unit_cost, purchase_price, 0) > 0')
            ->orderByDesc('received_at')->orderByDesc('id')->first();
        if ($b) {
            $uc = (float) ($b->unit_cost ?? $b->purchase_price);

            return [$uc, (float) ($b->purchase_price ?: $uc)];
        }
        $hpp = (float) ($product->hpp ?? 0);

        return [$hpp, $hpp];
    }

    /** Sama dengan WarehouseController::resolveBatchOwnerId (aturan pemilik batch K95b). */
    private function resolveBatchOwnerId(Product $product, $requested = null): int
    {
        if ($requested) {
            $kind = Entity::whereKey($requested)->value('kind');
            if (in_array($kind, [Entity::KIND_OWNER, Entity::KIND_OPENING], true)) {
                return (int) $requested;
            }
            if ($kind === Entity::KIND_SHARED) {
                throw new \InvalidArgumentException('Pemilik barang harus salah satu pemilik (MSY/BLM/DNL) atau Saldo Awal.');
            }
        }
        $hasOpening = StockBatch::where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->whereIn('entity_id', Entity::where('kind', Entity::KIND_OPENING)->pluck('id'))
            ->exists();
        if ($hasOpening) {
            return Entity::opening()->id;
        }

        return StockBatch::where('product_id', $product->id)
            ->whereIn('entity_id', Entity::owners()->pluck('id'))
            ->orderByDesc('received_at')->orderByDesc('id')
            ->value('entity_id')
            ?? Entity::where('code', 'MSY')->value('id')
            ?? throw new \RuntimeException('Entitas pemilik MSY tidak ditemukan; jalankan migrasi.');
    }
}
