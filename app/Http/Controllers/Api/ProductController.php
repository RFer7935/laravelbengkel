<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductBarcode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    private const MASTER_RELATIONS = [
        'category',
        'brand',
        'baseUnit',
        'rackLocation.entity',
        'racks.rack',
        'barcodes',
        'aliases',
        'motorcycleTypes',
        'unitConversions.fromUnit',
        'unitConversions.toUnit',
        'details.barcodes',
        'details',
        'bundle.components.componentProduct.stockBatches',
        // K102a/K178: kolom daftar komponen di Detail Produk paket (termasuk rak semua gudang)
        'bundle.components.componentProduct.barcodes',
        'bundle.components.componentProduct.brand',
        'bundle.components.componentProduct.rackLocation',
        'bundle.components.componentProduct.racks.rack',
        'bundle.components.componentProduct.racks.warehouse',
    ];

    private const SORTABLE = ['sku', 'name', 'price_tier_1', 'price_tier_3', 'product_type', 'hpp_method',
        'min_stock_threshold', 'is_flagged_for_alert', 'is_sellable'];

    public function index(Request $request): JsonResponse
    {
        // K102a: 'bundle' = tab Paket Bundling (produk bertipe product yang punya baris bundles); tab 'product' tidak memuatnya.
        $request->validate([
            'product_type' => 'nullable|in:product,service,non_inventory,bundle',
            'missing' => 'nullable|in:category,brand,both,any',
        ]);
        $query = Product::with(self::MASTER_RELATIONS);

        if ($request->input('category_id') === 'none') {
            $query->missingMeta('category');
        } elseif ($request->filled('category_id')) {
            $query->where('products.category_id', $request->input('category_id'));
        }

        if ($request->input('brand_id') === 'none') {
            $query->missingMeta('brand');
        } elseif ($request->filled('brand_id')) {
            $query->where('products.brand_id', $request->input('brand_id'));
        }

        if ($request->filled('missing')) {
            $query->missingMeta((string) $request->input('missing'));
        }

        if ($request->filled('rack_id')) {
            $query->inRack((int) $request->input('rack_id')); // K149
        }

        if ($request->filled('category')) {
            $query->whereHas('category', fn ($c) => $c->where('name', $request->input('category')));
        }

        // bundle=1 hanya paket bundling; bundle=0 (K102b: tab Produk kasir) tanpa paket.
        if ($request->has('bundle')) {
            $request->boolean('bundle') ? $query->whereHas('bundle') : $query->whereDoesntHave('bundle');
        }

        if ($request->filled('q')) {
            $query->search((string) $request->input('q'));
        }

        // K100b/K178: jumlah per tab + jumlah kelengkapan kategori/merk.
        $typeCounts = null;
        $missingCounts = null;
        if ($request->boolean('counts')) {
            $typeCounts = array_merge(['product' => 0, 'service' => 0, 'non_inventory' => 0],
                $query->toBase()->reorder()->select('product_type', DB::raw('count(*) as c'))
                    ->groupBy('product_type')->pluck('c', 'product_type')->map(fn ($c) => (int) $c)->all());
            $typeCounts['bundle'] = (clone $query)->bundles()->toBase()->reorder()->count();
            $typeCounts['product'] = max(0, $typeCounts['product'] - $typeCounts['bundle']);

            $missingBase = Product::query()
                ->leftJoin('categories as mc_cat', 'mc_cat.id', '=', 'products.category_id')
                ->leftJoin('brands as mc_brand', 'mc_brand.id', '=', 'products.brand_id');
            if ($request->filled('q')) {
                $missingBase->search((string) $request->input('q'));
            }
            if ($request->input('product_type') === 'bundle') {
                $missingBase->bundles();
            } elseif ($request->filled('product_type')) {
                $missingBase->where('products.product_type', $request->input('product_type'));
                if ($request->input('product_type') === 'product') {
                    $missingBase->notBundle();
                }
            }
            $catMissSql = "(products.category_id IS NULL OR mc_cat.id IS NULL OR TRIM(COALESCE(mc_cat.name, '')) IN ('', '-'))";
            $brandMissSql = "(products.brand_id IS NULL OR mc_brand.id IS NULL OR TRIM(COALESCE(mc_brand.name, '')) IN ('', '-'))";
            $mcRow = $missingBase->toBase()->reorder()->selectRaw(
                "COALESCE(SUM(CASE WHEN {$catMissSql} THEN 1 ELSE 0 END), 0) as no_category, "
                . "COALESCE(SUM(CASE WHEN {$brandMissSql} THEN 1 ELSE 0 END), 0) as no_brand, "
                . "COALESCE(SUM(CASE WHEN ({$catMissSql} OR {$brandMissSql}) THEN 1 ELSE 0 END), 0) as no_any, "
                . "COALESCE(SUM(CASE WHEN ({$catMissSql} AND {$brandMissSql}) THEN 1 ELSE 0 END), 0) as no_both"
            )->first();
            $missingCounts = [
                'no_category' => (int) ($mcRow->no_category ?? 0),
                'no_brand' => (int) ($mcRow->no_brand ?? 0),
                'no_any' => (int) ($mcRow->no_any ?? 0),
                'no_both' => (int) ($mcRow->no_both ?? 0),
            ];
        }
        if ($request->input('product_type') === 'bundle') {
            $query->bundles();
        } elseif ($request->filled('product_type')) {
            $query->where('product_type', $request->input('product_type'));
            if ($request->input('product_type') === 'product') {
                $query->notBundle();
            }
        }

        // K31: never return the whole catalog (15k+ rows); always one page.
        $perPage = max(1, min(200, (int) $request->input('per_page', 50)));
        // K55: urutan dari header kolom; hanya kolom whitelist, selain itu nama.
        $sort = (string) $request->input('sort', 'name');
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        if ($request->boolean('catalog') && in_array($sort, Product::CATALOG_SORTS, true)) {
            $query->orderByCatalog($sort, $dir); // K140/K149: urutan kasir (kosong di akhir)
        } elseif ($sort === 'category') {
            $query->orderBy(\App\Models\Category::select('name')->whereColumn('categories.id', 'products.category_id'), $dir);
        } elseif ($sort === 'brand') {
            $query->orderBy(\App\Models\Brand::select('name')->whereColumn('brands.id', 'products.brand_id'), $dir);
        } elseif ($sort === 'barcode') {
            // K134: barcode pertama (id terkecil) tiap produk; kosong selalu di akhir.
            $first = "NULLIF((SELECT pb.barcode FROM product_barcodes pb WHERE pb.product_id = products.id ORDER BY pb.id LIMIT 1), '')";
            $query->orderByRaw("$first IS NULL")->orderByRaw("$first $dir");
        } elseif (in_array($sort, self::SORTABLE, true)) {
            $query->orderBy($sort, $dir);
        }
        $page = $query->orderBy('name')->orderBy('id')->paginate($perPage);
        Product::preloadPageContext($page->getCollection()->pluck('id')->all());
        try {
            $page->setCollection(collect($this->safeProducts($page->getCollection(), $request)));
        } finally {
            Product::$pageCtx = null;
        }

        return response()->json($typeCounts === null ? $page : array_merge($page->toArray(), [
            'type_counts' => $typeCounts,
            'missing_counts' => $missingCounts,
        ]));
    }

    /** Category names for the POS filter pills (kasir cannot read /api/categories). */
    public function categoryNames(): JsonResponse
    {
        return response()->json(\App\Models\Category::orderBy('name')->pluck('name'));
    }

    /**
     * K149: pilihan filter katalog kasir/gudang: Jenis, Merk, dan Rak di gudang pengguna
     * (gudang aktif di header, kalau tidak ada gudang kasir; tanpa gudang = semua rak).
     */
    public function filterOptions(Request $request): JsonResponse
    {
        $wh = session('warehouse_active_warehouse_id') ?: $request->user()?->warehouse_id;
        $racks = \App\Models\RackLocation::query()->orderBy('code')
            ->when($wh, fn ($q) => $q->where(fn ($w) => $w->where('warehouse_id', $wh)->orWhereNull('warehouse_id')))
            ->get(['id', 'code']);

        return response()->json([
            'categories' => \App\Models\Category::orderBy('name')->get(['id', 'name']),
            'brands' => \App\Models\Brand::orderBy('name')->get(['id', 'name']),
            'racks' => $racks,
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $term = $request->input('q', '');
        $query = Product::with(self::MASTER_RELATIONS);

        if (!empty(trim($term))) {
            $query->search($term);
        }
        // K63: saran mengikuti filter Jenis/Merk tabel
        $query->when($request->filled('category_id'), fn ($q) => $q->where('products.category_id', $request->input('category_id')))
            ->when($request->filled('brand_id'), fn ($q) => $q->where('products.brand_id', $request->input('brand_id')));

        $products = $query->limit(50)->get();
        Product::preloadPageContext($products->pluck('id')->all()); // K46: rak+stok semua gudang tanpa N+1
        try {
            return response()->json($this->safeProducts($products, $request));
        } finally {
            Product::$pageCtx = null;
        }
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        $product->load(self::MASTER_RELATIONS);
        $product->loadMissing(['suppliers', 'bundle', 'serviceBom']);

        $data = $this->safeProduct($product, $request);
        if (Product::hppRevealedTo($request->user())) { // K204: Harga Modal Faktur ikut buka-tutup Harga Modal
            $data['harga_modal_faktur'] = app(\App\Services\InvoiceCostService::class)->activeCosts([$product->id])[$product->id] ?? null;
        }
        if ($product->isBundle()) { // K102a: komponen + tersedia paket juga di detail satu produk
            $wh = \App\Models\Warehouse::orderBy('code')->orderBy('id')->get(['id', 'name', 'is_active']);
            $data = array_merge($data, $this->bundleExtras($product, $this->componentQtyMap(collect([$product])), $wh, $request->user()?->warehouse_id ? (int) $request->user()->warehouse_id : null));
        }

        return response()->json($data);
    }

    /** Barcode kosong/spasi dibuang sebelum validasi: kolom barcode NOT NULL + unique, baris kosong tidak boleh gagal. */
    private function cleanBarcodes(Request $request): void
    {
        if (is_array($request->input('barcodes'))) {
            $request->merge(['barcodes' => array_values(array_filter(
                array_map(fn ($b) => is_scalar($b) ? trim((string) $b) : $b, $request->input('barcodes')),
                fn ($b) => $b !== '' && $b !== null
            ))]);
        }
    }

    /** K154: multipart (unggah foto) mengirim boolean sebagai teks "true"/"false"; aturan boolean Laravel menolaknya. */
    private function normalizeBooleans(Request $request): void
    {
        foreach (['owner_split', 'is_flagged_for_alert', 'is_sellable', 'is_original', 'remove_image', 'remove_rack_image'] as $f) {
            $v = $request->input($f);
            if (is_string($v) && in_array($v = strtolower(trim($v)), ['true', 'false', 'on', 'off'], true)) {
                $request->merge([$f => in_array($v, ['true', 'on'], true) ? 1 : 0]);
            }
        }
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeBooleans($request);
        $this->cleanBarcodes($request);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:100|unique:products,sku',
            'category_id' => 'required|exists:categories,id',
            'brand_id' => 'nullable|exists:brands,id',
            'base_unit_id' => 'required|exists:units,id',
            'rack_location_id' => 'nullable|exists:rack_locations,id',
            'racks' => 'nullable|array',
            'racks.*.warehouse_id' => 'required|exists:warehouses,id',
            'racks.*.rack_location_id' => 'nullable|exists:rack_locations,id',
            'product_type' => 'required|in:product,service,non_inventory',
            'owner_entity_id' => ['nullable', \Illuminate\Validation\Rule::exists('entities', 'id')->where('kind', 'owner')], // K98a: hanya Non-Inventaris
            'owner_split' => 'sometimes|boolean', // K147: Non-Inventaris dibagi rata ke semua pemilik (seperti jasa)
            'price_tier_1' => 'required|numeric|min:0',
            'price_tier_2' => 'required|numeric|min:0',
            'price_tier_3' => 'required|numeric|min:0',
            'price_tier_4' => 'required|numeric|min:0',
            'het_price' => 'nullable|numeric|min:0',
            'min_stock_threshold' => 'integer|min:0',
            'is_flagged_for_alert' => 'boolean',
            'hpp' => 'nullable|numeric|min:0',
            'hpp_method' => 'nullable|in:lifo',
            'is_sellable' => 'boolean',
            'is_original' => 'boolean',
            'notes' => 'nullable|string|max:2000',
            'specification' => 'nullable|string|max:65535',
            'keywords' => 'sometimes|nullable|string|max:1000',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_path' => 'nullable|string|max:500',
            'rack_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048', // K134: foto rak per produk
            'rack_image_path' => 'nullable|string|max:500',
            'link_url' => 'nullable|url:http,https|max:1000', // K137: tautan per produk
            'remove_rack_image' => 'nullable|boolean',
            'barcodes' => 'nullable|array',
            // barcode unik (global, tabel product_barcodes) + tak boleh dobel dalam satu submit.
            'barcodes.*' => ['string', 'max:255', 'distinct:ignore_case', \Illuminate\Validation\Rule::unique('product_barcodes', 'barcode')],
            'aliases' => 'nullable|array',
            'aliases.*' => 'string|max:255',
            'motorcycle_type_ids' => 'nullable|array',
            'motorcycle_type_ids.*' => 'exists:motorcycle_types,id',
            'unit_conversions' => 'nullable|array',
            'unit_conversions.*.from_unit_id' => 'required_with:unit_conversions|exists:units,id|different:unit_conversions.*.to_unit_id',
            'unit_conversions.*.to_unit_id' => 'required_with:unit_conversions|exists:units,id',
            'unit_conversions.*.conversion_factor' => 'required_with:unit_conversions|numeric|min:0.000001',
        ]);

        if ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'products');
            $validated['image_path'] = '/storage/' . $path;
        }
        if ($request->hasFile('rack_image')) {
            $validated['rack_image_path'] = '/storage/' . \App\Services\ImageUploadService::uploadAsWebp($request->file('rack_image'), 'products');
        } elseif ($request->boolean('remove_rack_image')) {
            $validated['rack_image_path'] = null;
        }

        $barcodes = $validated['barcodes'] ?? [];
        $aliases = $validated['aliases'] ?? [];
        $motorcycleTypeIds = $validated['motorcycle_type_ids'] ?? [];
        $unitConversions = $validated['unit_conversions'] ?? [];
        // K178: hanya admin yang dapat menetapkan Harga Modal saat membuat produk baru.
        $hpp = $request->user()?->isSuperAdmin() ? ($validated['hpp'] ?? null) : null;
        $isOriginal = $validated['is_original'] ?? false;

        $racks = $validated['racks'] ?? null;
        unset($validated['racks'], $validated['barcodes'], $validated['aliases'], $validated['motorcycle_type_ids'], $validated['unit_conversions'], $validated['hpp'], $validated['is_original'], $validated['image'], $validated['rack_image'], $validated['remove_rack_image']);

        $validated['hpp_method'] = $validated['hpp_method'] ?? 'lifo';
        // K98a: pemilik NPWP hanya berarti untuk Non-Inventaris; kosong = bon masuk terakhir, lalu MSY.
        $validated['owner_entity_id'] = $validated['product_type'] === Product::TYPE_NON_INVENTORY
            ? ($validated['owner_entity_id'] ?? Product::defaultOwnerEntityId(null)) : null;
        $validated['owner_split'] = $validated['product_type'] === Product::TYPE_NON_INVENTORY && ($validated['owner_split'] ?? false);
        $validated['is_sellable'] = $validated['is_sellable'] ?? true;
        $validated['is_flagged_for_alert'] = $validated['is_flagged_for_alert'] ?? true;

        // F-13: Include hpp/is_original in the initial create so no extra save()
        // triggers a spurious 'updated' audit log.
        $validated['is_original'] = $isOriginal;
        if ($hpp !== null) {
            $validated['hpp_encrypted'] = \Illuminate\Support\Facades\Crypt::encryptString((string) $hpp);
        }

        $this->assertNoConversionDuplicatesOrCycles($unitConversions);

        $this->assertRacksValid($racks);
        $product = Product::create($validated);
        $this->syncRacks($product, $racks);

        foreach ($barcodes as $barcode) {
            $product->barcodes()->create(['barcode' => $barcode]);
        }

        foreach ($aliases as $alias) {
            $product->aliases()->create(['alias' => $alias]);
        }

        if (!empty($motorcycleTypeIds)) {
            $product->motorcycleTypes()->sync($motorcycleTypeIds);
        }

        foreach ($unitConversions as $conversion) {
            $product->unitConversions()->create($conversion);
        }

        $product->load(['barcodes', 'aliases']);

        // F-13: Use saveQuietly to rebuild search_text without triggering an audit log.
        if ($barcodes || $aliases || $motorcycleTypeIds || $unitConversions) {
            $product->rebuildSearchText();
            $product->saveQuietly();
        }

        $product->load(self::MASTER_RELATIONS);

        return response()->json($this->safeProduct($product, $request), 201);
    }

    private function assertNoConversionDuplicatesOrCycles(array $conversions): void
    {
        $seenPairs = [];
        foreach ($conversions as $conversion) {
            $from = $conversion['from_unit_id'];
            $to = $conversion['to_unit_id'];
            $pairKey = $from . '-' . $to;
            $reverseKey = $to . '-' . $from;

            if (isset($seenPairs[$pairKey])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'unit_conversions' => "Pasangan satuan {$from}\u{2192}{$to} duplikat.",
                ]);
            }
            if (isset($seenPairs[$reverseKey])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'unit_conversions' => "Konversi {$from}\u{2192}{$to} bertentangan dengan aturan {$to}\u{2192}{$from} yang sudah ada (siklus).",
                ]);
            }

            $seenPairs[$pairKey] = true;
        }

        $this->assertNoIndirectCycle($conversions);
    }

    private function assertNoIndirectCycle(array $conversions): void
    {
        if (count($conversions) < 2) {
            return;
        }

        $graph = [];
        foreach ($conversions as $c) {
            $from  = (int) $c['from_unit_id'];
            $to    = (int) $c['to_unit_id'];
            $f     = (float) $c['conversion_factor'];
            if ($f <= 0 || $from === $to) {
                continue;
            }
            $graph[$from][] = [$to, $f];
            $graph[$to][]   = [$from, 1.0 / $f];
        }

        if (empty($graph)) {
            return;
        }

        $factor = [];
        $stack  = [];

        foreach (array_keys($graph) as $startNode) {
            if (isset($factor[$startNode])) {
                continue;
            }

            $factor[$startNode] = 1.0;
            $stack[]            = $startNode;

            while (!empty($stack)) {
                $current = (int) array_pop($stack);
                if (!isset($graph[$current])) {
                    continue;
                }

                foreach ($graph[$current] as [$next, $edgeFactor]) {
                    $expected = $factor[$current] * $edgeFactor;
                    if (isset($factor[$next])) {
                        if (abs($factor[$next] - $expected) > 1e-9) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'unit_conversions' => 'Siklus konversi tidak konsisten terdeteksi (satuan dapat dicapai melalui jalur dengan rasio bertolak belokan).',
                            ]);
                        }
                        continue;
                    }
                    $factor[$next] = $expected;
                    $stack[]       = $next;
                }
            }
        }
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $aliasesRaw = $request->input('aliases');
        if (is_string($aliasesRaw)) {
            $normalized = array_values(array_filter(array_map('trim', explode(',', $aliasesRaw)))) ?: [];
            $request->merge(['aliases' => $normalized]);
        } elseif ($aliasesRaw === null && $request->has('aliases')) {
            $request->merge(['aliases' => []]);
        }

        $barcodeRaw = $request->input('barcode');
        if (is_string($barcodeRaw) && $barcodeRaw !== '') {
            $request->merge(['barcodes' => array_values(array_filter(array_map('trim', explode(',', $barcodeRaw))))]);
        } elseif (is_string($barcodeRaw) && $barcodeRaw === '' && $request->has('barcode')) {
            $request->merge(['barcodes' => []]);
        } elseif ($request->has('barcodes') && $request->input('barcodes') === null) {
            $request->merge(['barcodes' => []]); // K213: FormData mengirim daftar kosong sebagai teks kosong
        }

        $this->normalizeBooleans($request);
        $this->cleanBarcodes($request);
        $validated = $request->validate([
             'name' => 'sometimes|string|max:255',
             'title' => 'sometimes|nullable|string|max:255',
             'sku' => 'sometimes|string|max:100|unique:products,sku,' . $product->id,
            'category_id' => 'sometimes|exists:categories,id',
            'brand_id' => 'nullable|exists:brands,id',
            'base_unit_id' => 'sometimes|exists:units,id',
            'active_rack_location_id' => 'nullable|exists:rack_locations,id', // K40: laporan stok, rak di gudang aktif
            'rack_location_id' => 'nullable|exists:rack_locations,id',
            'racks' => 'nullable|array',
            'racks.*.warehouse_id' => 'required|exists:warehouses,id',
            'racks.*.rack_location_id' => 'nullable|exists:rack_locations,id',
            'product_type' => 'sometimes|in:product,service,non_inventory',
            'owner_entity_id' => ['sometimes', 'nullable', \Illuminate\Validation\Rule::exists('entities', 'id')->where('kind', 'owner')],
            'owner_split' => 'sometimes|boolean', // K147
            'price_tier_1' => 'sometimes|numeric|min:0',
            'price_tier_2' => 'sometimes|numeric|min:0',
            'price_tier_3' => 'sometimes|numeric|min:0',
            'price_tier_4' => 'sometimes|numeric|min:0',
            'het_price' => 'sometimes|nullable|numeric|min:0',
            'min_stock_threshold' => 'integer|min:0',
            'is_flagged_for_alert' => 'boolean',
            'hpp' => 'nullable|numeric|min:0',
            'hpp_method' => 'sometimes|in:lifo',
            'is_sellable' => 'boolean',
            'is_original' => 'boolean',
            'notes' => 'nullable|string|max:2000',
            'specification' => 'sometimes|nullable|string|max:65535',
            'keywords' => 'sometimes|nullable|string|max:1000',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_path' => 'nullable|string|max:500',
            'rack_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048', // K134: foto rak per produk
            'rack_image_path' => 'nullable|string|max:500',
            'link_url' => 'nullable|url:http,https|max:1000', // K137: tautan per produk
            'remove_image' => 'nullable|boolean', // K212
            'remove_rack_image' => 'nullable|boolean',
            'barcodes' => 'nullable|array',
            // barcode unik; barcode milik produk yang sama diabaikan (tidak dianggap bentrok).
            'barcodes.*' => ['string', 'max:255', 'distinct:ignore_case', \Illuminate\Validation\Rule::unique('product_barcodes', 'barcode')->ignore($product->id, 'product_id')],
            'aliases' => 'nullable|array',
            'aliases.*' => 'string|max:255',
            'motorcycle_type_ids' => 'nullable|array',
            'motorcycle_type_ids.*' => 'exists:motorcycle_types,id',
            'unit_conversions' => 'nullable|array',
            'unit_conversions.*.from_unit_id' => 'required_with:unit_conversions|exists:units,id|different:unit_conversions.*.to_unit_id',
            'unit_conversions.*.to_unit_id' => 'required_with:unit_conversions|exists:units,id',
            'unit_conversions.*.conversion_factor' => 'required_with:unit_conversions|numeric|min:0.000001',
        ]);

        // K178: harga modal manual hanya dapat diubah oleh admin.
        if (isset($validated['hpp']) && !$request->user()?->isSuperAdmin()) {
            if (abs((float) $validated['hpp'] - (float) ($product->hpp ?? 0)) > 0.005) {
                abort(403, 'Hanya admin yang dapat mengubah harga modal produk.');
            }
            unset($validated['hpp']);
        }

        if ($request->hasFile('image')) {
            $path = \App\Services\ImageUploadService::uploadAsWebp($request->file('image'), 'products');
            $validated['image_path'] = '/storage/' . $path;
        } elseif ($request->boolean('remove_image')) {
            $validated['image_path'] = null; // K212: file tidak dihapus, hasil duplikasi lama memakai path yang sama
        }
        if ($request->hasFile('rack_image')) {
            $validated['rack_image_path'] = '/storage/' . \App\Services\ImageUploadService::uploadAsWebp($request->file('rack_image'), 'products');
        } elseif ($request->boolean('remove_rack_image')) {
            $validated['rack_image_path'] = null;
        }

        $barcodes = $validated['barcodes'] ?? null;
        $aliases = $validated['aliases'] ?? null;
        $motorcycleTypeIds = $validated['motorcycle_type_ids'] ?? null;
        $unitConversions = $validated['unit_conversions'] ?? null;
        $hpp = $validated['hpp'] ?? null;
        $isOriginal = $validated['is_original'] ?? null;
        $title = array_key_exists('title', $validated) ? $validated['title'] : null;
        $hasTitle = array_key_exists('title', $validated);

        $racks = $validated['racks'] ?? null;
        $activeRackSet = array_key_exists('active_rack_location_id', $validated);
        if ($activeRackSet) {
            $activeWh = session('warehouse_active_warehouse_id');
            if (!$activeWh) {
                throw \Illuminate\Validation\ValidationException::withMessages(['racks' => 'Pilih gudang aktif dulu untuk mengubah rak.']);
            }
            $racks = [['warehouse_id' => (int) $activeWh, 'rack_location_id' => $validated['active_rack_location_id']]];
        }
        unset($validated['active_rack_location_id']);
        unset($validated['racks'], $validated['barcodes'], $validated['aliases'], $validated['motorcycle_type_ids'], $validated['unit_conversions'], $validated['hpp'], $validated['is_original'], $validated['image'], $validated['remove_image'], $validated['rack_image'], $validated['remove_rack_image'], $validated['title']);

        if ($unitConversions !== null) {
            $this->assertNoConversionDuplicatesOrCycles($unitConversions);
        }

        // F-13: Handle hpp and is_original as part of the main update to avoid extra audit logs.
        if ($hpp !== null) {
            $validated['hpp_encrypted'] = \Illuminate\Support\Facades\Crypt::encryptString((string) $hpp);
        }
        if ($isOriginal !== null) {
            $validated['is_original'] = $isOriginal;
        }

        // K98a: pemilik hanya untuk Non-Inventaris; ganti tipe ke yang lain mengosongkannya.
        $newType = $validated['product_type'] ?? $product->product_type;
        if ($newType === Product::TYPE_NON_INVENTORY && $product->product_type !== $newType && (float) $product->total_stock > 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['product_type' => 'Stok barang ini masih ada. Nolkan stok lewat Stok Opname dulu sebelum diubah ke Non-Inventaris.']);
        }
        if ($newType !== Product::TYPE_NON_INVENTORY) {
            $validated['owner_entity_id'] = null;
            $validated['owner_split'] = false;
        } elseif (empty($validated['owner_entity_id'] ?? $product->owner_entity_id)) {
            $validated['owner_entity_id'] = Product::defaultOwnerEntityId($product->id);
        }

        $this->assertRacksValid($racks);
        if (!empty($validated)) {
            $product->update($validated);
        }

        $this->syncRacks($product, $racks);
        if ($activeRackSet) {
            // Kolom lama products.rack_location_id mengikuti rak pertama (gudang berkode terkecil), seperti form produk.
            $first = \App\Models\ProductRack::where('product_id', $product->id)->orderBy('warehouse_id')->value('rack_location_id');
            $product->update(['rack_location_id' => $first]);
        }

        if ($barcodes !== null) {
            $product->barcodes()->delete();
            foreach ($barcodes as $barcode) {
                $product->barcodes()->create(['barcode' => $barcode]);
            }
        }

        if ($aliases !== null) {
            $product->aliases()->delete();
            foreach ($aliases as $alias) {
                $product->aliases()->create(['alias' => $alias]);
            }
        }

        if ($motorcycleTypeIds !== null) {
            $product->motorcycleTypes()->sync($motorcycleTypeIds);
        }

        if ($unitConversions !== null) {
            $product->unitConversions()->delete();
            foreach ($unitConversions as $conversion) {
                $product->unitConversions()->create($conversion);
            }
        }

        // F-13: Use saveQuietly to rebuild search_text without triggering an extra audit log.

        // Handle title -> write to ProductDetail default variant.
        // 'title' => 'sometimes|nullable' so the client may send title:null to clear.
        // array_key_exists distinguishes "field absent = leave unchanged" from "null = empty it".
        if ($hasTitle) {
            $detail = $product->defaultDetail()->first() ?? $product->details()->first();
            if ($detail) {
                $detail->title = $title;
                $detail->save();
            } elseif ($title !== null) {
                $product->details()->create(['is_default' => true, 'title' => $title]);
            }
        }

        $product->load(['barcodes', 'aliases']);
        $product->rebuildSearchText();
        $product->saveQuietly();

        $product->load(self::MASTER_RELATIONS);

        return response()->json($this->safeProduct($product, $request));
    }

    public function destroy(Product $product): JsonResponse
    {
        \Illuminate\Support\Facades\DB::transaction(fn () => $product->delete()); // K213: hapus + lepas kode sekaligus

        return response()->json(['message' => 'Produk berhasil dihapus (soft delete).']);
    }

    // ========== E3: Barcode CRUD for master catalog (2nd and later barcodes) ==========
    public function indexBarcodes(Product $product): JsonResponse
    {
        $barcodes = $product->barcodes()->get(['id', 'barcode']);

        return response()->json(['data' => $barcodes]);
    }

    public function storeBarcode(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'barcode' => 'nullable|string|max:255',
        ]);

        $barcodeStr = trim((string) ($validated['barcode'] ?? ''));
        if ($barcodeStr === '') {
            return response()->json(['message' => 'Barcode tidak boleh kosong.'], 422);
        }

        // Check if barcode already exists on this product
        $existingOnSameProduct = $product->barcodes()->where('barcode', $barcodeStr)->first();
        if ($existingOnSameProduct) {
            return response()->json([
                'message' => 'Barcode sudah terdaftar pada produk ini.',
            ], 422);
        }

        // Check global uniqueness - barcode must not be used by another product
        $existing = ProductBarcode::where('barcode', $barcodeStr)->first();
        if ($existing && $existing->product_id !== $product->id) {
            return response()->json([
                'message' => 'Barcode sudah dipakai oleh produk lain.',
            ], 422);
        }

        $barcode = $product->barcodes()->create(['barcode' => $barcodeStr]);

        return response()->json(['data' => $barcode], 201);
    }

    public function updateBarcode(Request $request, Product $product, ProductBarcode $barcode): JsonResponse
    {
        $validated = $request->validate([
            'barcode' => 'nullable|string|max:255',
        ]);

        $barcodeStr = trim((string) ($validated['barcode'] ?? ''));
        if ($barcodeStr === '') {
            return response()->json(['message' => 'Barcode tidak boleh kosong.'], 422);
        }

        // Verify barcode belongs to this product
        if ($barcode->product_id !== $product->id) {
            return response()->json(['message' => 'Barcode tidak ditemukan pada produk ini.'], 404);
        }

        // Check global uniqueness - new barcode must not conflict with another product
        $existing = ProductBarcode::where('barcode', $barcodeStr)->where('id', '!=', $barcode->id)->first();
        if ($existing) {
            if ($existing->product_id === $product->id) {
                return response()->json([
                    'message' => 'Barcode sudah terdaftar pada produk ini.',
                ], 422);
            }
            return response()->json([
                'message' => 'Barcode sudah dipakai oleh produk lain.',
            ], 422);
        }

        $barcode->update(['barcode' => $barcodeStr]);

        return response()->json(['data' => $barcode]);
    }

    public function destroyBarcode(Product $product, ProductBarcode $barcode): JsonResponse
    {
        // Verify barcode belongs to this product
        if ($barcode->product_id !== $product->id) {
            return response()->json(['message' => 'Barcode tidak ditemukan pada produk ini.'], 404);
        }

        // Check if this is the last barcode for the product
        $remainingCount = $product->barcodes()->count();
        if ($remainingCount <= 1) {
            return response()->json([
                'message' => 'Tidak dapat menghapus barcode terakhir.',
            ], 422);
        }

        $barcode->delete();

        return response()->json(['message' => 'Barcode berhasil dihapus']);
    }

    /** K36: satu rak per gudang; rak harus milik gudang itu, kosong = hapus baris. */
    private function assertRacksValid(?array $racks): void
    {
        foreach ($racks ?? [] as $r) {
            $rackId = $r['rack_location_id'] ?? null;
            if ($rackId && !\App\Models\RackLocation::where('id', $rackId)->where('warehouse_id', $r['warehouse_id'])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['racks' => 'Rak tidak termasuk gudang yang dipilih.']);
            }
        }
    }

    private function syncRacks(Product $product, ?array $racks): void
    {
        foreach ($racks ?? [] as $r) {
            $rackId = $r['rack_location_id'] ?? null;
            if ($rackId) {
                \App\Models\ProductRack::updateOrCreate(
                    ['product_id' => $product->id, 'warehouse_id' => $r['warehouse_id']],
                    ['rack_location_id' => $rackId]
                );
            } else {
                \App\Models\ProductRack::where('product_id', $product->id)->where('warehouse_id', $r['warehouse_id'])->delete();
            }
        }
    }

    private function safeProduct(Product $product, ?Request $request = null): array
    {
        $data = $product->toArray();

        if ($this->isSuperAdmin($request)) {
            return $data;
        }

        // Modal asli (hpp tingkat atas) dikirim untuk admin, atau kasir/gudang yang sudah verifikasi password admin; biaya batch, pemasok, dan hpp varian tetap dibuang.
        $hpp = $data['hpp'] ?? null;
        $data = $this->stripSensitive($data);
        $user = $request?->user();
        if (Product::hppRevealedTo($user)) {
            $data['hpp'] = $hpp;
            if (Product::hppRequiresAdminUnlock($user)) {
                $data['hpp_locked'] = false;
            }
        } elseif (Product::hppRequiresAdminUnlock($user)) {
            $data['hpp_locked'] = true;
        }

        return $data;
    }

    private function safeProducts($products, ?Request $request = null): array
    {
        // K26: satu query grup untuk seluruh halaman -> stok per gudang (tanpa N+1).
        $warehouses = \App\Models\Warehouse::orderBy('code')->orderBy('id')->get(['id', 'name', 'is_active']);
        $qtyMap = \App\Models\StockBatch::whereIn('product_id', $products->pluck('id'))
            ->where('quantity_remaining', '>', 0)
            ->selectRaw('product_id, warehouse_id, SUM(quantity_remaining) as qty')
            ->groupBy('product_id', 'warehouse_id')->get()
            ->groupBy('product_id');
        $myWarehouse = $request?->user()?->warehouse_id;
        $compQty = $this->componentQtyMap($products);
        // K208: Harga Modal Faktur ikut buka-tutup Harga Modal; satu hitungan untuk seluruh halaman.
        $faktur = Product::hppRevealedTo($request?->user()) ? app(\App\Services\InvoiceCostService::class)->activeCosts($products->pluck('id')->all()) : null;

        return $products->map(function ($product) use ($request, $warehouses, $qtyMap, $myWarehouse, $compQty, $faktur) {
            // K99b: daftar tidak memakai rincian stok per gudang/satuan (stock_by_warehouse sudah ada); accessor-nya
            // mahal (~6 ms/produk) dan hanya dibutuhkan endpoint detail.
            $product->makeHidden('stock_breakdown');
            $data = $this->safeProduct($product, $request);
            if ($faktur !== null) {
                $data['harga_modal_faktur'] = $faktur[$product->id] ?? null;
            }
            $rows = $qtyMap->get($product->id, collect());
            $data['het_price'] = $product->het_price !== null ? (float) $product->het_price : null;
            $data['sale_units'] = $product->saleUnits(); // K96b: pemilih satuan keranjang kasir
            $rackByWh = $product->relationLoaded('racks') ? $product->racks->keyBy('warehouse_id') : collect();
            // Gudang nonaktif disembunyikan, kecuali masih menyimpan stok (tampil bertanda).
            $data['stock_by_warehouse'] = $warehouses->map(fn ($w) => [
                'warehouse_id' => $w->id,
                'name' => $w->name . ($w->is_active ? '' : ' (nonaktif)'),
                'rack_code' => $rackByWh->get($w->id)?->rack?->code,
                // K154: foto rak (milik produk menimpa foto rak) untuk Detail Produk kasir
                'rack_image_url' => $rackByWh->get($w->id)?->rack ? ($product->rack_image_url ?? $rackByWh->get($w->id)->rack->image_url) : null,
                'qty' => (float) $rows->where('warehouse_id', $w->id)->sum('qty'),
                'is_active' => (bool) $w->is_active,
            ])->filter(fn ($r) => $r['is_active'] || $r['qty'] > 0)->values()->all();
            // K129: pengguna ber-gudang hanya boleh menjual stok gudangnya sendiri; tanpa gudang (admin) = gabungan semua gudang.
            $data['saleable_stock'] = (float) ($myWarehouse ? $rows->where('warehouse_id', $myWarehouse)->sum('qty') : $rows->sum('qty'));
            // K102a: paket tidak punya stok sendiri; tersedia/per gudang/rincian komponen dihitung dari komponen.
            if ($product->isBundle()) {
                $data = array_merge($data, $this->bundleExtras($product, $compQty, $warehouses, $myWarehouse ? (int) $myWarehouse : null));
            }
            return $data;
        })->toArray();
    }

    /** K102a: stok komponen semua paket di halaman ini per gudang, satu query grup: [product_id => [warehouse_id => qty]]. */
    public function componentQtyMap($products): array
    {
        $ids = $products->filter(fn ($p) => $p->isBundle())
            ->flatMap(fn ($p) => $p->bundle->components->pluck('component_product_id'))->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return \App\Models\StockBatch::whereIn('product_id', $ids)->where('quantity_remaining', '>', 0)
            ->selectRaw('product_id, warehouse_id, SUM(quantity_remaining) as qty')
            ->groupBy('product_id', 'warehouse_id')->get()
            ->groupBy('product_id')->map(fn ($rows) => $rows->pluck('qty', 'warehouse_id')->map(fn ($q) => (float) $q)->all())->all();
    }

    /**
     * K102a: kontrak API untuk paket bundling (dipakai Detail Produk + POS).
     * bundle_available = min(floor(stok komponen / qty per paket)); komponen Non-Inventaris/jasa tidak membatasi.
     * saleable_stock/stock/total_stock/stock_by_warehouse ditimpa dengan angka turunan itu (bukan batch milik paket).
     * bundle_detail = baris komponen: barcode, nama, merk, rak, stok, HET, harga jual, qty per paket.
     */
    public function bundleExtras(Product $product, array $compQty, $warehouses, ?int $myWarehouse = null): array
    {
        $detail = [];
        $avail = null;
        $perWh = [];
        foreach ($product->bundle->components as $c) {
            $cp = $c->componentProduct;
            if (! $cp) {
                continue;
            }
            $need = (float) $c->quantity;
            $stocked = ! in_array($cp->product_type, ['service', 'non_inventory'], true);
            $byWh = $stocked ? ($compQty[$cp->id] ?? []) : [];
            $total = (float) array_sum($byWh);
            $cp->loadMissing(['racks.rack', 'racks.warehouse']);
            $cpRacksByWh = $cp->racks->keyBy('warehouse_id');
            $compRacks = $warehouses->filter(fn ($w) => $w->is_active || ($byWh[$w->id] ?? 0) > 0 || $cpRacksByWh->has($w->id))
                ->map(fn ($w) => [
                    'warehouse_id' => $w->id,
                    'warehouse_name' => $w->name . ($w->is_active ? '' : ' (nonaktif)'),
                    'rack_code' => $cpRacksByWh->get($w->id)?->rack?->code,
                ])->values()->all();
            $detail[] = [
                'product_id' => $cp->id,
                'barcode' => $cp->barcodes->pluck('barcode')->join('; '),
                'name' => $cp->name,
                'sku' => $cp->sku,
                'brand' => $cp->brand?->name,
                'rack' => $cp->rackLocation?->code,
                'racks' => $compRacks,
                'stock' => $stocked ? $total : null,
                'het_price' => $cp->het_price !== null ? (float) $cp->het_price : null,
                'price' => (float) $cp->price_tier_1,
                'quantity' => (float) $need,
                'product_type' => $cp->product_type,
                'own_stock' => $myWarehouse && $stocked ? (float) ($byWh[$myWarehouse] ?? 0) : null, // K129: stok gudang pengguna
            ];
            if ($stocked && $need > 0) {
                $avail = min($avail ?? PHP_INT_MAX, (int) floor($total / $need));
                foreach ($warehouses as $w) {
                    $perWh[$w->id] = min($perWh[$w->id] ?? PHP_INT_MAX, (int) floor(($byWh[$w->id] ?? 0) / $need));
                }
            }
        }
        $avail = (int) max(0, $avail ?? 0);
        $own = $myWarehouse ? (int) max(0, $perWh[$myWarehouse] ?? 0) : $avail;

        return [
            'bundle_detail' => $detail,
            'bundle_available' => $avail,
            // K129: pengguna ber-gudang melihat tersedia paket dari gudangnya saja (stok jual = stok gudang sendiri).
            'saleable_stock' => (float) $own,
            'stock' => $own,
            'total_stock' => (float) $avail,
            'stock_by_warehouse' => $warehouses->map(fn ($w) => [
                'warehouse_id' => $w->id,
                'name' => $w->name . ($w->is_active ? '' : ' (nonaktif)'),
                'rack_code' => null,
                'qty' => (float) max(0, $perWh[$w->id] ?? 0),
                'is_active' => (bool) $w->is_active,
            ])->filter(fn ($r) => $r['is_active'] || $r['qty'] > 0)->values()->all(),
        ];
    }

    private function isSuperAdmin(?Request $request): bool
    {
        if ($request === null) {
            return false;
        }

        $user = $request->user();
        if ($user === null) {
            return false;
        }

        return method_exists($user, 'hasRole') ? $user->hasRole('super_admin') : false;
    }

    private function stripSensitive(array $data): array
    {
        unset($data['hpp'], $data['hpp_encrypted']);

        if (isset($data['details']) && is_array($data['details'])) {
            foreach ($data['details'] as &$detail) {
                if (is_array($detail)) {
                    unset($detail['hpp'], $detail['hpp_encrypted']);
                }
            }
            unset($detail);
        }

        // K26: biaya batch stok komponen bundle tidak boleh sampai ke non-admin.
        foreach ($data['bundle']['components'] ?? [] as $i => $comp) {
            foreach ($comp['component_product']['stock_batches'] ?? [] as $j => $batch) {
                unset($data['bundle']['components'][$i]['component_product']['stock_batches'][$j]['purchase_price'],
                    $data['bundle']['components'][$i]['component_product']['stock_batches'][$j]['unit_cost']);
            }
            unset($data['bundle']['components'][$i]['component_product']['hpp'], $data['bundle']['components'][$i]['component_product']['hpp_encrypted']);
        }

        if (isset($data['suppliers']) && is_array($data['suppliers'])) {
            foreach ($data['suppliers'] as &$supplier) {
                if (is_array($supplier) && isset($supplier['pivot'])) {
                    unset($supplier['pivot']['last_purchase_price']);
                }
            }
            unset($supplier);
        }

        return $data;
    }
}