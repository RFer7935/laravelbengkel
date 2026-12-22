<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Setting;
use App\Models\User;
use App\Services\FifoStockService;
use App\Services\PkpService;
use App\Services\SaleJournalService;
use App\Services\CustomerPaymentJournalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Exceptions\JournalException;

class SaleController extends Controller
{
    protected FifoStockService $fifoService;
    protected SaleJournalService $journalService;
    protected CustomerPaymentJournalService $paymentJournalService;

    public function __construct(FifoStockService $fifoService, SaleJournalService $journalService, CustomerPaymentJournalService $paymentJournalService)
    {
        $this->fifoService = $fifoService;
        $this->journalService = $journalService;
        $this->paymentJournalService = $paymentJournalService;
    }

    /**
     * List sales with optional date filter.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Sale::with(['customer', 'cashier', 'creator', 'mechanic', 'items.product:id,name', 'returns.items.saleItem.product:id,name']) // K99b; K162: catatan retur: itemBatches tidak dipakai daftar
            ->selectRaw(
                '*, COALESCE((SELECT SUM(ri.quantity_returned)
                    FROM returns r
                    JOIN return_items ri ON ri.return_id = r.id
                    WHERE r.sale_id = sales.id AND r.deleted_at IS NULL), 0) AS total_returned_qty'
            )
            ->orderByDesc('created_at')->orderByDesc('id');

        if ($request->filled('date')) {
            $query->whereDate('created_at', $request->input('date'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('mode')) {
            $query->where('mode', $request->input('mode'));
        }

        // bon langganan — cari bon aktif pelanggan & saring daftar tagihan per jatuh tempo.
        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->input('customer_id'));
        }
        if ($request->boolean('open_bon')) {
            $query->openBon();
        }
        if ($request->filled('due_date')) {
            $query->whereDate('due_date', $request->input('due_date'));
        }
        if ($request->filled('due_from')) {
            $query->whereDate('due_date', '>=', $request->input('due_from'));
        }
        if ($request->filled('due_to')) {
            $query->whereDate('due_date', '<=', $request->input('due_to'));
        }

        // K103a: cashier_id=me (kasir login) | all (default) | <id kasir>; kolom yang sama dengan kolom Kasir di Riwayat.
        $cashierFilter = (string) $request->input('cashier_id', 'all');
        if ($cashierFilter === 'me') {
            $query->where('cashier_id', $request->user()?->id ?? 0);
        } elseif (ctype_digit($cashierFilter)) {
            $query->where('cashier_id', (int) $cashierFilter);
        }

        if ($request->filled('q')) {
            $like = '%' . addcslashes($request->input('q'), '%_\\') . '%';
            $query->where(fn ($w) => $w->where('invoice_number', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhere('order_label', 'like', $like)
                ->orWhere('plate_number', 'like', $like));
        }

                // C11: Pegawai may only see sales where mechanic_id = their own employee id
        $user = $request->user();
        if ($user && $user->hasRole('pegawai')) {
            $employee = $user->employee;
            if ($employee) {
                $query->where('mechanic_id', $employee->id);
            }
        }

        // A1-summary: Dashboard figures endpoint — returns count + omzet excluding
        // voided/cancelled sales and returns, matching the admin dashboard which only counts
        // status='completed' as revenue. The caller (dashboard-cashier) uses this
        // for txCount + omzet while the table still uses ?summary=0 (default) to
        // show all rows including voided badges.
        // E32: omzet subtracts refunds from fully returned bon (contributes 0).
        if ($request->boolean('summary')) {
            $nonVoid = (clone $query)->whereNotIn('status', [Sale::STATUS_VOIDED, Sale::STATUS_CANCELLED]);

            $txCount = $nonVoid->count();

            // Get total sales grand_total without returns
            $grossOmzet = $nonVoid->sum('grand_total');

            // Returned value: SUM(debit) of 4-1600 (sales value) + 2-4110 (PPN) from SalesReturn journal entries
            $returnAccountCodes = ['4-1600', '2-4110'];
            $totalRefunds = DB::table('journal_entries as je')
                ->join('journal_lines as jl', 'jl.journal_entry_id', '=', 'je.id')
                ->join('chart_of_accounts as coa', 'coa.id', '=', 'jl.account_id')
                ->join('returns as r', 'r.id', '=', 'je.reference_id')
                ->whereNull('r.deleted_at') // K162
                ->join('sales as s', 's.id', '=', 'r.sale_id')
                // K95d/K95g: sisi pemilik retur (basis harga jual) ada di jurnal return_ic_<entitas>
                ->where(fn ($w) => $w->where('je.reference_type', SalesReturn::class)->orWhere('je.reference_type', 'like', 'return_ic_%'))
                ->whereIn('coa.code', $returnAccountCodes)
                ->where('jl.debit', '>', 0)
                ->whereIn('s.id', $nonVoid->pluck('id'))
                ->sum('jl.debit');

            return response()->json([
                'transactions' => $txCount,
                'omzet' => max(0, (float) ($grossOmzet - $totalRefunds)),
            ]);
        }

        // K99b: dengan ?page / ?per_page daftar dipaginasi di server (maks 100/halaman); badan tetap array,
        // total di header X-Total / X-Last-Page. Tanpa keduanya perilaku lama (semua baris sesuai filter).
        $paged = $request->filled('page') || $request->filled('per_page');
        if ($paged) {
            $perPage = max(1, min(100, (int) $request->input('per_page', 50)));
            $pg = $query->paginate($perPage);
            $rows = $pg->getCollection();
        } else {
            $rows = $query->get();
        }

        $sales = $rows->map(function ($sale) {
            $items = $sale->items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product?->name ?? $item->custom_print_name ?? 'Produk Dihapus',
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'unit_id' => $item->unit_id, // K96b: satuan jual (null = satuan dasar)
                    'unit_factor' => (float) ($item->unit_factor ?: 1),
                    'unit_name' => $item->unit_name,
                    'display_quantity' => $item->display_quantity,
                    'display_unit_price' => $item->display_unit_price,
                    'discount_amount' => (float) $item->discount_amount,
                    'subtotal' => (float) $item->subtotal,
                    'bundle_group' => $item->bundle_group, // K102b
                    'bundle_name' => $item->bundle_name,
                    'bundle_qty' => $item->bundle_qty !== null ? (float) $item->bundle_qty : null,
                    'pickup_date' => $item->pickup_date?->format('Y-m-d'),
                ];
            });
            return [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'customer_name' => $sale->customer_name ?? $sale->customer?->name ?? 'Umum',
                'customer_phone' => $sale->customer_phone,
                'cashier_name' => $sale->cashier?->name ?? 'Tidak diketahui',
                'created_by_name' => $sale->creator?->name,
                'order_label' => $sale->order_label,
                'mechanic_id' => $sale->mechanic_id,
                'mechanic_name' => $sale->mechanic?->name ?? null,
                'plate_number' => $sale->plate_number,
                'motorcycle_type' => $sale->motorcycle_type,
                'items' => $items,
                'subtotal' => (float) $sale->subtotal,
                'discount_amount' => (float) $sale->discount_amount,
                'tax_mode' => $sale->tax_mode,
                'tax_amount' => (float) $sale->tax_amount,
                'ppn_included' => $sale->priceIncludesPpn(), // K211
                'grand_total' => (float) $sale->grand_total,
                'payment_method' => $sale->payment_method,
                'cash_received' => (float) $sale->cash_received,
                'change_amount' => (float) $sale->change_amount,
                'status' => $sale->status,
                'bon_status' => $sale->bon_status,
                'due_date' => $sale->due_date?->format('Y-m-d'),
                'down_payment' => (float) $sale->down_payment,
                'notes' => $sale->notes,
                'split_payments' => $sale->split_payments,
                'void_reason' => $sale->void_reason,
                'created_at' => $sale->created_at->format('Y-m-d H:i:s'),
                'has_returns' => $sale->returns->isNotEmpty(), // K162: lencana "Ada retur"
                'return_notes' => $sale->returnNotes(),
                'is_fully_returned' => $sale->items->isNotEmpty()
                    && (float) $sale->total_returned_qty > 0
                    && (float) $sale->total_returned_qty >= (float) $sale->items->sum('quantity'),
            ];
        });

        $resp = response()->json($sales);
        if ($paged) {
            $resp->header('X-Total', $pg->total())->header('X-Last-Page', $pg->lastPage());
        }

        return $resp;
    }

    /**
     * K26: konteks kasir POS — pengguna login, daftar kasir se-lokasi, daftar gudang.
     */
    public function posContext(Request $request): JsonResponse
    {
        $user = $request->user()->load('warehouse');
        $cashiers = User::where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('name', 'kasir'))
            ->when($user->warehouse_id, fn ($q) => $q->where('warehouse_id', $user->warehouse_id))
            ->orderBy('name')->get(['id', 'name', 'username']);

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'warehouse_id' => $user->warehouse_id,
                'warehouse_name' => $user->warehouse?->name,
            ],
            'cashiers' => $cashiers,
            // T1: montir dari data pegawai aktif (bukan absensi hari ini, yang kosong di DB baru)
            'mechanics' => \App\Models\Employee::where('is_active', true)
                ->where(fn ($q) => $q->where('position', 'like', '%mekanik%')->orWhere('position', 'like', '%montir%')->orWhere('position', 'like', '%mechanic%'))
                ->orderBy('name')->get(['id', 'name']),
            'warehouses' => \App\Models\Warehouse::orderBy('id')->get(['id', 'name']),
        ]);
    }

    /**
     * Show single sale with full detail.
     */
    public function show(Sale $sale, Request $request): JsonResponse
    {
        $sale->load(['customer', 'cashier', 'mechanic', 'voidedBy', 'items.product.barcodes', 'items.product.rackLocation', 'items.product.racks.rack', 'items.itemBatches.stockBatch.entity']);

        $data = $sale->toArray();
        $whId = $request->user()?->warehouse_id ? (int) $request->user()->warehouse_id : null;
        // K96b: daftar satuan jual per baris, untuk memulihkan pemilih satuan saat Ubah Bon.
        foreach ($sale->items as $i => $it) {
            $prod = $it->product;
            $data['items'][$i]['sale_units'] = $prod?->saleUnits() ?? [];
            $data['items'][$i]['het_price'] = $prod?->het_price !== null ? (float) $prod->het_price : null;
            $rackCode = null;
            if ($prod) {
                if ($whId) {
                    $rackCode = $prod->racks->firstWhere('warehouse_id', $whId)?->rack?->code;
                }
                if (! $rackCode) {
                    $rackCode = $prod->rackLocation?->code;
                }
                if (! $rackCode) {
                    $codes = $prod->racks->map(fn ($r) => $r->rack?->code)->filter()->unique()->values()->all();
                    if ($codes !== []) {
                        $rackCode = implode(', ', $codes);
                    }
                }
            }
            $data['items'][$i]['rack_code'] = $rackCode;
        }

        $data['ppn_included'] = $sale->priceIncludesPpn(); // K211

        // K162: catatan "Diretur: ..." untuk detail dan nota.
        $data['return_notes'] = $sale->returnNotes();
        $data['has_returns'] = $data['return_notes'] !== [];

        // K60: sisa tagihan terkini (sudah memperhitungkan pelunasan) untuk struk bon belum lunas.
        if ($sale->bon_status !== 'lunas') {
            $data['outstanding'] = (float) $this->paymentJournalService->outstandingFor($sale)['outstanding'];
        }

        if (!($request->user() && $request->user()->hasRole('super_admin'))) {
            $data = $this->stripCostFields($data);
        }

        return response()->json($data);
    }

    /**
     * K133: nota sebagai PDF (tombol "Simpan PDF" di Preview Nota POS) untuk dikirim ke konsumen.
     * Isi sama dengan pratinjau layar; tanpa HPP/batch (hanya kolom tampilan yang dibaca view).
     */
    public function pdf(Sale $sale)
    {
        $sale->load(['customer', 'cashier', 'items.product.barcodes']);

        $outstanding = $sale->bon_status !== 'lunas'
            ? (float) $this->paymentJournalService->outstandingFor($sale)['outstanding']
            : null;

        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($sale->invoice_number ?: $sale->id));

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('exports.sale-receipt-pdf', [
            'sale' => $sale,
            'cfg' => \App\Support\ReceiptSettings::all(),
            'outstanding' => $outstanding,
        ])->setPaper('a5', 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'sans-serif')
            ->download($name . '.pdf');
    }

    /**
     * K92i: pratinjau bon read-only untuk Kartu Stok (gudang tidak punya akses POS).
     * Hanya kolom tampilan; tanpa HPP/modal, batch, atau data kontak pelanggan.
     */
    public function preview(Sale $sale): JsonResponse
    {
        $sale->load(['customer', 'items.product.barcodes']);

        return response()->json([
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'created_at' => $sale->created_at?->format('Y-m-d H:i:s'),
            'customer_name' => $sale->customer_name ?? $sale->customer?->name ?? 'Umum',
            'status' => $sale->status,
            'bon_status' => $sale->bon_status,
            'subtotal' => (float) $sale->subtotal,
            'discount_amount' => (float) $sale->discount_amount,
            'tax_rate' => (float) $sale->tax_rate,
            'tax_amount' => (float) $sale->tax_amount,
            'ppn_included' => $sale->priceIncludesPpn(), // K211
            'grand_total' => (float) $sale->grand_total,
            'items' => $sale->items->map(fn ($i) => [
                'product_name' => $i->custom_print_name ?: ($i->product?->name ?? 'Produk Dihapus'),
                'image_url' => $i->product?->image_url,
                'barcode' => $i->product?->barcodes->first()?->barcode,
                'quantity' => (float) $i->quantity,
                'unit_price' => (float) $i->unit_price,
                'unit_name' => $i->unit_name,
                'display_quantity' => $i->display_quantity,
                'display_unit_price' => $i->display_unit_price,
                'discount_amount' => (float) $i->discount_amount,
                'subtotal' => (float) $i->subtotal,
                'bundle_group' => $i->bundle_group, // K102b
                'bundle_name' => $i->bundle_name,
                'bundle_qty' => $i->bundle_qty !== null ? (float) $i->bundle_qty : null,
            ])->values(),
        ]);
    }

    /**
     * K96b: Kartu Stok produk untuk modal POS (kasir tidak punya akses halaman gudang). Read-only,
     * data sama dengan Laporan Stok -> Kartu Stok; tanpa warehouse_id = semua gudang.
     */
    public function stockCard(Request $request): JsonResponse
    {
        $v = $request->validate([
            'product_id' => 'required|exists:products,id',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
        ]);

        return response()->json([
            'success' => true,
            'data' => (new \App\Services\StockCardService())->getStockCard(
                (int) $v['product_id'], isset($v['warehouse_id']) ? (int) $v['warehouse_id'] : null, $v['date_from'] ?? null, $v['date_to'] ?? null
            ),
        ]);
    }

    /**
     * K96b: satuan jual baris -> [faktor ke satuan dasar, kolom satuan untuk sale_items].
     * Tanpa unit_id / satuan dasar = [1, []]. Stok, HPP LIFO, retur, jurnal memakai qty dasar (qty x faktor).
     */
    /**
     * K97c: bagian kena PPN (0..1) tiap baris keranjang menurut simulasi LIFO + saklar PKP entitas.
     * Kosong bila semua entitas PKP (bagian = 1, tanpa kueri tambahan). $credit: stok bon lama yang dianggap kembali.
     *
     * @return array<int, float>
     */
    /** K129: pengguna ber-gudang hanya memotong stok gudangnya; tanpa gudang (admin) = semua gudang. */
    private function sellWarehouseId(): ?int
    {
        $id = request()->user()?->warehouse_id;

        return $id ? (int) $id : null;
    }

    private function pkpShares(array $items, array $credit = [], bool $lock = false): array
    {
        if (PkpService::allPkp()) {
            return [];
        }
        $lines = [];
        foreach ($items as $i => $item) {
            $product = Product::findOrFail($item['product_id']);
            [$factor] = $this->saleUnitFor($product, $item, $i);
            $lines[$i] = ['product_id' => $product->id, 'quantity' => (float) $item['quantity'] * $factor];
        }

        return app(PkpService::class)->lineShares($lines, $credit, $lock, $this->sellWarehouseId());
    }

    /**
     * K97c: pratinjau PKP keranjang POS (baca saja: tanpa kunci, tanpa tulis). Bagian per baris searah urutan items.
     */
    public function pkpPreview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.0001',
            'items.*.unit_id' => 'nullable|integer|exists:units,id',
            'sale_id' => 'nullable|integer|exists:sales,id', // K211: Ubah Bon, stok bon itu dianggap kembali
        ]);
        $sale = empty($validated['sale_id']) ? null : Sale::with('items.itemBatches')->findOrFail($validated['sale_id']);
        if ($b = \App\Models\ClosedPeriod::blocked($sale?->created_at ?? now())) { // K97d: tahun tertutup ditolak sebelum hitungan PPN
            return $b;
        }
        if ($sale && ($deny = $this->editDenied($request, $sale))) {
            return $deny;
        }
        $shares = $this->pkpShares($validated['items'], $sale ? $this->stockCredit($sale) : []);

        return response()->json([
            'all_pkp' => $shares === [],
            'shares' => array_map(fn ($i) => $shares[$i] ?? 1.0, array_keys($validated['items'])),
            'service_share' => $shares === [] ? 1.0 : app(PkpService::class)->serviceShare(),
        ]);
    }

    /** K211: boleh tidaknya pengguna mengubah bon ini (dipakai Ubah Bon dan pratinjau PPN-nya). */
    private function editDenied(Request $request, Sale $sale): ?JsonResponse
    {
        if ($block = $sale->editBlock()) { // K122: aturan Ubah Bon satu tempat (Sale::editBlock), sama dengan tombol di POS
            return response()->json(['message' => $block[0], 'error_code' => $block[1]], 422);
        }
        // Bon pengerjaan yang masih dikerjakan boleh diubah pemegang izin bon_pengerjaan; selain itu wajib ubah_bon_penjualan.
        $openJob = $sale->mode === Sale::MODE_INSTALL && $sale->status === Sale::STATUS_IN_PROGRESS;
        if (! $request->user()->hasAnyPermission($openJob ? ['bon_pengerjaan', 'ubah_bon_penjualan'] : ['ubah_bon_penjualan'])) {
            return response()->json(['message' => 'Anda tidak punya izin mengubah bon ini.', 'error_code' => 'forbidden'], 403);
        }

        return null;
    }

    /** K97c: stok batch yang dipakai bon lama (dianggap kembali saat simulasi bagian PKP). @return array<int, float> */
    private function stockCredit(Sale $sale): array
    {
        $credit = [];
        foreach ($sale->items as $item) {
            foreach ($item->itemBatches as $ib) {
                $credit[$ib->stock_batch_id] = ($credit[$ib->stock_batch_id] ?? 0) + (float) $ib->quantity_deducted;
            }
        }

        return $credit;
    }

    /** K102b: penanda kelompok paket bundling pada baris komponen (kosong = baris biasa). */
    private function bundleCols(array $item): array
    {
        if (empty($item['bundle_group'])) {
            return [];
        }

        return [
            'bundle_group' => $item['bundle_group'],
            'bundle_product_id' => $item['bundle_product_id'] ?? null,
            'bundle_name' => $item['bundle_name'] ?? null,
            'bundle_qty' => $item['bundle_qty'] ?? null,
        ];
    }

    private function saleUnitFor(Product $product, array $item, int $index): array
    {
        $unitId = (int) ($item['unit_id'] ?? 0);
        if ($unitId <= 0 || $unitId === (int) $product->base_unit_id) {
            return [1.0, []];
        }
        $unit = collect($product->saleUnits())->firstWhere('unit_id', $unitId);
        if (! $unit) {
            throw ValidationException::withMessages(["items.$index.unit_id" => ['Satuan jual tidak valid untuk produk ' . $product->name . '.']]);
        }

        return [(float) $unit['factor'], ['unit_id' => $unitId, 'unit_factor' => $unit['factor'], 'unit_name' => $unit['name']]];
    }

    private function stripCostFields(array $data): array
    {
        if (isset($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as &$item) {
                if (is_array($item)) {
                    // Strip hpp from nested product
                    if (isset($item['product']) && is_array($item['product'])) {
                        unset($item['product']['hpp']);
                    }

                    // Strip cost fields from item_batches
                    if (isset($item['item_batches']) && is_array($item['item_batches'])) {
                        foreach ($item['item_batches'] as &$batch) {
                            if (is_array($batch)) {
                                unset($batch['hpp_at_sale']);
                                if (isset($batch['stock_batch']) && is_array($batch['stock_batch'])) {
                                    unset($batch['stock_batch']['purchase_price'], $batch['stock_batch']['unit_cost']);
                                }
                            }
                        }
                        unset($batch);
                    }
                }
            }
            unset($item);
        }

        return $data;
    }

    /**
     * Record a new sale transaction and deduct stock using LIFO.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:50',
            // K105d: montir yang sudah dinonaktifkan tidak bisa dipilih untuk transaksi baru (riwayat lama tetap).
            'mechanic_id' => ['nullable', \Illuminate\Validation\Rule::exists('employees', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'plate_number' => 'nullable|string|max:50',
            'motorcycle_type' => 'nullable|string|max:100',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.0001',
            'items.*.unit_id' => 'nullable|integer|exists:units,id', // K96b: satuan jual (DUS/SET); quantity & unit_price dalam satuan itu
            'items.*.unit_price' => 'nullable|numeric|min:0', // K92a: harga satuan yang diubah kasir; kosong = harga tier produk
            'items.*.discount_amount' => 'nullable|numeric|min:0',
            'items.*.discount_type' => 'nullable|in:fixed,percentage',
            'items.*.custom_print_name' => 'nullable|string|max:255',
            'items.*.price_tier_used' => 'nullable|integer|between:1,4',
            'items.*.is_damaged' => 'nullable|boolean',
            'items.*.note' => 'nullable|string|max:500', // D8: item note
            'items.*.bundle_group' => 'nullable|string|max:40', // K102b: baris komponen paket bundling
            'items.*.bundle_product_id' => 'nullable|integer|exists:products,id',
            'items.*.bundle_name' => 'nullable|string|max:255',
            'items.*.bundle_qty' => 'nullable|numeric|min:0.0001',
            'items.*.pickup_date' => 'nullable|date|before_or_equal:today', // tanggal pengambilan per item
            'due_date' => 'nullable|date', // jatuh tempo / rencana bayar bon langganan
            'discount_amount' => 'nullable|numeric|min:0',
            'discount_type' => 'nullable|in:fixed,percentage',
            'mode' => 'nullable|in:purchase,install',
            'service_fee' => 'nullable|numeric|min:0',
            'service_name' => 'nullable|string|max:255',
            'service_taxable' => 'nullable|boolean',
            'tax_mode' => 'nullable|in:include,exclude,none',
            'payment_method' => 'required|in:cash,qris,debit,kredit',
            'cash_received' => 'nullable|numeric|min:0',
            'bon_status' => 'nullable|in:pending,hutang,dp,lunas',
            'down_payment' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
            'split_payments' => 'nullable|array',
            'split_payments.*.method' => 'required|in:cash,qris,debit,kredit',
            'split_payments.*.amount' => 'required|numeric|min:0',
            'cashier_id' => 'nullable|integer|exists:users,id',
            'order_label' => 'nullable|string|max:100',
            'expected_tax' => 'nullable|numeric|min:0', // K97c: PPN pratinjau POS; selisih > Rp1 = 409
        ]);

        if ($b = \App\Models\ClosedPeriod::blocked(now())) { // K97d: tahun tertutup ditolak sebelum hitungan PPN
            return $b;
        }

        // K26: kasir pilihan harus kasir aktif di lokasi yang sama dengan pengguna login.
        $actor = $request->user();
        $cashierId = $actor?->id;
        if (!empty($validated['cashier_id']) && (int) $validated['cashier_id'] !== $actor?->id) {
            $picked = User::with('role')->find($validated['cashier_id']);
            $okRole = $picked && $picked->is_active && $picked->hasRole('kasir');
            $okLoc = $picked && (!$actor?->warehouse_id || $picked->warehouse_id === $actor->warehouse_id);
            if (!$okRole || !$okLoc) {
                return response()->json([
                    'message' => 'Kasir yang dipilih harus berperan kasir, aktif, dan berada di lokasi yang sama.',
                    'errors' => ['cashier_id' => ['Kasir tidak valid untuk lokasi ini.']],
                ], 422);
            }
            $cashierId = $picked->id;
        }

        // D14: DP validation - down_payment must be > 0 when bon_status is 'dp'
        $bonStatus = $validated['bon_status'] ?? 'lunas';
        if ($bonStatus === 'dp') {
            $downPayment = (float) ($validated['down_payment'] ?? 0);
            if ($downPayment <= 0) {
                throw ValidationException::withMessages([
                    'down_payment' => ['Uang muka harus lebih dari 0 untuk status bon DP.'],
                ]);
            }
        }

        // K56: Pending tidak boleh lewat kartu kredit (piutangnya sudah milik perusahaan kartu).
        if ($bonStatus === 'pending' && $validated['payment_method'] === 'kredit') {
            return response()->json([
                'message' => 'Bon Pending tidak bisa dibayar dengan Kredit.',
                'error_code' => 'pending_kredit_not_allowed',
            ], 422);
        }

        // E-04 / E2-02 / K56: DP / Hutang / Pending wajib pelanggan bernama (ada yang berutang).
        if (in_array($bonStatus, ['dp', 'hutang', 'pending'])) {
            $customerId = $validated['customer_id'] ?? null;
            $customerName = trim($validated['customer_name'] ?? '');
            if (empty($customerId) && \App\Models\Customer::isGenericName($customerName)) {
                return response()->json([
                    'message' => 'Status DP/Hutang/Pending wajib memilih atau mengisi nama pelanggan.',
                    'error_code' => 'credit_bon_requires_customer',
                ], 422);
            }
        }

        try {
            return DB::transaction(function () use ($validated, $request, $cashierId) {
                $invoiceNumber = 'INV-' . now()->format('Ymd') . '-' . strtoupper(uniqid());

                // Calculate totals
                $subtotal = 0;
                $taxableBase = 0;
                $itemsData = [];
                $taxRate = (float) Setting::get('tax_rate', 11);
                $taxMode = $validated['tax_mode'] ?? 'exclude';
                // K97c: bagian kena PPN per baris (simulasi LIFO terkunci di dalam transaksi ini; kosong = semua PKP)
                $pkpShares = $this->pkpShares($validated['items'], [], true);
                $serviceShare = $pkpShares ? app(PkpService::class)->serviceShare() : 1.0;

                // If customer selected, force tier from customer's price_tier (ignore browser-sent tier)
                $customerTier = null;
                if (!empty($validated['customer_id'])) {
                    $customer = Customer::find($validated['customer_id']);
                    if ($customer) {
                        $customerTier = (int) $customer->price_tier;
                    }
                }

                foreach ($validated['items'] as $index => $item) {
                    // Harga default dari tier produk (tier pelanggan memaksa); K92a: kasir boleh menimpa lewat unit_price
                    $product = Product::findOrFail($item['product_id']);
                    $tier = $item['price_tier_used'] ?? 1;
                    if ($customerTier !== null) {
                        $tier = $customerTier;
                    }
                    $tier = \App\Support\PriceTiers::effective((int) $tier); // K39: tier nonaktif -> tier 1
                    [$factor, $unitCols] = $this->saleUnitFor($product, $item, $index);
                    $unitPrice = isset($item['unit_price']) ? (float) $item['unit_price'] : (float) $product->{'price_tier_' . $tier} * $factor; // harga per satuan jual

                    $itemLineTotal = $item['quantity'] * $unitPrice;
                    $itemDiscount = 0;

                    if (isset($item['discount_amount']) && $item['discount_amount'] > 0) {
                        if (($item['discount_type'] ?? 'fixed') === 'percentage') {
                            $itemDiscount = $itemLineTotal * ($item['discount_amount'] / 100);
                        } else {
                            $itemDiscount = $item['discount_amount'];
                        }
                    }

                    // D1: Clamp discount to never exceed line subtotal
                    if ($itemDiscount > $itemLineTotal) {
                        $itemDiscount = $itemLineTotal;
                    }

                    $itemSubtotal = $itemLineTotal - $itemDiscount;
                    $subtotal += $itemSubtotal;

                    // Per-item tax (PPN): exempt products & "none" mode = 0
                    $isExempt = $product && $product->is_tax_exempt;
                    // K51: baris jasa mengikuti saklar PPN jasa transaksi (sama seperti Biaya Jasa)
                    if ($product->product_type === 'service' && !($validated['service_taxable'] ?? false)) {
                        $isExempt = true;
                    }
                    $itemTaxRate = ($taxMode === 'none' || $isExempt) ? 0 : $taxRate;
                    $pkpBase = round($itemSubtotal * ($pkpShares[$index] ?? 1.0), 2); // dasar PPN bagian PKP, rupiah utuh sen
                    if ($taxMode === 'include') {
                        $itemTaxAmount = $pkpBase * ($itemTaxRate / (100 + $itemTaxRate));
                    } else {
                        $itemTaxAmount = $pkpBase * ($itemTaxRate / 100);
                    }
                    if ($itemTaxRate > 0) {
                        $taxableBase += $pkpBase;
                    }

                    // K96b: baris disimpan dalam satuan DASAR; total baris tetap dari qty x harga satuan jual.
                    $itemsData[] = $unitCols + [
                        'product_id' => $item['product_id'],
                        'quantity' => round($item['quantity'] * $factor, 4),
                        'unit_price' => round($unitPrice / $factor, 2),
                        'discount_amount' => round($itemDiscount, 2),
                        'discount_type' => 'fixed',  // Rule: discount_amount is always rupiah
                        'custom_print_name' => $item['custom_print_name'] ?? null,
                        'note' => $item['note'] ?? null,
                        'price_tier_used' => $tier,
                        'is_damaged' => $item['is_damaged'] ?? false,
                        'subtotal' => $itemSubtotal,
                        'tax_amount' => round($itemTaxAmount, 2),
                        'tax_rate' => $itemTaxRate,
                        'sort_order' => $item['sort_order'] ?? $index,
                        'pickup_date' => $item['pickup_date'] ?? now()->toDateString(),
                    ] + $this->bundleCols($item);
                }

                // Apply global transaction discount
                $globalDiscount = 0;
                if (isset($validated['discount_amount']) && $validated['discount_amount'] > 0) {
                    $discountType = ($validated['discount_type'] ?? 'fixed');
                    if ($discountType === 'percentage') {
                        if ($validated['discount_amount'] > 100) {
                            return response()->json([
                                'message' => 'Diskon melebihi subtotal.',
                            ], 422);
                        }
                        $globalDiscount = $subtotal * ($validated['discount_amount'] / 100);
                    } else {
                        if ($validated['discount_amount'] > $subtotal) {
                            return response()->json([
                                'message' => 'Diskon melebihi subtotal.',
                            ], 422);
                        }
                        $globalDiscount = $validated['discount_amount'];
                    }
                }

                $taxableAmount = max(0, $taxableBase - $globalDiscount);
                $nonTaxableAmount = max(0, $subtotal - $taxableBase);
                $taxAmount = 0;
                if ($taxMode === 'include') {
                    // Price already includes tax: tax = portion inside the price, grand total = taxable amount minus discount
                    $taxAmount = $taxableAmount * ($taxRate / (100 + $taxRate));
                    // PPN termasuk: grand_total = subtotal - discount (tax sudah termasuk)
                    $grandTotal = $subtotal - $globalDiscount;
                } else {
                    // exclude (or none): tax added on top of taxable amount
                    $taxAmount = $taxableAmount * ($taxRate / 100);
                    // PPN ekstru: grand_total = subtotal - discount + tax
                    $grandTotal = $subtotal - $globalDiscount + $taxAmount;
                }
                $taxAmount = round($taxAmount, 2);

                // K9: VAT on service fee (per-transaction switch)
                $serviceFee     = (float) ($validated['service_fee'] ?? 0);
                $serviceName    = $validated['service_name'] ?? null;
                $serviceTaxable = (bool) ($validated['service_taxable'] ?? false);
                $serviceTax     = 0.0;
                if ($serviceTaxable && $serviceFee > 0 && $taxMode !== 'none') {
                    if ($taxMode === 'exclude') {
                        $serviceTax = round($serviceFee * $serviceShare * ($taxRate / 100), 2);
                    } else { // include
                        $serviceTax = round($serviceFee * $serviceShare * ($taxRate / (100 + $taxRate)), 2);
                    }
                }
                $taxAmount += $serviceTax;
                $taxAmount = round($taxAmount, 2);

                // K97c: stok bergeser sejak pratinjau POS -> PPN beda > Rp1; kasir konfirmasi ulang dengan angka baru.
                if (isset($validated['expected_tax']) && abs($taxAmount - (float) $validated['expected_tax']) > 1.005) {
                    return response()->json([
                        'message' => 'Stok berubah, PPN dihitung ulang. Periksa total lalu konfirmasi lagi.',
                        'error_code' => 'ppn_changed',
                        'tax_amount' => $taxAmount,
                    ], 409);
                }

                $grandTotal = round($grandTotal, 2);

                // Resolve mode-specific fields
                $mode = $validated['mode'] ?? Sale::MODE_PURCHASE;

                // Install mode requires mechanic + plate + motorcycle type
                if ($mode === Sale::MODE_INSTALL) {
                    if (empty($validated['mechanic_id'])) {
                        throw ValidationException::withMessages(['mechanic_id' => ['Mode Pasang Sekalian wajib memilih mekanik.']]);
                    }
                    if (empty($validated['plate_number'])) {
                        throw ValidationException::withMessages(['plate_number' => ['Mode Pasang Sekalian wajib nomor plat.']]);
                    }
                    if (empty($validated['motorcycle_type'])) {
                        throw ValidationException::withMessages(['motorcycle_type' => ['Mode Pasang Sekalian wajib jenis motor.']]);
                    }
                    // Install: goods not yet taken ⇒ in_progress
                    $saleStatus = Sale::STATUS_IN_PROGRESS;
                } else {
                    // Purchase (Beli Langsung): langsung completed
                    $saleStatus = Sale::STATUS_COMPLETED;
                }

                // Add service fee (and service tax in exclude mode) to grand total
                $grandTotal += $serviceFee + ($taxMode === 'exclude' ? $serviceTax : 0);
                $grandTotal = round($grandTotal, 2);

                // E5-03: compute change AFTER final grand total (with service fee)
                $cashReceived = $validated['cash_received'] ?? 0;
                $changeAmount = 0;
                if ($validated['payment_method'] === 'cash') {
                    $changeAmount = max(0, $cashReceived - $grandTotal);
                }

                // K56: Lunas tunai wajib bayar >= total (kalau uang diterima dikirim).
                if (($validated['bon_status'] ?? 'lunas') === 'lunas' && $validated['payment_method'] === 'cash'
                    && empty($validated['split_payments']) && isset($validated['cash_received'])
                    && $validated['cash_received'] + 0.01 < $grandTotal) {
                    return response()->json([
                        'message' => 'Uang yang dibayarkan kurang dari total. Pilih Pending bila belum lunas.',
                        'error_code' => 'lunas_underpaid',
                    ], 422);
                }

                // D14: DP validation - down_payment must be < grand_total
                $statusForDpCheck = $validated['bon_status'] ?? 'lunas';
                if (in_array($statusForDpCheck, ['dp', 'pending'])) {
                    $downPayment = (float) ($validated['down_payment'] ?? 0);
                    if ($downPayment >= $grandTotal) {
                        throw ValidationException::withMessages([
                            'down_payment' => ['Uang muka tidak boleh melebihi atau sama dengan total tagihan.'],
                        ]);
                    }
                }

                // F-25: Validate split payments — parts must sum to the amount paid now.
                // For lunas: sum of parts = grand_total. For non-lunas: sum of parts = down_payment.
                if (!empty($validated['split_payments'])) {
                    $splitSum = array_sum(array_column($validated['split_payments'], 'amount'));
                    $amountPaidNow = ($statusForDpCheck === 'lunas') ? $grandTotal : (float) ($validated['down_payment'] ?? 0);
                    if (abs($splitSum - $amountPaidNow) > 0.01) {
                        return response()->json([
                            'message' => 'Jumlah split payment (Rp ' . number_format($splitSum, 0, ',', '.')
                                . ') tidak sama dengan jumlah yang harus dibayar sekarang (Rp '
                                . number_format($amountPaidNow, 0, ',', '.') . ').',
                            'error_code' => 'split_payment_mismatch',
                        ], 422);
                    }
                }

                // Create sale record
                // F-23: For credit bons (dp/hutang/pending) without a customer_id but
                // with a typed name (not "Umum"), link or create a customer so the
                // receivable can be found. A lunas sale keeps existing behaviour.
                $bonStatusForCustomer = $validated['bon_status'] ?? 'lunas';
                $creditBonStatuses = ['dp', 'hutang', 'pending'];

                if (in_array($bonStatusForCustomer, $creditBonStatuses) && empty($validated['customer_id'])) {
                    // E2-04: tier dari harga yang dipakai bon; K152: satu pintu cari/buat, nama umum tidak jadi pelanggan.
                    $validated['customer_id'] = Customer::findOrCreateFromTyped(
                        $validated['customer_name'] ?? null,
                        $validated['customer_phone'] ?? null,
                        (int) ($validated['items'][0]['price_tier_used'] ?? 1),
                        $validated['address'] ?? null,
                    )?->id;
                }

                $sale = Sale::create([
                    'invoice_number' => $invoiceNumber,
                    'customer_id' => $validated['customer_id'] ?? null,
                    'customer_name' => $validated['customer_name'] ?? null,
                    'customer_phone' => $validated['customer_phone'] ?? null,
                    'cashier_id' => $cashierId,
                    'created_by' => Auth::id(),
                    'order_label' => $validated['order_label'] ?? null,
                    'mechanic_id' => $validated['mechanic_id'] ?? null,
                    'plate_number' => $validated['plate_number'] ?? null,
                    'motorcycle_type' => $validated['motorcycle_type'] ?? null,
                    'subtotal' => $subtotal,
                    'discount_amount' => $validated['discount_amount'] ?? 0,
                    'discount_type' => $validated['discount_type'] ?? 'fixed',
                    'tax_mode' => $taxMode,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                    'payment_method' => $validated['payment_method'],
                    'cash_received' => $cashReceived,
                    'change_amount' => $changeAmount,
                    'mode' => $mode,
                    'service_fee' => $serviceFee,
                    'service_name' => $serviceName,
                    'service_taxable' => $serviceTaxable,
                    'service_tax_amount' => $serviceTax,
                    'status' => $saleStatus,
                    'bon_status' => $validated['bon_status'] ?? 'lunas',
                    'due_date' => $validated['due_date'] ?? null,
                    'down_payment' => $validated['down_payment'] ?? 0,
                    'notes' => $validated['notes'] ?? null,
                    'split_payments' => $validated['split_payments'] ?? null,
                ]);

                // Save sale items and deduct stock using LIFO (K129: gudang pengguna saja; tanpa gudang = semua)
                foreach ($itemsData as $itemData) {
                    $saleItem = $sale->items()->create($itemData);

                    $product = Product::findOrFail($itemData['product_id']);
                    $this->fifoService->deductStock($product, $itemData['quantity'], $saleItem, $this->sellWarehouseId());
                }

                // D7: WIP journal for install mode (in_progress sales)
                // Stok sudah terpotong di FifoStockService; buat jurnal WIP sekarang.
                if ($sale->mode === Sale::MODE_INSTALL) {
                    $this->journalService->createForInProgressSale($sale->fresh());
                }

                // Posting jurnal untuk status completed.
                // Berada dalam transaksi yang sama: jika jurnal gagal, penjualan ikut batal.
                $this->journalService->createForCompletedSale($sale->fresh());

                return response()->json([
                    'message' => 'Transaksi berhasil disimpan.',
                    'data' => $sale->load('items.product'),
                ], 201);
            });
        } catch (JournalException $e) {
            // Jurnal gagal → transaksi otomatis batal (rollback).
            // Respons ini memberi kasir tahu apa yang terjadi dan
            // tetap menyertakan detail teknis (kode akun) untuk admin.
            return response()->json([
                'message' => 'Penjualan dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details' => $e->getMessage(),
            ], 500);
        } catch (\RuntimeException $e) {
            // C23: Stok tidak cukup → 422, bukan 500
            if (str_contains($e->getMessage(), 'tidak mencukupi') || str_contains($e->getMessage(), 'tidak cukup.')) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'error_code' => 'insufficient_stock',
                ], 422);
            }
            throw $e;
        }
    }

    /**
     * Update status of a sale (in_progress → completed / cancelled).
     */
    public function updateStatus(Request $request, Sale $sale): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:' . Sale::STATUS_IN_PROGRESS . ',' . Sale::STATUS_COMPLETED . ',' . Sale::STATUS_CANCELLED,
        ]);

        $user = $request->user();

        // Pegawai-specific access control: can only complete their own in_progress install jobs
        if ($user && $user->hasRole('pegawai')) {
            $employee = $user->employee;
            if (!$employee) {
                return response()->json([
                    'message' => 'Anda tidak memiliki data pegawai yang terhubung.',
                ], 403);
            }

            if ($validated['status'] !== Sale::STATUS_COMPLETED) {
                return response()->json([
                    'message' => 'Pegawai hanya dapat menandai transaksi sebagai selesai.',
                ], 403);
            }

            if ($sale->status !== Sale::STATUS_IN_PROGRESS) {
                return response()->json([
                    'message' => 'Transaksi hanya dapat selesai saat sedang berjalan.',
                ], 403);
            }

            if ($sale->mechanic_id !== $employee->id) {
                return response()->json([
                    'message' => 'Anda hanya dapat menyelesaikan pekerjaan yang ditugaskan kepada Anda.',
                ], 403);
            }
        }

        // Only allow forward transitions from active states
        if (!in_array($sale->status, [Sale::STATUS_DRAFT, Sale::STATUS_IN_PROGRESS])) {
            return response()->json([
                'message' => 'Status transaksi ini tidak dapat diubah.',
            ], 422);
        }

        // Posting jurnal hanya untuk transaksi yang sah.
        try {
            DB::transaction(function () use ($sale, $validated) {
                $sale->update(['status' => $validated['status']]);

                // Jika berubah ke completed → posting jurnal.
                // Transaksilah yang sama: jika jurnal gagal, update status ikut batal.
                if ($validated['status'] === Sale::STATUS_COMPLETED) {
                    $sale->loadMissing('items.itemBatches');
                    $this->journalService->createForCompletedSale($sale);
                }
            });
        } catch (JournalException $e) {
            return response()->json([
                'message' => 'Pengubahan status dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details' => $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'message' => 'Status diperbarui.',
            'data' => $sale->fresh(),
        ]);
    }

    /**
     * Update safe, non-derived fields on a sale. Header fields (notes, customer_*,
     * plate_number, motorcycle_type) never affect stock/HPP/tax math and are editable
     * regardless of status. payment_method is locked to draft/in_progress, same guard
     * shape as updateStatus()/void() -- it doesn't touch stock either, but changing how
     * an already-completed/voided sale was paid after the fact is still misleading.
     *
     * Deliberately NOT supported here: items[].quantity/unit_price/discount_amount and
     * the derived totals (subtotal/tax_amount/grand_total/cash_received/change_amount).
     * LIFO stock is deducted unconditionally in store() the moment a sale is created --
     * even for status=in_progress -- so editing item quantity/price after the fact would
     * desync StockBatch.quantity_remaining and SaleItemBatch.hpp_at_sale with no
     * recompute path. That's true regardless of status, so gating item edits behind
     * draft/in_progress would not actually make them safe.
     *
     * void_reason is included per the user's final "semua data harus bisa diedit"
     * decision -- editing it does mean the Log Transaksi Void table on admin/report
     * can no longer be trusted as an immutable record of what a kasir actually typed
     * at void time. That tradeoff was made deliberately by the user, not silently
     * here; same role guard (super_admin,kasir) as every other field in this method.
     */
    public function update(Request $request, Sale $sale): JsonResponse
    {
        $validated = $request->validate([
            'notes'            => 'sometimes|nullable|string|max:2000',
            'customer_name'    => 'sometimes|nullable|string|max:255',
            'customer_phone'   => 'sometimes|nullable|string|max:50',
            'plate_number'     => 'sometimes|nullable|string|max:50',
            'motorcycle_type'  => 'sometimes|nullable|string|max:100',
            'payment_method'   => 'sometimes|required|in:cash,qris,debit,kredit',
            'void_reason'      => 'sometimes|nullable|string|max:1000',
        ]);

        // C25: Status cannot be changed via this endpoint — only updateStatus may change it.
        // Sending {status:'pending'} on a completed sale returned 200 but changed nothing.
        if ($request->has('status')) {
            return response()->json([
                'message' => 'Status transaksi ini tidak dapat diubah.',
                'error_code' => 'status_not_editable',
            ], 422);
        }

        if (array_key_exists('payment_method', $validated)
            && !in_array($sale->status, [Sale::STATUS_DRAFT, Sale::STATUS_IN_PROGRESS])) {
            return response()->json([
                'message' => 'Metode pembayaran hanya dapat diubah selama transaksi masih draft/berjalan.',
            ], 422);
        }

        $sale->update($validated);

        return response()->json([
            'message' => 'Perubahan tersimpan.',
            'data' => $sale->fresh(),
        ]);
    }

    /**
     * Void a transaction and reverse LIFO stock deductions.
     * C10: Requires valid super_admin PIN for authorization.
     */
    public function void(Request $request, Sale $sale): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:1000',
            'damaged_items' => 'nullable|array',
            'damaged_items.*' => 'integer|exists:sale_items,id',
            'pin' => 'required|string|digits_between:4,8', // C10: PIN required, 4-8 digit
        ]);

        if ($sale->status === 'voided') {
            return response()->json([
                'message' => 'Transaksi ini sudah dibatalkan (voided).',
            ], 422);
        }
        if ($b = \App\Models\ClosedPeriod::blocked($sale->created_at)) { // K97a
            return $b;
        }

        if ($sale->returns()->exists()) {
            return response()->json([
                'message' => 'Transaksi ini sudah diretur sebagian. Gunakan Retur untuk sisa barang.',
            ], 422);
        }

        // C10: Validate PIN — any auth user (kasir/super_admin) can void with valid admin PIN
        $user = Auth::user();
        if (!$user) {
            return response()->json([
                'message' => 'Login diperlukan untuk membatalkan transaksi.',
                'error_code' => 'unauthenticated',
            ], 401);
        }

        // Get all active super_admins with void_pin set
        $activeAdminsWithPin = User::whereHas('role', fn($q) => $q->where('name', 'super_admin'))
            ->whereNotNull('void_pin')
            ->where('is_active', true)
            ->get(['void_pin']);

        // D10: No active admin has PIN set
        if ($activeAdminsWithPin->isEmpty()) {
            return response()->json([
                'message' => 'Tidak ada PIN otorisasi yang diatur.',
                'error_code' => 'no_void_pin',
            ], 422);
        }

        // D10: PIN must match ANY active super_admin's void_pin
        if (!$activeAdminsWithPin->contains(fn($admin) => Hash::check($validated['pin'], $admin->void_pin))) {
            return response()->json([
                'message' => 'PIN otorisasi salah.',
                'error_code' => 'invalid_pin',
            ], 422);
        }

        // D3: Validate damaged_items belong to this sale
        if (!empty($validated['damaged_items'])) {
            $saleItemIds = $sale->items()->pluck('id')->toArray();
            $invalidIds = array_diff($validated['damaged_items'], $saleItemIds);
            if (!empty($invalidIds)) {
                return response()->json([
                    'message' => 'Barang rusak harus berasal dari transaksi ini.',
                ], 422);
            }
        }

        $stockResult = ['returned' => 0, 'damaged' => 0];
        DB::transaction(function () use ($sale, $validated, &$stockResult) {
            // Mark items as damaged if specified
            if (!empty($validated['damaged_items'])) {
                // T4: jasa tanpa stok, tidak pernah ditandai rusak
                SaleItem::whereIn('id', $validated['damaged_items'])
                    ->whereHas('product', fn ($q) => $q->where('product_type', '!=', 'service'))
                    ->update(['is_damaged' => true]);
            }

            // Update status dulu → jurnal pembalik butuh status voided.
            $sale->update([
                'status' => 'voided',
                'void_reason' => $validated['reason'],
                'voided_by' => Auth::id(),
                'voided_at' => now(),
            ]);

            // C4/D7: Reverse WIP journal if sale was in_progress (install mode)
            if ($sale->mode === Sale::MODE_INSTALL) {
                $this->journalService->createReverseForVoidedInProgressSale($sale);
            }

            $this->journalService->createReverseForVoidedSale($sale);

            // E-23: Reverse every non-voided settlement (customer payment) of this sale.
            $payments = CustomerPayment::where('sale_id', $sale->id)
                ->whereNull('voided_at')
                ->get();
            foreach ($payments as $payment) {
                $this->paymentJournalService->reverseForPayment($payment);
                $payment->update(['voided_at' => now()]);
            }

            $sale->unsetRelation('items'); // is_damaged baru saja diubah
            $stockResult = $this->fifoService->voidSale($sale);
            if ($stockResult['damaged'] > 0) {
                app(\App\Services\DamagedItemService::class)->recordFromVoid($sale); // K132: daftar Barang Rusak (Retur)
                $this->journalService->createForDamagedVoid($sale); // K130
            }
        });

        $msg = 'Transaksi berhasil dibatalkan (voided)';
        $msg .= $stockResult['damaged'] > 0
            ? ": {$stockResult['returned']} item kembali ke stok, {$stockResult['damaged']} item dicatat Rusak (masuk daftar Barang Rusak/Retur)."
            : ' dan stok telah dikembalikan.';

        return response()->json([
            'message' => $msg,
            'data' => $sale->fresh(),
        ]);
    }

    /**
     * K92b: ganti isi bon (lunas / pending) dalam satu transaksi.
     * Stok & jurnal lama dibalik, item baru lewat jalur yang sama dengan store (LIFO, HPP unit_cost,
     * PPN, diskon). Pembayaran yang sudah masuk tetap; total baru > terbayar -> bon jadi pending.
     * Dibatasi: bon selesai (completed) mode beli langsung, bukan kartu kredit, belum diretur.
     */
    /**
     * bon langganan — TAMBAH item ke bon aktif pelanggan (append-only).
     * Tidak menyentuh item lama (tanggal pengambilan aman), stok langsung berkurang,
     * total + PPN dihitung ulang, jurnal di-post ulang, semuanya dalam satu transaksi.
     */
    public function appendItems(Request $request, Sale $sale): JsonResponse
    {
        if ($b = \App\Models\ClosedPeriod::blocked($sale->created_at)) { // K97a
            return $b;
        }
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.0001',
            'items.*.unit_id' => 'nullable|integer|exists:units,id',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount_amount' => 'nullable|numeric|min:0',
            'items.*.discount_type' => 'nullable|in:fixed,percentage',
            'items.*.custom_print_name' => 'nullable|string|max:255',
            'items.*.price_tier_used' => 'nullable|integer|between:1,4',
            'items.*.note' => 'nullable|string|max:500',
            'items.*.bundle_group' => 'nullable|string|max:40',
            'items.*.bundle_product_id' => 'nullable|integer|exists:products,id',
            'items.*.bundle_name' => 'nullable|string|max:255',
            'items.*.bundle_qty' => 'nullable|numeric|min:0.0001',
            'items.*.pickup_date' => 'nullable|date|before_or_equal:today',
            'due_date' => 'nullable|date', // boleh diarahkan/diubah saat menambah item
        ]);

        $fail = fn (string $msg, string $code) => response()->json(['message' => $msg, 'error_code' => $code], 422);

        if ($block = $sale->appendBlock()) {
            return $fail(...$block);
        }

        // Bon pengerjaan (install) = izin bon_pengerjaan; bon tempo (purchase) = izin bon_langganan.
        $neededPerm = $sale->mode === Sale::MODE_INSTALL ? 'bon_pengerjaan' : 'bon_langganan';
        if (! $request->user()->hasPermission($neededPerm)) {
            return $fail('Anda tidak punya izin menambah item ke bon ini.', 'forbidden');
        }

        try {
            return DB::transaction(function () use ($validated, $request, $sale, $fail) {
                $sale = Sale::lockForUpdate()->findOrFail($sale->id);
                if ($block = $sale->appendBlock()) { // cek ulang setelah lock
                    return $fail(...$block);
                }

                $taxRate = (float) $sale->tax_rate > 0 ? (float) $sale->tax_rate : (float) Setting::get('tax_rate', 11);
                $taxMode = $sale->tax_mode ?? 'exclude';
                $serviceTaxable = (bool) $sale->service_taxable;
                $customerTier = $sale->customer_id ? (($c = Customer::find($sale->customer_id)) ? (int) $c->price_tier : null) : null;

                $subtotal = 0;
                $taxableBase = 0;
                $itemsData = [];
                // K97c: simulasi bagian PKP untuk baris baru (stok bon lama tetap terpakai, tanpa kredit).
                $pkpShares = $this->pkpShares($validated['items'], [], true);
                $serviceShare = $pkpShares ? app(PkpService::class)->serviceShare() : 1.0;
                foreach ($validated['items'] as $index => $item) {
                    $product = Product::findOrFail($item['product_id']);
                    $tier = $customerTier ?? ($item['price_tier_used'] ?? 1);
                    $tier = \App\Support\PriceTiers::effective((int) $tier);
                    [$factor, $unitCols] = $this->saleUnitFor($product, $item, $index);
                    $unitPrice = isset($item['unit_price']) ? (float) $item['unit_price'] : (float) $product->{'price_tier_' . $tier} * $factor;

                    $lineTotal = $item['quantity'] * $unitPrice;
                    $itemDiscount = 0;
                    if (!empty($item['discount_amount']) && $item['discount_amount'] > 0) {
                        $itemDiscount = ($item['discount_type'] ?? 'fixed') === 'percentage'
                            ? $lineTotal * ($item['discount_amount'] / 100)
                            : $item['discount_amount'];
                    }
                    $itemDiscount = min($itemDiscount, $lineTotal);
                    $itemSubtotal = $lineTotal - $itemDiscount;
                    $subtotal += $itemSubtotal;

                    $isExempt = $product->is_tax_exempt
                        || ($product->product_type === 'service' && !$serviceTaxable);
                    $itemTaxRate = ($taxMode === 'none' || $isExempt) ? 0 : $taxRate;
                    $pkpBase = round($itemSubtotal * ($pkpShares[$index] ?? 1.0), 2);
                    $itemTax = $taxMode === 'include'
                        ? $pkpBase * ($itemTaxRate / (100 + $itemTaxRate))
                        : $pkpBase * ($itemTaxRate / 100);
                    if ($itemTaxRate > 0) {
                        $taxableBase += $pkpBase;
                    }

                    $itemsData[] = $unitCols + [
                        'product_id' => $item['product_id'],
                        'quantity' => round($item['quantity'] * $factor, 4),
                        'unit_price' => round($unitPrice / $factor, 2),
                        'discount_amount' => round($itemDiscount, 2),
                        'discount_type' => 'fixed',
                        'custom_print_name' => $item['custom_print_name'] ?? null,
                        'note' => $item['note'] ?? null,
                        'price_tier_used' => $tier,
                        'is_damaged' => false,
                        'subtotal' => $itemSubtotal,
                        'tax_amount' => round($itemTax, 2),
                        'tax_rate' => $itemTaxRate,
                        'sort_order' => $sale->items()->count() + $index, // urut lanjut di bon panjang
                        'pickup_date' => $item['pickup_date'] ?? now()->toDateString(),
                    ] + $this->bundleCols($item);
                }

                $taxAmount = round($taxMode === 'include'
                    ? $taxableBase * ($taxRate / (100 + $taxRate))
                    : $taxableBase * ($taxRate / 100), 2);
                // exclude/none: total bertambah = subtotal baru + PPN baru; include: PPN sudah di dalam harga.
                $newTotal = round($subtotal + ($taxMode === 'exclude' ? $taxAmount : 0), 2);

                // Snapshot KUNCI sebelum item baru masuk (untuk AuditLog).
                $oldSnapshot = [
                    'grand_total' => (float) $sale->grand_total,
                    'due_date' => $sale->due_date?->format('Y-m-d'),
                    'bon_status' => $sale->bon_status,
                    'items' => $sale->items()->get()->map(fn ($i) => [
                        'product_id' => $i->product_id, 'quantity' => (float) $i->quantity,
                        'unit_price' => (float) $i->unit_price, 'subtotal' => (float) $i->subtotal,
                        'pickup_date' => $i->pickup_date?->format('Y-m-d'),
                    ])->all(),
                ];

                foreach ($itemsData as $itemData) {
                    $saleItem = $sale->items()->create($itemData);
                    $this->fifoService->deductStock(Product::findOrFail($itemData['product_id']), $itemData['quantity'], $saleItem, $this->sellWarehouseId());
                }

                $sale->update([
                    'subtotal' => round((float) $sale->subtotal + $subtotal, 2),
                    'tax_amount' => round((float) $sale->tax_amount + $taxAmount, 2),
                    'grand_total' => round((float) $sale->grand_total + $newTotal, 2),
                    'due_date' => $validated['due_date'] ?? $sale->due_date,
                ]);

                // Jurnal di-post ulang untuk total baru (pola sama dengan updateItems).
                $this->journalService->supersedeForEdit($sale);
                $this->postSaleJournals($sale);

                \App\Models\AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'update',
                    'module' => 'bon_langganan',
                    'subject_type' => Sale::class,
                    'subject_id' => $sale->id,
                    'old_values' => $oldSnapshot,
                    'new_values' => [
                        'grand_total' => $sale->fresh()->grand_total,
                        'due_date' => $sale->fresh()->due_date?->format('Y-m-d'),
                        'items' => collect($itemsData)->map(fn ($i) => collect($i)->only(['product_id', 'quantity', 'unit_price', 'subtotal', 'pickup_date'])->all())->all(),
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                ]);

                $sale = $sale->fresh(['items.product']);
                return response()->json([
                    'message' => 'Item ditambahkan ke bon langganan.',
                    'data' => $sale,
                    'outstanding' => (float) $this->paymentJournalService->outstandingFor($sale)['outstanding'],
                ]);
            });
        } catch (JournalException $e) {
            return response()->json([
                'message' => 'Perubahan bon dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details' => $e->getMessage(),
            ], 500);
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), 'tidak mencukupi') || str_contains($e->getMessage(), 'tidak cukup.')) {
                return response()->json(['message' => $e->getMessage(), 'error_code' => 'insufficient_stock'], 422);
            }
            throw $e;
        }
    }

    /**
     * K122: posting jurnal sebuah bon setelah isinya berubah. Bon pengerjaan punya jurnal WIP (stok + uang muka)
     * yang harus diposting dulu (juga untuk bon yang sudah ditutup, karena jurnal tutup membalik WIP);
     * jurnal penjualan hanya terbentuk bila bon sudah selesai.
     */
    protected function postSaleJournals(Sale $sale): void
    {
        if ($sale->mode === Sale::MODE_INSTALL) {
            $wip = $sale->fresh();
            $wip->status = Sale::STATUS_IN_PROGRESS; // hanya di memori: jurnal WIP dibuat untuk status berjalan
            $this->journalService->createForInProgressSale($wip);
        }
        $this->journalService->createForCompletedSale($sale->fresh());
    }

    public function updateItems(Request $request, Sale $sale): JsonResponse
    {
        if ($b = \App\Models\ClosedPeriod::blocked($sale->created_at)) { // K97a
            return $b;
        }
        $validated = $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'customer_name' => 'nullable|string|max:255', // K122b: ketikan layar Ubah Bon; dipakai hanya bila bon belum punya pelanggan
            'customer_phone' => 'nullable|string|max:50',
            'plate_number' => 'nullable|string|max:50', // K203a: plat & jenis motor ketikan layar Ubah Bon (dulu dibuang server)
            'motorcycle_type' => 'nullable|string|max:100',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.0001',
            'items.*.unit_id' => 'nullable|integer|exists:units,id', // K96b: satuan jual (DUS/SET); quantity & unit_price dalam satuan itu
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount_amount' => 'nullable|numeric|min:0',
            'items.*.discount_type' => 'nullable|in:fixed,percentage',
            'items.*.custom_print_name' => 'nullable|string|max:255',
            'items.*.price_tier_used' => 'nullable|integer|between:1,4',
            'items.*.note' => 'nullable|string|max:500',
            'items.*.bundle_group' => 'nullable|string|max:40', // K102b
            'items.*.bundle_product_id' => 'nullable|integer|exists:products,id',
            'items.*.bundle_name' => 'nullable|string|max:255',
            'items.*.bundle_qty' => 'nullable|numeric|min:0.0001',
            'items.*.pickup_date' => 'nullable|date', // tanggal lama dikirim balik agar tidak hilang saat full-edit
            'discount_amount' => 'nullable|numeric|min:0',
            'discount_type' => 'nullable|in:fixed,percentage',
            'tax_mode' => 'nullable|in:include,exclude,none',
            'service_fee' => 'nullable|numeric|min:0',
            'service_name' => 'nullable|string|max:255',
            'service_taxable' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
        ]);

        $fail = fn (string $msg, string $code) => response()->json(['message' => $msg, 'error_code' => $code], 422);

        if ($deny = $this->editDenied($request, $sale)) {
            return $deny;
        }

        try {
            return DB::transaction(function () use ($validated, $request, $sale, $fail) {
                $sale = Sale::lockForUpdate()->findOrFail($sale->id);
                if ($block = $sale->editBlock()) { // cek ulang setelah lock
                    return $fail(...$block);
                }
                $openJob = $sale->mode === Sale::MODE_INSTALL && $sale->status === Sale::STATUS_IN_PROGRESS;
                $sale->load('items.itemBatches');

                // Uang yang sudah masuk: bon lunas asli = grand_total; bon kredit = DP + pelunasan (customer_payments).
                $ordPaid = (float) CustomerPayment::where('sale_id', $sale->id)
                    ->whereNull('voided_at')->where('is_card_settlement', false)->sum('amount');
                $creditOrigin = $sale->bon_status !== 'lunas' || $ordPaid > 0.004;
                $upfront = $creditOrigin ? (float) $sale->down_payment : (float) $sale->grand_total;
                $paid = $upfront + $ordPaid;

                // --- Hitung ulang total (sama dengan store) ---
                $taxRate = (float) $sale->tax_rate > 0 ? (float) $sale->tax_rate : (float) Setting::get('tax_rate', 11);
                $taxMode = $validated['tax_mode'] ?? $sale->tax_mode ?? 'exclude';
                $serviceTaxable = (bool) ($validated['service_taxable'] ?? $sale->service_taxable);
                $serviceFee = (float) ($validated['service_fee'] ?? $sale->service_fee);
                $serviceName = array_key_exists('service_name', $validated) ? $validated['service_name'] : $sale->service_name;
                $discountAmount = (float) ($validated['discount_amount'] ?? $sale->discount_amount);
                $discountType = $validated['discount_type'] ?? $sale->discount_type ?? 'fixed';
                $customerId = $validated['customer_id'] ?? $sale->customer_id;
                // K122b: nama/telepon ketikan layar menang atas yang tersimpan, tapi hanya untuk bon tanpa pelanggan terdaftar.
                $typedName = trim((string) ($validated['customer_name'] ?? $sale->customer_name));
                $typedPhone = trim((string) ($validated['customer_phone'] ?? $sale->customer_phone));
                $hasTypedName = ! Customer::isGenericName($typedName);
                $noCustomerYet = ! $customerId;

                // K203a: layar Ubah Bon selalu mengirim customer_id (null = pelanggan dikosongkan), jadi isinya menang:
                // nama ketikan jadi nama di bon walau bon punya pelanggan terdaftar; pelanggan dikosongkan + nama baru = ganti pelanggan.
                $customerSent = array_key_exists('customer_id', $validated);
                $sentName = trim((string) ($validated['customer_name'] ?? ''));
                if ($customerSent && ! $validated['customer_id'] && $sale->customer_id && ! Customer::isGenericName($sentName)) {
                    $oldPhone = trim((string) $sale->customer?->phone);
                    $customerId = $creditOrigin // bon yang sudah punya piutang wajib tetap punya pelanggan
                        ? Customer::findOrCreateFromTyped($sentName, $typedPhone === $oldPhone ? '' : $typedPhone, (int) ($validated['items'][0]['price_tier_used'] ?? 1))->id
                        : null;
                }
                // K203a: plat & jenis motor; bon pengerjaan tak boleh dikosongkan (sama dengan aturan checkout).
                $motorCols = [];
                foreach (['plate_number' => 'nomor plat', 'motorcycle_type' => 'jenis motor'] as $col => $label) {
                    if (! array_key_exists($col, $validated)) {
                        continue;
                    }
                    $v = trim((string) $validated[$col]);
                    if ($v === '' && $sale->mode === Sale::MODE_INSTALL) {
                        return $fail('Bon pengerjaan wajib ' . $label . '.', 'motor_required');
                    }
                    $motorCols[$col] = $v !== '' ? $v : null;
                }

                $customerTier = $customerId ? (($c = Customer::find($customerId)) ? (int) $c->price_tier : null) : null;

                $subtotal = 0;
                $taxableBase = 0;
                $itemsData = [];
                // K97c: stok bon lama dianggap kembali (dilepas di bawah) saat simulasi bagian PKP.
                $pkpShares = $this->pkpShares($validated['items'], $this->stockCredit($sale), true);
                $serviceShare = $pkpShares ? app(PkpService::class)->serviceShare() : 1.0;
                // posisi tanggal pengambilan item lama dipetakan by product_id+qty agar tidak tertimpa saat re-create.
                $oldItemDates = collect($sale->items)
                    ->mapWithKeys(fn ($i) => [$i->product_id . ':' . (string) $i->quantity => $i->pickup_date?->format('Y-m-d')])
                    ->all();
                foreach ($validated['items'] as $index => $item) {
                    $product = Product::findOrFail($item['product_id']);
                    $tier = $customerTier ?? ($item['price_tier_used'] ?? 1);
                    $tier = \App\Support\PriceTiers::effective((int) $tier);
                    [$factor, $unitCols] = $this->saleUnitFor($product, $item, $index);
                    $unitPrice = isset($item['unit_price']) ? (float) $item['unit_price'] : (float) $product->{'price_tier_' . $tier} * $factor; // harga per satuan jual

                    $lineTotal = $item['quantity'] * $unitPrice;
                    $itemDiscount = 0;
                    if (!empty($item['discount_amount']) && $item['discount_amount'] > 0) {
                        $itemDiscount = ($item['discount_type'] ?? 'fixed') === 'percentage'
                            ? $lineTotal * ($item['discount_amount'] / 100)
                            : $item['discount_amount'];
                    }
                    $itemDiscount = min($itemDiscount, $lineTotal);
                    $itemSubtotal = $lineTotal - $itemDiscount;
                    $subtotal += $itemSubtotal;

                    $isExempt = $product->is_tax_exempt
                        || ($product->product_type === 'service' && !$serviceTaxable);
                    $itemTaxRate = ($taxMode === 'none' || $isExempt) ? 0 : $taxRate;
                    $pkpBase = round($itemSubtotal * ($pkpShares[$index] ?? 1.0), 2);
                    $itemTax = $taxMode === 'include'
                        ? $pkpBase * ($itemTaxRate / (100 + $itemTaxRate))
                        : $pkpBase * ($itemTaxRate / 100);
                    if ($itemTaxRate > 0) {
                        $taxableBase += $pkpBase;
                    }

                    // K96b: baris disimpan dalam satuan DASAR; total baris tetap dari qty x harga satuan jual.
                    $itemsData[] = $unitCols + [
                        'product_id' => $item['product_id'],
                        'quantity' => round($item['quantity'] * $factor, 4),
                        'unit_price' => round($unitPrice / $factor, 2),
                        'discount_amount' => round($itemDiscount, 2),
                        'discount_type' => 'fixed',
                        'custom_print_name' => $item['custom_print_name'] ?? null,
                        'note' => $item['note'] ?? null,
                        'price_tier_used' => $tier,
                        'is_damaged' => false,
                        'subtotal' => $itemSubtotal,
                        'tax_amount' => round($itemTax, 2),
                        'tax_rate' => $itemTaxRate,
                        'sort_order' => $item['sort_order'] ?? $index,
                        'pickup_date' => $item['pickup_date'] ?? ($oldItemDates[$item['product_id'] . ':' . (string) $item['quantity']] ?? now()->toDateString()), // tanggal lama dipertahankan
                    ] + $this->bundleCols($item);
                }

                $globalDiscount = 0;
                if ($discountAmount > 0) {
                    if ($discountType === 'percentage' ? $discountAmount > 100 : $discountAmount > $subtotal) {
                        return $fail('Diskon melebihi subtotal.', 'discount_exceeds_subtotal');
                    }
                    $globalDiscount = $discountType === 'percentage' ? $subtotal * ($discountAmount / 100) : $discountAmount;
                }

                $taxableAmount = max(0, $taxableBase - $globalDiscount);
                if ($taxMode === 'include') {
                    $taxAmount = $taxableAmount * ($taxRate / (100 + $taxRate));
                    $grandTotal = $subtotal - $globalDiscount;
                } else {
                    $taxAmount = $taxableAmount * ($taxRate / 100);
                    $grandTotal = $subtotal - $globalDiscount + $taxAmount;
                }
                $serviceTax = 0.0;
                if ($serviceTaxable && $serviceFee > 0 && $taxMode !== 'none') {
                    $serviceTax = round($taxMode === 'exclude'
                        ? $serviceFee * $serviceShare * ($taxRate / 100)
                        : $serviceFee * $serviceShare * ($taxRate / (100 + $taxRate)), 2);
                }
                $taxAmount = round($taxAmount, 2) + $serviceTax;
                $grandTotal = round(round($grandTotal, 2) + $serviceFee + ($taxMode === 'exclude' ? $serviceTax : 0), 2);

                if ($grandTotal + 0.01 < $paid) {
                    return $fail($openJob
                        ? 'Total baru lebih kecil dari uang muka/pembayaran yang sudah diterima. Tutup pengerjaan dulu, lalu gunakan Retur untuk barang yang dikembalikan.'
                        : 'Total baru lebih kecil dari yang sudah dibayar. Gunakan Retur untuk mengembalikan barang.', 'total_below_paid');
                }

                $remaining = round($grandTotal - $paid, 2);
                $becomesCredit = $creditOrigin || $remaining > 0.01;
                if ($becomesCredit && !$creditOrigin && !$customerId) {
                    // K92i D3: sama dengan bon Pending baru: nama ketik di bon dibuatkan/dicarikan pelanggan; 422 hanya bila tanpa nama.
                    if (! $hasTypedName) {
                        return $fail('Bon jadi belum lunas: isi nama pelanggan atau pilih pelanggan terdaftar dulu.', 'credit_bon_requires_customer');
                    }
                    $customerId = Customer::findOrCreateFromTyped($typedName, $typedPhone, (int) ($validated['items'][0]['price_tier_used'] ?? 1))->id;
                }

                // --- Balik efek lama: jurnal + stok, hapus baris lama ---
                $oldSnapshot = [
                    'grand_total' => (float) $sale->grand_total,
                    'bon_status' => $sale->bon_status,
                    'items' => $sale->items->map(fn ($i) => [
                        'product_id' => $i->product_id, 'quantity' => (float) $i->quantity,
                        'unit_price' => (float) $i->unit_price, 'discount_amount' => (float) $i->discount_amount,
                        'subtotal' => (float) $i->subtotal,
                    ])->all(),
                ];
                $this->journalService->supersedeForEdit($sale);
                $this->fifoService->releaseForEdit($sale);

                // --- Terapkan item baru ---
                $update = [
                    'customer_id' => $customerId,
                    'subtotal' => $subtotal,
                    'discount_amount' => $discountAmount,
                    'discount_type' => $discountType,
                    'tax_mode' => $taxMode,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                    'service_fee' => $serviceFee,
                    'service_name' => $serviceName,
                    'service_taxable' => $serviceTaxable,
                    'service_tax_amount' => $serviceTax,
                    'notes' => array_key_exists('notes', $validated) ? $validated['notes'] : $sale->notes,
                ];
                if ($customerSent && ! Customer::isGenericName($sentName)) { // K203a: nama ketikan layar = nama di bon (dibaca Riwayat/Pending/nota)
                    $update['customer_name'] = $sentName;
                } elseif ($customerSent && $customerId && (int) $customerId !== (int) $sale->customer_id) {
                    $update['customer_name'] = Customer::find($customerId)?->name; // pelanggan terdaftar baru tanpa ketikan nama
                } elseif (! $customerSent && $noCustomerYet && $hasTypedName) { // K122b: simpan nama ketikan di bon tanpa pelanggan
                    $update['customer_name'] = $typedName;
                }
                $update += $motorCols;
                // No. telepon berdiri sendiri dari pilihan/perubahan pelanggan agar tidak hilang saat nama pelanggan berubah.
                if (array_key_exists('customer_phone', $validated)) {
                    $update['customer_phone'] = $typedPhone !== '' ? $typedPhone : null;
                }
                if ($creditOrigin) {
                    // Jurnal bon kredit selalu cabang non-lunas (Dr kas = DP, Dr piutang = sisa); lunas ditandai setelah jurnal.
                    $update['bon_status'] = $sale->bon_status === 'lunas' ? 'pending' : $sale->bon_status;
                } elseif ($remaining > 0.01) {
                    $update += ['bon_status' => 'pending', 'down_payment' => $upfront, 'cash_received' => $upfront, 'change_amount' => 0];
                }
                $sale->update($update);

                foreach ($itemsData as $itemData) {
                    $saleItem = $sale->items()->create($itemData);
                    $this->fifoService->deductStock(Product::findOrFail($itemData['product_id']), $itemData['quantity'], $saleItem, $this->sellWarehouseId());
                }

                $this->postSaleJournals($sale);

                // Pengerjaan yang masih berjalan: uang muka sudah dibukukan di jurnal WIP, jadi bon tidak ditandai lunas sebelum ditutup.
                if ($creditOrigin && $remaining <= 0.01 && ! $openJob) {
                    $sale->update(['bon_status' => 'lunas']);
                }

                \App\Models\AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'update',
                    'module' => 'ubah_bon_penjualan',
                    'subject_type' => Sale::class,
                    'subject_id' => $sale->id,
                    'old_values' => $oldSnapshot,
                    'new_values' => [
                        'grand_total' => $grandTotal,
                        'bon_status' => $sale->fresh()->bon_status,
                        'items' => collect($itemsData)->map(fn ($i) => collect($i)->only(['product_id', 'quantity', 'unit_price', 'discount_amount', 'subtotal'])->all())->all(),
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                ]);

                $sale = $sale->fresh(['items.product']);
                return response()->json([
                    'message' => 'Bon berhasil diubah.',
                    'data' => $sale,
                    'outstanding' => (float) $this->paymentJournalService->outstandingFor($sale)['outstanding'],
                ]);
            });
        } catch (JournalException $e) {
            return response()->json([
                'message' => 'Perubahan bon dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details' => $e->getMessage(),
            ], 500);
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), 'tidak mencukupi') || str_contains($e->getMessage(), 'tidak cukup.')) {
                return response()->json(['message' => $e->getMessage(), 'error_code' => 'insufficient_stock'], 422);
            }
            throw $e;
        }
    }
}
