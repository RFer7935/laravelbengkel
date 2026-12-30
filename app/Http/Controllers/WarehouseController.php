<?php

namespace App\Http\Controllers;

use App\Support\VariantMatch;
use App\Models\BatchMovement;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\GoodsReturn;
use App\Models\GoodsReturnItem;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\RackLocation;
use App\Models\StockBatch;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Supplier;
use App\Models\AuditLog;
use App\Models\ProductNote;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FifoStockService;
use App\Services\GoodsReceivingJournalService;
use App\Services\JournalService;
use App\Services\ReceivingArrivalService;
use App\Services\ReceivingCostService;
use App\Services\UnitConversionService;
use App\Services\GoodsReturnJournalService;
use App\Services\StockAdjustmentJournalService;
use App\Models\PhysicalStockLog;
use App\Exceptions\JournalException;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class WarehouseController extends Controller
{
    protected GoodsReceivingJournalService $receivingJournalService;
    protected GoodsReturnJournalService $returnJournalService;
    protected UnitConversionService $unitConversionService;
    protected StockAdjustmentJournalService $stockAdjustmentJournalService;

    public function __construct(
        GoodsReceivingJournalService $receivingJournalService,
        GoodsReturnJournalService $returnJournalService,
        UnitConversionService $unitConversionService,
        StockAdjustmentJournalService $stockAdjustmentJournalService
    ) {
        $this->receivingJournalService = $receivingJournalService;
        $this->returnJournalService = $returnJournalService;
        $this->unitConversionService = $unitConversionService;
        $this->stockAdjustmentJournalService = $stockAdjustmentJournalService;
    }

    /**
     * Session key holding the warehouse (gudang) the user is currently
     * "switched into". Null means "semua gudang" (no filter).
     */
    private const ACTIVE_WAREHOUSE_SESSION_KEY = 'warehouse_active_warehouse_id';
    private const ACTIVE_ENTITY_SESSION_KEY = 'warehouse_active_entity_id';

    private function activeWarehouseId(): ?int
    {
        $id = session(self::ACTIVE_WAREHOUSE_SESSION_KEY);
        return $id ? (int) $id : null;
    }

    /** @deprecated Use activeWarehouseId instead */
    private function activeEntityId(): ?int
    {
        $warehouseId = $this->activeWarehouseId();
        if ($warehouseId) {
            return Warehouse::where('id', $warehouseId)->value('entity_id');
        }
        return null;
    }

    // ── GET: gudang aktif saat ini + daftar gudang ──
    public function getActiveEntity()
    {
        $activeWarehouseId = $this->activeWarehouseId();

        $warehouse = $activeWarehouseId ? Warehouse::with('entity:id,name')->find($activeWarehouseId) : null;

        return response()->json([
            'warehouse_id' => $activeWarehouseId,
            'warehouse'    => $warehouse,
            'entity_id'    => $warehouse?->entity_id,
            'entity'       => $warehouse?->entity,
            'entities'     => Entity::active()->legacy()->byWarehouseCode()->get(['id', 'name']),
            'warehouses'   => Warehouse::with('entity:id,name')->where('is_active', true)->orderBy('code')->get(['id', 'name', 'code', 'is_active']),
        ]);
    }

    // ── GET: daftar gudang ──
    public function getWarehouses()
    {
        return response()->json(
            Warehouse::select('id', 'name', 'code', 'entity_id', 'is_active')
                ->where('is_active', true)
                ->with('entity:id,name')
                ->orderBy('code')
                ->get()
        );
    }

    // ── POST: switch gudang aktif ──
    public function setActiveEntity(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'entity_id'    => 'nullable|exists:entities,id', // backward compat
        ]);

        $warehouseId = $validated['warehouse_id'] ?? null;

        // If entity_id passed (backward compat), resolve warehouse_id
        if (!$warehouseId && isset($validated['entity_id'])) {
            $warehouseId = Warehouse::where('entity_id', $validated['entity_id'])->value('id');
        }

        if (empty($warehouseId)) {
            session()->forget(self::ACTIVE_WAREHOUSE_SESSION_KEY);
            session()->forget(self::ACTIVE_ENTITY_SESSION_KEY);
        } else {
            session([self::ACTIVE_WAREHOUSE_SESSION_KEY => (int) $warehouseId]);
            $warehouse = Warehouse::find($warehouseId);
            if ($warehouse) {
                session([self::ACTIVE_ENTITY_SESSION_KEY => (int) $warehouse->entity_id]);
            }
        }

        return $this->getActiveEntity();
    }

    // ── GET: products ──
    public function getProducts(Request $request)
    {
        // Explicit warehouse_id query param (from UI dropdown) takes priority, then session, then none (all).
        $warehouseId = $request->filled('warehouse_id')
            ? (int) $request->warehouse_id
            : $this->activeWarehouseId();

        // Satu query agregat untuk stok (bukan per produk).
        $stockByProduct = StockBatch::query()
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity_remaining) AS qty')
            ->pluck('qty', 'product_id');

        $globalRules = null; // dimuat sekali bila ada produk tanpa aturan sendiri (fallback seperti UnitConversionService)

        $products = Product::select([
            'id', 'name', 'sku', 'base_unit_id', 'rack_location_id', 'brand_id', 'price_tier_1', 'het_price',
            'hpp_encrypted', 'product_type',
            DB::raw('(SELECT unit_cost FROM stock_batches WHERE product_id = products.id ORDER BY received_at DESC, id DESC LIMIT 1) AS last_unit_cost'),
            DB::raw('(SELECT purchase_price FROM stock_batches WHERE product_id = products.id ORDER BY received_at DESC, id DESC LIMIT 1) AS last_batch_price'),
            DB::raw('(SELECT purchase_price FROM goods_receiving_items WHERE product_id = products.id ORDER BY id DESC LIMIT 1) AS last_purchase_price'),
            DB::raw('(SELECT unit_id FROM goods_receiving_items WHERE product_id = products.id ORDER BY id DESC LIMIT 1) AS last_purchase_unit_id'),
        ])
            // K98a: hanya layar Tambah Bon (include_non_inventory=1) yang boleh memilih barang Non-Inventaris
            ->whereIn('product_type', $request->boolean('include_non_inventory') ? ['product', 'non_inventory'] : ['product'])
            ->notBundle() // K102a: paket bundling tidak punya stok, tak muncul di opname/penerimaan/transfer
            ->with('baseUnit:id,name,abbreviation')
            ->with('rackLocation:id,code')
            ->with('brand:id,name')
            ->with('barcodes:id,product_id,barcode') // K96a: barcode + merk tampil di daftar pilih produk
            ->with('unitConversions');

        // K31: filtered modes never return the whole catalog (Tambah Bon). No filter = legacy full list
        // for the screens that still need it (opname, rak, dashboard).
        $filtered = false;
        if ($request->filled('q')) {
            $filtered = true;
            $products->search((string) $request->input('q'));
        }
        if ($request->filled('ids')) {
            $filtered = true;
            $products->whereIn('id', array_slice((array) $request->input('ids'), 0, 200));
        }
        if ($request->filled('skus')) {
            // exact SKU or exact barcode, batch (Excel import of receiving rows)
            $filtered = true;
            $codes = array_slice(array_map('strval', (array) $request->input('skus')), 0, 200);
            $products->where(fn ($w) => $w->whereIn('sku', $codes)
                ->orWhereHas('barcodes', fn ($b) => $b->whereIn('barcode', $codes)));
        }

        // K58: filter jenis/merk (tidak mematikan paging) dan urutan whitelist.
        if ($request->filled('category_id')) {
            $products->where('category_id', (int) $request->input('category_id'));
        }
        if ($request->filled('brand_id')) {
            $products->where('brand_id', (int) $request->input('brand_id'));
        }

        // K31b: tanpa filter pun dipaging (page, per_page default 50, maks 200); body tetap array,
        // total ada di header X-Total / X-Last-Page agar pemanggil lama tidak rusak.
        // K58: pencarian `q` + `page` eksplisit juga dipaging (daftar hasil transfer / opname).
        $paged = !$filtered || ($request->filled('q') && !$request->filled('ids') && !$request->filled('skus') && $request->filled('page'));
        $perPage = max(1, min(200, (int) $request->input('per_page', 50)));
        $limit = !$paged ? ($request->filled('skus') || $request->filled('ids') ? 200 : 50) : $perPage;
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $sortSql = match ($request->input('sort')) {
            'name' => 'products.name',
            'sku' => 'products.sku',
            'brand' => '(SELECT name FROM brands WHERE brands.id = products.brand_id)',
            'rack' => '(SELECT code FROM rack_locations WHERE rack_locations.id = products.rack_location_id)',
            'stock' => '(SELECT COALESCE(SUM(quantity_remaining), 0) FROM stock_batches WHERE product_id = products.id'
                . ($warehouseId ? ' AND warehouse_id = ' . (int) $warehouseId : '') . ')',
            default => null,
        };
        if ($sortSql) {
            $products->getQuery()->reorder(); // urutan relevansi pencarian diganti pilihan pengguna
            $products->orderByRaw("$sortSql $dir");
        }
        $products->orderBy('name');
        $total = !$paged ? null : (clone $products)->toBase()->getCountForPagination();
        $seesCost = Product::hppVisibleTo($request->user()); // K214
        $products = $products
            ->when($paged, fn ($q) => $q->offset((max(1, (int) $request->input('page', 1)) - 1) * $perPage))
            ->limit($limit)
            ->get()
            ->map(function ($p) use ($stockByProduct, $seesCost, &$globalRules) {
                // Harga beli terakhir per satuan dasar; aturan konversi sama dengan UnitConversionService::factorToBase.
                $lastPriceBase = 0.0;
                if ($p->last_purchase_price !== null) {
                    $unitId = (int) $p->last_purchase_unit_id;
                    $baseId = (int) $p->base_unit_id;
                    $factor = null;
                    if ($unitId === $baseId) {
                        $factor = 1.0;
                    } elseif ($baseId > 0) {
                        $rules = $p->unitConversions;
                        if ($rules->isEmpty()) {
                            $rules = $globalRules ??= \App\Models\UnitConversion::query()->get();
                        }
                        foreach ($rules as $r) {
                            $f = (float) $r->conversion_factor;
                            if ($f <= 0) continue;
                            if ((int) $r->from_unit_id === $unitId && (int) $r->to_unit_id === $baseId) { $factor = $f; break; }
                            if ((int) $r->from_unit_id === $baseId && (int) $r->to_unit_id === $unitId) { $factor = 1.0 / $f; break; }
                        }
                    }
                    if ($factor) {
                        $lastPriceBase = round((float) $p->last_purchase_price / $factor, 6);
                    }
                }

                $row = [
                    'id'               => $p->id,
                    'name'             => $p->name,
                    'sku'              => $p->sku,
                    'base_unit'        => $p->baseUnit?->name ?? 'Pcs',
                    'base_unit_id'     => $p->base_unit_id,
                    'rack_location'    => $p->rackLocation?->code ?? '-',
                    'rack_location_id' => $p->rack_location_id,
                    'brand'            => $p->brand?->name ?? '-',
                'brand_image'      => $p->brand?->image_url,
                    'barcodes'         => $p->barcodes->pluck('barcode')->values(),
                    'stock'            => (float) ($stockByProduct[$p->id] ?? 0),
                    'product_type'     => $p->product_type,
                    // K58: surplus opname butuh HPP satuan hanya bila belum ada biaya sama sekali (nilai HPP tidak dikirim).
                    'needs_cost'       => (float) $p->last_unit_cost <= 0 && (float) $p->last_batch_price <= 0 && (float) ($p->hpp ?? 0) <= 0,
                    'price'            => (float) ($p->price_tier_1 ?? 0),
                    'het_price'        => (float) ($p->het_price ?? 0),
                    'last_unit_cost'   => $p->last_unit_cost !== null ? (float) $p->last_unit_cost : null,
                    'last_purchase_price_base' => $lastPriceBase,
                    'unit_conversions' => $p->unitConversions->map(fn ($uc) => [
                        'from_unit_id' => (int) $uc->from_unit_id,
                        'to_unit_id'   => (int) $uc->to_unit_id,
                        'factor'       => (float) $uc->conversion_factor,
                    ])->values(),
                ];
                if (! $seesCost) {
                    unset($row['last_unit_cost'], $row['last_purchase_price_base']);
                }

                return $row;
            });

        $resp = response()->json($products);
        if ($total !== null) {
            $resp->header('X-Total', $total)->header('X-Last-Page', max(1, (int) ceil($total / $perPage)));
        }
        return $resp;
    }

    // ── GET: suppliers ──
    public function getSuppliers()
    {
        return response()->json(Supplier::select('id', 'name', 'default_tax_mode')->orderBy('name')->get());
    }

    // ── GET: entities ──
    public function getEntities()
    {
        return response()->json(Entity::select('id', 'name')->legacy()->byWarehouseCode()->get());
    }

    // ── GET: rack locations ──
    // Rak tidak wajib punya gudang (lihat migration add_entity_id_to_rack_locations,
    // kolom nullable). Saat gudang aktif dipilih, hanya tampilkan rak milik gudang
    // itu ditambah rak "Gudang Umum" (entity_id null/warehouse_id null) — rak tetap kelihatan meski
    // belum dipisah ke gudang manapun.
    public function getRackLocations()
    {
        $activeWarehouseId = $this->activeWarehouseId();

        $query = RackLocation::with(['entity', 'warehouse:id,name,code'])->orderBy('code');

        if ($activeWarehouseId) {
            $query->where(function ($q) use ($activeWarehouseId) {
                $q->where('warehouse_id', $activeWarehouseId)->orWhereNull('warehouse_id');
            });
        }

        return response()->json($query->get());
    }

    // ── POST: goods receiving ──
    public function storeReceiving(Request $request)
    {
        $request->validate([
            'receipt_number'                   => 'required|string',
            'supplier_id'                        => 'required|exists:suppliers,id',
            'entity_id'                          => ['required', \Illuminate\Validation\Rule::exists('entities', 'id')->where('kind', 'owner')], // K95g: Entitas Faktur (pemilik NPWP) wajib
            'warehouse_id'                       => ['nullable', \Illuminate\Validation\Rule::exists('warehouses', 'id')->where('is_active', true)],
            'received_date'                      => 'required|date',
            'arrival_date'                       => 'nullable|date', // K105a: Tanggal Barang Datang
            'items'                              => 'required|array|min:1',
            'items.*.product_id'                 => 'required|exists:products,id',
            'items.*.quantity'                   => 'required|numeric|min:0.0001',
            'items.*.unit_id'                    => 'required|exists:units,id',
            'items.*.purchase_price'             => 'required|numeric|min:0',
            'items.*.discount_percent'             => 'nullable|numeric|min:0|max:100',
            'items.*.second_discount_percent'    => 'nullable|numeric|min:0|max:100',
            'items.*.third_discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.fourth_discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.sort_order'                 => 'nullable|integer|min:0',
            // Footer fields
            'no_faktur'                          => 'nullable|string|max:100',
            'pot_faktur'                         => 'nullable|numeric|min:0',
            'pajak_persen'                       => 'nullable|numeric|min:0|max:100',
            'pajak_nominal'                      => 'nullable|numeric|min:0',
            'biaya_lain'                         => 'nullable|numeric|min:0',
            'tax_mode'                           => 'nullable|in:non,include,exclude',
            'arrival_status'                     => 'nullable|in:arrived,in_transit', // K92d
        ]);

        try {
            DB::beginTransaction();
            $inTransit = $request->input('arrival_status') === 'in_transit'; // K92d: CBD

            // Resolve warehouse (session > body > resolve-from-entity)
            $warehouseId = $this->resolveWarehouseId($request);

            // K95g: pemilik faktur selalu dari permintaan (sudah divalidasi kind owner); tidak diturunkan dari gudang.
            $entityId = (int) $request->entity_id;

            // Footer values (default 0)
            $potFaktur  = (float) ($request->pot_faktur ?? 0);
            $pajakPersen = (float) ($request->pajak_persen ?? 0);
            $pajakNominal = (float) ($request->pajak_nominal ?? 0);
            $biayaLain  = (float) ($request->biaya_lain ?? 0);

            // First pass: calculate total_price per item and collect for proportional allocation
            $itemData = [];

            // Prefetch products (with base unit) to resolve unit conversion rules
            $productIds = array_unique(array_column($request->items, 'product_id'));
            $products = Product::whereIn('id', $productIds)
                ->with('baseUnit:id,name,abbreviation')
                ->get()->keyBy('id');
            $products->each(fn ($p) => $this->assertNotBundle($p)); // K102a

            foreach ($request->items as $item) {
                $qty   = (float) $item['quantity'];
                $price = (float) $item['purchase_price'];
                $disc1 = (float) ($item['discount_percent'] ?? 0);
                $disc2 = (float) ($item['second_discount_percent'] ?? 0);
                $disc3 = (float) ($item['third_discount_percent'] ?? 0);
                $disc4 = (float) ($item['fourth_discount_percent'] ?? 0);

                $product = $products[$item['product_id']] ?? null;
                $factor = $product
                    ? $this->unitConversionService->factorToBase($product, (int) $item['unit_id'])
                    : 1.0;
                $baseQty = $qty * $factor;

                $subtotal       = $qty * $price;
                $afterDisc1     = $subtotal * (1 - $disc1 / 100);
                $totalPrice     = $afterDisc1 * (1 - $disc2 / 100) * (1 - $disc3 / 100) * (1 - $disc4 / 100);
                $discountAmount = $subtotal - $totalPrice;

                $itemData[] = [
                    'product_id'            => $item['product_id'],
                    'quantity'              => $qty,
                    'unit_id'               => $item['unit_id'],
                    'purchase_price'        => $price,
                    'discount_percent'      => $disc1,
                    'second_discount_percent' => $disc2,
                    'third_discount_percent' => $disc3,
                    'fourth_discount_percent' => $disc4,
                    'discount_amount'       => round($discountAmount, 2),
                    'total_price'           => round($totalPrice, 2),
                    'sort_order'            => $item['sort_order'] ?? 0,
                    'rack_location_id'      => $item['rack_location_id'] ?? null,
                    'conversion_factor'     => $factor,
                    'base_qty'              => $baseQty,
                ];
            }

            // Total bon dan modal per baris (K227: satu rumus, lihat ReceivingCostService)
            $taxMode = $request->input('tax_mode') ?: 'exclude';
            $alokasi = ReceivingCostService::allocate(
                array_map(fn ($i) => ['total' => $i['total_price'], 'base' => $i['base_qty'], 'fallback' => $i['purchase_price'] / $i['conversion_factor']], $itemData),
                $potFaktur, $biayaLain, $taxMode, $pajakPersen, $pajakNominal
            );
            ['pajak_persen' => $pajakPersen, 'pajak_nominal' => $pajakNominal, 'total_akhir' => $totalAkhir] = $alokasi;

            // Create receiving with footer fields
            $receiving = GoodsReceiving::create([
                'receipt_number'   => $request->receipt_number,
                'supplier_id'      => $request->supplier_id,
                'entity_id'        => $entityId,
                'warehouse_id'   => $warehouseId,
                'received_by'      => Auth::id(),
                'received_date'    => $request->received_date,
                'arrival_date'     => $inTransit ? null : ($request->arrival_date ?: $request->received_date), // K105a
                'notes'            => $request->notes,
                'no_faktur'        => $request->no_faktur,
                'pot_faktur'       => $potFaktur,
                'pajak_persen'     => $pajakPersen,
                'pajak_nominal'    => $pajakNominal,
                'biaya_lain'       => $biayaLain,
                'total_akhir'      => $totalAkhir,
                'tax_mode'         => $taxMode,
                'arrival_status'   => $inTransit ? 'in_transit' : 'arrived',
                'arrived_at'       => $inTransit ? null : now(), // K92i D5: COD langsung = barang datang saat disimpan
                'arrived_by'       => $inTransit ? null : Auth::id(),
            ]);

            // Second pass: create items and stock batches with allocated unit_cost
            foreach ($itemData as $idx => $item) {
                $qty = $item['quantity'];
                $baseQty = $item['base_qty'];
                $factor = $item['conversion_factor'];
                $baseUnitId = $products[$item['product_id']]->base_unit_id ?? $item['unit_id'];
                $totalPrice = $item['total_price'];
                $unitCost = $alokasi['lines'][$idx]['unit_cost'];

                GoodsReceivingItem::create([
                    'receiving_id'               => $receiving->id,
                    'product_id'                 => $item['product_id'],
                    'quantity'                   => $qty,
                    'unit_id'                    => $item['unit_id'],
                    'quantity_in_base_unit'      => $baseQty,
                    'purchase_price'             => $item['purchase_price'],
                    'discount_percent'             => $item['discount_percent'],
                    'second_discount_percent'    => $item['second_discount_percent'],
                    'third_discount_percent' => $item['third_discount_percent'],
                    'fourth_discount_percent' => $item['fourth_discount_percent'],
                    'discount_amount'            => $item['discount_amount'],
                    'total_price'                => round($totalPrice, 2),
                    'sort_order'                 => $item['sort_order'],
                    // K98a: Non-Inventaris menyimpan unit_cost selalu (dasar jurnal 5-1310), tanpa batch stok.
                    'unit_cost'                  => ($inTransit || $products[$item['product_id']]->isNonInventory()) ? $unitCost : null,
                    'rack_location_id'           => $inTransit ? ($item['rack_location_id'] ?? null) : null,
                ]);

                // CBD (in_transit): stok belum masuk; biaya & rak disimpan di item untuk saat barang datang.
                if ($products[$item['product_id']]->isNonInventory()) {
                    $this->claimNonInventoryOwner($products[$item['product_id']], $entityId);
                } elseif (! $inTransit) {
                    app(ReceivingArrivalService::class)->stockIn(
                        $receiving, $item['product_id'], $baseQty, $unitCost,
                        $item['purchase_price'] / $factor, $item['discount_amount'],
                        $baseUnitId, $item['rack_location_id'] ?? null
                    );
                }
            }

            AuditLog::create([
                'user_id'      => Auth::id(),
                'action'       => 'Penerimaan Barang',
                'module'       => 'Warehouse',
                'subject_type' => GoodsReceiving::class,
                'subject_id'   => $receiving->id,
                'old_values'   => null,
                'new_values'   => json_encode([
                    'receipt_number' => $request->receipt_number,
                    'items'          => count($request->items),
                ]),
                'ip_address' => $request->ip(),
            ]);

            // Posting jurnal dalam transaksi yang sama: jika jurnal gagal,
            // penerimaan ikut batal (rollback). Ikuti kebijakan penjualan.
            $this->receivingJournalService->createForReceiving($receiving->fresh());

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Penerimaan barang berhasil disimpan',
                'data'    => [
                    'receiving_id'   => $receiving->id,
                    'receipt_number' => $receiving->receipt_number,
                ],
            ]);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('storeReceiving journal failed: ' . $e->getMessage());
            return response()->json([
                'success'     => false,
                'message'     => 'Penerimaan dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code'  => 'journal_failed',
                'details'     => $e->getMessage(),
            ], 500);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            Log::error('storeReceiving validation: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('storeReceiving: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    /** K98a: barang Non-Inventaris tidak punya stok; opname/penyesuaian/item masuk-keluar-transfer ditolak (422). */
    private function assertStocked(?Product $product): void
    {
        $this->assertNotBundle($product);
        if ($product?->isNonInventory()) {
            throw ValidationException::withMessages(['stock' => "'{$product->name}' adalah barang Non-Inventaris (tanpa stok)."]);
        }
    }

    /** K102a: paket bundling tidak boleh punya batch stok sendiri (InvalidArgumentException = 422 di semua endpoint stok). */
    private function assertNotBundle(?Product $product): void
    {
        if ($product?->isBundle()) {
            throw new \InvalidArgumentException(Product::BUNDLE_NO_STOCK_MESSAGE, (int) $product->id);
        }
    }

    /** K98a: bon masuk pertama sebuah barang Non-Inventaris tanpa pemilik menetapkan Entitas Faktur sebagai pemiliknya. */
    private function claimNonInventoryOwner(Product $product, int $entityId): void
    {
        if (! $product->owner_entity_id) {
            $product->update(['owner_entity_id' => $entityId]);
        }
    }

    // ── POST: batch receiving (M9 enhanced with discount_percent, total_price, receipt_image) ──
    public function storeReceivingBatch(Request $request)
    {
        $request->validate([
            'receipt_number'           => 'required|string|max:255',
            'supplier_id'              => 'required|exists:suppliers,id',
            'entity_id'                => ['required', \Illuminate\Validation\Rule::exists('entities', 'id')->where('kind', 'owner')], // K95g: Entitas Faktur (pemilik NPWP) wajib
            'warehouse_id'               => ['nullable', \Illuminate\Validation\Rule::exists('warehouses', 'id')->where('is_active', true)],
            'received_date'            => 'required|date',
            'arrival_date'             => 'nullable|date', // K105a
            'items'                    => 'required|array|min:1',
            'items.*.product_id'       => 'required|exists:products,id',
            'items.*.quantity'         => 'required|numeric|min:0.0001',
            'items.*.unit_id'          => 'required|exists:units,id',
            'items.*.purchase_price'   => 'required|numeric|min:0',
            'items.*.discount_percent'           => 'nullable|numeric|min:0|max:100',
            'items.*.second_discount_percent'    => 'nullable|numeric|min:0|max:100',
            'items.*.third_discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.fourth_discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.description'            => 'nullable|string|max:500',
            'items.*.order_qty'              => 'nullable|numeric|min:0',
            'items.*.type'                     => 'nullable|string|in:produk,jasa',
            'items.*.rack_location_id'       => 'nullable|exists:rack_locations,id',
            'receipt_image'                => 'nullable|image|max:2048',
            // Footer fields
            'no_faktur'                    => 'nullable|string|max:100',
            'pot_faktur'                   => 'nullable|numeric|min:0',
            'pajak_persen'                 => 'nullable|numeric|min:0|max:100',
            'pajak_nominal'                => 'nullable|numeric|min:0',
            'biaya_lain'                   => 'nullable|numeric|min:0',
            'tax_mode'                     => 'nullable|in:non,include,exclude',
            'arrival_status'               => 'nullable|in:arrived,in_transit', // K92d
        ]);

        try {
            DB::beginTransaction();
            $inTransit = $request->input('arrival_status') === 'in_transit'; // K92d: CBD

            // Handle photo upload
            $receiptImagePath = null;
            if ($request->hasFile('receipt_image')) {
                $receiptImagePath = \App\Services\ImageUploadService::uploadAsWebp($request->file('receipt_image'), 'receipts');
            }

            // Footer values (default 0)
            $potFaktur   = (float) ($request->pot_faktur ?? 0);
            $pajakPersen = (float) ($request->pajak_persen ?? 0);
            $pajakNominal = (float) ($request->pajak_nominal ?? 0);
            $biayaLain   = (float) ($request->biaya_lain ?? 0);

            // Resolve warehouse (session > body > resolve-from-entity)
            $warehouseId = $this->resolveWarehouseId($request);

            // K95g: pemilik faktur selalu dari permintaan (sudah divalidasi kind owner); tidak diturunkan dari gudang.
            $entityId = (int) $request->entity_id;

            // First pass: calculate total_price per item and collect for proportional allocation
            $itemData = [];

            // Prefetch products (with base unit) to resolve unit conversion rules
            $productIds = array_unique(array_column($request->items, 'product_id'));
            $products = Product::whereIn('id', $productIds)
                ->with('baseUnit:id,name,abbreviation')
                ->get()->keyBy('id');
            $products->each(fn ($p) => $this->assertNotBundle($p)); // K102a

            foreach ($request->items as $item) {
                $qty = (float) $item['quantity'];
                $price = (float) $item['purchase_price'];
                $disc1 = (float) ($item['discount_percent'] ?? 0);
                $disc2 = (float) ($item['second_discount_percent'] ?? 0);
                $disc3 = (float) ($item['third_discount_percent'] ?? 0);
                $disc4 = (float) ($item['fourth_discount_percent'] ?? 0);

                $product = $products[$item['product_id']] ?? null;
                $factor = $product
                    ? $this->unitConversionService->factorToBase($product, (int) $item['unit_id'])
                    : 1.0;
                $baseQty = $qty * $factor;

                // Stacking discount: disc1 applied first, then disc2 of remaining
                $subtotal = $qty * $price;
                $afterDisc1 = $subtotal * (1 - $disc1 / 100);
                $totalPrice = $afterDisc1 * (1 - $disc2 / 100) * (1 - $disc3 / 100) * (1 - $disc4 / 100);
                $discountAmount = $subtotal - $totalPrice;

                $itemData[] = [
                    'product_id'           => $item['product_id'],
                    'quantity'             => $qty,
                    'unit_id'              => $item['unit_id'],
                    'purchase_price'       => $price,
                    'discount_percent'        => $disc1,
                    'second_discount_percent' => $disc2,
                    'third_discount_percent' => $disc3,
                    'fourth_discount_percent' => $disc4,
                    'discount_amount'          => round($discountAmount, 2),
                    'total_price'          => round($totalPrice, 2),
                    'description'          => $item['description'] ?? null,
                    'order_qty'            => $item['order_qty'] ?? 0,
                    'type'                 => $item['type'] ?? 'produk',
                    'sort_order'           => $item['sort_order'] ?? 0,
                    'rack_location_id'     => $item['rack_location_id'] ?? null,
                    'conversion_factor'    => $factor,
                    'base_qty'             => $baseQty,
                ];
            }

            // Total bon dan modal per baris (K227: satu rumus, lihat ReceivingCostService)
            $taxMode = $request->input('tax_mode') ?: 'exclude';
            $alokasi = ReceivingCostService::allocate(
                array_map(fn ($i) => ['total' => $i['total_price'], 'base' => $i['base_qty'], 'fallback' => $i['purchase_price'] / $i['conversion_factor']], $itemData),
                $potFaktur, $biayaLain, $taxMode, $pajakPersen, $pajakNominal
            );
            ['pajak_persen' => $pajakPersen, 'pajak_nominal' => $pajakNominal, 'total_akhir' => $totalAkhir] = $alokasi;

            // Create receiving with footer fields
            $receiving = GoodsReceiving::create([
                'receipt_number'  => $request->receipt_number,
                'supplier_id'     => $request->supplier_id,
                'entity_id'       => $entityId,
                'warehouse_id'    => $warehouseId,
                'received_by'     => Auth::id(),
                'received_date'   => $request->received_date,
                'arrival_date'    => $inTransit ? null : ($request->arrival_date ?: $request->received_date), // K105a
                'notes'           => $request->notes,
                'receipt_image'   => $receiptImagePath,
                'no_faktur'       => $request->no_faktur,
                'pot_faktur'      => $potFaktur,
                'pajak_persen'    => $pajakPersen,
                'pajak_nominal'   => $pajakNominal,
                'biaya_lain'      => $biayaLain,
                'total_akhir'     => $totalAkhir,
                'tax_mode'        => $taxMode,
                'arrival_status'  => $inTransit ? 'in_transit' : 'arrived',
                'arrived_at'      => $inTransit ? null : now(),
                'arrived_by'      => $inTransit ? null : Auth::id(),
            ]);

            // Second pass: create items and stock batches with allocated unit_cost
            foreach ($itemData as $idx => $item) {
                $qty = $item['quantity'];
                $baseQty = $item['base_qty'];
                $factor = $item['conversion_factor'];
                $baseUnitId = $products[$item['product_id']]->base_unit_id ?? $item['unit_id'];
                $totalPrice = $item['total_price'];
                $unitCost = $alokasi['lines'][$idx]['unit_cost'];

                GoodsReceivingItem::create([
                    'receiving_id'           => $receiving->id,
                    'product_id'             => $item['product_id'],
                    'quantity'               => $qty,
                    'unit_id'                => $item['unit_id'],
                    'quantity_in_base_unit'  => $baseQty,
                    'purchase_price'         => $item['purchase_price'],
                    'discount_percent'          => $item['discount_percent'],
                    'second_discount_percent'   => $item['second_discount_percent'],
                    'third_discount_percent' => $item['third_discount_percent'],
                    'fourth_discount_percent' => $item['fourth_discount_percent'],
                    'discount_amount'          => $item['discount_amount'],
                    'total_price'           => round($totalPrice, 2),
                    'description'           => $item['description'],
                    'order_qty'             => $item['order_qty'],
                    'type'                  => $item['type'],
                    'sort_order'            => $item['sort_order'],
                    'unit_cost'             => ($inTransit || $products[$item['product_id']]->isNonInventory()) ? $unitCost : null,
                    'rack_location_id'      => $inTransit ? ($item['rack_location_id'] ?? null) : null,
                ]);

                // CBD (in_transit): stok belum masuk; biaya & rak disimpan di item untuk saat barang datang.
                if ($products[$item['product_id']]->isNonInventory()) {
                    $this->claimNonInventoryOwner($products[$item['product_id']], $entityId);
                } elseif (! $inTransit) {
                    app(ReceivingArrivalService::class)->stockIn(
                        $receiving, $item['product_id'], $baseQty, $unitCost,
                        $item['purchase_price'] / $factor, $item['discount_amount'],
                        $baseUnitId, $item['rack_location_id'] ?? null
                    );
                }
            }

            AuditLog::create([
                'user_id'      => Auth::id(),
                'action'       => 'Penerimaan Barang (Batch)',
                'module'       => 'Warehouse',
                'subject_type' => GoodsReceiving::class,
                'subject_id'   => $receiving->id,
                'old_values'   => null,
                'new_values'   => json_encode([
                    'receipt_number' => $request->receipt_number,
                    'items'          => count($request->items),
                ]),
                'ip_address'   => $request->ip(),
            ]);

            // Posting jurnal dalam transaksi yang sama: jika jurnal gagal,
            // penerimaan ikut batal (rollback).
            $this->receivingJournalService->createForReceiving($receiving->fresh());

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Penerimaan batch berhasil — ' . count($request->items) . ' item',
                'data'    => [
                    'receiving_id'   => $receiving->id,
                    'receipt_number' => $receiving->receipt_number,
                ],
            ]);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('storeReceivingBatch journal failed: ' . $e->getMessage());
            return response()->json([
                'success'     => false,
                'message'     => 'Penerimaan dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code'  => 'journal_failed',
                'details'     => $e->getMessage(),
            ], 500);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            Log::error('storeReceivingBatch validation: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('storeReceivingBatch: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    // ── POST: retur kepada supplier ──
    public function storeReturn(Request $request)
    {
        $request->validate([
            'receipt_number'     => 'required|string',
            'receiving_id'       => 'required|exists:goods_receivings,id',
            'items'              => 'required|array|min:1',
            'items.*.stock_batch_id'   => 'required_without:items.*.receiving_item_id|nullable|exists:stock_batches,id',
            'items.*.receiving_item_id' => 'nullable|exists:goods_receiving_items,id', // K98a: barang Non-Inventaris (tanpa batch)
            'items.*.quantity'           => 'required|numeric|min:0.0001',
            'items.*.reason'             => 'nullable|string|max:500',
            'notes'              => 'nullable|string|max:1000',
            // Optional nota retur fields (PMK 81/2024 Ps. 288)
            'nota_return_number' => 'nullable|string|max:100',
            'nota_return_date'   => 'nullable|date',
            'buyer_name'         => 'nullable|string|max:100',
            'buyer_address'      => 'nullable|string|max:500',
            'buyer_npwp'         => 'nullable|string|max:50',
            'seller_name'        => 'nullable|string|max:100',
            'seller_address'     => 'nullable|string|max:500',
            'seller_npwp'        => 'nullable|string|max:50',
        ]);

        try {
            DB::beginTransaction();

            // K226: kunci bon (antre retur/Ubah Bon pada bon yang sama) lalu batch yang diminta, sebelum membaca sisa.
            $receiving = GoodsReceiving::whereKey($request->receiving_id)->lockForUpdate()->firstOrFail();
            $batches = StockBatch::whereIn('id', collect($request->items)->pluck('stock_batch_id')->filter()->unique()->values())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $userId = Auth::id();

            // Resolve warehouse from receiving
            $warehouseId = $receiving->warehouse_id;
            $entityId = $receiving->entity_id;
            $supplierId = $receiving->supplier_id;

            // Generate return receipt number if not provided
            $returnReceiptNumber = $request->receipt_number;

            // Calculate total return value and validate quantities against batch stock
            $totalReturnValue = 0.0;
            $validatedItems = [];
            // K226: jumlah semua baris per batch / per item Non-Inventaris; dua baris tidak boleh melewati sisa bersama.
            $askedBatch = [];
            $askedItem = [];

            foreach ($request->items as $item) {
                // K98a: baris Non-Inventaris diretur lewat item bon, tanpa batch/stok; nilai = unit_cost item.
                if (empty($item['stock_batch_id'])) {
                    $ri = GoodsReceivingItem::where('receiving_id', $receiving->id)->findOrFail($item['receiving_item_id']);
                    if (! $ri->product?->isNonInventory()) {
                        throw new \InvalidArgumentException('Barang ini punya stok; pilih lewat batch stok.');
                    }
                    $qty = (float) $item['quantity'];
                    $left = (float) $ri->quantity_in_base_unit - (float) GoodsReturnItem::where('receiving_item_id', $ri->id)->sum('quantity');
                    $asked = $askedItem[$ri->id] = ($askedItem[$ri->id] ?? 0) + $qty;
                    if (round($asked - $left, 4) > 0) {
                        throw new \InvalidArgumentException('Kuantitas retur melebihi sisa yang belum diretur untuk ' . $ri->product->name
                            . ' (diminta ' . round($asked, 4) . ', sisa ' . round($left, 4) . ').');
                    }
                    $unitCost = round((float) $ri->unit_cost, 2);
                    $totalReturnValue += $qty * $unitCost;
                    $validatedItems[] = ['batch' => null, 'receiving_item' => $ri, 'product_id' => $ri->product_id,
                        'quantity' => $qty, 'unit_cost' => $unitCost, 'reason' => $item['reason'] ?? null];
                    continue;
                }

                $batch = $batches->get((int) $item['stock_batch_id']) ?? StockBatch::findOrFail($item['stock_batch_id']);

                // Batch must belong to the receiving
                if ($batch->receiving_id !== $receiving->id) {
                    throw new \InvalidArgumentException('Batch #' . $batch->id . ' tidak ada di bon penerimaan ini.');
                }

                $qty = (float) $item['quantity'];
                $unitCost = (float) ($batch->unit_cost ?? $batch->purchase_price);

                // Validate: return quantity cannot exceed remaining batch stock
                $asked = $askedBatch[$batch->id] = ($askedBatch[$batch->id] ?? 0) + $qty;
                if (round($asked - (float) $batch->quantity_remaining, 4) > 0) {
                    throw new \InvalidArgumentException('Kuantitas retur ' . ($batch->product?->name ?? 'batch #' . $batch->id)
                        . ' melebihi stok tersisa (diminta ' . round($asked, 4) . ', sisa ' . round((float) $batch->quantity_remaining, 4) . ').');
                }

                $totalReturnValue += $qty * $unitCost;

                $validatedItems[] = [
                    'batch'            => $batch,
                    'product_id'       => $batch->product_id,
                    'quantity'         => $qty,
                    'unit_cost'        => $unitCost,
                    'reason'           => $item['reason'] ?? null,
                ];
            }

            // Create the return document
            $return = GoodsReturn::create([
                'receipt_number'   => $returnReceiptNumber,
                'receiving_id'     => $receiving->id,
                'supplier_id'      => $supplierId,
                'entity_id'        => $entityId,
                'warehouse_id'     => $warehouseId,
                'created_by'       => $userId,
                'return_date'      => now()->toDateString(),
                'notes'            => $request->notes,
                // Nota retur fields (optional)
                'nota_return_number' => $request->nota_return_number,
                'nota_return_date'   => $request->nota_return_date,
                'buyer_name'         => $request->buyer_name,
                'buyer_address'      => $request->buyer_address,
                'buyer_npwp'         => $request->buyer_npwp,
                'seller_name'        => $request->seller_name,
                'seller_address'     => $request->seller_address,
                'seller_npwp'        => $request->seller_npwp,
            ]);

            // Item bon pemilik tiap batch (kebalikan dari pasangan item => batch).
            $itemOfBatch = [];
            foreach ($receiving->batchesByItem() as $itemId => $b) {
                if ($b) {
                    $itemOfBatch[$b->id] = $itemId;
                }
            }

            // Create return items and reduce batch stock
            foreach ($validatedItems as $item) {
                $batch = $item['batch'];

                if (! $batch) { // K98a: Non-Inventaris, tanpa batch & log stok
                    GoodsReturnItem::create([
                        'goods_return_id'   => $return->id,
                        'receiving_item_id' => $item['receiving_item']->id,
                        'stock_batch_id'    => null,
                        'product_id'        => $item['product_id'],
                        'quantity'          => $item['quantity'],
                        'unit_cost'         => $item['unit_cost'],
                        'reason'            => $item['reason'],
                    ]);
                    continue;
                }

                GoodsReturnItem::create([
                    'goods_return_id'  => $return->id,
                    'receiving_item_id' => $itemOfBatch[$batch->id] ?? null,
                    'stock_batch_id'    => $batch->id,
                    'product_id'        => $item['product_id'],
                    'quantity'          => $item['quantity'],
                    'unit_cost'         => $item['unit_cost'],
                    'reason'            => $item['reason'],
                ]);

                // Reduce batch stock — retur keluarkan dari batch asal, bukan LIFO global
                $batch->decrement('quantity_remaining', $item['quantity']);
                BatchMovement::record($batch, -(float) $item['quantity'], 'purchase_return', $return);

                // Catat log stok fisik untuk retur pembelian (qty keluar / negatif)
                $returQty = (float) $item['quantity'];
                $currentStock = (float) (\App\Models\Product::find($item['product_id'])?->total_stock ?? 0);

                \App\Models\PhysicalStockLog::record([
                    'product_id'     => $item['product_id'],
                    'entity_id'      => $batch->entity_id,
                    'warehouse_id'   => $batch->warehouse_id,
                    'rack_id'        => \App\Models\Product::where('id', $item['product_id'])->value('rack_location_id'),
                    'reference_type' => GoodsReturn::class,
                    'reference_id'   => $return->id,
                    'event_type'     => 'purchase_return',
                    'qty_before'     => $currentStock + $returQty,
                    'qty_change'     => -$returQty,
                    'qty_after'      => $currentStock,
                    'notes'          => 'Retur ke Supplier - Bon asal: ' . $receiving->receipt_number,
                    'user_id'        => $userId,
                ]);
            }

            // Create journal for the return
            $journal = $this->returnJournalService->createForReturn($return->fresh());

            // Audit log
            AuditLog::create([
                'user_id'       => $userId,
                'action'        => 'Retur Pembelian',
                'module'        => 'Warehouse',
                'subject_type'  => GoodsReturn::class,
                'subject_id'    => $return->id,
                'old_values'    => null,
                'new_values'    => json_encode([
                    'receipt_number' => $return->receipt_number,
                    'receiving_id'   => $receiving->id,
                    'items_count'    => count($validatedItems),
                    'total_return_value' => $totalReturnValue,
                ]),
                'ip_address'    => $request->ip(),
            ]);

            DB::commit();

            return response()->json([
                'success'        => true,
                'message'        => 'Retur pembelian berhasil disimpan',
                'data'           => [
                    'return_id'      => $return->id,
                    'receipt_number' => $return->receipt_number,
                    'total_return_value' => $totalReturnValue,
                    'journal_id'     => $journal->id ?? null,
                ],
            ]);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('storeReturn journal failed: ' . $e->getMessage());
            return response()->json([
                'success'        => false,
                'message'        => 'Retur dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code'     => 'journal_failed',
                'details'        => $e->getMessage(),
            ], 500);
        } catch (\InvalidArgumentException $e) { // penolakan aturan retur; JournalException ditangkap di atas
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('storeReturn: ' . $e->getMessage());
            return response()->json([
                'success'        => false,
                'message'        => 'Gagal: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ── GET: detail item penerimaan (untuk modal koreksi) ──
    public function getReceivingDetail(GoodsReceiving $receiving)
    {
        $modalRows = app(\App\Services\InvoiceCostService::class)->forReceiving($receiving); // K204: Modal Produk per pcs
        $batchOf = $receiving->batchesByItem(); // K226: tiap baris memakai batch miliknya sendiri
        $items = $receiving->items()->with(['product:id,name,sku,base_unit_id,product_type', 'product.baseUnit:id,name', 'product.barcodes:id,product_id,barcode', 'unit:id,name,abbreviation'])->get()
            ->map(function ($item) use ($batchOf, $modalRows) {
                $batch = $batchOf[$item->id] ?? null;

                $ni = (bool) $item->product?->isNonInventory(); // K98a: tanpa batch; sisa retur = qty bon - yang sudah diretur
                $niLeft = $ni ? max(0.0, (float) $item->quantity_in_base_unit - (float) GoodsReturnItem::where('receiving_item_id', $item->id)->sum('quantity')) : null;

                return [
                    'non_inventory'           => $ni,
                    'id'                      => $item->id,
                    'product_id'              => $item->product_id,
                    'product_name'            => $item->product?->name ?? '-',
                    'sku'                     => $item->product?->sku ?? '-',
                    'barcodes'                => $item->product?->barcodes->pluck('barcode')->values()->all() ?? [], // K123: kolom Kode di bon masuk menampilkan barcode
                    'unit'                    => $item->unit?->abbreviation ?? $item->unit?->name ?? '-',
                    'unit_id'                 => $item->unit_id,
                    'base_qty'                => (float) $item->quantity_in_base_unit,
                    'base_unit'               => $item->product?->baseUnit?->name,
                    'quantity'                => (float) $item->quantity,
                    'purchase_price'          => (float) $item->purchase_price,
                    'discount_percent'        => (float) ($item->discount_percent ?? 0),
                    'second_discount_percent' => (float) ($item->second_discount_percent ?? 0),
                    'third_discount_percent'  => (float) ($item->third_discount_percent ?? 0),
                    'fourth_discount_percent' => (float) ($item->fourth_discount_percent ?? 0),
                    'discount_amount'         => (float) ($item->discount_amount ?? 0),
                    'total_price'             => (float) ($item->total_price ?? ($item->quantity * $item->purchase_price)),
                    'quantity_received'       => $ni ? (float) $item->quantity_in_base_unit : ($batch ? (float) $batch->quantity_received : (float) $item->quantity),
                    'quantity_remaining'      => $ni ? $niLeft : ($batch ? (float) $batch->quantity_remaining : (float) $item->quantity),
                    'batch_code'              => $batch?->batch_code,
                    'batch_id'                => $batch?->id,
                    'unit_cost'               => $ni ? (float) $item->unit_cost : ($batch ? (float) ($batch->unit_cost ?? $batch->purchase_price) : (float) $item->purchase_price),
                    'modal_per_pcs'           => $modalRows[$item->id]['modal'] ?? null, // K204
                ];
            });
        if (! Product::hppVisibleTo(auth()->user())) { // K214: harga bon tetap (data faktur), modal olahan tidak
            $items = $items->map(fn ($r) => \Illuminate\Support\Arr::except($r, ['unit_cost', 'modal_per_pcs']));
        }

        return response()->json([
            'receiving' => [
                'id'             => $receiving->id,
                'receipt_number' => $receiving->receipt_number,
                'tax_mode'        => $receiving->tax_mode ?? 'exclude',
                'arrival_status'  => $receiving->arrival_status ?? 'arrived',
                'arrived_at'      => $receiving->arrived_at?->toIso8601String(),
                'subtotal_items'  => round((float) $receiving->items()->sum('total_price'), 2),
                'pot_faktur'      => (float) $receiving->pot_faktur,
                'biaya_lain'      => (float) $receiving->biaya_lain,
                'pajak_persen'    => (float) $receiving->pajak_persen,
                'pajak_nominal'   => (float) $receiving->pajak_nominal,
                'total_akhir'     => (float) $receiving->total_akhir,
                'created_by_name' => $receiving->receivedBy?->name,
                'updated_by_name' => $receiving->updater?->name,
                // K92c: dipakai layar ubah bon
                'supplier_id'     => $receiving->supplier_id,
                'warehouse_id'    => $receiving->warehouse_id,
                // K95g: Entitas Faktur (pemilik NPWP) untuk detail/ubah bon
                'entity_id'       => $receiving->entity_id,
                'entity_name'     => $receiving->entity?->name,
                'received_date'   => $receiving->received_date?->format('Y-m-d'),
                'arrival_date'    => $receiving->arrival_date?->format('Y-m-d'), // K105a
                'no_faktur'       => $receiving->no_faktur,
                'notes'           => $receiving->notes,
                'attachments'     => \App\Http\Controllers\ReceivingEditController::attachmentRows($receiving),
            ],
            'items' => $items,
            'returns' => GoodsReturnItem::returnRows()->where('r.receiving_id', $receiving->id)->get() // K225
                ->map(fn ($r) => GoodsReturnItem::toReturnRow($r, Product::hppVisibleTo(auth()->user()))),
        ]);
    }

    // ── PATCH: koreksi item penerimaan barang (delta-based) ──
    public function updateReceivingItem(Request $request, GoodsReceivingItem $item)
    {
        if ($b = \App\Models\ClosedPeriod::blocked($item->receiving?->received_date)) { // K97a
            return $b;
        }
        $request->validate([
            'delta_quantity'           => 'nullable|numeric',
            'purchase_price'           => 'nullable|numeric|min:0',
            'discount_percent'         => 'nullable|numeric|min:0|max:100',
            'second_discount_percent'  => 'nullable|numeric|min:0|max:100',
            'third_discount_percent'   => 'nullable|numeric|min:0|max:100',
            'fourth_discount_percent'  => 'nullable|numeric|min:0|max:100',
            'batch_code'               => 'nullable|string|max:255',
            'expected_received'        => 'nullable|numeric', // K228: Diterima yang ditampilkan popup
        ]);

        if ($item->product?->isNonInventory()) { // K98a
            return response()->json(['success' => false, 'message' => 'Barang Non-Inventaris tidak punya stok. Ubah jumlah/harganya lewat Ubah Bon.'], 422);
        }

        try {
            DB::beginTransaction();
            $tolak = fn (string $msg, int $status = 422) => throw new HttpException($status, $msg);

            // K228: kunci bon lalu batch-nya (urutan sama dengan retur/Ubah Bon), baru membaca. Semua cek memakai baris terkunci.
            $receiving = GoodsReceiving::whereKey($item->receiving_id)->lockForUpdate()->first()
                ?? $tolak('Bon ini sudah tidak ada. Muat ulang halaman.', 404);
            StockBatch::where('receiving_id', $receiving->id)->orderBy('id')->lockForUpdate()->get(['id']);
            $item = GoodsReceivingItem::whereKey($item->id)->first()
                ?? $tolak('Baris bon ini sudah tidak ada. Buka ulang popup.', 404);

            $batchOf = $receiving->batchesByItem();
            $batch = $batchOf[$item->id] ?? null;
            if (! $batch) {
                // K92c/K92d: bon dalam perjalanan belum punya batch; jelas 422, bukan 404
                $inTransit = ($receiving->arrival_status ?? 'arrived') === 'in_transit';
                $tolak($inTransit ? 'Bon ini masih dalam perjalanan. Koreksi setelah barang tiba.' : 'Stock batch terkait tidak ditemukan', $inTransit ? 422 : 404);
            }

            // K228: popup lama (klik ganda, jawaban hilang, dua tab) tidak boleh mencatat selisih jumlah dua kali.
            if ($request->filled('expected_received') && abs((float) $request->expected_received - (float) $batch->quantity_received) > 0.0001) {
                $tolak('Baris ini sudah berubah sejak popup dibuka, mungkin koreksi sebelumnya sudah tersimpan. Buka ulang popup lalu periksa jumlahnya.');
            }

            $delta = (float) ($request->input('delta_quantity', 0));

            // Kolom selisih memakai satuan dasar (sama dengan Diterima/Sisa di popup); jumlah satuan beli mengikuti
            // faktor yang tersimpan di baris ini, bukan aturan konversi master yang bisa sudah berubah.
            $qty     = (float) $item->quantity;
            $baseQty = (float) $item->quantity_in_base_unit;
            $factor  = ($qty > 0 && $baseQty > 0) ? $baseQty / $qty : 1.0;

            $newQuantity        = $qty + $delta / $factor;
            $newQuantityBase    = $baseQty + $delta;
            $newReceived        = (float) $batch->quantity_received + $delta;
            $newRemaining       = (float) $batch->quantity_remaining + $delta;

            if ($delta != 0) {
                if ($newQuantity <= 0 || $newReceived <= 0) {
                    $tolak('Koreksi ditolak: qty hasil koreksi tidak boleh nol atau negatif');
                }
                if ($newRemaining < 0) {
                    $tolak('Koreksi ditolak: stok tersisa hasil koreksi tidak boleh negatif (sudah terjual lebih banyak dari pengurangan yang diminta)');
                }
                if ($newRemaining > $newReceived) {
                    $tolak('Koreksi ditolak: stok tersisa tidak boleh melebihi qty diterima yang baru');
                }
            }

            $price = $request->filled('purchase_price') ? (float) $request->purchase_price : (float) $item->purchase_price;
            $disc1 = $request->filled('discount_percent') ? (float) $request->discount_percent : (float) ($item->discount_percent ?? 0);
            $disc2 = $request->filled('second_discount_percent') ? (float) $request->second_discount_percent : (float) ($item->second_discount_percent ?? 0);

            $disc3 = $request->filled('third_discount_percent') ? (float) $request->third_discount_percent : (float) ($item->third_discount_percent ?? 0);
            $disc4 = $request->filled('fourth_discount_percent') ? (float) $request->fourth_discount_percent : (float) ($item->fourth_discount_percent ?? 0);

            // K226: popup Koreksi selalu mengirim harga dan diskon; dianggap berubah hanya bila berbeda dari yang tersimpan,
            // supaya Simpan tanpa perubahan (mis. isi Kode batch) tidak menghitung ulang nilai bon.
            $priceOrDiscountChanged = [$price, $disc1, $disc2, $disc3, $disc4] !== array_map(
                fn ($column) => (float) $item->{$column},
                ['purchase_price', 'discount_percent', 'second_discount_percent', 'third_discount_percent', 'fourth_discount_percent']
            );

            // Capture pre-correction stock value so we can journal the delta.
            // Per defect C6 + D10: corrections must post an adjustment journal;
            // the value difference re-measures ON-HAND stock only (qty_remaining).
            // Sold units already posted HPP at the old cost and are NOT restated —
            // the payable (2-1101) and total_akhir move by the same on-hand value
            // difference so 2-1101 = outstanding stays valid (balanced journal).
            $oldUnitCost      = (float) $batch->unit_cost;
            $oldQtyRemaining  = (float) $batch->quantity_remaining;
            $oldTotalAkhir    = (float) $receiving->total_akhir;
            $include          = $receiving->tax_mode === 'include';
            $revaluation      = null;

            $itemUpdate = [
                'quantity'              => $newQuantity,
                'quantity_in_base_unit' => $newQuantityBase,
            ];

            $batchUpdate = [
                'quantity_received'  => $newReceived,
                'quantity_remaining' => $newRemaining,
            ];

            if ($priceOrDiscountChanged || $delta != 0) {
                $subtotal      = $newQuantity * $price;
                $afterDisc1    = $subtotal * (1 - $disc1 / 100);
                $totalPrice    = $afterDisc1 * (1 - $disc2 / 100) * (1 - $disc3 / 100) * (1 - $disc4 / 100);
                $discountAmount = $subtotal - $totalPrice;

                $itemUpdate['purchase_price']          = $price;
                $itemUpdate['discount_percent']         = $disc1;
                $itemUpdate['second_discount_percent']  = $disc2;
                $itemUpdate['third_discount_percent']   = $disc3;
                $itemUpdate['fourth_discount_percent']  = $disc4;
                $itemUpdate['discount_amount']          = round($discountAmount, 2);
                $itemUpdate['total_price']              = round($totalPrice, 2);

                // Batch memakai satuan dasar, sama dengan bon baru dan Ubah Bon; faktor 1 tetap 2 desimal seperti semula.
                $batchUpdate['purchase_price']  = $price / $factor;
                $batchUpdate['unit_cost']       = $factor == 1.0
                    ? ($newQuantity > 0 ? round($totalPrice / $newQuantity, 2) : $price)
                    : ($newQuantityBase > 0 ? round(round($totalPrice, 2) / $newQuantityBase, 6) : $price / $factor);
                $batchUpdate['discount_amount'] = round($discountAmount, 2);

                if ($include) { // K227: PPN dipisah dan modal dibagi seperti bon baru (dihitung sebelum baris diubah)
                    $revaluation = $this->revalueIncludeBon($receiving, $batchOf, $item->id, [
                        'total' => round($totalPrice, 2), 'base' => $newQuantityBase, 'fallback' => $price / $factor,
                    ], $newRemaining);
                    $batchUpdate['unit_cost'] = $revaluation['unit_costs'][$item->id];
                }
            }

            if ($request->filled('batch_code')) {
                $batchUpdate['batch_code'] = $request->batch_code;
            }

            $item->update($itemUpdate);
            $batch->update($batchUpdate);
            if ($delta != 0) {
                BatchMovement::record($batch, $delta, 'adjust', $receiving);
            }
            $receiving->update(['updated_by' => Auth::id()]);

            // C6: post the value-difference adjustment journal so ledger stays
            // consistent (Σ 1-2010 = Σ qty_remaining × unit_cost, 2-1101 = outstanding).
            if ($revaluation) {
                // K227: modal semua baris bon ikut pembagian baru (Potongan Faktur/Biaya Lain menggeser porsi baris lain).
                foreach ($revaluation['others'] as [$row, $unitCost]) {
                    $row->update(['unit_cost' => $unitCost]);
                }
                ['gross' => $gross, 'ppn' => $ppn, 'non_inv' => $nonInv] = $revaluation;
            } else {
                $gross = round(
                    ((float) $batch->quantity_remaining * (float) $batch->unit_cost) - ($oldQtyRemaining * $oldUnitCost),
                    2
                );
                $ppn = $nonInv = 0.0;
            }

            if (max(abs($gross), abs($ppn), abs($nonInv)) > 0.005) {
                $this->postReceivingCorrectionJournal($item, $receiving, $gross, $ppn, $nonInv);

                // Advance total_akhir by the SAME on-hand value difference so that
                // 2-1101 (payable) keeps tracking total_akhir = outstanding. PPN ikut 1-1410.
                $receiving->update([
                    'total_akhir'   => round($oldTotalAkhir + $gross, 2),
                    'pajak_nominal' => round((float) $receiving->pajak_nominal + $ppn, 2),
                ]);

                // K226: aturan yang sama dengan Ubah Bon; hanya saat total turun dan sudah ada bayar/retur.
                if ($gross < -0.005) {
                    $payments = app(\App\Services\SupplierPaymentJournalService::class);
                    $os = $payments->outstandingFor($receiving);
                    if (((float) $os['paid'] > 0 || (float) $os['returned'] > 0) && ($msg = $payments->shortfallMessage($receiving, $os))) {
                        throw new \InvalidArgumentException($msg);
                    }
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Koreksi item penerimaan berhasil disimpan',
                'data'    => [
                    'item'  => $item->fresh(),
                    'batch' => $batch->fresh(),
                ],
            ]);
        } catch (HttpException $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (JournalException $e) { // turunan InvalidArgumentException: harus sebelum penolakan 422
            DB::rollBack();
            Log::error('updateReceivingItem journal failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('updateReceivingItem: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    /**
     * K227: nilai Koreksi pada bon PPN Include. Bandingkan pembagian ReceivingCostService sebelum dan sesudah baris
     * diubah (bukan modal batch tersimpan, supaya bon lama yang salah bagi tidak menggeser utang).
     * Hanya stok yang masih ada yang dinilai ulang (C6).
     *
     * @param  array<int, ?StockBatch>  $batchOf
     * @param  array{total: float, base: float, fallback: float}  $corrected
     * @return array{gross: float, ppn: float, non_inv: float, unit_costs: array<int, float>, others: list<array{0: \Illuminate\Database\Eloquent\Model, 1: float}>}
     */
    private function revalueIncludeBon(GoodsReceiving $receiving, array $batchOf, int $itemId, array $corrected, float $newRemaining): array
    {
        $items = $receiving->items()->with(['product' => fn ($q) => $q->withTrashed()])->orderBy('id')->get()->values();
        $before = $items->map(function ($i) {
            $base = (float) ($i->quantity_in_base_unit ?: $i->quantity);

            return [
                'total'    => (float) $i->total_price,
                'base'     => $base,
                'fallback' => $base > 0 ? (float) $i->purchase_price * (float) $i->quantity / $base : (float) $i->purchase_price,
            ];
        })->all();
        $after = $before;
        $after[$items->search(fn ($i) => $i->id === $itemId)] = $corrected;

        $persen = (float) $receiving->pajak_persen;
        $split = fn (array $lines) => ReceivingCostService::allocate(
            $lines, (float) $receiving->pot_faktur, (float) $receiving->biaya_lain, 'include', $persen, 0.0
        )['lines'];
        $old = $split($before);
        $new = $split($after);

        $gross = 0.0;
        $niOld = 0.0;
        $niNew = 0.0;
        $unitCosts = [];
        $others = [];
        foreach ($items as $k => $i) {
            $batch = $batchOf[$i->id] ?? null;
            if ($batch) {
                $qOld = (float) $batch->quantity_remaining;
                $qNew = $i->id === $itemId ? $newRemaining : $qOld;
            } elseif ($i->product?->isNonInventory()) { // K98a: sisa = jumlah bon - yang sudah diretur
                $qOld = $qNew = max(0.0, $before[$k]['base'] - (float) GoodsReturnItem::where('receiving_item_id', $i->id)->sum('quantity'));
                $niOld += $qOld * $old[$k]['unit_cost'];
                $niNew += $qNew * $new[$k]['unit_cost'];
            } else {
                continue;
            }
            $gross += ($after[$k]['base'] > 0 ? $qNew * $new[$k]['net'] / $after[$k]['base'] : 0)
                - ($before[$k]['base'] > 0 ? $qOld * $old[$k]['net'] / $before[$k]['base'] : 0);

            $unitCosts[$i->id] = $new[$k]['unit_cost'];
            if ($i->id !== $itemId) {
                $others[] = [$batch ?? $i, $new[$k]['unit_cost']];
            }
        }

        $gross = round($gross, 2);
        $total = (float) $receiving->total_akhir;

        return [
            'gross'      => $gross,
            'ppn'        => round(round(($total + $gross) * $persen / (100 + $persen), 2) - round($total * $persen / (100 + $persen), 2), 2),
            'non_inv'    => round(round($niNew, 2) - round($niOld, 2), 2),
            'unit_costs' => $unitCosts,
            'others'     => $others,
        ];
    }

    /**
     * Post a balanced adjustment journal for a receiving-item correction.
     *
     * C6 reasoning: The value difference re-prices ON-HAND inventory only
     * (qty_remaining × Δunit_cost). If part of the receiving was already sold,
     * the HPP for those sold units was posted at the OLD cost and is NOT
     * restated. $gross moves the supplier payable (2-1101) and total_akhir
     * together, keeping 2-1101 = outstanding. Its debit side is $ppn (1-1410,
     * bon Include), $nonInv (5-1310) and the rest to inventory (1-2010). A full
     * supplier credit-note affecting already-sold units is an invoice-level
     * concern outside this item correction.
     *
     * Reference is GoodsReceivingItem so it never collides with the original
     * receiving journal (Invarian 4: idempotent per reference). K228: koreksi
     * berikutnya pada baris yang sama memakai akhiran ':2', ':3', ... ; dihitung
     * saat baris bon terkunci.
     */
    protected function postReceivingCorrectionJournal(
        GoodsReceivingItem $item,
        GoodsReceiving $receiving,
        float $gross,
        float $ppn = 0.0,
        float $nonInv = 0.0
    ): JournalEntry {
        $desc = 'Koreksi penerimaan ' . ($receiving->receipt_number ?? "ID {$receiving->id}");

        // Nilai positif = debit; utang (2-1101) kebalikannya.
        $amounts = [
            '1-2010' => [round($gross - $ppn - $nonInv, 2), 'Persediaan '],
            '5-1310' => [$nonInv, 'Non-inventaris '],
            '1-1410' => [$ppn, 'PPN masukan '],
            '2-1101' => [-$gross, 'Utang usaha '],
        ];
        $lines = [];
        foreach ($amounts as $code => [$amount, $memo]) {
            if (abs($amount) > 0.005) {
                $lines[] = [
                    'account_code' => $code, 'debit' => max(0, $amount), 'credit' => max(0, -$amount),
                    'memo' => $memo . $desc, 'sort_order' => count($lines) + 1,
                ];
            }
        }

        $class = GoodsReceivingItem::class;
        $last = JournalEntry::liveCorrections([$item->id])->pluck('reference_type')
            ->map(fn ($t) => $t === $class ? 1 : (int) substr($t, strlen($class) + 1))->max();

        return app(JournalService::class)->createEntry([
            'entity_id'      => $receiving->entity_id,
            'reference_type' => $last ? $class . ':' . ($last + 1) : $class,
            'reference_id'   => $item->id,
            'entry_date'     => now()->format('Y-m-d'),
            'posting_period' => now()->format('Y-m'),
            'description'    => $desc,
            'created_by'     => Auth::id(),
        ], $lines);
    }

    // ── GET: Stock Card (Revisi #36, #41) ──
    public function getStockCard(Request $request)
    {
        $request->validate([
            'product_id'   => 'required|exists:products,id',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'entity_id'    => 'nullable|exists:entities,id', // backward compat
            'date_from'    => 'nullable|date',
            'date_to'      => 'nullable|date',
        ]);

        // Resolve warehouse_id: body > session > entity_id lookup
        $warehouseId = $request->warehouse_id
            ?? $this->activeWarehouseId()
            ?? ($request->entity_id ? Warehouse::where('entity_id', $request->entity_id)->value('id') : null);

        $service = new \App\Services\StockCardService();
        $data = $service->getStockCard(
            (int) $request->product_id,
            $warehouseId,
            $request->date_from,
            $request->date_to
        );

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    // ── GET: Template file Import Stock Opname (K101b) — header persis yang dikenali importOpnamePreview ──
    public function opnameImportTemplate()
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Template');
        $sheet->fromArray([
            ['SKU / Barcode', 'Stok Fisik', 'Catatan'],
            ['SKU-CONTOH-001', 10, 'Contoh: hasil hitung rak A'],
            ['8991234567890', 0, ''],
        ]);
        // SKU/barcode berupa teks agar angka nol di depan dan barcode panjang tidak rusak saat diedit.
        $sheet->getStyle('A2:A3')->getNumberFormat()->setFormatCode('@');
        $sheet->setCellValueExplicit('A3', '8991234567890', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        foreach (['A' => 24, 'B' => 14, 'C' => 36] as $col => $w) $sheet->getColumnDimension($col)->setWidth($w);
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);

        $help = $book->createSheet()->setTitle('Petunjuk');
        $help->fromArray([
            ['Petunjuk Import Stock Opname'],
            ['1. Isi sheet "Template": satu baris per barang. Hapus baris contoh sebelum mengunggah.'],
            ['2. Kolom "SKU / Barcode": kode item atau barcode barang (wajib).'],
            ['3. Kolom "Stok Fisik": hasil hitung fisik, angka tidak negatif (wajib).'],
            ['4. Kolom "Catatan": keterangan selisih (boleh kosong).'],
            ['5. Jangan ubah judul kolom baris pertama. Simpan sebagai .xlsx atau .csv lalu unggah di Import Excel Opname.'],
        ]);
        $help->getColumnDimension('A')->setWidth(100);
        $help->getStyle('A1')->getFont()->setBold(true);
        $book->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'opname_tpl_');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        return response()->download($path, 'template_stock_opname.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    // ── POST: Preview Import Stock Opname (Revisi #37) ──
    public function importOpnamePreview(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:5120',
            'warehouse_id' => 'nullable|exists:warehouses,id',
        ]);

        try {
            $file = $request->file('file');
            $rows = $this->readSpreadsheetRows($file);

            if (empty($rows) || count($rows) < 2) {
                return response()->json(['success' => false, 'message' => 'File Excel kosong atau tidak memiliki baris data.'], 422);
            }

            // Validate headers: require SKU/Kode and Stok Fisik/Fisik
            $headers = array_map(fn($h) => strtolower(trim((string)$h)), $rows[0]);

            $hasSkuHeader = false;
            $hasStockHeader = false;

            foreach ($headers as $header) {
                if (str_contains($header, 'sku') || str_contains($header, 'barcode') || str_contains($header, 'kode')) {
                    $hasSkuHeader = true;
                }
                if (str_contains($header, 'fisik') || str_contains($header, 'stock') || str_contains($header, 'stok')) {
                    $hasStockHeader = true;
                }
            }

            if (!$hasSkuHeader || !$hasStockHeader) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format kolom tidak dikenali (butuh: SKU/Kode dan Stok Fisik/Fisik)',
                ], 422);
            }

            // Find column indices by header match
            $skuColIndex = 0;
            $stockColIndex = 1;
            $notesColIndex = 2;

            foreach ($headers as $idx => $header) {
                if (str_contains($header, 'sku') || str_contains($header, 'barcode') || str_contains($header, 'kode')) {
                    $skuColIndex = $idx;
                } elseif (str_contains($header, 'fisik') || str_contains($header, 'stock') || str_contains($header, 'stok') || str_contains($header, 'actual')) {
                    $stockColIndex = $idx;
                } elseif (str_contains($header, 'catatan') || str_contains($header, 'ket') || str_contains($header, 'notes') || str_contains($header, 'alasan')) {
                    $notesColIndex = $idx;
                }
            }

            $previewItems = [];
            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $code = trim((string)($row[$skuColIndex] ?? ''));
                if (empty($code)) continue;

                $stockRaw = trim((string)($row[$stockColIndex] ?? ''));
                $notes = trim((string)($row[$notesColIndex] ?? ''));

                // Validate physical stock is numeric and non-negative
                if (!is_numeric($stockRaw) || (string)$stockRaw === '') {
                    $previewItems[] = [
                        'valid'        => false,
                        'product_id'   => null,
                        'sku'          => $code,
                        'name'         => '[Produk Tidak Ditemukan]',
                        'rack'         => '-',
                        'unit'         => '-',
                        'system_stock' => 0,
                        'actual_stock' => 0,
                        'difference'   => 0,
                        'notes'        => 'Tidak valid: stok fisik bukan angka',
                    ];
                    continue;
                }

                $actualStock = (float) $stockRaw;

                // Find product by SKU or Barcode
                // K98a: barang Non-Inventaris tidak ikut opname
                $product = Product::where('product_type', '!=', 'non_inventory')->notBundle() // K102a
                    ->where(fn ($w) => $w->where('sku', $code)->orWhereHas('barcodes', fn($q) => $q->where('barcode', $code)))
                    ->with(['baseUnit:id,name,abbreviation', 'rackLocation:id,code', 'barcodes:id,product_id,barcode'])
                    ->first();

                if ($product) {
                    // K138: stok sistem = stok gudang opname yang dipilih (sama seperti simpan opname), bukan total semua gudang
                    $systemStock = $request->filled('warehouse_id')
                        ? (float) $product->stockBatches()->where('warehouse_id', (int) $request->warehouse_id)->sum('quantity_remaining')
                        : (float) $product->total_stock;
                    $diff = $actualStock - $systemStock;
                    $previewItems[] = [
                        'valid'        => true,
                        'product_id'   => $product->id,
                        'sku'          => $product->sku,
                        'barcodes'     => $product->barcodes->pluck('barcode')->values(), // K200
                        'name'         => $product->name,
                        'rack'         => $product->rackLocation?->code ?? '-',
                        'unit'         => $product->baseUnit?->abbreviation ?? 'pcs',
                        'system_stock' => $systemStock,
                        'actual_stock' => $actualStock,
                        'difference'   => $diff,
                        'notes'        => $notes ?: '',
                    ];
                } else {
                    $previewItems[] = [
                        'valid'        => false,
                        'product_id'   => null,
                        'sku'          => $code,
                        'name'         => '[Produk Tidak Ditemukan]',
                        'rack'         => '-',
                        'unit'         => '-',
                        'system_stock' => 0,
                        'actual_stock' => $actualStock,
                        'difference'   => 0,
                        'notes'        => 'Kode "' . $code . '" tidak ditemukan',
                    ];
                }
            }

            return response()->json([
                'success'     => true,
                'total_rows'  => count($previewItems),
                'valid_rows'  => count(array_filter($previewItems, fn($it) => $it['valid'])),
                'items'       => $previewItems,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Gagal membaca file: ' . $e->getMessage()], 500);
        }
    }

    // ── POST: rack transfer ──
    public function storeRackTransfer(Request $request)
    {
        $request->validate([
            'product_id'     => 'required|exists:products,id',
            'to_rack_id'     => 'required|exists:rack_locations,id',
            'reason'         => 'nullable|string|max:255',
        ]);

        try {
            $product = Product::with('baseUnit:id,name')->findOrFail($request->product_id);
            if ($product->isBundle()) { // K102a
                return response()->json(['success' => false, 'message' => Product::BUNDLE_NO_STOCK_MESSAGE], 422);
            }
            $toRack  = RackLocation::findOrFail($request->to_rack_id);
            $oldRack = RackLocation::find($product->rack_location_id)?->code ?? '-';
            $oldRackId = $product->rack_location_id;

            $product->rack_location_id = $toRack->id;
            $product->save();

            $reason = trim($request->input('reason') ?? '');
            if ($reason === '') {
                $reason = 'Penataan gudang';
            }

            \App\Models\PhysicalStockLog::record([
                'product_id'     => $product->id,
                'entity_id'      => $toRack->entity_id,
                'rack_id'        => $toRack->id,
                'reference_type' => 'RackTransfer',
                'event_type'     => 'rack_transfer',
                'qty_before'     => (float) $product->total_stock,
                'qty_change'     => 0,
                'qty_after'      => (float) $product->total_stock,
                'notes'          => "Perpindahan Rak dari [{$oldRack}] ke [{$toRack->code}] | Alasan: " . $reason,
                'user_id'        => Auth::id(),
            ]);

            AuditLog::create([
                'user_id'      => Auth::id(),
                'action'       => 'Perpindahan Rak',
                'module'       => 'Warehouse',
                'subject_type' => Product::class,
                'subject_id'   => $product->id,
                'old_values'   => json_encode(['rack' => $oldRack, 'rack_id' => $oldRackId]),
                'new_values'   => json_encode([
                    'rack'     => $toRack->code,
                    'rack_id'  => $toRack->id,
                    'reason'   => $reason,
                ]),
                'ip_address'   => $request->ip(),
            ]);

            return response()->json([
                'success' => true,
                'message' => "{$product->name} dipindahkan dari {$oldRack} ke {$toRack->code}",
                'data'    => [
                    'product_name' => $product->name,
                    'from_rack'    => $oldRack,
                    'to_rack'      => $toRack->code,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('storeRackTransfer: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    // ── GET: rack history ──
    public function getRackHistory(Request $request)
    {
        $q = AuditLog::where('action', 'Perpindahan Rak')
            ->where('module', 'Warehouse')
            ->with('user:id,name')
            ->orderByDesc('created_at');

        if ($request->date_from) $q->whereDate('created_at', '>=', $request->date_from);
        if ($request->date_to)   $q->whereDate('created_at', '<=', $request->date_to);

        $logs = $q->limit(50)->get();
        // ponytail: satu pluck id=>name untuk 50 baris, bukan 50 query find()
        $productNames = Product::whereIn('id', $logs->pluck('subject_id')->filter()->unique()->values())
            ->pluck('name', 'id');

        return response()->json($logs->map(fn($l) => [
            'id'         => $l->id,
            'old_rack'   => json_decode($l->old_values ?? '{}', true)['rack'] ?? '-',
            'new_rack'   => json_decode($l->new_values ?? '{}', true)['rack'] ?? '-',
            'reason'     => json_decode($l->new_values ?? '{}', true)['reason'] ?? '-',
            'product_name' => $l->subject_type === Product::class
                ? ($productNames[$l->subject_id] ?? '-')
                : '-',
            'actor'      => $l->user?->name ?? 'System',
            'created_at' => $l->created_at->format('d/m/Y H:i'),
        ]));
    }

    // ── POST: stock opname ──
    public function storeStockOpname(Request $request)
    {
        $request->validate([
            'entity_id'                   => 'nullable|exists:entities,id',
            'warehouse_id'                => 'nullable|exists:warehouses,id',
            'notes'                       => 'nullable|string|max:1000',
            'adjustments'                 => 'required|array|min:1',
            'adjustments.*.product_id'    => 'required|exists:products,id',
            'adjustments.*.actual_stock'  => 'required|integer|min:0',
            'adjustments.*.entity_id'     => 'nullable|exists:entities,id',
            'adjustments.*.notes'         => 'nullable|string|max:500',
            'adjustments.*.unit_cost'     => 'nullable|numeric|min:0',
            'opening_mode'                => 'nullable|in:auto,opening_first,skip_opening',
        ]);

        try {
            DB::beginTransaction();

            $userId = Auth::id();
            $count  = 0;
            $inByOwner = [];
            $outByOwner = [];

            // Resolve warehouse_id: body > session > entity_id lookup > default
            $warehouseId = $request->warehouse_id
                ?? ($request->entity_id ? Warehouse::where('entity_id', $request->entity_id)->value('id') : null)
                ?? $this->activeWarehouseId();

            $entityId = $warehouseId ? Warehouse::where('id', $warehouseId)->value('entity_id') : ($request->entity_id ?? null);

            $opname = StockOpname::create([
                'entity_id'    => $entityId,
                'warehouse_id' => $warehouseId,
                'user_id'      => $userId,
                'opname_date'  => now(),
                'status'       => 'selesai',
                'notes'        => $request->notes,
            ]);

            foreach ($request->adjustments as $adj) {
                $product  = Product::find($adj['product_id']);
                $this->assertStocked($product);
                $oldStock = $warehouseId
                    ? (float) $product->stockBatches()->where('warehouse_id', $warehouseId)->sum('quantity_remaining')
                    : (float) $product->total_stock;
                $newStock = (float) $adj['actual_stock'];
                $diff     = $newStock - $oldStock;

                if (abs($diff) < 0.0001) continue;

                // capture value from applyOpnameStockDelta for journaling
                $result = $this->applyOpnameStockDelta($product, $diff, $warehouseId, null, isset($adj['unit_cost']) ? (float) $adj['unit_cost'] : null, null, $opname);
                $inByOwner = $this->mergeByOwner($inByOwner, $result['inBy']);
                $outByOwner = $this->mergeByOwner($outByOwner, $result['outBy']);

                // PhysicalStockLog - dev feature (Revisi #36, #41)
                if ($diff > 0) {
                    \App\Models\PhysicalStockLog::record([
                        'product_id'     => $product->id,
                        'entity_id'      => $opname->entity_id,
                        'warehouse_id'   => $warehouseId,
                        'rack_id'        => $product->rack_location_id,
                        'reference_type' => 'StockOpname',
                        'event_type'     => 'opname_surplus',
                        'qty_before'     => $oldStock,
                        'qty_change'     => $diff,
                        'qty_after'      => $newStock,
                        'notes'          => 'Opname Fisik (Surplus/Kelebihan Fisik) | Ket: ' . ($adj['notes'] ?? '-'),
                        'user_id'        => $userId,
                    ]);
                } else {
                    \App\Models\PhysicalStockLog::record([
                        'product_id'     => $product->id,
                        'entity_id'      => $opname->entity_id,
                        'warehouse_id'   => $warehouseId,
                        'rack_id'        => $product->rack_location_id,
                        'reference_type' => 'StockOpname',
                        'event_type'     => 'opname_shortage',
                        'qty_before'     => $oldStock,
                        'qty_change'     => $diff,
                        'qty_after'      => $newStock,
                        'notes'          => 'Opname Fisik (Shortage/Kekurangan Fisik) | Ket: ' . ($adj['notes'] ?? '-'),
                        'user_id'        => $userId,
                    ]);
                }

                StockOpnameItem::create([
                    'stock_opname_id' => $opname->id,
                    'product_id'      => $product->id,
                    'system_stock'    => $oldStock,
                    'physical_stock'  => $newStock,
                    'difference'      => $diff,
                    'notes'           => $adj['notes'] ?? null,
                ]);

                AuditLog::create([
                    'user_id'      => $userId,
                    'action'       => 'Stock Opname',
                    'module'       => 'Warehouse',
                    'subject_type' => Product::class,
                    'subject_id'   => $product->id,
                    'old_values'   => json_encode(['stock' => $oldStock, 'warehouse_id' => $warehouseId]),
                    'new_values'   => json_encode(['stock' => $newStock, 'diff' => $diff, 'warehouse_id' => $warehouseId]),
                    'ip_address'   => $request->ip(),
                ]);
                $count++;
            }

            // Journal: one entry per opname, summing all surplus/shortage values
            // K95g: satu jurnal per pemilik batch, bukan entitas gudang.
            if ($inByOwner || $outByOwner) {
                $this->stockAdjustmentJournalService->postByOwner(
                    StockOpname::class,
                    $opname->id,
                    $inByOwner,
                    $outByOwner,
                    $opname->opname_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
                    $userId,
                    $request->notes ?? 'Stock opname'
                );
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Stock opname selesai. $count produk disesuaikan.",
                'data'    => ['stock_opname_id' => $opname->id],
            ]);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('storeStockOpname journal failed: ' . $e->getMessage());
            return response()->json([
                'success'    => false,
                'message'    => 'Stock opname dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            Log::error('storeStockOpname validation: ' . $e->getMessage());
            return response()->json([
                'success'    => false,
                'message'    => $e->getMessage(),
                'product_id' => $e->getCode() ?: null,
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('storeStockOpname: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    // ── Shared: apply a stock opname delta (surplus batch or LIFO deduction) ──
    // Returns ['in' => float, 'out' => float] value moved for journal creation.
    private function applyOpnameStockDelta(Product $product, float $diff, ?int $warehouseId, ?int $supplierId = null, ?float $givenCost = null, ?int $surplusWarehouseId = null, $ref = null): array
    {
        $valueIn = 0.0;
        $valueOut = 0.0;
        $inBy = [];
        $outBy = [];

        if ($diff > 0) {
            // Surplus: gunakan unit_cost batch terakhir yang diketahui sebagai perkiraan terbaik.
            // Jika belum pernah diterima (no purchase history), fall back ke harga referensi
            // produk (products.hpp_encrypted via model accessor) — C28.
            // Tidak boleh memfilter quantity_remaining > 0 — batch yang sudah habis
            // tetap menyimpan unit_cost-nya, dan itu justru taksiran yang kita butuhkan.
            $lastBatch = StockBatch::where('product_id', $product->id)
                ->latest('received_at')
                ->first();

            $referenceCost = (float) ($product->hpp ?? 0);
            $lastBatchUnitCost = $lastBatch ? (float) $lastBatch->unit_cost : 0;
            $lastBatchPurchasePrice = $lastBatch ? (float) $lastBatch->purchase_price : 0;

            // Prefer unit_cost; fall back to purchase_price (not null-coalescing, since 0 is valid default)
            $unitCost = $lastBatchUnitCost > 0 ? $lastBatchUnitCost : ($lastBatchPurchasePrice > 0 ? $lastBatchPurchasePrice : $referenceCost);
            $purchasePrice = $lastBatchPurchasePrice > 0 ? $lastBatchPurchasePrice : $referenceCost;

            // C28: bila tidak ada biaya dari batch maupun harga referensi produk,
            // tidak dapat menilai surplus → tolak (caller menampilkan 422).
            // K58: HPP satuan yang diisi pengguna di baris opname dipakai, dan jadi hpp produk.
            if ($unitCost <= 0 && $referenceCost <= 0) {
                if ($givenCost === null || $givenCost <= 0) {
                    // code = product id, dipakai caller untuk menandai baris yang bermasalah
                    throw new \InvalidArgumentException(
                        "Produk '{$product->name}' (SKU {$product->sku}) belum punya HPP. "
                        . "Isi kolom HPP satuan pada baris ini untuk stok lebih.",
                        (int) $product->id
                    );
                }
                $unitCost = $purchasePrice = $givenCost;
                $product->hpp = $givenCost;
                $product->save();
            }

            $valueIn = round($diff * $unitCost, 2);

            // K95b: pemilik batch dari permintaan, bukan dari gudang; gudang = lokasi fisik.
            $batch = StockBatch::create([
                'product_id'         => $product->id,
                'entity_id'          => Entity::opening()->id,
                'warehouse_id'       => $warehouseId ?? $surplusWarehouseId ?? $this->activeWarehouseId() ?? Warehouse::orderBy('id')->first()?->id,
                'supplier_id'        => $supplierId,
                'purchase_price'     => $purchasePrice,
                'unit_cost'          => $unitCost,
                'quantity_received'  => $diff,
                'quantity_remaining' => $diff,
                'unit_id'            => $product->base_unit_id,
                'received_at'        => now(),
            ]);
            BatchMovement::record($batch, $diff, 'in_opname', $ref);
            $inBy = [(int) $batch->entity_id => $valueIn];
        } elseif ($diff < 0) {
            // Shortage: LIFO (K95b), dibatasi ke gudang bila diberikan
            [$valueOut, $outBy] = $this->removeStock($product, abs($diff), $warehouseId, 'opname', $ref);
        }

        return ['in' => $valueIn, 'out' => $valueOut, 'inBy' => $inBy, 'outBy' => $outBy];
    }

    // ── GET: daftar riwayat stock opname ──
    public function getStockOpnameHistory(Request $request)
    {
        $q = StockOpname::with(['user:id,name', 'entity:id,name'])
            ->withCount('items')
            ->orderByDesc('opname_date')
            ->orderByDesc('id');

        if ($request->date_from) $q->whereDate('opname_date', '>=', $request->date_from);
        if ($request->date_to)   $q->whereDate('opname_date', '<=', $request->date_to);

        return response()->json($q->limit(50)->get()->map(fn($o) => [
            'id'           => $o->id,
            'opname_date'  => $o->opname_date?->format('d/m/Y'),
            'entity'       => $o->entity?->name ?? '-',
            'petugas'      => $o->user?->name ?? '-',
            'status'       => $o->status,
            'notes'        => $o->notes,
            'items_count'  => $o->items_count,
            'created_at'   => $o->created_at->format('d/m/Y H:i'),
        ]));
    }

    // ── GET: detail riwayat stock opname ──
    public function getStockOpnameDetail(StockOpname $opname)
    {
        $items = $opname->items()
            ->whereNull('parent_item_id')
            ->with(['product:id,name,sku', 'product.barcodes:id,product_id,barcode', 'corrector:id,name', 'corrections.product:id,name,sku', 'corrections.product.barcodes:id,product_id,barcode', 'corrections.corrector:id,name']) // K200: barcode tampil di detail
            ->get()
            ->map(fn($item) => $this->mapOpnameItem($item));

        return response()->json([
            'opname' => [
                'id'          => $opname->id,
                'opname_date' => $opname->opname_date?->format('d/m/Y'),
                'entity'      => $opname->entity?->name ?? '-',
                'petugas'     => $opname->user?->name ?? '-',
                'created_at'  => $opname->created_at?->format('d/m/Y H:i'),
                'status'      => $opname->status,
                'notes'       => $opname->notes,
            ],
            'items' => $items,
        ]);
    }

    private function mapOpnameItem(StockOpnameItem $item): array
    {
        return [
            'id'             => $item->id,
            'product_id'     => $item->product_id,
            'product_name'   => $item->product?->name ?? '-',
            'sku'            => $item->product?->sku ?? '-',
            'barcodes'       => $item->product ? $item->product->barcodes->pluck('barcode')->values() : [], // K200
            'system_stock'   => (float) $item->system_stock,
            'physical_stock' => (float) $item->physical_stock,
            'difference'     => (float) $item->difference,
            'notes'          => $item->notes,
            'created_at'     => $item->created_at->format('d/m/Y H:i'),
            'corrected_by'   => $item->corrector?->name,
            'corrected_at'   => $item->corrected_at?->format('d/m/Y H:i'),
            'corrections'    => $item->relationLoaded('corrections')
                ? $item->corrections->map(fn($c) => $this->mapOpnameItem($c))->values()
                : [],
        ];
    }

    // ── PATCH: edit baris riwayat stock opname ──
    public function updateStockOpnameItem(Request $request, StockOpnameItem $item)
    {
        $request->validate([
            'notes'          => 'nullable|string|max:500',
            'physical_stock' => 'nullable|integer|min:0',
            'opening_mode'   => 'nullable|in:auto,opening_first,skip_opening',
        ]);

        if (!$request->filled('notes') && !$request->filled('physical_stock')) {
            return response()->json(['success' => false, 'message' => 'Tidak ada perubahan yang dikirim'], 422);
        }

        try {
            DB::beginTransaction();

            // Notes-only edit: safe to update directly, no stock impact.
            if (!$request->filled('physical_stock')) {
                $item->update(['notes' => $request->notes, 'corrected_by' => Auth::id(), 'corrected_at' => now()]);
                DB::commit();
                return response()->json(['success' => true, 'message' => 'Catatan diperbarui', 'data' => $this->mapOpnameItem($item->fresh(['product', 'corrector', 'corrections.product']))]);
            }

            // Physical stock correction: never overwrite the historical row.
            // Apply the extra delta as a fresh opname susulan against current system stock.
            $product = $item->product;
            // K138: koreksi mengikuti gudang opname asal (stok sistem + pemotongan di gudang itu saja); tanpa gudang = total seperti semula.
            $opnameWh = $item->opname->warehouse_id ? (int) $item->opname->warehouse_id : null;
            $currentSystemStock = $opnameWh
                ? (float) $product->stockBatches()->where('warehouse_id', $opnameWh)->sum('quantity_remaining')
                : (float) $product->total_stock;
            $newPhysical = (float) $request->physical_stock;
            $diff = $newPhysical - $currentSystemStock;

            $inBy = [];
            $outBy = [];

            if (abs($diff) >= 0.0001) {
                // Surplus correction: supplier unknown → NULL (do not invent supplier_id)
                // Surplus koreksi tetap punya gudang: gudang opname asal.
                $perWhBefore = $this->stockPerWarehouse($product);
                $result = $this->applyOpnameStockDelta($product, $diff, $opnameWh, null, null, $opnameWh, $item->opname);
                $inBy = $result['inBy'];
                $outBy = $result['outBy'];
                // K120: kekurangan koreksi memotong batch tanpa baris penjualan, jadi harus ada log per gudang agar tampil di kartu stok.
                // (Surplus sudah tampil dari batch barunya.)
                if ($diff < 0) {
                    foreach ($this->stockPerWarehouse($product) + array_fill_keys(array_keys($perWhBefore), 0.0) as $wid => $after) {
                        $chg = $after - ($perWhBefore[$wid] ?? 0.0);
                        if ($chg < -0.0001) {
                            PhysicalStockLog::record([
                                'product_id' => $product->id, 'warehouse_id' => (int) $wid, 'reference_type' => 'StockOpname', 'reference_id' => $item->stock_opname_id,
                                'event_type' => 'opname_shortage', 'qty_change' => $chg, 'notes' => $request->notes ?? "Koreksi (opname susulan) dari baris #{$item->id}", 'user_id' => Auth::id(),
                            ]);
                        }
                    }
                }
            }

            $correction = StockOpnameItem::create([
                'stock_opname_id' => $item->stock_opname_id,
                'product_id'      => $item->product_id,
                'parent_item_id'  => $item->id,
                'system_stock'    => $currentSystemStock,
                'physical_stock'  => $newPhysical,
                'difference'      => $diff,
                'notes'           => $request->notes ?? "Koreksi (opname susulan) dari baris #{$item->id}",
                'corrected_by'    => Auth::id(),
                'corrected_at'    => now(),
            ]);

            // Journal: only if there's a value change
            if ($inBy || $outBy) {
                $this->stockAdjustmentJournalService->postByOwner(
                    StockOpnameItem::class,
                    $correction->id,
                    $inBy,
                    $outBy,
                    now()->format('Y-m-d'),
                    Auth::id(),
                    $request->notes ?? "Koreksi opname dari baris #{$item->id}"
                );
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Koreksi stok opname tersimpan sebagai penyesuaian baru',
                'data'    => $this->mapOpnameItem($correction->fresh(['product', 'corrector', 'corrections.product'])),
            ]);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('updateStockOpnameItem journal failed: ' . $e->getMessage());
            return response()->json([
                'success'    => false,
                'message'    => 'Koreksi opname dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            Log::error('updateStockOpnameItem validation: ' . $e->getMessage());
            return response()->json([
                'success'    => false,
                'message'    => $e->getMessage(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('updateStockOpnameItem: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    // ── GET: receiving history ──
    public function getReceivingHistory(Request $request)
    {
        $q = GoodsReceiving::with(['supplier:id,name', 'entity:id,name', 'warehouse:id,name', 'receivedBy:id,name', 'updater:id,name']);

        if ($request->date_from) $q->whereDate('received_date', '>=', $request->date_from);
        if ($request->date_to)   $q->whereDate('received_date', '<=', $request->date_to);
        if ($request->supplier_id) $q->where('supplier_id', $request->supplier_id);
        if ($request->filled('warehouse_id')) $q->where('warehouse_id', (int) $request->warehouse_id);
        if (in_array($request->arrival_status, ['arrived', 'in_transit'], true)) $q->where('arrival_status', $request->arrival_status); // K92d
        if ($request->filled('q')) {
            $kw = '%' . addcslashes(trim($request->q), '%_\\') . '%';
            $q->where(function ($w) use ($kw) {
                $w->where('receipt_number', 'like', $kw)
                  ->orWhere('no_faktur', 'like', $kw)
                  ->orWhere('notes', 'like', $kw)
                  ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $kw))
                  // K204: cari faktur lewat nama produk / barcode produk di barisnya
                  ->orWhereHas('items.product', fn ($p) => $p->where('name', 'like', $kw)
                      ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', 'like', $kw)));
            });
        }

        // Sort params: sort_by, sort_dir (asc|desc)
        $sortBy = $request->get('sort_by', 'created_at');
        $sortDir = strtolower((string) $request->get('sort_dir', 'desc'));
        $allowedSort = [
            'created_at', 'received_date', 'arrival_date', 'receipt_number', 'id',
            'entity', 'warehouse', 'supplier', 'no_faktur', 'notes',
            'total_akhir', 'created_by', 'updated_by', 'tax_mode',
        ];
        if (!in_array($sortBy, $allowedSort, true)) $sortBy = 'created_at';
        if (!in_array($sortDir, ['asc', 'desc'], true)) $sortDir = 'desc';

        // Optional limit (default 50, capped at 500).
        $limit = (int) $request->get('limit', 50);
        if ($limit < 1) $limit = 50;
        $limit = min($limit, 500);

        $sortExpr = match ($sortBy) {
            'supplier'   => Supplier::select('name')->whereColumn('suppliers.id', 'goods_receivings.supplier_id'),
            'entity'     => Entity::select('name')->whereColumn('entities.id', 'goods_receivings.entity_id'),
            'warehouse'  => Warehouse::select('name')->whereColumn('warehouses.id', 'goods_receivings.warehouse_id'),
            'created_by' => User::select('name')->whereColumn('users.id', 'goods_receivings.received_by'),
            'updated_by' => User::select('name')->whereColumn('users.id', 'goods_receivings.updated_by'),
            default      => $sortBy,
        };
        $q->orderBy($sortExpr, $sortDir)->orderBy('goods_receivings.id', $sortDir);

        return response()->json($q->limit($limit)->get()->map(fn($gr) => [
            'id'             => $gr->id,
            'receipt_number' => $gr->receipt_number,
            'supplier'       => $gr->supplier?->name ?? '-',
            'entity'         => $gr->entity?->name ?? '-',
            'received_date'  => $gr->received_date?->format('d/m/Y'),
            'arrival_date'   => $gr->arrival_date?->format('d/m/Y'), // K105a
            'created_at'     => $gr->created_at->format('d/m/Y H:i'),
            'no_faktur'      => $gr->no_faktur,
            'notes'          => $gr->notes,
            'total_akhir'    => (float) $gr->total_akhir,
            'tax_mode'       => $gr->tax_mode ?? 'exclude',
            'arrival_status' => $gr->arrival_status ?? 'arrived',
            'warehouse'      => $gr->warehouse?->name ?? '-',
            'created_by_name' => $gr->receivedBy?->name,
            'updated_by_name' => $gr->updater?->name,
        ]));
    }

    // ── GET: purchase summary ──
    public function getPurchaseSummary(Request $request)
    {
        $q = DB::table('goods_receiving_items as gri')
            ->join('goods_receivings as gr', 'gri.receiving_id', '=', 'gr.id')
            ->join('suppliers as s', 'gr.supplier_id', '=', 's.id')
            ->select('s.id', 's.name',
                DB::raw('COUNT(DISTINCT gr.id) as total_receipts'),
                DB::raw('SUM(gri.quantity) as total_items'),
                DB::raw('SUM(gri.total_price) as total_value'))
            ->groupBy('s.id', 's.name');

        if ($request->date_from) $q->whereDate('gr.received_date', '>=', $request->date_from);
        if ($request->date_to)   $q->whereDate('gr.received_date', '<=', $request->date_to);

        return response()->json($q->orderByDesc('total_value')->get());
    }

    // ── GET: stock report ──
    // K99b: satu halaman dari server (page, per_page maks 100, q, low=1). Ringkasan kartu = satu query agregat
    // atas SELURUH produk (bukan hanya halaman ini). Dulu: 15 rb produk + relasi dimuat & dikirim sekaligus.
    public function getStockReport(Request $request)
    {
        $activeWarehouseId = $this->activeWarehouseId();
        $base = $this->stockReportQuery($request, $activeWarehouseId);

        $summary = $request->input('summary') === '0' ? null : $this->stockReportSummary($activeWarehouseId);
        if ($summary && ! auth()->user()?->isSuperAdmin()) {
            unset($summary['total_value_cost'], $summary['total_value_sell']); // K150: total nilai stok hanya admin
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 50)));
        $page = $base->with(['category:id,name', 'brand:id,name', 'baseUnit:id,name,abbreviation', 'barcodes:id,product_id,barcode', 'racks.rack:id,code', 'racks.warehouse:id,code'])
            ->orderBy('products.name')->orderBy('products.id')
            ->paginate($perPage);

        $user = auth()->user();
        $canHpp = Product::hppRevealedTo($user);
        $hppLocked = ! $canHpp && Product::hppRequiresAdminUnlock($user);
        $products = $page->getCollection()->map(fn ($p) => $this->stockReportRow($p, $activeWarehouseId, $canHpp, $hppLocked))->values();

        return response()->json([
            'products' => $products,
            'summary'  => $summary,
            'meta'     => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'per_page'     => $page->perPage(),
                'from'         => $page->firstItem(),
                'to'           => $page->lastItem(),
                'total'        => $page->total(),
            ],
        ]);
    }

    // ── GET: stock report as CSV (stream, dibaca per 1000 produk) ──
    public function exportStockReportCsv(Request $request)
    {
        $activeWarehouseId = $this->activeWarehouseId();
        $canHpp = Product::hppRevealedTo(auth()->user());
        $query = $this->stockReportQuery($request, $activeWarehouseId)
            ->with(['category:id,name', 'brand:id,name', 'baseUnit:id,name,abbreviation', 'barcodes:id,product_id,barcode', 'racks.rack:id,code', 'racks.warehouse:id,code'])
            ->orderBy('products.name')->orderBy('products.id');

        $showHpp = Product::hppVisibleTo(auth()->user()); // K220: izin mati = kolom Harga Modal tidak ditulis

        return response()->streamDownload(function () use ($query, $activeWarehouseId, $canHpp, $showHpp) {
            $out = fopen('php://output', 'w');
            // K146: `;` + BOM + angka polos agar terbuka rapi di Excel Indonesia; SKU/barcode angka panjang jadi teks.
            $header = \App\Support\StockReportXlsx::HEADERS;
            if (! $showHpp) {
                array_splice($header, 7, 1);
            }
            fwrite($out, \App\Support\CsvExcel::BOM . \App\Support\CsvExcel::line($header));
            $query->chunk(1000, function ($chunk) use ($out, $activeWarehouseId, $canHpp, $showHpp) {
                foreach ($chunk as $p) {
                    $r = $this->stockReportRow($p, $activeWarehouseId, $canHpp);
                    $stok = $r['stock'];
                    $status = $stok == 0 ? 'Kosong' : (($r['min_stock'] > 0 && $stok <= $r['min_stock']) ? 'Menipis' : 'Tersedia');
                    $cells = [
                        $r['sku'] ?? '', $r['barcode'], $r['name'], $r['category'], $r['brand'], round($stok), $r['min_stock'],
                        $r['hpp'] ?? '', $r['het_price'] ?? '', $r['price'], round($stok * $r['price']), $r['rack'], $status,
                    ];
                    if (! $showHpp) {
                        array_splice($cells, 7, 1);
                    }
                    fwrite($out, \App\Support\CsvExcel::line($cells, [0, 1]));
                }
            });
            fclose($out);
        }, 'laporan-stok-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ── GET: stock report as Excel (.xlsx) sesuai format client ──
    public function exportStockReportXlsx(Request $request)
    {
        $activeWarehouseId = $this->activeWarehouseId();
        $canHpp = Product::hppRevealedTo(auth()->user());
        $query = $this->stockReportQuery($request, $activeWarehouseId)
            ->with(['category:id,name', 'brand:id,name', 'baseUnit:id,name,abbreviation', 'barcodes:id,product_id,barcode', 'racks.rack:id,code', 'racks.warehouse:id,code'])
            ->orderBy('products.name')->orderBy('products.id');

        $filenameBase = 'laporan-stok-' . now()->format('Y-m-d');
        $xlsx = \App\Support\StockReportXlsx::open($filenameBase, Product::hppVisibleTo(auth()->user())); // K220

        $query->chunk(1000, function ($chunk) use ($xlsx, $activeWarehouseId, $canHpp) {
            foreach ($chunk as $p) {
                $r = $this->stockReportRow($p, $activeWarehouseId, $canHpp);
                $stok = $r['stock'];
                $status = $stok == 0 ? 'Kosong' : (($r['min_stock'] > 0 && $stok <= $r['min_stock']) ? 'Menipis' : 'Tersedia');
                $xlsx->addRow([
                    $r['sku'] ?? '',
                    $r['barcode'],
                    $r['name'],
                    $r['category'],
                    $r['brand'],
                    (int) round($stok),
                    (int) $r['min_stock'],
                    isset($r['hpp']) ? round((float) $r['hpp']) : null,
                    isset($r['het_price']) ? round((float) $r['het_price']) : null,
                    round((float) $r['price']),
                    round($stok * (float) $r['price']),
                    $r['rack'],
                    $status,
                ]);
            }
        });

        $path = $xlsx->finish();

        return response()->download($path, $filenameBase . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** Produk fisik + agregat stok/nilai per produk (satu join), dengan filter q (cari server) dan low=1. */
    private function stockReportQuery(Request $request, ?int $activeWarehouseId)
    {
        // C31/D8: Σ(qty_remaining × unit_cost) per produk; gudang aktif membatasi batch.
        $agg = StockBatch::query()
            ->selectRaw('product_id, COALESCE(SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)), 0) as cost_total, COALESCE(SUM(quantity_remaining), 0) as qty_total')
            ->when($activeWarehouseId, fn ($q) => $q->where('warehouse_id', $activeWarehouseId))
            ->groupBy('product_id');

        $q = Product::query()
            ->leftJoinSub($agg, 'sb', 'sb.product_id', '=', 'products.id')
            ->select('products.*', DB::raw('COALESCE(sb.qty_total, 0) as stock_qty'), DB::raw('COALESCE(sb.cost_total, 0) as stock_cost'))
            ->where('products.product_type', 'product')
            ->notBundle(); // K102a

        if ($request->filled('q')) {
            $q->search((string) $request->input('q'));
        }
        if ($request->boolean('low')) {
            $q->whereRaw('products.min_stock_threshold > 0 AND COALESCE(sb.qty_total, 0) <= products.min_stock_threshold');
        }
        $this->applyCatalogFilters($q, $request); // K157: Rak/Jenis/Merek sama dengan katalog Gudang (K149)
        $q->orderByCatalog($request->input('sort'), $request->input('dir')); // K157: whitelist; selain itu urutan nama (ditambah pemanggil)

        return $q;
    }

    /** Kartu ringkasan laporan stok: satu query agregat atas semua produk fisik (tidak terpengaruh q/low). */
    private function stockReportSummary(?int $activeWarehouseId): array
    {
        $agg = StockBatch::query()
            ->selectRaw('product_id, SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)) as cost_total, SUM(quantity_remaining) as qty_total')
            ->when($activeWarehouseId, fn ($q) => $q->where('warehouse_id', $activeWarehouseId))
            ->groupBy('product_id');

        $r = DB::table('products')
            ->leftJoinSub($agg, 'sb', 'sb.product_id', '=', 'products.id')
            ->where('products.product_type', 'product')
            ->whereNull('products.deleted_at') // DB::table tidak menerapkan SoftDeletes; samakan dengan daftar
            ->whereNotExists(fn ($b) => $b->selectRaw('1')->from('bundles')->whereColumn('bundles.product_id', 'products.id')) // K102a
            ->selectRaw('COUNT(*) as total_products, COALESCE(SUM(sb.qty_total), 0) as total_stock,'
                . ' COALESCE(SUM(ROUND(COALESCE(sb.cost_total, 0), 2)), 0) as total_cost,'
                . ' COALESCE(SUM(ROUND(COALESCE(sb.qty_total, 0) * COALESCE(products.price_tier_1, 0), 2)), 0) as total_sell,'
                . ' COALESCE(SUM(products.min_stock_threshold > 0 AND COALESCE(sb.qty_total, 0) <= products.min_stock_threshold), 0) as low_stock')
            ->first();

        return [
            'total_products'   => (int) $r->total_products,
            'total_stock'      => (float) $r->total_stock,
            'total_value_cost' => round((float) $r->total_cost, 2),
            'total_value_sell' => round((float) $r->total_sell, 2),
            'low_stock'        => (int) $r->low_stock,
        ];
    }

    private function stockReportRow($p, ?int $activeWarehouseId, bool $canHpp, bool $hppLocked = false): array
    {
        $stock = (float) $p->stock_qty;

        $row = [
            'id'               => $p->id,
            'sku'              => $p->sku,
            'barcode'          => $p->barcodes->pluck('barcode')->join('; '),
            'name'             => $p->name,
            'category'         => $p->category?->name ?? '-',
            'category_id'      => $p->category_id,
            'brand'            => $p->brand?->name ?? '-',
            'brand_id'         => $p->brand_id,
            'unit'             => $p->baseUnit?->abbreviation ?? 'Pcs',
            'stock'            => $stock,
            'min_stock'        => $p->min_stock_threshold ?? 0,
            'price'            => (float) ($p->price_tier_1 ?? 0),
            'het_price'        => $p->het_price !== null ? (float) $p->het_price : null, // K74
            // K40: rak per gudang (product_racks). Gudang aktif -> rak gudang itu; semua gudang -> daftar "WH-A: RE-1 · WH-B: RU-4".
            'rack'             => $activeWarehouseId
                ? ($p->racks->firstWhere('warehouse_id', $activeWarehouseId)?->rack?->code ?? '-')
                : ($p->racks->sortBy(fn($r) => $r->warehouse?->code)->map(fn($r) => ($r->warehouse?->code ?? '?') . ': ' . ($r->rack?->code ?? '-'))->join(' · ') ?: '-'),
            'rack_location_id' => $activeWarehouseId ? $p->racks->firstWhere('warehouse_id', $activeWarehouseId)?->rack_location_id : null,
            // C31/D8: both cost and selling value
            'cost_value'       => round((float) $p->stock_cost, 2),
            'sell_value'       => round($stock * ($p->price_tier_1 ?? 0), 2),
        ];
        if ($canHpp) {
            $row['hpp'] = $p->hpp !== null ? (float) $p->hpp : null;
            if (Product::hppRequiresAdminUnlock(auth()->user())) {
                $row['hpp_locked'] = false;
            }
        } elseif ($hppLocked) {
            $row['hpp_locked'] = true;
        }
        if (! Product::hppVisibleTo(auth()->user())) {
            unset($row['cost_value']); // K214: nilai stok modal = modal x qty
        }

        return $row;
    }

    // ── GET: dashboard stats ──
    public function getDashboardStats()
    {
        $activeWarehouseId = $this->activeWarehouseId();

        $totalProducts = Product::where('product_type', 'product')->notBundle()->count(); // K102a

        $stockBatchQuery = fn() => $activeWarehouseId
            ? StockBatch::where('warehouse_id', $activeWarehouseId)
            : StockBatch::query();

        $totalStock = (float) $stockBatchQuery()->sum('quantity_remaining');

        // ponytail: threshold default 5 saat null sulit diekspresikan bersih di SQL murni;
        // satu query agregat + filter PHP — semantik identik, query count turun dari O(n) ke 2.
        $stockByProduct = DB::table('stock_batches')
            ->when($activeWarehouseId, fn($sq) => $sq->where('warehouse_id', $activeWarehouseId))
            ->selectRaw('product_id, SUM(quantity_remaining) AS qty')
            ->groupBy('product_id')
            ->pluck('qty', 'product_id');

        // K65: aturan sama dengan Laporan Stok / notifikasi stok rendah (dipantau, min > 0, bukan jasa)
        $lowStockCount = Product::whereNotIn('product_type', ['service', 'non_inventory'])->notBundle() // K102a
            ->where('is_flagged_for_alert', true)
            ->where('min_stock_threshold', '>', 0)
            ->get(['id', 'min_stock_threshold'])
            ->filter(fn ($p) => (float) ($stockByProduct[$p->id] ?? 0) <= $p->min_stock_threshold)
            ->count();

        // K150: "Stok Kosong" (pengganti kartu nilai stok untuk non-admin): barang fisik tanpa stok sama sekali di cakupan gudang yang sama.
        $emptyStockCount = Product::where('product_type', 'product')->notBundle()
            ->whereNotExists(fn ($b) => $b->selectRaw('1')->from('stock_batches')
                ->whereColumn('stock_batches.product_id', 'products.id')
                ->where('stock_batches.quantity_remaining', '>', 0)
                ->when($activeWarehouseId, fn ($q) => $q->where('stock_batches.warehouse_id', $activeWarehouseId)))
            ->count();

        // Rak "Gudang Umum" (warehouse_id null) ikut dihitung saat gudang aktif dipilih,
        // supaya rak yang belum dipisah ke gudang manapun tidak hilang dari statistik.
        $rackQuery = \App\Models\RackLocation::query();
        if ($activeWarehouseId) {
            $rackQuery->where(function ($q) use ($activeWarehouseId) {
                $q->where('warehouse_id', $activeWarehouseId)->orWhereNull('warehouse_id');
            });
        }
        $rackTotal = $rackQuery->count();
        // Rak terisi = rak (dalam cakupan gudang yang sama dengan $rackTotal) yang dipakai di product_racks oleh produk ber-stok di gudang itu.
        $rackFilled = (int) DB::table('product_racks')
            ->whereIn('rack_location_id', (clone $rackQuery)->select('id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('stock_batches')
                ->whereColumn('stock_batches.product_id', 'product_racks.product_id')
                ->whereColumn('stock_batches.warehouse_id', 'product_racks.warehouse_id')
                ->where('stock_batches.quantity_remaining', '>', 0))
            ->distinct()
            ->count('rack_location_id');

        $recentReceivings = GoodsReceiving::with('supplier:id,name', 'items')
            ->when($activeWarehouseId, fn($q) => $q->where('warehouse_id', $activeWarehouseId))
            ->orderByDesc('id')
            ->take(5)
            ->get()
            ->map(fn($gr) => [
                'id'             => $gr->id,
                'receipt_number' => $gr->receipt_number,
                'supplier_name'  => $gr->supplier?->name ?? '-',
                'received_at'    => $gr->created_at->format('H:i') . ' WIB',
                'received_date'  => $gr->received_date?->format('d/m/Y'),
                'item_count'     => $gr->items->sum('quantity'),
                'item_label'     => $gr->items->count() . ' item',
                'status'         => 'Selesai',
            ]);

        $isAdmin = (bool) auth()->user()?->isSuperAdmin(); // K150: total nilai stok hanya admin
        $totalValue = $isAdmin ? (float) $stockBatchQuery()->selectRaw('SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)) as total')->first()->total ?? 0 : null;

        return response()->json([
            'total_products'  => $totalProducts,
            'total_stock'     => $totalStock,
            'low_stock_count' => $lowStockCount,
            'empty_stock_count' => $emptyStockCount,
            'rack_total'      => $rackTotal,
            'rack_filled'     => $rackFilled,
            'recent_receivings' => $recentReceivings,
        ] + ($isAdmin ? ['total_value' => $totalValue] : []));
    }

    // ══════════════════════════════════════════
    //  M9: WAREHOUSE ENHANCED
    // ══════════════════════════════════════════

    /** K149: filter Rak/Jenis/Merek katalog gudang (server-side, sama dengan /api/products). */
    private function applyCatalogFilters($query, Request $request): void
    {
        if ($request->filled('rack_id')) {
            $query->inRack((int) $request->input('rack_id'));
        }
        if ($request->input('category_id') === 'none') {
            $query->missingMeta('category');
        } elseif ($request->filled('category_id')) {
            $query->where('products.category_id', (int) $request->input('category_id'));
        }
        if ($request->input('brand_id') === 'none') {
            $query->missingMeta('brand');
        } elseif ($request->filled('brand_id')) {
            $query->where('products.brand_id', (int) $request->input('brand_id'));
        }
    }

    // ── GET: search products with full details ──
    public function searchProducts(Request $request)
    {
        $query = $request->get('q', '');

        $products = Product::with([
                'bundle', // K103c: isBundle() tanpa query per baris
                'category:id,name',
                'brand:id,name,image_path',
                'baseUnit:id,name,abbreviation',
                'rackLocation:id,code,description,image_path',
                'barcodes:id,product_id,barcode',
                'aliases:id,product_id,alias',
                'stockBatches' => fn($q) => $q->select('id', 'product_id', 'entity_id', 'quantity_remaining', 'purchase_price')
                    ->with('entity:id,name'),
                'unitConversions.fromUnit:id,name,abbreviation',
                'unitConversions.toUnit:id,name,abbreviation',
            ]);

        // K103c: tab Produk/Jasa/Non-Inventaris/Bundling (bawaan product, tanpa paket = perilaku lama).
        $type = in_array($request->input('product_type'), ['product', 'service', 'non_inventory', 'bundle'], true) ? $request->input('product_type') : 'product';
        $typeCounts = null;
        if ($request->boolean('counts')) {
            $cq = Product::query();
            if (!empty(trim($query))) {
                $cq->search($query);
            }
            $this->applyCatalogFilters($cq, $request);
            $typeCounts = array_merge(['product' => 0, 'service' => 0, 'non_inventory' => 0],
                $cq->toBase()->reorder()->select('product_type', DB::raw('count(*) as c'))
                    ->groupBy('product_type')->pluck('c', 'product_type')->map(fn ($c) => (int) $c)->all());
            $typeCounts['bundle'] = (clone $cq)->bundles()->toBase()->reorder()->count();
            $typeCounts['product'] = max(0, $typeCounts['product'] - $typeCounts['bundle']);
        }

        if (!empty(trim($query))) {
            $products->search($query);
        }
        $this->applyCatalogFilters($products, $request);
        $withComponents = [
            'bundle.components.componentProduct.barcodes',
            'bundle.components.componentProduct.brand',
            'bundle.components.componentProduct.rackLocation',
            'bundle.components.componentProduct.racks.rack',
            'bundle.components.componentProduct.racks.warehouse',
        ];
        if ($request->filled('ids')) { // K31b: detail satu produk tanpa katalog (jenis apa pun)
            $products->whereIn('id', array_slice(array_map('intval', (array) $request->input('ids')), 0, 50))->with($withComponents); // K155: Detail paket butuh komponen
        } elseif ($type === 'bundle') {
            $products->bundles()->with($withComponents);
        } else {
            $products->where('product_type', $type);
            if ($type === 'product') {
                $products->notBundle(); // K102a
            }
        }

        $products->orderByCatalog($request->input('sort'), $request->input('dir')); // K140/K149: whitelist; selain itu urutan lama
        $products = $products->orderBy('name')->limit(50)->get();
        // K46: stok+rak semua gudang tanpa query per produk.
        Product::preloadPageContext($products->pluck('id')->all());
        $canHpp = Product::hppRevealedTo($request->user());
        $needsHppUnlock = Product::hppRequiresAdminUnlock($request->user());
        $modalFaktur = $canHpp ? app(\App\Services\InvoiceCostService::class)->activeCosts($products->pluck('id')->all()) : []; // K204: ikut buka-tutup Harga Modal
        // K103c: paket tidak punya stok sendiri; tersedia dihitung dari komponen (sama dengan /api/products).
        $bundleCtl = app(\App\Http\Controllers\Api\ProductController::class);
        $compQty = $bundleCtl->componentQtyMap($products);
        $whs = \App\Models\Warehouse::orderBy('code')->orderBy('id')->get(['id', 'name', 'is_active']);
        try {
            $products = $products->map(fn($p) => array_merge([
                'id'               => $p->id,
                'name'             => $p->name,
                'sku'              => $p->sku,
                'image_url'        => $p->image_url,
                'category'         => $p->category?->name ?? '-',
                'brand'            => $p->brand?->name ?? '-',
                'brand_image'      => $p->brand?->image_url,
                'base_unit'        => $p->baseUnit?->abbreviation ?? 'Pcs',
                'base_unit_name'   => $p->baseUnit?->name ?? 'Pcs',
                'rack_code'        => $p->rackLocation?->code ?? '-',
                'rack_image'       => $p->rack_image_url ?? $p->rackLocation?->image_url,
                'link_url'         => $p->link_url,
                'specification'    => $p->specification,
                'keywords'         => $p->keywords,
                'aliases'          => $p->aliases->pluck('alias')->values(),
                'barcodes'         => $p->barcodes->pluck('barcode')->values(),
                'min_stock_threshold' => (int) $p->min_stock_threshold,
                'price'            => (float) $p->price_tier_1, // Tier 1 = harga jual pelanggan umum
                'price_tier_2'     => (float) $p->price_tier_2, // K214: Harga Bengkel di Detail Produk gudang
                'het_price'        => (float) ($p->het_price ?? 0),
                'total_stock'      => (float) $p->total_stock,
                'stock_per_entity' => $p->stockBatches
                    ->groupBy(fn($sb) => $sb->entity?->name ?? 'Umum')
                    ->map(fn($batches, $entityName) => [
                        'entity' => $entityName,
                        'stock'  => (float) $batches->sum('quantity_remaining'),
                    ])
                    ->values(),
                'stock_breakdown'  => $p->stock_breakdown,
                'unit_conversions' => $p->unitConversions,
                'notes'            => $p->notes,
                'product_type'     => $p->product_type,
                'is_bundle'        => $p->isBundle(),
            ], $p->isBundle() ? $this->bundleStockFields($p, $bundleCtl, $compQty, $whs) : [],
              $canHpp ? (['hpp' => $p->hpp !== null ? (float) $p->hpp : null, 'harga_modal_faktur' => $modalFaktur[$p->id] ?? null] + ($needsHppUnlock ? ['hpp_locked' => false] : [])) : ($needsHppUnlock ? ['hpp_locked' => true] : [])))->all(); // K74/K178: modal asli hanya admin / sesi terbuka
        } finally {
            Product::$pageCtx = null;
        }

        return response()->json($typeCounts === null ? $products : ['data' => $products, 'type_counts' => $typeCounts]);
    }

    /** K103c: paket = tersedia dari komponen, tanpa rincian stok/gudang sendiri. */
    private function bundleStockFields(Product $p, $bundleCtl, array $compQty, $whs): array
    {
        $x = $bundleCtl->bundleExtras($p, $compQty, $whs); // K155: rincian komponen + tersedia per gudang = data yang sama dengan Detail Produk kasir

        return ['bundle_available' => $x['bundle_available'], 'total_stock' => (float) $x['bundle_available'], 'stock_breakdown' => [], 'stock_per_entity' => [],
            'bundle_detail' => $x['bundle_detail'], 'stock_by_warehouse' => $x['stock_by_warehouse']];
    }

    // ── GET: product notes ──
    public function getProductNotes(Request $request)
    {
        $productId = $request->get('product_id');
        if (!$productId) {
            return response()->json([]);
        }

        $notes = ProductNote::where('product_id', $productId)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn($n) => [
                'id'         => $n->id,
                'note'       => $n->note,
                'role'       => $n->role,
                'user_name'  => $n->user?->name ?? '-',
                'created_at' => $n->created_at->diffForHumans(),
            ]);

        return response()->json($notes);
    }

    // ── POST: store product note ──
    public function storeProductNote(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'note'       => 'required|string|max:1000',
        ]);

        $user = Auth::user();
        $role = $user?->role?->name ?? 'gudang';

        $note = ProductNote::create([
            'product_id' => $request->product_id,
            'user_id'    => $user?->id,
            'role'       => $role,
            'note'       => $request->note,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Catatan berhasil ditambahkan',
            'data'    => [
                'id'         => $note->id,
                'note'       => $note->note,
                'role'       => $note->role,
                'user_name'  => $user?->name ?? '-',
                'created_at' => $note->created_at->diffForHumans(),
            ],
        ]);
    }

    // ── GET: product stock detail per entity ──
    public function getProductStockDetail(Request $request)
    {
        $productId = $request->get('product_id');
        if (!$productId) {
            return response()->json([]);
        }

        $batches = StockBatch::where('product_id', $productId)
            ->where('quantity_remaining', '>', 0)
            ->with('entity:id,name')
            ->with('supplier:id,name')
            ->orderBy('received_at')
            ->get()
            ->map(fn($sb) => [
                'batch_id'         => $sb->id,
                'entity'           => $sb->entity?->name ?? 'Umum',
                'supplier'         => $sb->supplier?->name ?? '-',
                'quantity'         => (float) $sb->quantity_remaining,
                'purchase_price'   => (float) $sb->purchase_price,
                'unit_cost'        => (float) ($sb->unit_cost ?? $sb->purchase_price),
                'received_at'      => $sb->received_at?->format('d/m/Y'),
            ]);
        if (! Product::hppVisibleTo($request->user())) { // K214
            $batches = $batches->map(fn ($r) => \Illuminate\Support\Arr::except($r, ['purchase_price', 'unit_cost']));
        }

        return response()->json($batches);
    }

    // ── GET: K58 stok satu produk di tiap gudang (halaman Transfer) ──
    public function getProductWarehouseStock(Request $request)
    {
        $request->validate(['product_id' => 'required|integer']);
        $qty = StockBatch::where('product_id', $request->product_id)
            ->groupBy('warehouse_id')->selectRaw('warehouse_id, SUM(quantity_remaining) AS qty')->pluck('qty', 'warehouse_id');

        return response()->json(Warehouse::orderBy('code')->get(['id', 'name', 'code'])
            ->map(fn ($w) => ['warehouse_id' => $w->id, 'name' => $w->name, 'code' => $w->code, 'stock' => (float) ($qty[$w->id] ?? 0)])->values());
    }

    // ── GET: K58 daftar jenis & merk untuk filter opname ──
    public function getProductFilters()
    {
        return response()->json([
            'categories' => \App\Models\Category::orderBy('name')->get(['id', 'name']),
            'brands' => \App\Models\Brand::orderBy('name')->get(['id', 'name']),
        ]);
    }

    // ── GET: riwayat Transfer Item Antar Gudang (K37), paginasi server ──
    public function getTransferHistory(Request $request)
    {
        $perPage = max(1, min(100, (int) $request->input('per_page', 10)));
        $page = DB::table('physical_stock_logs as o')
            ->join('physical_stock_logs as i', function ($j) {
                $j->on('i.reference_id', '=', 'o.id')->where('i.event_type', 'transfer_in');
            })
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->leftJoin('warehouses as wf', 'wf.id', '=', 'o.warehouse_id')
            ->leftJoin('warehouses as wt', 'wt.id', '=', 'i.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.user_id')
            ->where('o.event_type', 'transfer_out')
            ->orderByDesc('o.id')
            ->select('o.created_at', 'p.name as product_name', 'p.sku', 'wf.name as from_name', 'wt.name as to_name',
                'i.qty_change as quantity', 'o.notes', 'u.name as actor')
            ->paginate($perPage);

        $page->getCollection()->transform(function ($r) {
            $r->notes = explode(' | ', (string) $r->notes, 2)[1] ?? '-';
            $r->quantity = (float) $r->quantity;
            $r->sku = Product::displayCode($r->sku); // K213
            return $r;
        });

        return response()->json($page);
    }

    // ── POST: unified stock movement ──
    // type: 'in' (item masuk), 'out' (item keluar), 'transfer' (pindah gudang),
    //       'opname' (stock opname), 'move_rack' (pindah rak)
    public function storeStockMove(Request $request)
    {
        $request->validate([
            'type'              => 'required|in:in,out,transfer,opname,move_rack',
            'product_id'        => 'required|exists:products,id',
            'quantity'          => 'required|numeric|min:0.0001',
            'from_warehouse_id' => 'nullable|exists:warehouses,id',
            'to_warehouse_id'   => ['nullable', \Illuminate\Validation\Rule::exists('warehouses', 'id')->where('is_active', true)],
            'from_entity_id'    => 'nullable|exists:entities,id', // backward compat: resolve to warehouse_id
            'to_entity_id'      => 'nullable|exists:entities,id', // backward compat: resolve to warehouse_id
            'from_rack_id'      => 'nullable|exists:rack_locations,id',
            'to_rack_id'        => 'nullable|exists:rack_locations,id',
            'purchase_price'    => 'nullable|numeric|min:0',
            'notes'             => 'nullable|string|max:500',
            'entity_id'         => 'nullable|exists:entities,id', // pemilik batch baru (K95b)
            'opening_mode'      => 'nullable|in:auto,opening_first,skip_opening',
        ]);

        try {
            DB::beginTransaction();
            $user = Auth::user();
            $product = Product::findOrFail($request->product_id);
            $this->assertStocked($product);
            $qty = (float) $request->quantity;

            $result = match ($request->type) {
                'in' => $this->executeStockIn($product, $qty, $request, $user),
                'out' => $this->executeStockOut($product, $qty, $request, $user),
                'transfer' => $this->executeStockTransfer($product, $qty, $request, $user),
                'opname' => $this->executeStockOpnameSingle($product, $qty, $request, $user),
                'move_rack' => $this->executeMoveRack($product, $request, $user),
                default => ['in' => 0.0, 'out' => 0.0, 'inBy' => [], 'outBy' => []],
            };

            // Journal for stock additions/removals (not transfer/move_rack — same business, no ledger impact)
            if (in_array($request->type, ['in', 'out', 'opname'])) {
                $entityId = array_key_first(($result['inBy'] ?? []) + ($result['outBy'] ?? [])) ?? $this->resolveEntityIdForStockMove($request); // pemilik batch (K95g); gudang hanya cadangan log

                // Create PhysicalStockLog as the journal reference
                $log = PhysicalStockLog::record([
                    'product_id'     => $product->id,
                    'entity_id'      => $entityId,
                    'warehouse_id'   => $result['warehouse_id'] ?? $this->resolveWarehouseIdForStockMove($request), // gudang yang benar-benar dipotong/diisi, agar kartu stok per gudang tepat
                    'reference_type' => 'StockMove',
                    // K120: opname memakai selisih bertanda (bukan -qty target); event sama dengan jalur opname lain
                    'event_type'     => $request->type === 'opname' ? (($result['qty'] ?? 0) >= 0 ? 'opname_surplus' : 'opname_shortage') : 'stock_move_' . $request->type,
                    'qty_before'     => 0,
                    'qty_change'     => $request->type === 'opname' ? ($result['qty'] ?? 0) : ($request->type === 'in' ? $qty : -$qty),
                    'qty_after'      => 0,
                    'notes'          => $request->notes ?? 'Pergerakan stok: ' . $request->type,
                    'user_id'        => $user?->id,
                ]);

                $this->stockAdjustmentJournalService->postByOwner(
                    PhysicalStockLog::class,
                    $log->id,
                    $result['inBy'] ?? [],
                    $result['outBy'] ?? [],
                    now()->format('Y-m-d'),
                    $user?->id,
                    $request->notes ?? 'Pergerakan stok: ' . $request->type
                );
            }

            // K138: opname dari beranda gudang wajib tercatat di Riwayat Opname (bisa dikoreksi), sama seperti halaman Stock Opname.
            if ($request->type === 'opname' && abs((float) ($result['qty'] ?? 0)) >= 0.0001) {
                $opnameWh = $result['warehouse_id'] ?? null;
                $opname = StockOpname::create([
                    'entity_id'    => $opnameWh ? Warehouse::where('id', $opnameWh)->value('entity_id') : null,
                    'warehouse_id' => $opnameWh,
                    'user_id'      => $user?->id,
                    'opname_date'  => now(),
                    'status'       => 'selesai',
                    'notes'        => $request->notes,
                ]);
                StockOpnameItem::create([
                    'stock_opname_id' => $opname->id,
                    'product_id'      => $product->id,
                    'system_stock'    => $result['system_stock'],
                    'physical_stock'  => $qty,
                    'difference'      => $result['qty'],
                    'notes'           => $request->notes,
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pergerakan stok berhasil' . ($request->type === 'in' && Product::hppVisibleTo($user) ? ' (harga modal Rp ' . number_format($this->resolvedStockInCost, 0, ',', '.') . ')' : ''),
            ]);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('storeStockMove journal failed: ' . $e->getMessage());
            return response()->json([
                'success'    => false,
                'message'    => 'Pergerakan stok dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            $msg = $e->errors()['stock'][0] ?? 'Validasi gagal';
            return response()->json(['success' => false, 'message' => $msg], 422);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('storeStockMove: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    // ── POST: adjust stock from an inline table edit (stock-report / catalog "Stok" cell) ──
    // Stok is never a raw column -- it's SUM(stock_batches.quantity_remaining) -- so an
    // edit here is translated into the same stock-opname mechanism used elsewhere
    // (executeStockOpnameSingle / storeStockOpname): surplus becomes a new StockBatch,
    // shortage is deducted LIFO (received_at DESC, then id DESC) from existing batches.
    //
    // Two modes, decided by WHICH VALUES ARE IN THE REQUEST (not by the resolved
    // warehouse_id):
    //  - Mode A "warehouse" (scope=warehouse): caller explicitly names a warehouse (via
    //    warehouse_id OR the backward-compat entity_id). The displayed "Stok" figure
    //    came from a single gudang (e.g. stock-report while one gudang is switched in),
    //    so the current-stock baseline AND the LIFO deduction are both scoped to that
    //    gudang -- a surplus lands in that gudang, a shortage only touches that gudang's
    //    batches, and a target that drives that gudang negative is rejected.
    //  - Mode B "aggregate" (scope=aggregate): neither warehouse_id nor entity_id is sent.
    //    The caller (e.g. admin/catalog, or stock-report on "Semua Gudang") shows the
    //    TOTAL across all gudang, so "stock" is treated as a whole-product aggregate:
    //    currentStock is the product's total_stock, a surplus still lands in the resolved
    //    default gudang (session ?? gudang pertama), and a shortage is deducted LIFO
    //    across ALL of the product's batches regardless of warehouse.
    public function adjustStock(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'stock'      => 'required|numeric|min:0',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'entity_id'  => 'nullable|exists:entities,id', // backward compat: resolve to warehouse_id
            'owner_entity_id' => 'nullable|exists:entities,id', // K95g: pemilik batch surplus (owner|SALDO-AWAL), tidak mengubah mode gudang
            'reason'     => 'nullable|string|max:500',
            'opening_mode' => 'nullable|in:auto,opening_first,skip_opening',
        ]);

        try {
            DB::beginTransaction();

            $user     = Auth::user();
            $product  = Product::findOrFail($request->product_id);
            $this->assertStocked($product);
            $newStock = (float) $request->stock;

            // Mode is decided by presence of a value in the REQUEST, not by the
            // resolved warehouse_id. stock-report sends warehouse_id=null explicitly
            // on "Semua Gudang" -> that is NOT filled(), so it lands in Mode B.
            $isWarehouseScoped = $request->filled('warehouse_id') || $request->filled('entity_id');
            $scope = $isWarehouseScoped ? 'warehouse' : 'aggregate';

            if ($isWarehouseScoped) {
                // Mode A: gudang disebut -- perilaku lama, scope ke gudang ini.
                $warehouseId = $request->warehouse_id
                    ?? ($request->entity_id ? Warehouse::where('entity_id', $request->entity_id)->value('id') : null)
                    ?? $this->activeWarehouseId()
                    ?? Warehouse::orderBy('id')->first()?->id;

                $currentStock = (float) $product->stockBatches()->where('warehouse_id', $warehouseId)->sum('quantity_remaining');
            } else {
                // Mode B: gudang tidak disebut -- agregat lintas semua gudang.
                $warehouseId = $this->activeWarehouseId()
                    ?? Warehouse::orderBy('id')->first()?->id;
                $currentStock = (float) $product->total_stock;
            }

            $diff = $newStock - $currentStock;
            $valueIn = 0.0;
            $valueOut = 0.0;
            $inBy = [];
            $outBy = [];

            if (abs($diff) < 0.0001) {
                DB::commit();
                return response()->json([
                    'success' => true,
                    'message' => 'Stok tidak berubah.',
                    'data'    => ['stock' => $currentStock, 'scope' => $scope],
                ]);
            }

            if ($diff > 0) {
                // Surplus: gunakan unit_cost batch terakhir yang diketahui sebagai perkiraan terbaik.
                // Jika belum pernah diterima, baru pakai 0.
                // Tidak boleh memfilter quantity_remaining > 0 — batch yang sudah habis
                // tetap menyimpan unit_cost-nya, dan itu justru taksiran yang kita butuhkan.
                [$unitCost, $purchasePrice] = $this->lastKnownCost($product);
                $valueIn = round($diff * $unitCost, 2);

                // Surplus: single new batch in the resolved default gudang (same landing
                // gudang for both modes -- Mode A uses the named one, Mode B uses
                // session ?? gudang pertama).
                $newBatch = StockBatch::create([
                    'product_id'         => $product->id,
                    'entity_id'          => Entity::opening()->id,
                    'warehouse_id'       => $warehouseId,
                    'supplier_id'        => null, // surplus: unknown supplier (opname/adjust-stock)
                    'purchase_price'     => $purchasePrice,
                    'unit_cost'          => $unitCost,
                    'quantity_received'  => $diff,
                    'quantity_remaining' => $diff,
                    'unit_id'            => $product->base_unit_id,
                    'received_at'        => now(),
                ]);
                BatchMovement::record($newBatch, $diff, 'in_adjust', $product);
                $inBy = [(int) $newBatch->entity_id => $valueIn];
            } else {
                // Shortage: LIFO (K95b). Mode A restricts to the named warehouse;
                // Mode B spans all of the product's batches.
                $perWhBefore = $this->stockPerWarehouse($product);
                [$valueOut, $outBy] = $this->removeStock($product, abs($diff), $isWarehouseScoped ? $warehouseId : null, 'adjust', $product);
                $perWhAfter = $this->stockPerWarehouse($product);
            }

            AuditLog::create([
                'user_id'      => $user?->id,
                'action'       => 'Penyesuaian Stok',
                'module'       => 'Warehouse',
                'subject_type' => Product::class,
                'subject_id'   => $product->id,
                'old_values'   => json_encode(['stock' => $currentStock, 'warehouse_id' => $warehouseId, 'scope' => $scope]),
                'new_values'   => json_encode([
                    'stock'         => $newStock,
                    'diff'          => $diff,
                    'warehouse_id'  => $warehouseId,
                    'scope'         => $scope,
                    'reason'        => $request->reason,
                ]),
                'ip_address'   => $request->ip(),
            ]);

            // Journal: post surplus/shortage adjustment. PhysicalStockLog serves as reference.
            // K120: log selalu ditulis (kartu stok membacanya, juga bila bernilai Rp0); jurnal hanya bila ada nilai.
            // Kekurangan agregat (lintas gudang) dicatat per gudang yang benar-benar terpotong agar kartu per gudang tepat.
            $logRows = [[$warehouseId, $diff]];
            if ($diff < 0 && !$isWarehouseScoped) {
                $logRows = collect($perWhBefore)->map(fn ($b, $w) => [(int) $w, ($perWhAfter[$w] ?? 0) - $b])
                    ->filter(fn ($r) => abs($r[1]) > 0.0001)->values()->all() ?: $logRows;
            }
            $log = null;
            foreach ($logRows as [$logWh, $logQty]) {
                $row = PhysicalStockLog::record([
                    'product_id'     => $product->id,
                    'entity_id'      => array_key_first($inBy + $outBy), // pemilik batch, bukan entitas gudang
                    'warehouse_id'   => $logWh,
                    'reference_type' => 'StockAdjust',
                    'event_type'     => $diff > 0 ? 'adjust_surplus' : 'adjust_shortage',
                    'qty_before'     => $currentStock,
                    'qty_change'     => $logQty,
                    'qty_after'      => $newStock,
                    'notes'          => $request->reason ?? 'Penyesuaian stok',
                    'user_id'        => $user?->id,
                ]);
                $log ??= $row; // jurnal menunjuk log pertama
            }

            if ($log && ($valueIn > 0 || $valueOut > 0)) {
                $this->stockAdjustmentJournalService->postByOwner(
                    PhysicalStockLog::class,
                    $log->id,
                    $inBy,
                    $outBy,
                    now()->format('Y-m-d'),
                    $user?->id,
                    $request->reason ?? 'Penyesuaian stok'
                );
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Stok berhasil disesuaikan',
                'data'    => ['stock' => $newStock, 'scope' => $scope],
            ]);
        } catch (JournalException $e) {
            DB::rollBack();
            Log::error('adjustStock journal failed: ' . $e->getMessage());
            return response()->json([
                'success'    => false,
                'message'    => 'Penyesuaian stok dibatalkan karena pembukuan gagal. Hubungi admin.',
                'error_code' => 'journal_failed',
                'details'    => $e->getMessage(),
            ], 500);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('adjustStock: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage() ?: 'Gagal menyesuaikan stok.'], 422);
        }
    }

    /** K120: stok per gudang (warehouse_id => qty) untuk mencatat pengurangan agregat per gudang. */
    private function stockPerWarehouse(Product $product): array
    {
        return $product->stockBatches()->groupBy('warehouse_id')->selectRaw('warehouse_id, SUM(quantity_remaining) AS q')
            ->pluck('q', 'warehouse_id')->map(fn ($v) => (float) $v)->all();
    }

    // Harga modal terakhir yang diketahui (batch terbaru lintas gudang dengan biaya > 0, lalu hpp produk).
    // Return [unit_cost, purchase_price]; [0, 0] bila belum ada riwayat sama sekali.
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

    private function assertWarehouseActive($warehouseId): void
    {
        if ($warehouseId && !Warehouse::where('id', $warehouseId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['stock' => 'Gudang tujuan nonaktif, pilih gudang lain.']);
        }
    }

    private float $resolvedStockInCost = 0.0;

    private function executeStockIn(Product $product, float $qty, Request $request, $user): array
    {
        // Resolve warehouse_id: to_warehouse_id (new) > to_entity_id->warehouse (backward compat) > session > default
        $warehouseId = $request->to_warehouse_id
            ?? ($request->to_entity_id ? Warehouse::where('entity_id', $request->to_entity_id)->value('id') : null)
            ?? $this->activeWarehouseId()
            ?? Warehouse::orderBy('id')->first()?->id;

        $this->assertWarehouseActive($warehouseId);

        $unitCost = (float) ($request->purchase_price ?? 0);
        $purchasePrice = $unitCost;
        // Impor master (STOK-AWAL) tidak boleh mengarang modal: tetap 0 dan dilaporkan sebagai "stok awal tanpa modal" (K36).
        if ($unitCost <= 0 && $request->input('batch_code') !== 'STOK-AWAL') {
            [$unitCost, $purchasePrice] = $this->lastKnownCost($product);
            if ($unitCost <= 0) {
                throw ValidationException::withMessages(['stock' => 'Harga beli wajib diisi']);
            }
        }
        $this->resolvedStockInCost = $unitCost;

        $batch = StockBatch::create([
            'product_id'         => $product->id,
            'entity_id'          => Entity::opening()->id,
            'warehouse_id'       => $warehouseId,
            'supplier_id'        => null, // direct stock-in: no associated supplier record
            'batch_code'         => $request->input('batch_code') === 'STOK-AWAL' ? 'STOK-AWAL' : null, // penanda stok awal impor (kartu stok)
            'purchase_price'     => $purchasePrice,
            'unit_cost'          => $unitCost,
            'quantity_received'  => $qty,
            'quantity_remaining' => $qty,
            'unit_id'            => $product->base_unit_id,
            'received_at'        => now(),
        ]);
        BatchMovement::record($batch, $qty, 'in_stock', $product);
        $valueIn = round($qty * $unitCost, 2);

        if ($request->to_rack_id) {
            $product->rack_location_id = $request->to_rack_id; // legacy
            $product->save();
            if ($warehouseId) {
                \App\Models\ProductRack::updateOrCreate(
                    ['product_id' => $product->id, 'warehouse_id' => $warehouseId],
                    ['rack_location_id' => $request->to_rack_id]
                );
            }
        }

        AuditLog::create([
            'user_id' => $user?->id, 'action' => 'Item Masuk', 'module' => 'Warehouse',
            'subject_type' => Product::class, 'subject_id' => $product->id,
            'new_values' => json_encode(['qty' => $qty, 'notes' => $request->notes]),
            'ip_address' => $request->ip(),
        ]);

        return ['in' => $valueIn, 'out' => 0.0, 'inBy' => [(int) $batch->entity_id => $valueIn], 'outBy' => [], 'warehouse_id' => $warehouseId];
    }

    private function executeStockOut(Product $product, float $qty, Request $request, $user): array
    {
        // Resolve warehouse_id: from_warehouse_id (new) > from_entity_id->warehouse (backward compat) > session > default
        $warehouseId = $request->from_warehouse_id
            ?? ($request->from_entity_id ? Warehouse::where('entity_id', $request->from_entity_id)->value('id') : null)
            ?? $this->activeWarehouseId()
            ?? Warehouse::orderBy('id')->first()?->id;

        [$valueOut, $outBy] = $this->removeStock($product, $qty, $warehouseId, 'out', $product);

        AuditLog::create([
            'user_id' => $user?->id, 'action' => 'Item Keluar', 'module' => 'Warehouse',
            'subject_type' => Product::class, 'subject_id' => $product->id,
            'new_values' => json_encode(['qty' => $qty, 'notes' => $request->notes]),
            'ip_address' => $request->ip(),
        ]);

        return ['in' => 0.0, 'out' => $valueOut, 'inBy' => [], 'outBy' => $outBy, 'warehouse_id' => $warehouseId];
    }

    private function executeStockTransfer(Product $product, float $qty, Request $request, $user): void
    {
        // Resolve warehouse_id: warehouse_id (new) -> entity_id->warehouse (backward compat) -> session > default
        $fromWarehouseId = $request->from_warehouse_id
            ?? ($request->from_entity_id ? Warehouse::where('entity_id', $request->from_entity_id)->value('id') : null)
            ?? $this->activeWarehouseId()
            ?? Warehouse::orderBy('id')->first()?->id;

        $toWarehouseId = $request->to_warehouse_id
            ?? ($request->to_entity_id ? Warehouse::where('entity_id', $request->to_entity_id)->value('id') : null)
            ?? $this->activeWarehouseId();

        if (!$fromWarehouseId || !$toWarehouseId) {
            throw ValidationException::withMessages(['stock' => 'Gudang asal dan tujuan wajib diisi']);
        }
        $fromWarehouseId = (int) $fromWarehouseId;
        $toWarehouseId = (int) $toWarehouseId;
        if ($fromWarehouseId === $toWarehouseId) {
            throw ValidationException::withMessages(['stock' => 'Gudang asal dan tujuan tidak boleh sama']);
        }
        $this->assertWarehouseActive($toWarehouseId);

        // Ambil dari gudang asal (LIFO). Batch tujuan dibuat PER potongan sumber dengan pemilik,
        // received_at, unit_cost, dan purchase_price yang sama: umur LIFO dan pemilik tidak berubah.
        $mode = FifoStockService::modeFor('transfer');
        $fifo = app(FifoStockService::class);
        try {
            $slices = $fifo->consumeBatches($product->id, $qty, $fromWarehouseId, $mode, null, 'transfer_out', $product);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['stock' => $e->getMessage()]);
        }
        $moved = 0;

        foreach ($slices as $slice) {
            $batch = $slice['batch'];
            $moved += $slice['qty'];

            $dest = StockBatch::create([
                'product_id'         => $product->id,
                'entity_id'          => $batch->entity_id,
                'warehouse_id'       => $toWarehouseId,
                'supplier_id'        => $batch->supplier_id, // inherit from source batch (transfer)
                'purchase_price'     => $batch->purchase_price,
                'unit_cost'          => $batch->unit_cost ?? $batch->purchase_price,
                'discount_amount'    => $batch->discount_amount ?? 0,
                'batch_code'         => 'TRF-' . $batch->id, // penanda: kartu stok membaca transfer dari log, bukan dari batch ini
                'quantity_received'  => $slice['qty'],
                'quantity_remaining' => $slice['qty'],
                'unit_id'            => $batch->unit_id ?? $product->base_unit_id,
                'received_at'        => $batch->received_at,
            ]);
            BatchMovement::record($dest, $slice['qty'], 'transfer_in', $product);
        }

        // Kartu stok: OUT di gudang asal, IN di gudang tujuan (tanpa jurnal: satu buku, satu akun persediaan).
        $fromName = Warehouse::where('id', $fromWarehouseId)->value('name');
        $toName = Warehouse::where('id', $toWarehouseId)->value('name');
        $extra = $request->notes ? ' | ' . $request->notes : '';
        $outLog = null;
        foreach ([
            ['transfer_out', $fromWarehouseId, -$moved, "Transfer ke {$toName}"],
            ['transfer_in', $toWarehouseId, $moved, "Transfer dari {$fromName}"],
        ] as [$event, $wid, $chg, $note]) {
            $log = PhysicalStockLog::record([
                'product_id' => $product->id, 'entity_id' => Warehouse::where('id', $wid)->value('entity_id'),
                'warehouse_id' => $wid, 'reference_type' => 'StockTransfer', 'reference_id' => $outLog?->id,
                'event_type' => $event, 'qty_change' => $chg, 'notes' => $note . $extra, 'user_id' => $user?->id,
            ]);
            // Log IN menunjuk ke id log OUT: pasangan itu dibaca riwayat transfer.
            $outLog ??= $log;
        }

        AuditLog::create([
            'user_id' => $user?->id, 'action' => 'Pindah Gudang', 'module' => 'Warehouse',
            'subject_type' => Product::class, 'subject_id' => $product->id,
            'new_values' => json_encode(['qty' => $moved, 'from_warehouse_id' => $fromWarehouseId, 'to_warehouse_id' => $toWarehouseId, 'source_batches' => count($slices)]),
            'ip_address' => $request->ip(),
        ]);
    }

    private function executeStockOpnameSingle(Product $product, float $actualQty, Request $request, $user): array
    {
        // Resolve warehouse_id: warehouse_id (new) > entity_id->warehouse (backward compat) > session > default
        // K138: gudang yang dipilih di formulir beranda (to_warehouse_id) dipakai; dulu diabaikan.
        $warehouseId = $request->warehouse_id
            ?? $request->to_warehouse_id
            ?? ($request->entity_id ? Warehouse::where('entity_id', $request->entity_id)->value('id') : null)
            ?? $this->activeWarehouseId()
            ?? Warehouse::orderBy('id')->first()?->id;

        $currentStock = $warehouseId
            ? (float) $product->stockBatches()->where('warehouse_id', $warehouseId)->sum('quantity_remaining')
            : (float) $product->total_stock;
        $diff = $actualQty - $currentStock;

        if (abs($diff) < 0.0001) {
            return ['in' => 0.0, 'out' => 0.0, 'inBy' => [], 'outBy' => [], 'qty' => 0.0, 'warehouse_id' => $warehouseId, 'system_stock' => $currentStock];
        }

        $valueIn = 0.0;
        $valueOut = 0.0;
        $inBy = [];
        $outBy = [];

        if ($diff > 0) {
            // Surplus opname: gunakan unit_cost batch terakhir yang diketahui sebagai perkiraan terbaik.
            // Jika belum pernah diterima, baru pakai 0.
            // Tidak boleh memfilter quantity_remaining > 0 — batch yang sudah habis
            // tetap menyimpan unit_cost-nya, dan itu justru taksiran yang kita butuhkan.
            [$unitCost, $purchasePrice] = $this->lastKnownCost($product);
            $valueIn = round($diff * $unitCost, 2);

            $newBatch = StockBatch::create([
                'product_id'         => $product->id,
                'entity_id'          => Entity::opening()->id,
                'warehouse_id'       => $warehouseId,
                'supplier_id'        => null, // single opname surplus: supplier unknown
                'purchase_price'     => $purchasePrice,
                'unit_cost'          => $unitCost,
                'quantity_received'  => $diff,
                'quantity_remaining' => $diff,
                'unit_id'            => $product->base_unit_id,
                'received_at'        => now(),
            ]);
            BatchMovement::record($newBatch, $diff, 'in_opname', $product);
            $inBy = [(int) $newBatch->entity_id => $valueIn];
        } else {
            [$valueOut, $outBy] = $this->removeStock($product, abs($diff), $warehouseId, 'opname', $product);
        }

        AuditLog::create([
            'user_id' => $user?->id, 'action' => 'Stock Opname', 'module' => 'Warehouse',
            'subject_type' => Product::class, 'subject_id' => $product->id,
            'old_values' => json_encode(['stock' => $currentStock]),
            'new_values' => json_encode(['stock' => $actualQty, 'diff' => $diff]),
            'ip_address' => $request->ip(),
        ]);

        return ['in' => $valueIn, 'out' => $valueOut, 'inBy' => $inBy, 'outBy' => $outBy, 'qty' => $diff, 'warehouse_id' => $warehouseId, 'system_stock' => $currentStock];
    }

    private function executeMoveRack(Product $product, Request $request, $user): void
    {
        $toRackId = $request->to_rack_id;
        if (!$toRackId) {
            throw new \Exception('Rak tujuan wajib diisi');
        }

        $oldRack = RackLocation::find($product->rack_location_id)?->code ?? '-';
        $product->rack_location_id = $toRackId;
        $product->save();

        AuditLog::create([
            'user_id' => $user?->id, 'action' => 'Pindah Rak', 'module' => 'Warehouse',
            'subject_type' => Product::class, 'subject_id' => $product->id,
            'old_values' => json_encode(['rack' => $oldRack]),
            'new_values' => json_encode(['rack' => RackLocation::find($toRackId)?->code ?? '-']),
            'ip_address' => $request->ip(),
        ]);
    }

    // ── POST: preview Excel file before save (STAGE 3 #25) ──
    // Returns parsed rows with validation for the 17-column MASTER_BARU structure.
    // Response: {success, row_count, produk_baru, varian_baru, produk_diperbarui, masalah, rows, headers}
    public function previewExcel(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:5120|extensions:xlsx,xls,csv',
        ], [
            'file.required' => 'File harus berformat xlsx, xls, atau csv.',
            'file.extensions' => 'File harus berformat xlsx, xls, atau csv.',
        ]);

        $rows = $this->parseExcelFile($request->file('file'));

        if (empty($rows)) {
            return response()->json(['success' => false, 'message' => 'File kosong atau tidak dapat dibaca'], 422);
        }

        $analysis = $this->analyzeMasterRows($rows);

        // Cache groups for chunked commit (progress bar / per-baris result)
        $groups = $analysis['groups'] ?? [];
        $ordered = [];
        foreach ($groups as $sku => $itemRows) {
            $ordered[] = ['sku' => $sku, 'rows' => $itemRows];
        }
        $token = (string) Str::uuid();
        // Compressed: 15k-row files serialize to ~14 MB, near the MEDIUMTEXT limit of the cache table.
        Cache::put('master_import:' . $token, base64_encode(gzcompress(serialize([
            'groups' => $ordered,
            'total_rows' => count($rows),
        ]), 6)), now()->addMinutes(30));

        return response()->json([
            'success'           => true,
            'row_count'         => count($rows),
            'group_count'       => count($ordered),
            'import_token'      => $token,
            'produk_baru'       => $analysis['produk_baru'],
            'varian_baru'       => $analysis['varian_baru'],
            'produk_diperbarui' => $analysis['produk_diperbarui'],
            'akan_dibuat'       => $analysis['produk_baru'],
            'akan_diperbarui'   => $analysis['produk_diperbarui'],
            'dilewati_baris'    => $analysis['dilewati_baris'],
            'rak_diatur'        => $analysis['rak_diatur'],
            'rak_baru'          => $analysis['rak_baru'],
            'stok_awal_baris'   => $analysis['stok_awal_baris'],
            'stok_awal_sudah_ada' => $analysis['stok_awal_sudah_ada'],
            'stok_awal_qty'     => $analysis['stok_awal_qty'],
            'stok_awal_qty_sudah_ada' => $analysis['stok_awal_qty_sudah_ada'],
            'stok_awal_tanpa_modal' => $analysis['stok_awal_tanpa_modal'],
            'kode_otomatis'     => count(array_unique(array_column(array_filter($rows, fn($r) => $r['kode_otomatis']), 'kode_item'))),
            'jumlah_barang'     => count(array_filter($ordered, fn($g) => ($g['rows'][0]['tipe_item'] ?? 'product') !== 'service')),
            'jumlah_jasa'       => count(array_filter($ordered, fn($g) => ($g['rows'][0]['tipe_item'] ?? '') === 'service')),
            'masalah'           => $analysis['masalah'],
            'rows'              => $analysis['rows'],
            'new_categories'    => $analysis['new_categories'],
            'new_brands'        => $analysis['new_brands'],
            'headers'           => $this->excelHeaderMap(),
        ]);
    }

    // ── POST: import Excel → upsert products with variant details (chunked, per-row results) ──
    public function importExcel(Request $request)
    {
        $request->validate([
            'file'         => 'nullable|file|max:5120|extensions:xlsx,xls,csv',
            'import_token' => 'nullable|string',
            'offset'       => 'nullable|integer|min:0',
            'limit'        => 'nullable|integer|min:1|max:500',
        ], [
            'file.extensions' => 'File harus berformat xlsx, xls, atau csv.',
        ]);

        $offset = (int) $request->input('offset', 0);
        $limit = (int) $request->input('limit', 0);
        $token = $request->input('import_token');

        // Resolve groups: from cached token (chunk mode) or from uploaded file (legacy/single)
        $ordered = null;
        $totalRows = 0;
        $isChunked = false;
        if ($token) {
            $cached = Cache::get('master_import:' . $token);
            if (is_string($cached)) {
                $raw = base64_decode($cached, true);
                $plain = $raw === false ? false : @gzuncompress($raw);
                $cached = $plain === false ? null : unserialize($plain, ['allowed_classes' => false]);
            }
            if (!$cached || !isset($cached['groups'])) {
                return response()->json(['success' => false, 'message' => 'Sesi impor tidak ditemukan atau kedaluwarsa. Silakan pratinjau ulang.'], 422);
            }
            $ordered = $cached['groups'];
            $totalRows = (int) ($cached['total_rows'] ?? 0);
            $isChunked = true;
        } else {
            if (!$request->hasFile('file')) {
                return response()->json(['success' => false, 'message' => 'File harus diunggah atau gunakan token pratinjau.'], 422);
            }
            $rows = $this->parseExcelFile($request->file('file'));
            if (empty($rows)) {
                return response()->json(['success' => false, 'message' => 'File kosong atau tidak dapat dibaca'], 422);
            }
            $analysis = $this->analyzeMasterRows($rows);
            $fatalMasalah = array_filter($analysis['masalah'], fn($m) => $m['fatal'] ?? false);
            if (!empty($fatalMasalah)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pratinjau ada masalah fatal, perbaiki dulu.',
                    'masalah' => array_values($fatalMasalah),
                    'summary' => ['total_baris' => count($rows), 'berhasil' => 0, 'gagal' => count($rows)],
                    'errors'  => array_map(fn($m) => ['baris' => $m['baris'] ?? null, 'kolom' => $m['kolom'] ?? null, 'alasan' => $m['pesan'] ?? ''], array_values($fatalMasalah)),
                ], 422);
            }
            $ordered = [];
            foreach (($analysis['groups'] ?? []) as $sku => $itemRows) {
                $ordered[] = ['sku' => $sku, 'rows' => $itemRows];
            }
            $totalRows = count($rows);
        }

        $totalGroups = count($ordered);
        if ($limit > 0) {
            $slice = array_slice($ordered, $offset, $limit);
        } else {
            $slice = $ordered;
            $offset = 0;
        }

        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'varian_baru' => 0, 'varian_diperbarui' => 0,
            'rak_diatur' => 0, 'stok_awal_dibuat' => 0, 'stok_awal_dilewati' => 0, 'stok_awal_tanpa_modal' => 0,
            'stok_awal_qty' => 0.0, 'stok_awal_qty_dilewati' => 0.0];
        $clashes = [];
        $errors = [];
        $processedRows = 0;
        $berhasilRows = 0;
        $gagalRows = 0;
        $canHpp = (bool) Auth::user()?->isSuperAdmin(); // K178: hanya admin yang bisa mengisi Harga Modal manual via impor

        foreach ($slice as $group) {
            $sku = (string) $group['sku'];
            $itemRows = $group['rows'];
            $groupRowCount = count($itemRows);
            $processedRows += $groupRowCount;
            $first = $itemRows[0];

            try {
                DB::beginTransaction();
                $g = ['varian_baru' => 0, 'dibuat' => 0, 'dilewati' => 0, 'tanpa_modal' => 0, 'qty' => 0.0, 'qty_dilewati' => 0.0]; // digabung ke $stats hanya bila grup commit

                // Existing product? K215: untuk produk lama sel kosong / kolom hilang = nilai tersimpan tidak diubah
                $product = \App\Models\Product::where('sku', $sku)->lockForUpdate()->first();
                $isNewProduct = !$product;
                if ($isNewProduct && ($first['nama_item'] === '' || $first['jenis'] === '')) {
                    throw new \DomainException("KODE ITEM '{$sku}' tidak ditemukan; NAMA ITEM dan JENIS wajib diisi untuk produk baru.");
                }

                $categoryId = $first['jenis'] !== '' ? $this->resolveCategoryId($first['jenis']) : null;

                // Resolve brand (merk) if provided
                $brandId = null;
                if (($first['merk'] ?? '') !== '') {
                    $brand = \App\Models\Brand::firstOrCreate(['name' => $first['merk']]);
                    $brandId = $brand->id;
                }

                // Resolve base unit default
                $baseUnitId = \App\Models\Unit::where('abbreviation', 'Pcs')
                    ->orWhere('name', 'Pcs')
                    ->first()?->id ?? \App\Models\Unit::orderBy('id')->first()?->id;

                // Resolve RAK (product-level, from first row)
                $rakCode = trim((string) ($first['rak'] ?? ''));
                $legacyRack = $rakCode !== '' ? \App\Models\RackLocation::where('code', $rakCode)->first(['id', 'warehouse_id']) : null;
                $rackLocationId = $legacyRack?->id;

                $hppDilewati = false; // K143: harga modal produk lama yang ditolak karena tanpa hak

                $oldName = $product?->name; // K218: judul kosong dikenali lewat nama lama juga

                if ($product) {
                    if ($categoryId) $product->category_id = $categoryId;
                    if ($brandId) $product->brand_id = $brandId;
                    if ($first['nama_item'] !== '') $product->name = $first['nama_item'];
                    if ($first['tipe_item_blank'] ?? false) {
                        $first['tipe_item'] = $product->product_type ?: 'product'; // dipakai stok awal di bawah
                    } else {
                        if ($first['tipe_item'] === 'non_inventory' && $product->product_type !== 'non_inventory' && (float) $product->total_stock > 0) {
                            throw new \RuntimeException("Stok '{$product->name}' masih ada; nolkan lewat Stok Opname dulu sebelum diubah ke Non-Inventaris.");
                        }
                        $product->product_type  = $first['tipe_item'];
                        // K98a: pemilik hanya untuk Non-Inventaris (kosong = bon masuk terakhir, lalu MSY)
                        // K149: bagi rata (owner_split, K147) tetap dan pemilik tunggal tidak diganti saat impor ulang
                        if ($first['tipe_item'] !== 'non_inventory') {
                            $product->owner_split = false;
                        }
                        if (!$product->owner_split) {
                            $product->owner_entity_id = $first['tipe_item'] === 'non_inventory'
                                ? ($product->owner_entity_id ?: \App\Models\Product::defaultOwnerEntityId($product->id)) : null;
                        }
                    }
                    $product->hpp_method    = 'lifo';
                    if ($first['stok_minimum'] !== null) $product->min_stock_threshold = $first['stok_minimum'];
                    if ($first['is_sellable'] !== null) $product->is_sellable = $first['is_sellable'];
                    if (($first['pantau_stok'] ?? null) !== null) {
                        $product->is_flagged_for_alert = $first['pantau_stok']; // K209: kolom/sel kosong tidak mengubah
                    }
                    if ($first['kata_kunci'] !== '') $product->keywords = $first['kata_kunci'];
                    if (($first['spesifikasi'] ?? '') !== '') $product->specification = $first['spesifikasi'];
                    if (($first['link_url'] ?? null) !== null) {
                        $product->link_url  = $first['link_url']; // K137: kolom kosong tidak menghapus link lama
                    }
                    $product->base_unit_id  = $product->base_unit_id ?? $baseUnitId;
                    if ($rackLocationId) {
                        $product->rack_location_id = $rackLocationId;
                    }
                    $this->importHpp($product, $first['harga_modal'] ?? null, $canHpp, false, $hppDilewati);
                    $product->save();
                    $stats['updated']++;
                } else {
                    $product = \App\Models\Product::create([
                        'sku'                => $sku,
                        'name'               => $first['nama_item'] ?: $sku,
                        'category_id'        => $categoryId,
                        'brand_id'           => $brandId,
                        'product_type'       => $first['tipe_item'],
                        'owner_entity_id'    => $first['tipe_item'] === 'non_inventory' ? \App\Models\Product::defaultOwnerEntityId(null) : null,
                        'hpp_method'         => 'lifo',
                        'min_stock_threshold'=> $first['stok_minimum'] ?? 0,
                        'is_sellable'        => $first['is_sellable'] ?? true,
                        'specification'      => ($first['spesifikasi'] ?? '') ?: null,
                        'is_flagged_for_alert' => $first['pantau_stok'] ?? true,
                        'keywords'           => $first['kata_kunci'],
                        'link_url'           => $first['link_url'] ?? null,
                        'base_unit_id'       => $baseUnitId,
                        'rack_location_id'   => $rackLocationId,
                    ]);
                    $this->importHpp($product, $first['harga_modal'] ?? null, $canHpp, true, $hppDilewati);
                    $stats['created']++;
                }

                // K215: varian default produk lama hanya dipindah oleh baris pertama lengkap yang membuat varian baru;
                // products.price_tier_* mengikuti varian default
                $details = \App\Models\ProductDetail::where('product_id', $product->id)->orderBy('id')->get();
                // K32/K218: varian dikenali lewat judul+kemasan agar impor ulang memperbarui, bukan menggandakan
                $match = new VariantMatch($details, $isNewProduct, $itemRows, $isNewProduct ? [$product->name] : [$oldName, $product->name]);
                $setProductTiers = function (array $tiers) use ($product) {
                    foreach ($tiers as $column => $value) {
                        $product->{$column} = $value;
                    }
                };

                // Process each variant row
                foreach ($match->rows as $vRow) {
                    if ($this->unreadableSellPrice($vRow)) { // tidak terbaca, aman: lewati varian ini
                        $stats['skipped']++;
                        continue;
                    }
                    $given = array_map('floatval', array_filter([
                        'price_tier_1' => $vRow['harga_jual'],
                        'price_tier_2' => $vRow['harga_bengkel'],
                        'price_tier_3' => $vRow['harga_langganan'],
                        'price_tier_4' => $vRow['harga_dealer'],
                    ], fn($v) => $v !== null && $v !== ''));
                    // untuk produk baru dan varian tambahan: tier kosong ikut tier sebelumnya (boleh 0)
                    $cascade = [];
                    $prev = 0.0;
                    foreach (['price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4'] as $column) {
                        $prev = $cascade[$column] = $given[$column] ?? $prev;
                    }

                    $judul = $vRow['judul_item'];
                    $kemasan = $vRow['kemasan'] ?? '';
                    $unnamed = $match->unnamed($vRow); // = varian default produk lama
                    $title = $match->title($vRow);
                    $detail = $match->find($vRow);

                    if ($detail) {
                        $data = $isNewProduct
                            // baris ulang (satu baris per barcode): tanpa HARGA JUAL hanya sel terisi yang ditulis, bukan 0
                            ? ($vRow['harga_jual'] !== null ? $cascade : $given) + ['title' => $title, 'kemasan' => $kemasan ?: null]
                            : $given + array_filter(['title' => $match->keepsBlankTitle($detail, $judul) ? '' : $judul, 'kemasan' => $kemasan], 'strlen');
                        $detail->update($data);
                        // produk baru: harga produk hanya dari baris pertama (saat varian default dibuat)
                        if (!$isNewProduct && $match->default && $detail->is($match->default)) {
                            $setProductTiers($given);
                        }
                    } elseif (!$unnamed) {
                        // seperti dulu: baris pertama (ada NAMA ITEM + HARGA JUAL) yang membuat varian baru menjadi default
                        $isDefault = $match->becomesDefault($vRow);
                        if ($isDefault && $match->default) {
                            \App\Models\ProductDetail::where('product_id', $product->id)->update(['is_default' => false]);
                        }
                        // varian utama produk lama (menulis harga produk): sel kosong memakai harga tersimpan
                        $tiers = $isDefault && !$isNewProduct
                            ? $given + array_map('floatval', $product->only(array_keys($cascade)))
                            : $cascade;
                        $detail = \App\Models\ProductDetail::create($tiers + [
                            'product_id' => $product->id,
                            'is_default' => $isDefault,
                            'title'      => $title,
                            'kemasan'    => $kemasan ?: null,
                        ]);
                        $match->add($vRow, $detail);
                        $g['varian_baru']++;
                        if ($isDefault) {
                            $setProductTiers($tiers);
                        }
                    } else {
                        $setProductTiers($given); // produk lama tanpa varian: tidak dibuatkan varian
                    }

                    // Barcodes (opsional)
                    foreach (($vRow['barcodes'] ?? []) as $bc) {
                        $existingBarcode = \App\Models\ProductBarcode::where('barcode', $bc)->first();
                        if ($existingBarcode) {
                            if ((int) $existingBarcode->product_id === (int) $product->id) {
                                // baris tanpa judul/kemasan tidak memindahkan barcode dari variannya
                                if ($detail && (!$unnamed || !$existingBarcode->product_detail_id)) {
                                    $existingBarcode->update(['product_detail_id' => $detail->id]);
                                }
                                $stats['varian_diperbarui']++;
                            } else {
                                $owningProduct = \App\Models\Product::find($existingBarcode->product_id);
                                $clashes[] = [
                                    'barcode'           => $bc,
                                    'row_number'        => $vRow['row_number'],
                                    'row_product_id'    => $product->id,
                                    'row_product'       => ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name],
                                    'row_product_name'  => $product->name,
                                    'row_product_detail_id' => $detail?->id,
                                    'current_owner_id'  => (int) $existingBarcode->product_id,
                                    'current_owner'     => ['id' => (int) $owningProduct?->id, 'sku' => $owningProduct?->sku ?? '', 'name' => $owningProduct?->name ?? ''],
                                    'current_owner_sku' => $owningProduct?->sku ?? '',
                                    'current_owner_name'=> $owningProduct?->name ?? '',
                                ];
                            }
                        } else {
                            \App\Models\ProductBarcode::create([
                                'product_id'        => $product->id,
                                'product_detail_id' => $detail?->id,
                                'barcode'           => $bc,
                            ]);
                        }
                    }
                }

                if (($first['harga_het'] ?? null) !== null) {
                    $product->het_price = $first['harga_het'];
                }

                if ($product->isDirty()) {
                    $product->save();
                }

                // K36: rak per gudang (kolom RAK <KODE>; kolom RAK lama masuk ke gudang pemilik raknya)
                $whs = $this->importWarehouses();
                $rackRows = [];
                foreach (($first['rak_wh'] ?? []) as $code => $rackCode) {
                    if (isset($whs[$code])) {
                        $rackRows[$whs[$code]->id] = $this->resolveImportRack($rackCode, $whs[$code]);
                    }
                }
                if ($legacyRack?->warehouse_id && !isset($rackRows[$legacyRack->warehouse_id])) {
                    $rackRows[$legacyRack->warehouse_id] = $legacyRack->id;
                }
                if ($rackRows) {
                    $now = now();
                    \App\Models\ProductRack::upsert(
                        array_map(fn($wid, $rid) => ['product_id' => $product->id, 'warehouse_id' => $wid, 'rack_location_id' => $rid, 'created_at' => $now, 'updated_at' => $now], array_keys($rackRows), $rackRows),
                        ['product_id', 'warehouse_id'], ['rack_location_id', 'updated_at']
                    );
                    \App\Models\Product::where('id', $product->id)->whereNull('rack_location_id')->update(['rack_location_id' => reset($rackRows)]);
                    $stats['rak_diatur'] += count($rackRows);
                }

                // K36: stok awal per gudang lewat jalur "Item Masuk" yang sama; sekali saja (gudang yang sudah punya batch dilewati)
                // K117b: stok = jumlah semua baris grup (varian/barcode sama), bukan hanya baris pertama
                foreach ($this->sumStokAwal($itemRows) as $code => $qty) {
                    if ($first['tipe_item'] !== 'product') break; // K51: jasa tidak punya stok; K98a: Non-Inventaris juga
                    if (!isset($whs[$code])) continue;
                    if (\App\Models\StockBatch::where('product_id', $product->id)->where('warehouse_id', $whs[$code]->id)->exists()) {
                        $g['dilewati']++;
                        $g['qty_dilewati'] += (float) $qty;
                        continue;
                    }
                    $cost = (float) ($first['harga_modal'] ?? 0);
                    $resp = $this->storeStockMove(Request::create('/', 'POST', [
                        'type' => 'in', 'product_id' => $product->id, 'quantity' => $qty,
                        'to_warehouse_id' => $whs[$code]->id, 'entity_id' => Entity::opening()->id, // K95: stok awal impor dimiliki SALDO-AWAL
                        'purchase_price' => $cost, 'notes' => 'Stok awal impor master', 'batch_code' => 'STOK-AWAL',
                    ]));
                    if ($resp->getStatusCode() >= 400) {
                        throw new \DomainException('Stok awal gagal: ' . ($resp->getData()->message ?? 'tidak diketahui'));
                    }
                    $g['dibuat']++;
                    $g['qty'] += (float) $qty;
                    if ($cost <= 0) $g['tanpa_modal']++;
                }

                // Sync aliases (persamaan) from first row - split comma/;/newline, tiap alias sendiri
                $aliasParsed = $this->parseAliases($first['persamaan'] ?? '');
                foreach (($aliasParsed['aliases'] ?? []) as $aliasName) {
                    \App\Models\ProductAlias::firstOrCreate([
                        'product_id' => $product->id,
                        'alias'      => $aliasName,
                    ]);
                }
                // token >255 tidak disimpan (sudah jadi fatal di analisis; guard ekstra)
                foreach (($aliasParsed['too_long'] ?? []) as $badAlias) {
                    $errors[] = [
                        'baris' => $first['row_number'],
                        'kode_item' => $sku,
                        'nama' => $first['nama_item'] ?? '',
                        'alasan' => "Alias terlalu panjang (>255 karakter) tidak disimpan: '" . mb_substr($badAlias, 0, 40) . "'.",
                    ];
                }

                if ($hppDilewati) {
                    $errors[] = [
                        'baris' => $first['row_number'],
                        'kode_item' => $sku,
                        'nama' => $first['nama_item'] ?? '',
                        'alasan' => 'Harga modal produk ini tidak diubah (butuh hak Ubah Harga Modal); data lainnya tetap diimpor.',
                    ];
                }

                // Rebuild search_text
                $product->load(['barcodes', 'aliases', 'brand', 'category']);
                $product->rebuildSearchText();
                $product->saveQuietly();

                DB::commit();
                $stats['varian_baru'] += $g['varian_baru'];
                $stats['stok_awal_dibuat'] += $g['dibuat'];
                $stats['stok_awal_dilewati'] += $g['dilewati'];
                $stats['stok_awal_tanpa_modal'] += $g['tanpa_modal'];
                $stats['stok_awal_qty'] += $g['qty'];
                $stats['stok_awal_qty_dilewati'] += $g['qty_dilewati'];
                $berhasilRows += $groupRowCount;
            } catch (\Throwable $e) {
                DB::rollBack();
                Log::error('importExcel group failed', [
                    'sku' => $sku,
                    'error' => $e->getMessage(),
                    'class' => get_class($e),
                    'at' => $e->getFile() . ':' . $e->getLine(),
                ]);
                $alasan = $this->importFailureReason($e);
                $gagalRows += $groupRowCount;
                foreach ($itemRows as $er) {
                    $errors[] = [
                        'baris' => $er['row_number'] ?? null,
                        'kode_item' => $sku,
                        'nama' => $er['nama_item'] ?? ($first['nama_item'] ?? ''),
                        'alasan' => $alasan,
                    ];
                }
            }
        }

        $processedGroups = $offset + count($slice);
        $done = $processedGroups >= $totalGroups;

        $summary = [
            'total_baris'    => $totalRows ?: ($offset + $processedRows),
            'processed_baris'=> $processedRows,
            'processed_groups'=> $processedGroups,
            'total_groups'   => $totalGroups,
            'berhasil'       => $berhasilRows,
            'gagal'          => $gagalRows,
            'dilewati'       => $stats['skipped'],
            'produk_baru'    => $stats['created'],
            'produk_diperbarui'=> $stats['updated'],
            'varian_baru'    => $stats['varian_baru'],
            'varian_diperbarui'=> $stats['varian_diperbarui'],
            'rak_diatur'     => $stats['rak_diatur'],
            'stok_awal_dibuat' => $stats['stok_awal_dibuat'],
            'stok_awal_dilewati' => $stats['stok_awal_dilewati'],
            'stok_awal_tanpa_modal' => $stats['stok_awal_tanpa_modal'],
            'stok_awal_qty' => $stats['stok_awal_qty'],
            'stok_awal_qty_dilewati' => $stats['stok_awal_qty_dilewati'],
        ];

        if ($done) {
            AuditLog::create([
                'user_id'    => Auth::id(),
                'action'     => 'Impor Excel Produk',
                'module'     => 'Warehouse',
                'new_values' => json_encode(['summary' => $summary, 'clashes' => count($clashes), 'errors' => count($errors)]),
                'ip_address' => $request->ip(),
            ]);
            if ($token) Cache::forget('master_import:' . $token);
        }

        $message = $done
            ? "Impor selesai: {$summary['produk_baru']} produk baru, {$summary['produk_diperbarui']} diperbarui, {$summary['berhasil']} baris berhasil, {$summary['gagal']} baris gagal"
              . ($clashes ? ", " . count($clashes) . " barcode bertindih" : "")
              . ($stats['rak_diatur'] ? ", {$stats['rak_diatur']} rak diatur" : "")
              . ($stats['stok_awal_dibuat'] ? ", {$stats['stok_awal_dibuat']} stok awal dibuat (total " . (float) $stats['stok_awal_qty'] . " unit)" : "")
              . ($stats['stok_awal_tanpa_modal'] ? " (peringatan: {$stats['stok_awal_tanpa_modal']} stok awal tanpa harga modal)" : "")
            : "Memproses... {$processedGroups}/{$totalGroups} grup";

        return response()->json([
            'success' => $done ? true : true,
            'done'    => $done,
            'message' => $message,
            'summary' => $summary,
            'data'    => $stats,
            'errors'  => $errors,
            'clashes' => $clashes,
        ]);
    }

    /**
     * K143: harga modal produk dari impor. Tanpa hak: produk baru tanpa modal, produk lama tidak diubah
     * (bila nilai berbeda, $dilewati jadi true agar dilaporkan di hasil impor).
     */
    private function importHpp(\App\Models\Product $product, $value, bool $canHpp, bool $isNew, bool &$dilewati): void
    {
        if ($value === null && !$isNew) {
            return; // K215: sel kosong = modal produk lama tidak diubah, tanpa peringatan
        }
        if ($canHpp) {
            $product->hpp = $value ?? 0;
        } elseif (!$isNew && abs((float) $value - (float) ($product->hpp ?? 0)) > 0.005) {
            $dilewati = true;
        }
    }

    // ── POST: resolve barcode clashes from import ──
    // D14: User chooses which product owns each clashing barcode.
    public function resolveBarcodeClashes(Request $request)
    {
        // Accept both direct body and nested choices[] array
        $choices = $request->input('choices', is_array($request->all()) ? array_filter($request->all(), fn($v, $k) => str_starts_with($k, 'choice_'), ARRAY_FILTER_USE_BOTH) : []);
        
        if (empty($choices)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada pilihan yang diberikan'], 422);
        }

        $moved = 0;
        $logEntries = [];

        DB::beginTransaction();

        try {
            foreach ($choices as $choice) {
                $barcode = $choice['barcode'] ?? null;
                $decision = $choice['choice'] ?? null;
                // K216: layar mengirim null sebagai teks "null"; produk tanpa varian tidak punya detail id
                [$rowProductId, $rowProductDetailId] = array_map(
                    fn($v) => in_array($v, ['', 'null'], true) ? null : $v,
                    [$choice['row_product_id'] ?? null, $choice['row_product_detail_id'] ?? null]
                );

                if (!$barcode || !$decision) {
                    continue;
                }

                $productBarcode = \App\Models\ProductBarcode::where('barcode', $barcode)->first();
                if (!$productBarcode) {
                    continue;
                }

                $oldProductId = $productBarcode->product_id;
                $oldDetailId = $productBarcode->product_detail_id;

                if ($decision === 'move_new' && $rowProductId) {
                    // Move barcode to the row's product
                    $productBarcode->update([
                        'product_id' => $rowProductId,
                        'product_detail_id' => $rowProductDetailId,
                    ]);
                    $moved++;

                    $logEntries[] = [
                        'user_id' => Auth::id(),
                        'action' => 'Pindah Barcode',
                        'module' => 'Warehouse',
                        'subject_type' => \App\Models\ProductBarcode::class,
                        'subject_id' => $productBarcode->id,
                        'old_values' => json_encode([
                            'product_id' => $oldProductId,
                            'product_detail_id' => $oldDetailId,
                        ]),
                        'new_values' => json_encode([
                            'product_id' => $rowProductId,
                            'product_detail_id' => $rowProductDetailId,
                            'barcode' => $barcode,
                        ]),
                        'ip_address' => $request->ip(),
                    ];
                } else {
                    // Keep on current owner - log the decision
                    $logEntries[] = [
                        'user_id' => Auth::id(),
                        'action' => 'Barcode Bertindih - Disimpan',
                        'module' => 'Warehouse',
                        'subject_type' => \App\Models\ProductBarcode::class,
                        'subject_id' => $productBarcode->id,
                        'old_values' => json_encode(['barcode' => $barcode]),
                        'new_values' => json_encode([
                            'barcode' => $barcode,
                            'kept_on_product_id' => $oldProductId,
                        ]),
                        'ip_address' => $request->ip(),
                    ];
                }
            }

            // Create audit logs for each move/decision
            foreach ($logEntries as $entry) {
                AuditLog::create($entry);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $moved > 0
                    ? "{$moved} barcode berhasil dipindahkan."
                    : "Pilihan barcode berhasil dicatat.",
                'moved' => $moved,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('resolveBarcodeClashes: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Read an uploaded sheet into rows of cells. CSV/TXT are read as raw text so every
     * cell stays a string (PhpSpreadsheet would turn "102.120" into 102.12).
     */
    private function readSpreadsheetRows($file): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $isCsv = in_array($ext, ['csv', 'txt'], true)
            || ($ext === '' && in_array($file->getClientMimeType(), ['text/csv', 'text/plain'], true));

        if (!$isCsv) {
            // K107: nilai MENTAH (bukan teks berformat '1,170,000'); bilangan bulat dijadikan int agar
            // barcode/kode angka tetap berupa digit biasa. shortcut: desimal non-bulat 3 digit (1.234) dibaca ribuan, tak ada di template.
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $sheet = $book->getActiveSheet();
            // K222: sama dengan toArray(null, true, false, false), tapi per baris agar tidak ada dua salinan penuh
            $sheet->garbageCollect();
            $sheet->calculateArrays(true);
            $rows = [];
            foreach ($sheet->rangeToArrayYieldRows('A1:' . $sheet->getHighestColumn() . $sheet->getHighestRow(), null, true, false) as $row) {
                $rows[] = array_map(
                    fn ($c) => is_float($c) && $c == floor($c) && abs($c) < 1e15 ? (int) $c : $c,
                    $row
                );
            }
            // K222: objek sel saling merujuk; tanpa ini ~280 MB (15 ribu baris) tetap hidup selama analisis.
            // Baris disalin lewat satu teks: tanpa itu string di $rows menahan blok memori workbook (fragmentasi).
            $packed = serialize($rows);
            $book->disconnectWorksheets();
            unset($book, $sheet, $rows, $row);
            gc_collect_cycles();
            gc_mem_caches();
            return unserialize($packed, ['allowed_classes' => false]);
        }

        $text = (string) file_get_contents($file->getRealPath());
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        // Delimiter = the candidate yielding the most columns in the header line (quotes ignored: header is plain).
        $firstLine = strtok($text, "\r\n") ?: '';
        $best = ';';
        $bestCount = 0;
        foreach ([';', ',', "\t"] as $d) {
            $c = substr_count($firstLine, $d);
            if ($c > $bestCount) { $best = $d; $bestCount = $c; }
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $text);
        rewind($handle);
        $rows = [];
        while (($data = fgetcsv($handle, 0, $best, '"', '')) !== false) {
            if ($data === [null]) continue; // blank line
            $rows[] = $data;
        }
        fclose($handle);
        return $rows;
    }

    /**
     * Parse an uploaded Excel/CSV file into a normalized array of rows using the
     * MASTER_BARU (17 kolom) header map. Supports PhpSpreadsheet when available;
     * falls back to fgetcsv for CSV.
     *
     * Returns one array per VARIANT row (one row per barcode). Product-level columns
     * are expected to be filled on the first row of each kode_item.
     */
    private function parseExcelFile($file): array
    {
        $rows = $this->readSpreadsheetRows($file);

        if (empty($rows)) return [];

        $header = array_shift($rows);
        $header = array_map(fn($h) => strtoupper(trim((string) $h)), $header);

        // Build header index map: canonicalKey => column position
        $map = $this->excelHeaderMap();
        $idx = [];
        foreach ($map as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                $pos = array_search($alias, $header);
                if ($pos !== false) {
                    $idx[$canonical] = $pos;
                    break;
                }
            }
        }

        // K36: kolom "RAK <KODE>" / "STOK AWAL <KODE>" per gudang aktif (kode gudang tak peka huruf besar/kecil)
        $whCols = ['rak' => [], 'stok' => []];
        $whKnown = $this->importWarehouses();
        foreach ($header as $pos => $h) {
            if (preg_match('/^RAK (.+)$/u', $h, $m) && isset($whKnown[trim($m[1])])) {
                $whCols['rak'][trim($m[1])] = $pos;
            } elseif (preg_match('/^STOK AWAL (.+)$/u', $h, $m) && isset($whKnown[trim($m[1])])) {
                $whCols['stok'][trim($m[1])] = $pos;
            }
        }

        $parsed = [];
        $rowNumber = 2; // sheet row 1 = header → data starts at row 2
        foreach ($rows as $row) {
            if (is_array($row) && count(array_filter($row, fn($v) => trim((string) $v) !== '')) === 0) {
                $rowNumber++;
                continue;
            }

            $tipeItem = strtolower(trim((string) $this->val($row, $idx, 'tipe_item')));
            $tipeItemBlank = $tipeItem === ''; // K215: produk lama mempertahankan tipenya
            // K51: iPOS SRV = jasa; INV/BARANG/PRODUK/kosong/lainnya = barang
            // K98a: "Non Inventaris" / "Non-Inventaris" / non_inventory = barang tanpa stok
            $tipeItem = in_array($tipeItem, ['srv', 'jasa', 'service'], true) ? 'service'
                : (in_array(preg_replace('/[\s_-]+/', '', $tipeItem), ['noninventaris', 'noninventory'], true) ? 'non_inventory' : 'product');

            $sistemHpp = strtolower(trim((string) $this->val($row, $idx, 'sistem_hpp')));
            if ($sistemHpp === '') {
                $sistemHpp = 'lifo';
            }

            $hargaJualRaw = $this->val($row, $idx, 'harga_jual');
            $hargaJualParsed = $this->parseFloatLocalized($hargaJualRaw);

            $rakWh = [];
            foreach ($whCols['rak'] as $code => $pos) {
                $v = trim((string) ($row[$pos] ?? ''));
                if ($v !== '') $rakWh[$code] = $v;
            }
            // K209: ketikan "false" di Excel jadi boolean FALSE, yang lewat val() terbaca kosong
            $pantau = $row[$idx['pantau_stok'] ?? -1] ?? '';
            $pantau = is_bool($pantau) ? ($pantau ? 'true' : 'false') : trim((string) $pantau);
            $stokAwal = [];
            $stokAwalRaw = [];
            foreach ($whCols['stok'] as $code => $pos) {
                $v = trim((string) ($row[$pos] ?? ''));
                if ($v !== '' && $v !== '-') {
                    $stokAwalRaw[$code] = $v;
                    $stokAwal[$code] = $this->parseFloatLocalized($v);
                }
            }

            $parsed[] = [
                'rak_wh'            => $rakWh,
                'stok_awal'         => $stokAwal,
                'stok_awal_raw'     => $stokAwalRaw,
                'row_number'        => $rowNumber,
                'kode_otomatis'     => false,
                'kode_item'         => trim((string) $this->val($row, $idx, 'kode_item')),
                'nama_item'         => trim((string) $this->val($row, $idx, 'nama_item')),
                'jenis'             => trim((string) $this->val($row, $idx, 'jenis')),
                'merk'              => trim((string) $this->val($row, $idx, 'merk')),
                'tipe_item'         => $tipeItem,
                'tipe_item_blank'   => $tipeItemBlank,
                'spesifikasi'       => trim((string) $this->val($row, $idx, 'spesifikasi')),
                'sistem_hpp'        => $sistemHpp,
                'stok_minimum'      => $this->parseIntLocalized($this->val($row, $idx, 'stok_minimum')),
                'stok_minimum_raw'  => $this->val($row, $idx, 'stok_minimum'),
                'is_sellable'       => $this->val($row, $idx, 'status_jual') === '' ? null : $this->parseSellable($this->val($row, $idx, 'status_jual')),
                'pantau_stok'       => $this->parsePantauStok($pantau),
                'pantau_stok_raw'   => $pantau,
                'persamaan'         => trim((string) $this->val($row, $idx, 'persamaan')),
                'kata_kunci'        => trim((string) $this->val($row, $idx, 'kata_kunci')),
                'link_url'          => $this->parseLinkUrl($this->val($row, $idx, 'link')),
                'judul_item'        => trim((string) $this->val($row, $idx, 'judul_item')),
                'barcode'           => trim((string) $this->val($row, $idx, 'barcode')),
                'barcodes'          => $this->parseBarcodes($this->val($row, $idx, 'barcode')),
                'kemasan'           => trim((string) $this->val($row, $idx, 'kemasan')),
                'rak'               => trim((string) $this->val($row, $idx, 'rak')),
                // Harga — null = sel kosong (produk baru: 0 / ikut tier sebelumnya; produk lama: tidak diubah)
                'harga_modal'       => $this->parseFloatLocalized($this->val($row, $idx, 'harga_modal')),
                'harga_het'         => $this->parseFloatLocalized($this->val($row, $idx, 'harga_het')),
                'harga_jual'        => $hargaJualParsed,
                'harga_langganan'   => $this->parseFloatLocalized($this->val($row, $idx, 'harga_langganan')),
                'harga_dealer'      => $this->parseFloatLocalized($this->val($row, $idx, 'harga_dealer')),
                'harga_bengkel'     => $this->parseFloatLocalized($this->val($row, $idx, 'harga_bengkel')),
                // Raw values — untuk membedakan kosong vs tidak terbaca saat validasi
                'harga_modal_raw'   => $this->val($row, $idx, 'harga_modal'),
                'harga_het_raw'     => $this->val($row, $idx, 'harga_het'),
                'harga_jual_raw'    => $hargaJualRaw,
                'harga_langganan_raw' => $this->val($row, $idx, 'harga_langganan'),
                'harga_dealer_raw'    => $this->val($row, $idx, 'harga_dealer'),
                'harga_bengkel_raw'   => $this->val($row, $idx, 'harga_bengkel'),
            ];

            $rowNumber++;
        }

        // KODE ITEM kosong => kode dibuatkan otomatis. Baris berurutan yang kodenya kosong dan
        // nama_item-nya sama (atau kosong) dihitung varian tambahan dari produk di atasnya.
        $autoSku = null;
        $autoName = null;
        foreach ($parsed as &$p) {
            if ($p['kode_item'] !== '') {
                $autoSku = null;
                continue;
            }
            if ($autoSku === null || ($p['nama_item'] !== '' && $p['nama_item'] !== $autoName)) {
                if ($p['nama_item'] === '') {
                    continue; // tanpa nama tak ada dasar membuat produk -> tetap fatal di analyzeMasterRows
                }
                $autoSku = \App\Models\Product::generateSku();
                $autoName = $p['nama_item'];
            }
            $p['kode_item'] = $autoSku;
            $p['kode_otomatis'] = true;
        }
        unset($p);

        return $parsed;
    }

    /** K117b: stok awal per kode gudang = jumlah semua baris grup produk (nilai kosong/<=0 diabaikan). */
    private function sumStokAwal(array $itemRows): array
    {
        $sum = [];
        foreach ($itemRows as $r) {
            foreach (($r['stok_awal'] ?? []) as $code => $q) {
                if ($q !== null && $q > 0) {
                    $sum[$code] = ($sum[$code] ?? 0.0) + (float) $q;
                }
            }
        }
        return $sum;
    }

    /** K36: gudang aktif untuk impor, kunci = kode huruf besar. */
    private ?array $importWhCache = null;

    private function importWarehouses(): array
    {
        return $this->importWhCache ??= Warehouse::where('is_active', true)->orderBy('code')->get(['id', 'entity_id', 'code'])
            ->keyBy(fn($w) => strtoupper(trim($w->code)))->all();
    }

    /**
     * K36/K102c: template impor Data Master. Default .xlsx (Template + Petunjuk); ?format=csv = CSV `;` ber-BOM agar Excel
     * Indonesia membacanya benar. Header persis yang dikenali parseExcelFile + dua baris contoh (hapus sebelum impor).
     */
    public function importTemplate(Request $request)
    {
        $codes = array_keys($this->importWarehouses());
        $first = $codes[0] ?? null;
        $headers = \App\Services\SaldoAwalExport::headers($codes);
        $barang = ['SKU-CONTOH-001', 'Busi Contoh', 'Sparepart', 'NGK', 'Busi motor bebek', 'Barang', 'lifo', 5, 'Ya', 'Dijual', 'busi; spark plug', 'busi', 'Busi Contoh',
            '8991234567890;8991234567891', 'Pcs', ...array_map(fn($c) => "{$c}-A1", $codes),
            15000, 25000, 25000, 22000, 21000, 20000, ...array_map(fn($c) => $c === $first ? 10 : '', $codes), 'https://contoh.com/busi'];
        $nonInv = ['', 'Ongkos Kirim Contoh', 'Sparepart', '', '', 'Non Inventaris', 'lifo', '', '', 'Dijual', '', '', '',
            '', '', ...array_map(fn() => '', $codes), '', '', 10000, '', '', '', ...array_map(fn() => '', $codes), ''];
        $rows = [$headers, $barang, $nonInv];

        if (strtolower((string) $request->query('format')) === 'csv') {
            $csv = \App\Support\CsvExcel::BOM . implode('', array_map(fn($r) => \App\Support\CsvExcel::line($r), $rows));
            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="template_master_produk.csv"',
            ]);
        }

        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Template');
        $sheet->fromArray($rows);
        // Barcode berupa teks agar angka panjang / nol di depan tidak rusak saat diedit.
        $bc = array_search('BARCODE', $headers) + 1;
        $sheet->getStyle([$bc, 2, $bc, 200])->getNumberFormat()->setFormatCode('@');
        $sheet->setCellValueExplicit([$bc, 2], $barang[$bc - 1], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->getStyle([1, 1, count($headers), 1])->getFont()->setBold(true);
        foreach (range(1, count($headers)) as $c) $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        // K216: warna + catatan per judul kolom (teks judul tidak boleh berubah, dipakai importir)
        $solid = \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID;
        foreach ($headers as $i => $h) {
            [$group, $baru, $lama] = $this->templateColumnRule($h);
            $sheet->getStyle([$i + 1, 1])->getFill()->setFillType($solid)->getStartColor()->setRGB(self::TEMPLATE_GROUPS[$group][0]);
            $sheet->getComment([$i + 1, 1])->setWidth('260pt')->setHeight('90pt')->getText()
                ->createText("Produk baru: {$baru}\nUbah produk lama: {$lama}");
        }

        $help = $book->createSheet()->setTitle('Petunjuk');
        $help->fromArray([
            ['Petunjuk Import Data Master'],
            ['1. Isi sheet "Template". Dua baris contoh di bawah judul kolom WAJIB dihapus sebelum mengunggah.'],
            ['2. Jangan ubah judul kolom baris pertama. Kolom RAK <KODE> dan STOK AWAL <KODE> ada satu per gudang aktif.'],
            ['3. Produk BARU wajib NAMA ITEM dan JENIS (kategori). KODE ITEM boleh kosong (dibuatkan otomatis). Harga jual boleh 0.'],
            ['4. Produk LAMA (KODE ITEM sudah ada): cukup isi KODE ITEM dan kolom yang mau diubah. Sel kosong atau kolom yang dihapus = tidak diubah; angka 0 tetap ditulis 0. Untuk mengosongkan nilai, pakai form produk.'],
            ['5. TIPE ITEM: Barang, Jasa, atau Non Inventaris (tanpa stok); produk baru kosong = Barang. SISTEM HPP isi lifo.'],
            ['6. BARCODE lebih dari satu dipisah titik koma (;). PERSAMAAN (alias) dipisah koma atau titik koma.'],
            ['7. STATUS JUAL: Dijual atau Tidak Dijual; produk baru kosong = Dijual.'],
            ['8. Simpan sebagai .xlsx atau .csv lalu unggah di halaman Master Data > Import.'],
            ['9. LINK (opsional): tautan http/https per produk (muncul di sebelah Kartu Stok). Kosong = link lama tidak diubah.'],
            ['10. PANTAU STOK: Ya atau Tidak (pantau stok minimum). Kosong = produk lama tidak diubah, produk baru Ya.'],
            ['11. Hanya mengubah informasi produk: kosongkan semua STOK AWAL, maka stok, riwayat stok, dan jurnal tidak berubah. STOK AWAL yang diisi pada produk lama dilewati untuk gudang yang sudah pernah punya stok produk itu, tetapi MENAMBAH stok di gudang lain. STOK AWAL yang diisi tanpa HARGA MODAL masuk dengan nilai Rp 0.'],
            ['12. BARCODE yang diisi DITAMBAHKAN, barcode lama tetap ada. Menghapus atau mengganti barcode dilakukan lewat form produk.'],
            ['13. HARGA MODAL mengubah harga modal (acuan) produk; modal stok yang sudah diterima tidak berubah. Hanya admin utama yang bisa mengisinya lewat impor.'],
            ['14. Baris tanpa JUDUL ITEM dan KEMASAN mengubah varian utama. JUDUL ITEM atau KEMASAN yang belum ada membuat varian baru.'],
        ]);
        $help->getColumnDimension('A')->setWidth(110);
        $help->getStyle('A1')->getFont()->setBold(true);
        $help->getStyle('A2:A' . $help->getHighestRow())->getAlignment()->setWrapText(true);

        // K216: keterangan warna + tabel semua kolom, dari daftar judul yang sama dengan sheet Template
        $r = $help->getHighestRow() + 2;
        foreach (self::TEMPLATE_GROUPS as [$rgb, $label]) {
            $help->setCellValue("A{$r}", $label);
            $help->getStyle("A{$r}")->getFill()->setFillType($solid)->getStartColor()->setRGB($rgb);
            $r++;
        }
        $r++;
        $help->fromArray(['Kolom', 'Produk baru', 'Ubah produk lama'], null, "A{$r}");
        $help->getStyle("A{$r}:C{$r}")->getFont()->setBold(true);
        foreach ($headers as $h) {
            [$group, $baru, $lama] = $this->templateColumnRule($h);
            $help->fromArray([$h, $baru, $lama], null, 'A' . ++$r);
            $help->getStyle("A{$r}")->getFill()->setFillType($solid)->getStartColor()->setRGB(self::TEMPLATE_GROUPS[$group][0]);
            $help->getStyle("B{$r}:C{$r}")->getAlignment()->setWrapText(true);
        }
        $help->getColumnDimension('B')->setWidth(45);
        $help->getColumnDimension('C')->setWidth(55);
        $book->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'master_tpl_');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        return response()->download($path, 'template_master_produk.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** K216: kelompok kolom saat mengubah produk lama: warna judul => arti. */
    private const TEMPLATE_GROUPS = [
        'wajib'    => ['F4B183', 'Oranye: WAJIB diisi untuk mengubah produk lama'],
        'boleh'    => ['C6E0B4', 'Hijau: boleh kosong (kosong = tidak diubah)'],
        'kosongkan' => ['BFBFBF', 'Abu-abu: KOSONGKAN bila stok tidak boleh bertambah'],
    ];

    /** K216: [kelompok, aturan produk baru, aturan ubah produk lama] per judul kolom template. */
    private function templateColumnRule(string $header): array
    {
        if (str_starts_with($header, 'STOK AWAL ')) {
            return ['kosongkan', 'Boleh kosong (tanpa stok awal)', 'Kosongkan (bila diisi bisa menambah stok)'];
        }
        if ($header === 'KODE ITEM') {
            return ['wajib', 'Boleh kosong (dibuatkan otomatis)', 'Wajib'];
        }
        $baru = [
            'NAMA ITEM' => 'Wajib', 'JENIS' => 'Wajib',
            'TIPE ITEM' => 'Boleh kosong (Barang)', 'SISTEM HPP' => 'Boleh kosong (lifo)',
            'STOK MINIMUM' => 'Boleh kosong (0)', 'PANTAU STOK' => 'Boleh kosong (Ya)', 'STATUS JUAL' => 'Boleh kosong (Dijual)',
            'JUDUL ITEM' => 'Boleh kosong (sama dengan NAMA ITEM)', 'HARGA MODAL' => 'Boleh kosong (0; hanya admin utama)',
            'HARGA JUAL' => 'Boleh kosong (0)', 'HARGA BENGKEL' => 'Boleh kosong (ikut HARGA JUAL)',
            'HARGA LANGGANAN' => 'Boleh kosong (ikut HARGA BENGKEL)', 'HARGA DEALER' => 'Boleh kosong (ikut HARGA LANGGANAN)',
        ][$header] ?? 'Boleh kosong';

        return ['boleh', $baru, 'Boleh kosong (tidak diubah)'];
    }

    /** K136: "Ekspor untuk Saldo Awal" — template master berisi stok akhir per gudang + modal rata-rata, siap diimpor setelah Reset Data. */
    public function exportSaldoAwal()
    {
        abort_unless(Product::hppVisibleTo(auth()->user()), 403); // K214: isi file = harga modal
        @set_time_limit(0);
        $path = (new \App\Services\SaldoAwalExport())->build(array_map(fn($w) => $w->id, $this->importWarehouses()));
        return response()->download($path, 'saldo-awal-' . now()->format('Ymd-Hi') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** K36: rak per gudang untuk impor; kode baru dibuat di gudang itu, kode milik gudang lain ditolak. */
    private function resolveImportRack(string $code, $wh): int
    {
        $rack = \App\Models\RackLocation::where('code', $code)->first();
        if (!$rack) {
            return \App\Models\RackLocation::create(['code' => $code, 'entity_id' => $wh->entity_id, 'warehouse_id' => $wh->id])->id;
        }
        if ($rack->warehouse_id && (int) $rack->warehouse_id !== (int) $wh->id) {
            throw new \DomainException("Rak '{$code}' sudah dipakai gudang lain ({$wh->code} tidak boleh memakainya).");
        }
        if (!$rack->warehouse_id) {
            $rack->update(['warehouse_id' => $wh->id, 'entity_id' => $rack->entity_id ?? $wh->entity_id]);
        }
        return $rack->id;
    }

    /** Canonical header aliases matching Indonesian Excel column names (#25). */
    private function excelHeaderMap(): array
    {
        // Sheet MASTER_BARU — product level + variant level.
        // Header case-insensitive: file di-uppercases sebelum matching.
        return [
            'kode_item'       => ['KODE ITEM', 'SKU', 'KODE'],
            'nama_item'       => ['NAMA ITEM', 'NAMA', 'NAMA PRODUK'],
            'jenis'           => ['JENIS', 'JENIS ITEM', 'KATEGORI', 'CATEGORY'],
            'merk'            => ['MERK', 'BRAND'],
            'spesifikasi'     => ['SPESIFIKASI', 'KETERANGAN'],
            'tipe_item'       => ['TIPE ITEM', 'TIPE', 'TYPE'],
            'sistem_hpp'      => ['SISTEM HPP', 'METODE HPP', 'HPP METHOD'],
            'stok_minimum'    => ['STOK MINIMUM', 'STOK MIN', 'MIN STOCK'],
            'pantau_stok'     => ['PANTAU STOK', 'PANTAU STOK MINIMUM', 'PANTAU STOCK', 'PANTAU'],
            'status_jual'     => ['STATUS JUAL', 'STATUS_JUAL', 'STATUS'],
            'persamaan'       => ['PERSAMAAN', 'ALIAS', 'ALIAS PRODUK'],
            'kata_kunci'      => ['KATA KUNCI', 'KATA_KUNCI', 'KEYWORD'],
            'link'            => ['LINK', 'LINK PRODUK', 'URL'],
            'judul_item'      => ['JUDUL ITEM', 'JUDUL', 'TITLE'],
            'barcode'         => ['BARCODE'],
            'kemasan'         => ['KEMASAN', 'PACKAGING', 'PACK'],
            'rak'             => ['RAK', 'LOKASI RAK', 'RACK', 'KODE RAK'],
            'harga_modal'     => ['HARGA MODAL', 'HARGA MODAL (ACUAN HPP)', 'HARGA MODAL (T1)', 'MODAL'],
            'harga_het'       => ['HARGA HET', 'HARGA HET (T1)', 'HARGA HET (T2)', 'HET'],
            'harga_jual'      => ['HARGA JUAL', 'HARGA JUAL (T2)', 'HARGA JUAL (T3)', 'JUAL'],
            'harga_langganan' => ['HARGA LANGGANAN', 'HARGA LANGGANAN (T3)', 'HARGA LANGGANAN (T4)', 'LANGGANAN'],
            'harga_dealer'    => ['HARGA DEALER', 'HARGA DEALER (T4)', 'DEALER'],
            'harga_bengkel'   => ['HARGA BENGKEL', 'HARGA BENGKEL (T2)', 'HARGA SESAMA BENGKEL', 'BENGKEL'],
        ];
    }

    /** K137: link produk dari Excel; hanya http(s) yang diterima, selain itu diabaikan. */
    private function parseLinkUrl(string $v): ?string
    {
        $v = trim($v);

        return $v !== '' && mb_strlen($v) <= 1000 && preg_match('#^https?://\S+$#i', $v) ? $v : null;
    }

    /** Get cell value at row by canonical key. */
    private function val(array $row, array $idx, string $canonical): string
    {
        if (isset($idx[$canonical]) && isset($row[$idx[$canonical]])) {
            return trim((string) $row[$idx[$canonical]]);
        }
        return '';
    }

    /**
     * K32: group rows by kode_item and resolve the auto-code groups (kode_otomatis) to existing
     * products: barcode first, then exact name (case/space-insensitive), else new. Matched groups
     * take the existing product's sku so apply follows the normal update path. Batched lookups only.
     * Returns ['groups' => sku => rows, 'map' => origSku => ['sku','cocok'], 'masalah' => non-fatal problems].
     */
    private function resolveAutoCodeGroups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $r) {
            if ($r['kode_item'] !== '') {
                $groups[$r['kode_item']][] = $r;
            }
        }
        $norm = fn(string $n) => mb_strtolower(VariantMatch::clean($n));

        $auto = array_filter($groups, fn($g) => !empty($g[0]['kode_otomatis']));
        if (!$auto) {
            return ['groups' => $groups, 'map' => [], 'masalah' => []];
        }

        $bcs = [];
        foreach ($auto as $g) {
            foreach ($g as $r) {
                foreach (($r['barcodes'] ?? []) as $bc) {
                    $bcs[$bc] = true;
                }
            }
        }
        $bcOwner = []; // barcode => existing product sku
        foreach (array_chunk(array_keys($bcs), 1000) as $chunk) {
            $bcOwner += \App\Models\ProductBarcode::whereIn('barcode', $chunk)
                ->join('products', 'products.id', '=', 'product_barcodes.product_id')
                ->whereNull('products.deleted_at')
                ->pluck('products.sku', 'product_barcodes.barcode')->all();
        }
        $nameSkus = []; // normalised name => [existing skus]
        foreach (\App\Models\Product::pluck('name', 'sku') as $sku => $name) {
            $nameSkus[$norm((string) $name)][] = (string) $sku;
        }

        $map = [];
        $masalah = [];
        $newByBc = [];
        $newByName = [];
        $final = [];
        foreach ($groups as $sku => $g) {
            if (empty($g[0]['kode_otomatis'])) {
                $final[$sku] = array_merge($final[$sku] ?? [], $g);
                continue;
            }
            $target = null;
            $cocok = 'baru';
            // K117: barcode baris ini milik >1 produk yang sudah ada -> jangan menebak
            $owners = [];
            foreach ($g as $r) {
                foreach (($r['barcodes'] ?? []) as $bc) {
                    if (isset($bcOwner[$bc])) $owners[(string) $bcOwner[$bc]] = true;
                }
            }
            if (count($owners) > 1) {
                $map[$sku] = ['sku' => $sku, 'cocok' => 'dilewati'];
                $masalah[] = [
                    'baris' => $g[0]['row_number'], 'kolom' => 'barcode', 'fatal' => false,
                    'pesan' => 'Barcode baris ini milik ' . count($owners) . ' produk berbeda (' . implode(', ', array_slice(array_keys($owners), 0, 3)) . '), isi KODE ITEM. Baris dilewati.',
                ];
                continue;
            }
            foreach ($g as $r) {
                foreach (($r['barcodes'] ?? []) as $bc) {
                    $t = $bcOwner[$bc] ?? $newByBc[$bc] ?? null;
                    if ($t !== null) { $target = (string) $t; $cocok = 'barcode'; break 2; }
                }
            }
            $nm = $norm((string) $g[0]['nama_item']);
            if ($target === null && $nm !== '') {
                $cands = $nameSkus[$nm] ?? [];
                if (count($cands) > 1) {
                    $map[$sku] = ['sku' => $sku, 'cocok' => 'dilewati'];
                    $masalah[] = [
                        'baris' => $g[0]['row_number'], 'kolom' => 'nama_item', 'fatal' => false,
                        'pesan' => 'Nama cocok dengan ' . count($cands) . ' produk, isi KODE ITEM. Baris dilewati.',
                    ];
                    continue;
                }
                if ($cands) { $target = $cands[0]; $cocok = 'nama'; }
                elseif (isset($newByName[$nm])) { $target = $newByName[$nm]; $cocok = 'nama'; }
            }
            $target ??= $sku;
            $map[$sku] = ['sku' => $target, 'cocok' => $cocok];
            $final[$target] = array_merge($final[$target] ?? [], $g);
            foreach ($g as $r) {
                foreach (($r['barcodes'] ?? []) as $bc) {
                    $newByBc[$bc] ??= $target;
                }
            }
            if ($nm !== '') {
                $newByName[$nm] ??= $target;
            }
        }

        return ['groups' => $final, 'map' => $map, 'masalah' => $masalah];
    }

    /** HARGA JUAL terisi tapi tidak terbaca: varian di baris itu dilewati. */
    private function unreadableSellPrice(array $row): bool
    {
        return $row['harga_jual'] === null && trim((string) ($row['harga_jual_raw'] ?? '')) !== '';
    }

    /**
     * K218: nomor baris yang akan membuat varian (product_details) baru, dengan pencocokan yang sama seperti impor.
     * @param array<string,array{0:int,1:string}> $stored sku huruf kecil => [id, nama] produk lama
     * @return array<int,true>
     */
    private function newVariantRows(array $groups, array $stored): array
    {
        $details = \App\Models\ProductDetail::whereIn('product_id', array_column($stored, 0))
            ->get(['id', 'product_id', 'is_default', 'title', 'kemasan'])->groupBy('product_id'); // satu query untuk semua

        $created = [];
        foreach ($groups as $sku => $itemRows) {
            $first = $itemRows[0];
            [$id, $oldName] = $stored[mb_strtolower((string) $sku)] ?? [null, null];
            if ($id === null && ($first['nama_item'] === '' || $first['jenis'] === '')) continue; // grup ini ditolak
            $name = $first['nama_item'] ?: ($oldName ?? (string) $sku);
            $match = new VariantMatch($id === null ? [] : ($details[$id] ?? []), $id === null, $itemRows, $id === null ? [$name] : [$oldName, $name]);
            foreach ($match->rows as $r) {
                if ($this->unreadableSellPrice($r) || $match->unnamed($r) || $match->find($r)) continue;
                $match->add($r, new \App\Models\ProductDetail());
                $created[$r['row_number']] = true;
            }
        }

        return $created;
    }

    /**
     * Group, validate and enrich parsed MASTER_BARU rows before preview or import.
     * Returns problems (with `fatal` flag), aggregate stats, per-row flags and
     * product-level grouping. Shared by previewExcel() and importExcel() so the
     * rules are enforced consistently in both.
     */
    private function analyzeMasterRows(array $rows): array
    {
        // K32: KODE ITEM kosong -> cocokkan dulu dengan produk yang sudah ada (barcode, lalu nama persis)
        $resolved = $this->resolveAutoCodeGroups($rows);
        $groups   = $resolved['groups'];
        $matchMap = $resolved['map'];
        $masalah  = $resolved['masalah'];
        $skus     = array_keys($groups);
        // D13: collect all barcodes from the parsed barcodes array (semicolon-separated)
        $barcodeList = [];
        foreach ($rows as $r) {
            foreach (($r['barcodes'] ?? []) as $bc) {
                $barcodeList[] = $bc;
            }
        }
        $barcodes = array_values(array_filter(array_unique($barcodeList)));
        $jenis    = array_values(array_filter(array_unique(array_map(fn($r) => $r['jenis'], $rows))));
        $merks    = array_values(array_filter(array_unique(array_map(fn($r) => $r['merk'] ?? '', $rows))));
        $raks     = array_values(array_filter(array_unique(array_map(fn($r) => $r['rak'] ?? '', $rows))));

        // K215: kunci huruf kecil (MySQL tak peka huruf); kode angka jadi int sebagai kunci array, kirim sebagai teks
        $existing = [];
        $stored = []; // sku => [id, nama] produk lama
        foreach (\App\Models\Product::whereIn('sku', array_map('strval', $skus))->get(['id', 'sku', 'name', 'product_type']) as $p) {
            $existing[mb_strtolower((string) $p->sku)] = $p->product_type ?: 'product';
            $stored[mb_strtolower((string) $p->sku)] = [$p->id, (string) $p->name];
        }
        $storedType         = fn ($sku) => $existing[mb_strtolower((string) $sku)] ?? null;
        $existingBarcodes   = \App\Models\ProductBarcode::whereIn('barcode', $barcodes)
            ->join('products', 'products.id', '=', 'product_barcodes.product_id')
            ->pluck('products.sku', 'product_barcodes.barcode')->all();
        // K34: MySQL mencocokkan tanpa beda huruf/spasi akhir (sama seperti firstOrCreate saat apply),
        // jadi kunci pembanding dinormalisasi agar pratinjau tidak menghitung "baru" yang tidak dibuat.
        $norm               = fn ($v) => mb_strtolower(trim((string) $v));
        $existingBarcodes   = array_combine(array_map($norm, array_keys($existingBarcodes)), array_values($existingBarcodes)) ?: [];
        $existingJenis      = array_map($norm, \App\Models\Category::whereIn('name', $jenis)->pluck('name')->all());
        $existingMerk       = array_map($norm, \App\Models\Brand::whereIn('name', $merks)->pluck('name')->all());
        $existingRaks       = $raks ? \App\Models\RackLocation::whereIn('code', $raks)->pluck('id', 'code')->all() : [];

        $produkBaru    = 0;
        $produkDiperb  = 0;
        $barisVarianBaru = $this->newVariantRows($groups, $stored); // K218: sama dengan yang dibuat saat impor
        $newCategories = [];
        $newBrands     = [];

        // Product-level validation (uses the first row of each kode_item)
        foreach ($groups as $sku => $itemRows) {
            $first = $itemRows[0];
            $type = $storedType($sku);

            if ($type !== null) {
                $produkDiperb++;
                if ($first['tipe_item_blank']) {
                    $groups[$sku][0]['tipe_item'] = $type;
                }
            } else {
                $produkBaru++;
            }

            // sistem_hpp: sejak K95b stok selalu dipotong LIFO; kolom tetap diterima (fifo/average/lifo) tapi disimpan 'lifo'.
            if (!in_array(strtolower($first['sistem_hpp']), ['fifo', 'average', 'lifo'], true)) {
                $masalah[] = [
                    'baris'  => $first['row_number'],
                    'kolom'  => 'sistem_hpp',
                    'pesan'  => 'Sistem HPP tidak dikenal. Isi lifo (fifo/average lama tetap diterima).',
                    'fatal'  => true,
                ];
            }

            // K117b: baris tanpa KODE ITEM berbeda nama tapi berujung ke produk yang sama (barcode sama)
            $namaPertama = [];
            foreach ($itemRows as $ir) {
                $nk = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $ir['nama_item'])));
                if (!empty($ir['kode_otomatis']) && $nk !== '' && !isset($namaPertama[$nk])) {
                    $namaPertama[$nk] = $ir;
                }
            }
            $namaPertama = array_values($namaPertama);
            foreach (array_slice($namaPertama, 1) as $ir) {
                $masalah[] = [
                    'baris' => $ir['row_number'], 'kolom' => 'nama_item', 'fatal' => false,
                    'pesan' => "Baris {$namaPertama[0]['row_number']} ({$namaPertama[0]['nama_item']}) dan baris {$ir['row_number']} ({$ir['nama_item']}) memakai barcode yang sama, digabung ke satu produk; stok dijumlah. Ubah barcode atau isi KODE ITEM bila seharusnya produk berbeda.",
                ];
            }

            if ($type === null && $first['nama_item'] === '') {
                $masalah[] = ['baris' => $first['row_number'], 'kolom' => 'nama_item', 'pesan' => "KODE ITEM '{$sku}' tidak ditemukan; nama_item wajib diisi untuk produk baru.", 'fatal' => true];
            }

            if ($type === null && $first['jenis'] === '') {
                $masalah[] = ['baris' => $first['row_number'], 'kolom' => 'jenis', 'pesan' => 'jenis (kategori) wajib diisi.', 'fatal' => true];
            }

            // kategori / brand baru — hanya ditandai, akan dibuat saat apply
            if ($first['jenis'] !== '' && !in_array($norm($first['jenis']), $existingJenis) && !in_array($norm($first['jenis']), array_map($norm, $newCategories))) {
                $newCategories[] = $first['jenis'];
            }
            if ($first['merk'] !== '' && !in_array($norm($first['merk']), $existingMerk) && !in_array($norm($first['merk']), array_map($norm, $newBrands))) {
                $newBrands[] = $first['merk'];
            }

            // K209: PANTAU STOK tidak dikenali -> peringatan saja, nilai produk tidak diubah
            $pantauRaw = (string) ($first['pantau_stok_raw'] ?? '');
            if ($pantauRaw !== '' && $first['pantau_stok'] === null) {
                $masalah[] = [
                    'baris' => $first['row_number'],
                    'kolom' => 'pantau_stok',
                    'pesan' => "PANTAU STOK baris {$first['row_number']}: '{$pantauRaw}' tidak dikenali (isi Ya atau Tidak); Pantau Stok produk ini tidak diubah.",
                    'fatal' => false,
                ];
            }

            // RAK (product-level): jika diisi harus ditemukan (non-fatal jika tidak, RAK diabaikan)
            $rak = trim((string) ($first['rak'] ?? ''));
            if ($rak !== '' && !isset($existingRaks[$rak])) {
                $masalah[] = [
                    'baris' => $first['row_number'],
                    'kolom' => 'rak',
                    'pesan' => "RAK '{$rak}' tidak ditemukan; kolom RAK diabaikan untuk produk ini.",
                    'fatal' => false,
                ];
            }

            // PERSAMAAN: dipecah per koma/titik koma/baris baru; token >255 ditolak (fatal per token)
            $aliasParsed = $this->parseAliases($first['persamaan'] ?? '');
            foreach (($aliasParsed['too_long'] ?? []) as $badAlias) {
                $preview = mb_substr($badAlias, 0, 40);
                $masalah[] = [
                    'baris' => $first['row_number'],
                    'kolom' => 'persamaan',
                    'pesan' => "Alias '{$preview}' melebihi 255 karakter dan tidak dapat disimpan.",
                    'fatal' => true,
                ];
            }
        }

        // Variant-level validation (barcode, harga_jual) per row
        // D13: barcodes array can hold multiple barcodes from semicolon split
        $rowsOut = [];
        $rowSkuMap = [];
        foreach ($rows as $r) {
            $origSku = $r['kode_item'];
            $sku = $matchMap[$origSku]['sku'] ?? $origSku;
            $cocok = $origSku === '' ? 'baru' : ($matchMap[$origSku]['cocok'] ?? 'kode');
            $rowSkuMap[$r['row_number']] = $sku;
            $rowBarcodes = $r['barcodes'] ?? [];
            $isProductNew = ($sku !== '' && $cocok !== 'dilewati' && $storedType($sku) === null);
            if ($r['tipe_item_blank'] && $storedType($sku) !== null) {
                $r['tipe_item'] = $storedType($sku);
            }
            if ($cocok === 'kode') {
                $cocok = $isProductNew ? 'baru' : 'kode';
            }

            if ($sku === '') {
                $masalah[] = ['baris' => $r['row_number'], 'kolom' => 'kode_item', 'pesan' => 'kode_item dan nama_item sama-sama kosong; isi salah satunya (kode_item kosong akan dibuat otomatis).', 'fatal' => true];
            }

            // Barcode tidak wajib (poin 3). Jika ada, cek clash & duplikat.
            if (!empty($rowBarcodes)) {
                // D14: barcode clash is NON-fatal — import proceeds, the row's
                // product is still created; the clash is collected (not thrown)
                // so the user can decide per-barcode later.
                foreach ($rowBarcodes as $bc) {
                    $owningSku = $existingBarcodes[$norm($bc)] ?? null;
                    if ($owningSku !== null && mb_strtolower((string) $owningSku) !== mb_strtolower((string) $sku)) {
                        $masalah[] = [
                            'baris'  => $r['row_number'],
                            'kolom'  => 'barcode',
                            'pesan'  => "Barcode {$bc} sudah dipakai oleh produk lain ({$owningSku}).",
                            'fatal'  => false,
                        ];
                    }
                }
            }

            // harga_jual boleh 0 (poin 2); fatal hanya jika terisi tapi tidak terbaca
            $jualRaw = trim((string) ($r['harga_jual_raw'] ?? ''));
            if ($jualRaw !== '' && $r['harga_jual'] === null) {
                $masalah[] = [
                    'baris'  => $r['row_number'],
                    'kolom'  => 'harga_jual',
                    'pesan'  => "harga_jual baris {$r['row_number']}: '{$jualRaw}' tidak terbaca sebagai angka.",
                    'fatal'  => true,
                ];
            } elseif ($r['harga_jual'] !== null && $r['harga_jual'] < 0) {
                $masalah[] = [
                    'baris'  => $r['row_number'],
                    'kolom'  => 'harga_jual',
                    'pesan'  => "harga_jual baris {$r['row_number']} tidak boleh negatif.",
                    'fatal'  => true,
                ];
            }

            // harga_modal opsional, tapi kalau diisi harus terbaca (null = tidak terbaca → fatal)
            $modalRaw = trim((string) ($r['harga_modal_raw'] ?? ''));
            if ($modalRaw !== '' && $r['harga_modal'] === null) {
                $masalah[] = [
                    'baris'  => $r['row_number'],
                    'kolom'  => 'harga_modal',
                    'pesan'  => "harga_modal baris {$r['row_number']}: '{$modalRaw}' tidak terbaca sebagai angka.",
                    'fatal'  => true,
                ];
            }

            // harga_bengkel opsional: tidak terbaca → fatal (jangan diam-diam jatuh ke HARGA JUAL)
            $bengkelRaw = trim((string) ($r['harga_bengkel_raw'] ?? ''));
            if ($bengkelRaw !== '' && $r['harga_bengkel'] === null) {
                $masalah[] = [
                    'baris'  => $r['row_number'],
                    'kolom'  => 'harga_bengkel',
                    'pesan'  => "harga_bengkel baris {$r['row_number']}: '{$bengkelRaw}' tidak terbaca sebagai angka.",
                    'fatal'  => true,
                ];
            }

            // harga_het opsional: tidak terbaca → fatal
            $hetRaw = trim((string) ($r['harga_het_raw'] ?? ''));
            if ($hetRaw !== '' && $r['harga_het'] === null) {
                $masalah[] = [
                    'baris'  => $r['row_number'],
                    'kolom'  => 'harga_het',
                    'pesan'  => "harga_het baris {$r['row_number']}: '{$hetRaw}' tidak terbaca sebagai angka.",
                    'fatal'  => true,
                ];
            }

            // harga_langganan opsional: tidak terbaca → fatal
            $langRaw = trim((string) ($r['harga_langganan_raw'] ?? ''));
            if ($langRaw !== '' && $r['harga_langganan'] === null) {
                $masalah[] = [
                    'baris'  => $r['row_number'],
                    'kolom'  => 'harga_langganan',
                    'pesan'  => "harga_langganan baris {$r['row_number']}: '{$langRaw}' tidak terbaca sebagai angka.",
                    'fatal'  => true,
                ];
            }

            // stok_minimum opsional: tidak terbaca → fatal
            $stokRaw = trim((string) ($r['stok_minimum_raw'] ?? ''));
            if ($stokRaw !== '' && $r['stok_minimum'] === null) {
                $masalah[] = [
                    'baris'  => $r['row_number'],
                    'kolom'  => 'stok_minimum',
                    'pesan'  => "stok_minimum baris {$r['row_number']}: '{$stokRaw}' tidak terbaca sebagai angka.",
                    'fatal'  => true,
                ];
            }

            // K36: STOK AWAL <KODE> opsional: tidak terbaca / negatif -> fatal
            foreach (($r['stok_awal_raw'] ?? []) as $whCode => $rawQty) {
                $q = $r['stok_awal'][$whCode] ?? null;
                if ($q === null || $q < 0) {
                    $masalah[] = [
                        'baris'  => $r['row_number'],
                        'kolom'  => "stok_awal_{$whCode}",
                        'pesan'  => "STOK AWAL {$whCode} baris {$r['row_number']}: '{$rawQty}' " . ($q === null ? 'tidak terbaca sebagai angka.' : 'tidak boleh negatif.'),
                        'fatal'  => true,
                    ];
                }
            }

            $rowsOut[] = array_merge($r, [
                'produk_baru'   => $isProductNew,
                'cocok'         => $cocok,
                'kode_final'    => $sku,
                'varian_baru'   => isset($barisVarianBaru[$r['row_number']]),
                'baru_kategori' => ($r['jenis'] !== '' && !in_array($r['jenis'], $existingJenis)),
                'baru_brand'    => ($r['merk'] !== '' && !in_array($r['merk'], $existingMerk)),
            ]);
            // Hapus raw fields dari output (hanya untuk validasi)
            foreach (['harga_modal_raw','harga_het_raw','harga_jual_raw','harga_langganan_raw','harga_dealer_raw','harga_bengkel_raw','stok_minimum_raw','pantau_stok_raw'] as $rawField) {
                unset($rowsOut[count($rowsOut) - 1][$rawField]);
            }
        }

        // Internal barcode duplicates (same barcode appearing in multiple rows of file)
        // D13: check each barcode from the barcodes array
        $seen = [];
        foreach ($rows as $r) {
            foreach (($r['barcodes'] ?? []) as $bc) {
                if (isset($seen[$bc])) {
                    // K32: baris yang berujung ke produk yang sama (kode otomatis) bukan duplikat
                    if (($rowSkuMap[$seen[$bc]] ?? null) === ($rowSkuMap[$r['row_number']] ?? '')) {
                        continue;
                    }
                    $masalah[] = [
                        'baris'  => $r['row_number'],
                        'kolom'  => 'barcode',
                        'pesan'  => "Barcode {$bc} kembar di dalam file (baris {$seen[$bc]}).",
                        'fatal'  => true,
                    ];
                } else {
                    $seen[$bc] = $r['row_number'];
                }
            }
        }

        // K36: hitung penugasan rak & stok awal (per produk, dari baris pertama; sama seperti saat impor)
        $whs = $this->importWarehouses();
        $rakDiatur = 0; $stokBaris = 0; $stokTanpaModal = 0; $stokSudahAda = 0; $stokQty = 0.0; $stokQtySudahAda = 0.0; $rakBaru = [];
        $stokWanted = [];
        $rakCodes = [];
        foreach ($groups as $sku => $itemRows) {
            $f = $itemRows[0];
            foreach (($f['rak_wh'] ?? []) as $c => $rc) { $rakCodes[$rc] = true; }
        }
        $rakKnown = $rakCodes ? \App\Models\RackLocation::whereIn('code', array_keys($rakCodes))->pluck('warehouse_id', 'code')->all() : [];
        foreach ($groups as $sku => $itemRows) {
            $f = $itemRows[0];
            foreach (($f['rak_wh'] ?? []) as $c => $rc) {
                $rakDiatur++;
                if (!array_key_exists($rc, $rakKnown)) $rakBaru[$c . '|' . $rc] = true;
                elseif ($rakKnown[$rc] && isset($whs[$c]) && (int) $rakKnown[$rc] !== (int) $whs[$c]->id) {
                    $masalah[] = ['baris' => $f['row_number'], 'kolom' => 'rak_' . $c,
                        'pesan' => "Rak '{$rc}' sudah dipakai gudang lain; baris ini akan gagal.", 'fatal' => false];
                }
            }
            $f = $groups[$sku][0];
            foreach ($this->sumStokAwal($itemRows) as $c => $q) { // K117b: jumlah semua baris grup
                if ($f['tipe_item'] !== 'product') break; // K51: jasa tanpa stok; K98a: Non-Inventaris juga
                if (isset($whs[$c])) {
                    $stokBaris++;
                    $stokWanted[mb_strtolower((string) $sku)][$whs[$c]->id] = (float) $q;
                    $stokQty += (float) $q;
                    if (($f['harga_modal'] ?? 0) <= 0) $stokTanpaModal++;
                }
            }
        }
        if ($stokWanted) {
            $have = \App\Models\StockBatch::join('products', 'products.id', '=', 'stock_batches.product_id')
                ->whereIn('products.sku', array_map('strval', array_keys($stokWanted)))->select('products.sku', 'stock_batches.warehouse_id')->distinct()->get();
            foreach ($have as $h) {
                $qty = $stokWanted[mb_strtolower((string) $h->sku)][(int) $h->warehouse_id] ?? null;
                if ($qty !== null) {
                    $stokSudahAda++;
                    $stokQtySudahAda += $qty;
                }
            }
        }
        if ($stokTanpaModal) {
            $masalah[] = ['baris' => '-', 'kolom' => 'harga_modal',
                'pesan' => "{$stokTanpaModal} stok awal tanpa harga modal (nilai persediaan Rp 0).", 'fatal' => false];
        }

        return [
            'rak_diatur'        => $rakDiatur,
            'rak_baru'          => count($rakBaru),
            'stok_awal_baris'   => $stokBaris,
            'stok_awal_sudah_ada' => $stokSudahAda,
            'stok_awal_qty'     => $stokQty,
            'stok_awal_qty_sudah_ada' => $stokQtySudahAda,
            'stok_awal_tanpa_modal' => $stokTanpaModal,
            'masalah'           => $masalah,
            'produk_baru'       => $produkBaru,
            'produk_diperbarui' => $produkDiperb,
            'varian_baru'       => count($barisVarianBaru),
            'dilewati_baris'    => count(array_filter($rowsOut, fn($r) => $r['cocok'] === 'dilewati')),
            'rows'              => $rowsOut,
            'new_categories'    => $newCategories,
            'new_brands'        => $newBrands,
            'groups'            => $groups,
        ];
    }

    /**
     * Parse an Indonesian-localized number string (titik ribuan + koma desimal)
     * into a float using the shared App\Services\LocalNumberParser (worker B).
     *
     * Returns null when the cell is empty ("", "-", null) OR when the value cannot
     * be read as a number — the *caller* decides whether that is acceptable:
     *  - mandatory money column  : null = FATAL problem (must be readable)
     *  - optional column         : null = use default value, no problem
     */
    private function parseFloatLocalized(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $value = trim((string) $value);
        if ($value === '' || $value === '-') {
            return null;
        }

        $parsed = \App\Services\LocalNumberParser::toFloat($value);
        return $parsed === null ? null : (float) $parsed;
    }

    private function parseIntLocalized(mixed $value): ?int
    {
        $f = $this->parseFloatLocalized($value);
        return $f === null ? null : (int) $f;
    }

    /**
     * Normalize status_jual cell to boolean (default true).
     * Accepts: dijual/tidak dijual, ya/tidak, 1/0, true/false.
     */
    private function parseSellable(?string $value): bool
    {
        $v = strtolower(trim((string) $value));
        if ($v === '') {
            return true; // default true
        }
        if (in_array($v, ['tidak dijual', 'tidak', 'no', '0', 'false', 'n', 'tidak jual'], true)) {
            return false;
        }
        return true;
    }

    /** K209: null = kosong atau tidak dikenali (nilai produk tidak diubah). */
    private function parsePantauStok(string $value): ?bool
    {
        $v = strtolower(trim($value));
        if (in_array($v, ['ya', 'y', '1', 'true', 'aktif'], true)) {
            return true;
        }
        if (in_array($v, ['tidak', 't', '0', 'false', 'nonaktif', 'non-aktif'], true)) {
            return false;
        }
        return null;
    }

    /**
     * Parse a semicolon-separated barcode cell into an array of unique barcodes.
     * Splits on ';', trims each part, ignores empty parts, and collapses duplicates.
     * Returns empty array if the cell is blank.
     * D13: Several barcodes in one Excel cell are separated by a semicolon `;`.
     */
    private function parseBarcodes(?string $cell): array
    {
        $cell = trim((string) $cell);
        if ($cell === '') {
            return [];
        }
        $parts = explode(';', $cell);
        $cleaned = array_map(fn($p) => trim($p), $parts);
        $filtered = array_filter($cleaned, fn($p) => $p !== '');
        // Collapse duplicates while preserving order
        return array_values(array_unique($filtered));
    }

    /**
     * Parse aliases from PERSAMAAN cell. Split by comma, semicolon, or newline.
     * Returns ['aliases' => string[], 'too_long' => string[]] (trimmed, deduped).
     */
    private function parseAliases(?string $cell): array
    {
        $cell = trim((string) $cell);
        if ($cell === '') {
            return ['aliases' => [], 'too_long' => []];
        }
        $parts = preg_split('/[;,\r\n]+/u', $cell) ?: [];
        $seen = [];
        $aliases = [];
        $tooLong = [];
        foreach ($parts as $p) {
            $p = trim((string) $p);
            if ($p === '') continue;
            $key = mb_strtolower($p);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            if (mb_strlen($p) > 255) {
                $tooLong[] = $p;
            } else {
                $aliases[] = $p;
            }
        }
        return ['aliases' => $aliases, 'too_long' => $tooLong];
    }

    /**
     * Resolve a category by name (create-on-apply semantics in import; lookup in preview).
     */
    private function resolveCategoryId(?string $name): ?int
    {
        $name = trim((string) $name);
        if ($name === '') {
            return \App\Models\Category::orderBy('id')->first()?->id;
        }
        return \App\Models\Category::firstOrCreate(['name' => $name])->id;
    }

    /**
     * Resolve warehouse_id from request (session > body > entity_id lookup).
     */
    private function resolveWarehouseId(Request $request): ?int
    {
        // Priority 1: Explicit warehouse_id from request
        if ($request->filled('warehouse_id')) {
            return (int) $request->warehouse_id;
        }

        // Priority 2: Active warehouse from session
        $activeWarehouseId = $this->activeWarehouseId();
        if ($activeWarehouseId) {
            return $activeWarehouseId;
        }

        // Priority 3: Resolve from entity_id (backward compat)
        if ($request->filled('entity_id')) {
            return Warehouse::where('entity_id', $request->entity_id)->value('id');
        }

        // Default: first warehouse
        return Warehouse::orderBy('id')->first()?->id;
    }

    /**
     * Resolve entity_id for storeStockMove (in/out/opname types).
     */
    private function resolveEntityIdForStockMove(Request $request): ?int
    {
        $warehouseId = $this->resolveWarehouseIdForStockMove($request);
        return $warehouseId ? Warehouse::where('id', $warehouseId)->value('entity_id') : null;
    }

    /**
     * Resolve warehouse_id for storeStockMove.
     */
    private function resolveWarehouseIdForStockMove(Request $request): ?int
    {
        return $request->warehouse_id
            ?? ($request->to_warehouse_id ?? null)
            ?? ($request->from_warehouse_id ?? null)
            ?? ($request->entity_id ? Warehouse::where('entity_id', $request->entity_id)->value('id') : null)
            ?? ($request->to_entity_id ? Warehouse::where('entity_id', $request->to_entity_id)->value('id') : null)
            ?? ($request->from_entity_id ? Warehouse::where('entity_id', $request->from_entity_id)->value('id') : null)
            ?? $this->activeWarehouseId()
            ?? Warehouse::orderBy('id')->first()?->id;
    }

    /**
     * K95b: keluarkan stok LIFO (opsional dibatasi gudang). K126: bucket otomatis menurut jenis alur
     * ($type, lihat FifoStockService::modeFor): keluar/opname/penyesuaian memotong Saldo Awal dulu.
     * Mengembalikan nilai HPP keluar.
     */
    private function removeStock(Product $product, float $qty, ?int $warehouseId, string $type, $ref = null): array
    {
        $fifo = app(FifoStockService::class);
        try {
            $slices = $fifo->consumeBatches($product->id, $qty, $warehouseId, FifoStockService::modeFor($type), null, $type, $ref);
        } catch (\RuntimeException $e) {
            // F2: kekurangan stok = kesalahan input (422), bukan 500. InvalidArgumentException sudah dipetakan ke 422 di endpoint stok.
            throw new \InvalidArgumentException($e->getMessage());
        }

        // K95g: [nilai total, nilai per pemilik batch] untuk jurnal per pemilik.
        return [$fifo->valueOf($slices), $fifo->valueByOwner($slices)];
    }

    /** K95g: jumlahkan peta entity_id => nilai. */
    private function mergeByOwner(array $acc, array $add): array
    {
        foreach ($add as $id => $v) {
            $acc[$id] = round(($acc[$id] ?? 0) + $v, 2);
        }

        return $acc;
    }

    /** Alasan gagal untuk baris impor: pesan asli, tanpa SQL/nilai ikatan, dipotong ~200 karakter. */
    private function importFailureReason(\Throwable $e): string
    {
        if ($e instanceof \DomainException) {
            return $e->getMessage();
        }

        if ($e instanceof \Illuminate\Database\QueryException) {
            $detail = $e->errorInfo[2] ?? preg_replace('/\s*\(Connection:.*$/s', '', $e->getMessage());
        } else {
            $detail = class_basename($e) . ': ' . $e->getMessage();
        }

        return 'Gagal memproses baris ini: ' . mb_strimwidth((string) $detail, 0, 200, '…');
    }
}
