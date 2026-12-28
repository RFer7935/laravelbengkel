<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockBatch;
use App\Models\SaleItemBatch;
use App\Models\PhysicalStockLog;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class StockCardService
{
    // KONTRAK (K120): setiap nilai physical_stock_logs.event_type yang ditulis di app/ WAJIB
    // terklasifikasi di salah satu daftar di bawah; tes StockCardEventGuardTest menggagalkan
    // build bila ada event baru yang belum dimasukkan. Satu gerakan fisik tampil tepat sekali.
    //
    // MUTASI: baris log menjadi baris kartu (mengubah qty) dan ikut saldo awal sebelum date_from.
    // Event yang gerakannya sudah terwakili tabel batch TIDAK boleh di sini (double count).
    public const MUTASI_EVENTS = [
        'opname_shortage', 'bundle_assembly', 'void_sale', 'sale_return', 'purchase_return', 'transfer_out', 'transfer_in',
        'stock_move_out',    // Item Keluar (endpoint stok maupun dokumen stok)
        'adjust_shortage',   // penyesuaian stok inline (kurang)
        'opening_exhausted', // Saldo Awal dinolkan
        'restore_orphaned',  // pemulihan stok yatim (stok naik tanpa batch baru)
    ];

    // INFO: tampil di kartu tetapi tidak mengubah jumlah, jadi bukan bagian saldo awal.
    public const INFO_EVENTS = ['rack_transfer', 'void_damaged', 'damaged_retur', 'damaged_buang']; // K130: void barang Rusak, qty 0 (penjualan asli tetap tercatat sebagai keluar)

    // BATCH: stok masuk yang sudah muncul sebagai baris dari stock_batches ("Item Masuk", "Opname Lebih", dst.).
    // Log-nya hanya rujukan jurnal; menampilkannya lagi = double count.
    // stock_move_opname = event lama (qty log salah tanda), kini opname lewat endpoint stok memakai opname_surplus/shortage.
    public const BATCH_EVENTS = ['opname_surplus', 'stock_move_in', 'adjust_surplus', 'stock_move_opname'];

    private const LOG_EVENTS = [...self::MUTASI_EVENTS, ...self::INFO_EVENTS];
    private const AwalEvents = self::MUTASI_EVENTS;

    private const EVENT_LABELS = [
        'opname_shortage'   => 'Opname Shortage',
        'rack_transfer'     => 'Transfer Rak',
        'bundle_assembly'   => 'Assembly Bundling',
        'void_sale'         => 'Void Transaksi (Stok Kembali)',
        'void_damaged'      => 'Rusak (Void, Tidak Kembali ke Stok)',
        'damaged_retur'     => 'Rusak Diretur ke Supplier',
        'damaged_buang'     => 'Rusak Dibuang',
        'sale_return'       => 'Retur Konsumen (Stok Kembali)',
        'purchase_return'   => 'Retur ke Supplier',
        'transfer_out'      => 'Transfer Keluar',
        'transfer_in'       => 'Transfer Masuk',
        'stock_move_out'    => 'Item Keluar',
        'adjust_shortage'   => 'Penyesuaian Stok (Kurang)',
        'opening_exhausted' => 'Saldo Awal Dinolkan',
        'restore_orphaned'  => 'Pemulihan Stok',
    ];

    // Batch hasil transfer gudang (batch_code TRF-%) tidak dihitung sebagai penerimaan: transfer dibaca dari log.
    private const TRF = 'TRF-%';

    /** Jenis dokumen sumber untuk tombol Lihat/Ubah di kartu stok (dari physical_stock_logs.reference_type). */
    private static function logSourceType(?string $referenceType): string
    {
        return match ($referenceType) {
            \App\Models\Sale::class            => 'sale',
            \App\Models\SalesReturn::class     => 'sale_return',
            \App\Models\GoodsReturn::class     => 'purchase_return',
            'StockOpname'                       => 'opname',
            'StockTransfer', 'StockMove'        => 'transfer',
            'StockAdjust'                       => 'adjustment',
            'StockDocument'                     => 'stock_document',
            default                             => 'other',
        };
    }

    /**
     * K225: alasan retur ke supplier per baris log, dibaca dari goods_return_items (berlaku juga untuk retur lama).
     * storeReturn menulis item berbatch dan lognya berurutan, jadi log ke-n = item ke-n per retur + produk.
     * Bila jumlah/qty tak cocok, alasan hanya dipakai kalau semua item retur itu beralasan sama; tak pernah menebak.
     *
     * @return array<int,string> id log => alasan
     */
    private function returnReasons(int $productId, \Illuminate\Support\Collection $logs): array
    {
        $isReturn = fn ($l) => $l->event_type === 'purchase_return' && $l->reference_type === \App\Models\GoodsReturn::class;
        $ids = $logs->filter($isReturn)->pluck('reference_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $items = DB::table('goods_return_items')
            ->whereIn('goods_return_id', $ids)->where('product_id', $productId)->whereNotNull('stock_batch_id')
            ->orderBy('id')->get(['goods_return_id', 'quantity', 'reason'])->groupBy('goods_return_id');
        // Tanpa filter gudang/tanggal: saudara log yang tersaring tak boleh menggeser pasangan.
        $allLogs = DB::table('physical_stock_logs')
            ->where('product_id', $productId)->where('event_type', 'purchase_return')
            ->where('reference_type', \App\Models\GoodsReturn::class)->whereIn('reference_id', $ids)
            ->orderBy('id')->get(['id', 'reference_id', 'qty_change'])->groupBy('reference_id');

        $out = [];
        foreach ($allLogs as $returnId => $returnLogs) {
            $rows = $items->get($returnId, collect())->values();
            $reasons = $rows->map(fn ($r) => trim((string) $r->reason));
            $paired = $rows->count() === $returnLogs->count()
                && $returnLogs->values()->every(fn ($l, $i) => abs(abs((float) $l->qty_change) - (float) $rows[$i]->quantity) < 0.0001);
            $same = $reasons->unique()->count() === 1 ? $reasons->first() : '';
            foreach ($returnLogs->values() as $i => $log) {
                $reason = $paired ? $reasons[$i] : $same;
                if ($reason !== '') {
                    $out[$log->id] = $reason;
                }
            }
        }

        return $out;
    }

    /**
     * Get stock card ledger entries for a product.
     *
     * @param int $productId
     * @param int|null $warehouseId
     * @param string|null $dateFrom (Y-m-d)
     * @param string|null $dateTo (Y-m-d)
     * @return array
     */
    public function getStockCard(int $productId, ?int $warehouseId = null, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $product = Product::with(['baseUnit:id,name,abbreviation', 'category:id,name', 'rackLocation:id,code'])->findOrFail($productId);

        $dateFrom = $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : null;
        $dateTo   = $dateTo ? Carbon::parse($dateTo)->endOfDay() : null;

        // 1. Calculate Beginning Stock (Saldo Awal) before $dateFrom
        $beginningStock = 0;
        if ($dateFrom) {
            // Incoming before $dateFrom
            $inBefore = DB::table('stock_batches')
                ->where('product_id', $productId)
                ->where('received_at', '<', $dateFrom)
                ->where(fn ($q) => $q->whereNull('batch_code')->orWhere('batch_code', 'not like', self::TRF));
            if ($warehouseId) $inBefore->where('warehouse_id', $warehouseId);
            $totalInBefore = (float) $inBefore->sum('quantity_received');

            // Outgoing before $dateFrom (via sale_item_batches -> stock_batches)
            $outBefore = DB::table('sale_item_batches as sib')
                ->join('stock_batches as sb', 'sib.stock_batch_id', '=', 'sb.id')
                ->join('sale_items as si', 'sib.sale_item_id', '=', 'si.id')
                ->join('sales as s', 'si.sale_id', '=', 's.id')
                ->where('sb.product_id', $productId)
                ->where('s.created_at', '<', $dateFrom); // K127: tanpa filter status, sale_item_batches = stok yang benar-benar terpotong
            if ($warehouseId) $outBefore->where('sb.warehouse_id', $warehouseId);
            $totalOutBefore = (float) $outBefore->sum('sib.quantity_deducted');

            // Include physical stock logs adjustment before $dateFrom (opname_shortage, void_sale, bundle_assembly, sales/purchase returns)
            $logAdjBeforeQuery = DB::table('physical_stock_logs')
                ->where('product_id', $productId)
                ->whereIn('event_type', self::AwalEvents)
                ->where('created_at', '<', $dateFrom);
            if ($warehouseId) $logAdjBeforeQuery->where('warehouse_id', $warehouseId);
            $logAdjBefore = (float) $logAdjBeforeQuery->sum('qty_change');

            $beginningStock = $totalInBefore - $totalOutBefore + $logAdjBefore;
        }

        // 2. Fetch Movements within range (or all if dateFrom is null)
        $movements = collect();

        // A. Goods Receiving & Stock Opname Surplus (from stock_batches)
        $batchQuery = DB::table('stock_batches as sb')
            ->leftJoin('goods_receivings as gr', 'sb.receiving_id', '=', 'gr.id')
            ->leftJoin('suppliers as sup', 'sb.supplier_id', '=', 'sup.id')
            ->leftJoin('stock_documents as sd', 'sb.stock_document_id', '=', 'sd.id')
            ->leftJoin('users as u_gr', 'gr.received_by', '=', 'u_gr.id')
            ->leftJoin('users as u_sd', 'sd.created_by', '=', 'u_sd.id')
            ->leftJoin('warehouses as w', 'sb.warehouse_id', '=', 'w.id')
            ->select(
                'sb.id as ref_id',
                'sb.stock_document_id',
                'sd.number as doc_number',
                'sd.type as sd_type',
                'sd.status as sd_status',
                'sb.received_at as date',
                'sb.warehouse_id',
                'w.name as warehouse_name',
                'sb.receiving_id',
                'sb.quantity_received as qty_in',
                DB::raw('0 as qty_out'),
                DB::raw('COALESCE(sb.unit_cost, sb.purchase_price) as hpp'),
                'gr.receipt_number',
                'sup.name as party_name',
                DB::raw("COALESCE(u_gr.name, u_sd.name, (SELECT u_bm.name FROM batch_movements bm JOIN users u_bm ON u_bm.id = bm.user_id WHERE bm.stock_batch_id = sb.id ORDER BY bm.id ASC LIMIT 1)) as user_name"),
                // Label menurut asal batch: bon, impor stok awal, dokumen Item Masuk, opname/penyesuaian (jejak di batch_movements); sisanya Stok Masuk.
                DB::raw("CASE WHEN sb.receiving_id IS NOT NULL THEN 'Penerimaan Bon' WHEN sb.batch_code = 'STOK-AWAL' THEN 'Stok Awal (Impor)' WHEN sb.stock_document_id IS NOT NULL THEN 'Item Masuk' WHEN EXISTS (SELECT 1 FROM batch_movements bm WHERE bm.stock_batch_id = sb.id AND bm.type = 'in_opname') THEN 'Opname Lebih' WHEN EXISTS (SELECT 1 FROM batch_movements bm WHERE bm.stock_batch_id = sb.id AND bm.type = 'in_adjust') THEN 'Penyesuaian Stok (Lebih)' ELSE 'Stok Masuk' END as type"),
                DB::raw("CASE WHEN sb.batch_code = 'STOK-AWAL' THEN 'Stok awal dari impor master data' WHEN sb.stock_document_id IS NOT NULL THEN CONCAT('Item Masuk: ', COALESCE(sd.number, CONCAT('Dokumen #', sb.stock_document_id)), COALESCE(CONCAT(' | Catatan: ', NULLIF(sd.note, '')), '')) ELSE CONCAT('Penerimaan: ', COALESCE(gr.receipt_number, CONCAT('Batch #', sb.id)), ' | Supplier: ', COALESCE(sup.name, '-')) END as description")
            )
            ->where('sb.product_id', $productId)
            ->where(fn ($q) => $q->whereNull('sb.batch_code')->orWhere('sb.batch_code', 'not like', self::TRF));

        if ($warehouseId) $batchQuery->where('sb.warehouse_id', $warehouseId);
        if ($dateFrom)  $batchQuery->where('sb.received_at', '>=', $dateFrom);
        if ($dateTo)    $batchQuery->where('sb.received_at', '<=', $dateTo);

        foreach ($batchQuery->get() as $item) {
            $movements->push([
                'date'         => $item->date,
                'type'         => $item->type,
                'document_no'  => $item->receipt_number ?? $item->doc_number ?? ('BATCH-' . $item->ref_id),
                'source_type'  => $item->receiving_id ? 'receiving' : ($item->stock_document_id ? 'stock_document' : 'stock_in'),
                'source_id'    => $item->receiving_id ?: ($item->stock_document_id ?: (int) $item->ref_id),
                'doc_type'     => $item->sd_type,
                'doc_status'   => $item->sd_status,
                'party_name'   => $item->party_name ?? '-',
                'user_name'    => $item->user_name ?: '-',
                'entity_name'  => $item->warehouse_name ?? '-',
                'qty_in'       => (float) $item->qty_in,
                'qty_out'      => 0,
                'hpp'          => (float) $item->hpp,
                'description'  => $item->description,
            ]);
        }

        // B. POS Sales Outgoing (from sale_item_batches)
        $saleQuery = DB::table('sale_item_batches as sib')
            ->join('stock_batches as sb', 'sib.stock_batch_id', '=', 'sb.id')
            ->join('sale_items as si', 'sib.sale_item_id', '=', 'si.id')
            ->join('sales as s', 'si.sale_id', '=', 's.id')
            ->leftJoin('customers as c', 's.customer_id', '=', 'c.id')
            ->leftJoin('users as u_cashier', 's.cashier_id', '=', 'u_cashier.id')
            ->leftJoin('users as u_creator', 's.created_by', '=', 'u_creator.id')
            ->leftJoin('warehouses as w', 'sb.warehouse_id', '=', 'w.id')
            ->select(
                's.id as ref_id',
                's.created_at as date',
                's.status as sale_status',
                'sb.warehouse_id',
                'w.name as warehouse_name',
                DB::raw('0 as qty_in'),
                'sib.quantity_deducted as qty_out',
                'sib.hpp_at_sale as hpp',
                's.invoice_number',
                'c.name as party_name',
                DB::raw('COALESCE(u_cashier.name, u_creator.name) as user_name'),
                DB::raw("CASE WHEN s.status = 'in_progress' THEN 'Bon Pengerjaan (dikerjakan)' WHEN s.status = 'completed' AND s.bon_status IN ('pending', 'hutang', 'dp') THEN 'Bon Pending (belum lunas)' WHEN s.status = 'cancelled' THEN 'Bon Dibatalkan (stok belum kembali)' ELSE 'Penjualan POS' END as type"),
                DB::raw("CASE WHEN s.status = 'in_progress' OR (s.status = 'completed' AND s.bon_status IN ('pending', 'hutang', 'dp')) THEN 1 ELSE 0 END as is_pending"),
                DB::raw("CONCAT('Faktur POS: ', s.invoice_number, ' | Customer: ', COALESCE(c.name, 'Umum')) as description")
            )
            ->where('sb.product_id', $productId); // K127: semua status; bon pending/pengerjaan sudah memotong stok, baris sale_item_batches hilang bila bon diubah (releaseForEdit)

        if ($warehouseId) $saleQuery->where('sb.warehouse_id', $warehouseId);
        if ($dateFrom)  $saleQuery->where('s.created_at', '>=', $dateFrom);
        if ($dateTo)    $saleQuery->where('s.created_at', '<=', $dateTo);

        foreach ($saleQuery->get() as $item) {
            $movements->push([
                'date'         => $item->date,
                'type'         => $item->type,
                'document_no'  => $item->invoice_number,
                'source_type'  => 'sale',
                'source_id'    => (int) $item->ref_id,
                'doc_status'   => $item->sale_status,
                'party_name'   => $item->party_name ?? 'Umum',
                'user_name'    => $item->user_name ?: '-',
                'entity_name'  => $item->warehouse_name ?? '-',
                'qty_in'       => 0,
                'qty_out'      => (float) $item->qty_out,
                'hpp'          => (float) $item->hpp,
                'description'  => $item->description,
                'is_pending'   => (bool) $item->is_pending, // K127: kartu menampilkan baris kuning
            ]);
        }

        // C. Physical Stock Logs (Opname Shortage, Transfers, etc.)
        $logQuery = DB::table('physical_stock_logs as psl')
            ->leftJoin('warehouses as w', 'psl.warehouse_id', '=', 'w.id')
            ->leftJoin('users as u', 'psl.user_id', '=', 'u.id')
            ->leftJoin('stock_documents as sd', function ($j) {
                $j->on('sd.id', '=', DB::raw("COALESCE(psl.stock_document_id, CASE WHEN psl.reference_type = 'StockDocument' THEN psl.reference_id ELSE NULL END)"));
            })
            ->leftJoin('users as u_sd', 'sd.created_by', '=', 'u_sd.id')
            ->select(
                'psl.id',
                'psl.created_at as date',
                'psl.warehouse_id',
                'w.name as warehouse_name',
                'psl.event_type',
                'psl.reference_type',
                'psl.reference_id',
                'psl.stock_document_id',
                'psl.qty_change',
                'psl.notes',
                'u.name as party_name',
                'sd.type as sd_type',
                'sd.status as sd_status',
                'u_sd.name as sd_user_name'
            )
            ->where('psl.product_id', $productId)
            ->whereIn('psl.event_type', self::LOG_EVENTS);

        if ($warehouseId) $logQuery->where('psl.warehouse_id', $warehouseId);
        if ($dateFrom)  $logQuery->where('psl.created_at', '>=', $dateFrom);
        if ($dateTo)    $logQuery->where('psl.created_at', '<=', $dateTo);

        $logs = $logQuery->get();
        $returnReasons = $this->returnReasons($productId, $logs); // K225

        foreach ($logs as $item) {
            $qtyChange = (float) $item->qty_change;
            if ($qtyChange == 0.0 && !in_array($item->event_type, self::INFO_EVENTS, true)) {
                continue; // log tanpa perubahan jumlah bukan gerakan stok
            }
            $qtyIn  = $qtyChange > 0 ? $qtyChange : 0;
            $qtyOut = $qtyChange < 0 ? abs($qtyChange) : 0;

            $typeLabel = self::EVENT_LABELS[$item->event_type] ?? 'Penyesuaian Fisik';
            $srcType = ($item->stock_document_id || $item->reference_type === 'StockDocument')
                ? 'stock_document'
                : self::logSourceType($item->reference_type);
            $srcId = $item->reference_id ? (int) $item->reference_id : ($item->stock_document_id ? (int) $item->stock_document_id : null);

            $movements->push([
                'date'         => $item->date,
                'type'         => $typeLabel,
                'document_no'  => 'LOG-' . $item->id,
                'source_type'  => $srcType,
                'source_id'    => $srcId,
                'doc_type'     => $item->sd_type,
                'doc_status'   => $item->sd_status,
                'party_name'   => $item->party_name ?? 'System',
                'user_name'    => $item->party_name ?: ($item->sd_user_name ?: '-'),
                'entity_name'  => $item->warehouse_name ?? '-',
                'qty_in'       => $qtyIn,
                'qty_out'      => $qtyOut,
                'hpp'          => 0,
                'description'  => ($item->notes ?? $typeLabel)
                    . (isset($returnReasons[$item->id]) ? ' | Alasan: ' . $returnReasons[$item->id] : ''),
            ]);
        }

        // D. Bon CBD yang barangnya belum datang: baris info "Dalam Perjalanan", TIDAK mengubah saldo.
        // Begitu datang, batch-nya muncul sebagai "Penerimaan Bon" dan baris ini hilang dengan sendirinya.
        $transitQuery = DB::table('goods_receiving_items as gi')
            ->join('goods_receivings as gr', 'gi.receiving_id', '=', 'gr.id')
            ->leftJoin('suppliers as sup', 'gr.supplier_id', '=', 'sup.id')
            ->leftJoin('users as u_gr', 'gr.received_by', '=', 'u_gr.id')
            ->leftJoin('warehouses as w', 'gr.warehouse_id', '=', 'w.id')
            ->where('gi.product_id', $productId)
            ->where('gr.arrival_status', 'in_transit')
            ->select('gr.id as receiving_id', 'gr.receipt_number', 'gr.received_date', 'gr.warehouse_id', 'w.name as warehouse_name', 'sup.name as party_name', 'u_gr.name as user_name', 'gi.quantity_in_base_unit as qty');
        if ($warehouseId) $transitQuery->where('gr.warehouse_id', $warehouseId);
        if ($dateFrom)  $transitQuery->where('gr.received_date', '>=', $dateFrom->toDateString());
        if ($dateTo)    $transitQuery->where('gr.received_date', '<=', $dateTo->toDateString());

        $unitName = $product->baseUnit?->abbreviation ?? 'pcs';
        foreach ($transitQuery->get() as $item) {
            $qty = (float) $item->qty;
            $movements->push([
                'date'         => Carbon::parse($item->received_date)->startOfDay()->toDateTimeString(),
                'type'         => 'Dalam Perjalanan',
                'document_no'  => $item->receipt_number,
                'source_type'  => 'receiving',
                'source_id'    => (int) $item->receiving_id,
                'party_name'   => $item->party_name ?? '-',
                'user_name'    => $item->user_name ?: '-',
                'entity_name'  => $item->warehouse_name ?? '-',
                'qty_in'       => 0,
                'qty_out'      => 0,
                'hpp'          => 0,
                'description'  => "Barang belum datang (CBD): {$qty} {$unitName} | Bon {$item->receipt_number} | Supplier: " . ($item->party_name ?? '-') . ' | belum masuk stok',
                'is_info'      => true,
                'info_qty'     => $qty,
            ]);
        }

        // 3. Sort Chronologically & Calculate Running Balance (Saldo Akhir)
        $sortedMovements = $movements->sortBy('date')->values();
        if (auth()->user() !== null && ! \App\Models\Product::hppVisibleTo(auth()->user())) { // K214
            $sortedMovements = $sortedMovements->map(fn ($m) => \Illuminate\Support\Arr::except($m, ['hpp']));
        }
        $runningBalance  = $beginningStock;

        $ledger = [];
        foreach ($sortedMovements as $mov) {
            $runningBalance += ($mov['qty_in'] - $mov['qty_out']);
            $mov['balance']  = $runningBalance;
            $ledger[] = $mov;
        }

        // --- Reconciliation data ---
        // actual_stock = Σ quantity_remaining with SAME warehouse filter as the
        // card. JANGAN use $product->total_stock: that accessor sums across ALL
        // warehouses and would emit false warnings when filtering a single warehouse.
        $actualStockQuery = DB::table('stock_batches')
            ->where('product_id', $productId);
        if ($warehouseId) {
            $actualStockQuery->where('warehouse_id', $warehouseId);
        }
        $actualStock = (float) $actualStockQuery->sum('quantity_remaining');

        $variance = (float) $runningBalance - $actualStock;

        // Reconciliation only meaningful when ending_stock (card run-rate balance)
        // can be compared to today's physical stock. A past date_to means the
        // card shows a historical snapshot that legitimately differs from today —
        // that is NOT a discrepancy. date_from is fine: beginning balance already
        // folds in everything before date_from, so ending_stock must still equal
        // current stock.
        $reconcilable = !($dateTo && $dateTo->lt(Carbon::today()));

        return [
            'product' => [
                'id'         => $product->id,
                'sku'        => $product->sku,
                'name'       => $product->name,
                'category'   => $product->category?->name ?? '-',
                'unit'       => $product->baseUnit?->abbreviation ?? 'pcs',
                'rack'       => $product->rackLocation?->code ?? '-',
                'total_stock'=> (float) $product->total_stock,
            ],
            'filters' => [
                'warehouse_id' => $warehouseId,
                'date_from' => $dateFrom?->format('Y-m-d'),
                'date_to'   => $dateTo?->format('Y-m-d'),
            ],
            'beginning_stock' => $beginningStock,
            'ending_stock'    => $runningBalance,
            'total_in'        => collect($ledger)->sum('qty_in'),
            'total_out'       => collect($ledger)->sum('qty_out'),
            'ledger'          => $ledger,
            'actual_stock'    => $actualStock,
            'variance'        => $variance,
            'reconcilable'    => $reconcilable,
        ];
    }
}
