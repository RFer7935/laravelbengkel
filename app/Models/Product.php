<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use \App\Models\Concerns\HidesCost;

    public const COST_ATTRIBUTES = ['hpp', 'hpp_encrypted', 'price_code'];

    use SoftDeletes, Auditable;

    protected $fillable = [
        'sku', 'name',
        'category_id', 'brand_id', 'base_unit_id', 'rack_location_id',
        'product_type',
        'price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4',
        'min_stock_threshold', 'is_flagged_for_alert', 'is_tax_exempt',
        'is_original', 'hpp_encrypted', 'notes', 'specification', 'keywords', 'search_text', 'image_path', 'rack_image_path', 'link_url',
        'hpp_method', 'is_sellable', 'het_price', 'owner_entity_id', 'owner_split',
    ];

    protected $casts = [
        'price_tier_1' => 'decimal:2',
        'price_tier_2' => 'decimal:2',
        'price_tier_3' => 'decimal:2',
        'price_tier_4' => 'decimal:2',
        'het_price' => 'decimal:2',
        'min_stock_threshold' => 'integer',
        'is_flagged_for_alert' => 'boolean',
        'is_tax_exempt' => 'boolean',
        'is_sellable' => 'boolean',
        'owner_split' => 'boolean',
        'hpp_method' => 'string',
    ];

    public const TYPE_NON_INVENTORY = 'non_inventory'; // K98a: baut/mur/skrup, stok tidak dilacak

    public function isNonInventory(): bool
    {
        return $this->product_type === self::TYPE_NON_INVENTORY;
    }

    public const BUNDLE_NO_STOCK_MESSAGE = 'Paket bundling tidak punya stok sendiri; stok mengikuti komponennya.';

    /**
     * K102a: satu-satunya predikat paket bundling = ada baris `bundles` yang menunjuk produk ini
     * (product_type tetap 'product'). Pakai scope bundles()/notBundle() untuk query, isBundle() untuk satu produk.
     */
    public function isBundle(): bool
    {
        return $this->relationLoaded('bundle') ? $this->bundle !== null : $this->bundle()->exists();
    }

    /** K149: kunci urutan katalog (whitelist) kasir + gudang. */
    public const CATALOG_SORTS = ['sku', 'name', 'category', 'brand', 'description', 'supplier', 'het'];

    /**
     * K140/K149: urutan katalog kasir/gudang. Kunci whitelist CATALOG_SORTS, arah asc|desc; kunci lain/kosong dan
     * nama naik = tidak diubah (urutan relevansi pencarian tetap). Nilai kosong (tanpa jenis/merk/keterangan/pemasok,
     * HET kosong/0) selalu di akhir; ditutup nama lalu id agar halaman berikutnya melanjutkan urutan.
     * Pemasok = pemasok pembelian terakhir (product_suppliers.last_purchased_at), Keterangan = kolom specification.
     */
    public function scopeOrderByCatalog($query, ?string $sort, ?string $dir = 'asc'): void
    {
        $dir = $dir === 'desc' ? 'desc' : 'asc';
        if (!in_array($sort, self::CATALOG_SORTS, true) || ($sort === 'name' && $dir === 'asc')) {
            return;
        }
        $query->getQuery()->reorder(); // bukan orders=null: sisa binding ORDER BY relevansi scopeSearch bikin HTTP 500 saat ada kata kunci
        if ($sort === 'het') {
            $query->orderByRaw('(products.het_price IS NULL OR products.het_price <= 0)')->orderByRaw("CASE WHEN products.het_price > 0 THEN products.het_price END $dir"); // kosong/0 tidak ikut arah, tetap urut nama
        } elseif ($sort !== 'name') {
            $expr = match ($sort) {
                'sku' => "NULLIF(products.sku, '')",
                'category' => '(SELECT name FROM categories WHERE categories.id = products.category_id)',
                'brand' => '(SELECT name FROM brands WHERE brands.id = products.brand_id)',
                'description' => "NULLIF(products.specification, '')",
                'supplier' => '(SELECT s.name FROM product_suppliers ps JOIN suppliers s ON s.id = ps.supplier_id'
                    . ' WHERE ps.product_id = products.id ORDER BY ps.last_purchased_at DESC, ps.id DESC LIMIT 1)',
            };
            $query->orderByRaw("$expr IS NULL")->orderByRaw("$expr $dir");
        } else {
            $query->orderBy('products.name', $dir);
        }
        $query->orderBy('products.name')->orderBy('products.id');
    }

    /** K149: filter rak katalog; rak produk di gudang mana pun (product_racks) atau kolom rak lama. */
    public function scopeInRack($query, $rackId): void
    {
        $query->where(fn ($q) => $q->where('products.rack_location_id', $rackId)
            ->orWhereExists(fn ($r) => $r->selectRaw('1')->from('product_racks')
                ->whereColumn('product_racks.product_id', 'products.id')->where('product_racks.rack_location_id', $rackId)));
    }

    public function scopeBundles($query): void
    {
        $query->whereHas('bundle');
    }

    public function scopeNotBundle($query): void
    {
        $query->whereDoesntHave('bundle');
    }

    /** K98a: pemilik default barang Non-Inventaris = Entitas Faktur bon masuk terakhir produk ini, kalau belum ada MSY. */
    public static function defaultOwnerEntityId(?int $productId): ?int
    {
        $fromBon = $productId
            ? GoodsReceiving::whereIn('id', GoodsReceivingItem::where('product_id', $productId)->select('receiving_id'))
                ->orderByDesc('received_date')->orderByDesc('id')->value('entity_id')
            : null;

        return $fromBon ?: Entity::where('code', 'MSY')->value('id');
    }

    protected $appends = ['formatted_price_tiers', 'total_stock', 'price_code', 'hpp', 'image_url', 'rack_image_url', 'stock_breakdown', 'is_bundle'];

    /**
     * K31: list endpoints preload entities, global conversion rules, units and
     * per-entity stock sums for the page, so the appended accessors below do
     * not query once per product. Null outside those endpoints.
     */
    public static ?array $pageCtx = null;

    public static function preloadPageContext(iterable $productIds): void
    {
        $sums = [];
        $rows = StockBatch::whereIn('product_id', $productIds)->where('quantity_remaining', '>', 0)
            ->selectRaw('product_id, warehouse_id, SUM(quantity_remaining) as qty')
            ->groupBy('product_id', 'warehouse_id')->get();
        foreach ($rows as $r) {
            $sums[$r->product_id][$r->warehouse_id] = (float) $r->qty;
        }
        static::$pageCtx = [
            'entities' => static::orderedWarehouses(),
            'racks' => static::rackMap($productIds),
            'rules' => UnitConversion::query()->get(),
            'units' => Unit::all()->keyBy('id'),
            'sums' => $sums,
            'ids' => array_flip(is_array($productIds) ? $productIds : iterator_to_array($productIds)),
        ];
    }

    /**
     * K36: urut menurut kode gudang (bukan nama) agar urutan tidak berubah saat gudang diganti nama.
     * K95: rincian stok per GUDANG fisik (pemilik batch kini entitas terpisah, bukan lagi gudang).
     */
    public static function orderedWarehouses()
    {
        return Warehouse::query()->orderBy('code')->orderBy('id')->get();
    }

    /** K36: [product_id][warehouse_id] => RackLocation, satu query untuk sekumpulan produk. */
    public static function rackMap(iterable $productIds): array
    {
        $ids = is_array($productIds) ? $productIds : iterator_to_array($productIds);
        $map = [];
        $rows = ProductRack::with('rack')->whereIn('product_id', $ids)->whereNotNull('rack_location_id')
            ->get();
        foreach ($rows as $r) {
            if ($r->rack) {
                $map[$r->product_id][$r->warehouse_id] = $r->rack;
            }
        }
        return $map;
    }

    public function racks(): HasMany
    {
        return $this->hasMany(ProductRack::class);
    }

    public function getStockBreakdownAttribute(): array
    {
        $warehouses = static::$pageCtx['entities'] ?? static::orderedWarehouses();
        if ($warehouses->isEmpty()) {
            return [];
        }

        $baseUnitName = $this->baseUnit?->name ?? 'Pcs';
        $conversions = $this->resolveBreakdownConversions();

        // Use eager-loaded batches when available to avoid redundant queries
        $ctxSums = $this->ctxSums();
        $batches = $ctxSums !== null ? null
            : ($this->relationLoaded('stockBatches') ? $this->stockBatches : $this->stockBatches()->get());

        $ctx = static::$pageCtx;
        $racks = ($ctx !== null && isset($ctx['ids'][$this->id]) && isset($ctx['racks']))
            ? ($ctx['racks'][$this->id] ?? [])
            : (static::rackMap([$this->id])[$this->id] ?? []);

        $result = [];
        $totalPcs = (float) $this->total_stock;
        foreach ($warehouses as $warehouse) {
            $pcs = $batches === null
                ? (float) ($ctxSums[$warehouse->id] ?? 0)
                : (float) $batches->where('warehouse_id', $warehouse->id)->sum('quantity_remaining');

            // Gudang nonaktif disembunyikan, kecuali masih menyimpan stok (tampil bertanda).
            if (! $warehouse->is_active && $pcs <= 0) {
                continue;
            }

            // Compute qty + remainder for each applicable container unit
            $conversionEntries = [];
            foreach ($conversions as $conv) {
                $factor = $conv['factor']; // base units per container unit
                $qty = $pcs >= $factor ? (int) floor($pcs / $factor) : 0;
                $remainder = fmod($pcs, $factor);
                $conversionEntries[] = [
                    'unit'              => $conv['unit_name'],
                    'unit_id'           => $conv['unit_id'],
                    'unit_abbreviation' => $conv['unit_abbreviation'],
                    'qty'               => $qty,
                    'factor'            => (float) round($factor, 6),
                    'remainder'         => (float) round($remainder, 6),
                ];
            }

            $rack = $racks[$warehouse->id] ?? null;
            $result[] = [
                'warehouse_id' => $warehouse->id,
                'entity_id'   => $warehouse->entity_id, // kompatibilitas lama saja (bisa NULL); UI mencocokkan lewat warehouse_id
                'entity_name' => $warehouse->name . ($warehouse->is_active ? '' : ' (nonaktif)'),
                'pcs'         => $pcs,             // backward-compat alias for base_qty
                'base_qty'    => $pcs,
                'base_unit'   => $baseUnitName,
                'conversions' => $conversionEntries,
                'rack_code'   => $rack?->code,
                'image_url'   => $rack ? ($this->rack_image_url ?? $rack->image_url) : null, // K134: foto rak milik produk menimpa foto rak
            ];
        }
        return $result;
    }

    /**
     * Resolve the container-unit conversion rules that apply to this product's
     * stock breakdown.
     *
     * Resolution order (per requirement #3):
     *   1. Rules owned by this product (product_unit_conversions).
     *   2. Global rules (unit_conversions) when the product has none.
     *   3. Empty — no guesses.
     *
     * Each returned entry has:
     *   - unit_id / unit_name / unit_abbreviation
     *   - factor  = how many base_units make up 1 container unit
     *     (e.g. 12 for "1 Dus = 12 Pcs" when Pcs is the base unit)
     *
     * Chain support (requirement #4): if rules form an indirect path
     * such as Dus → Lusin → Pcs, the factor is computed by walking the
     * graph via BFS from the base unit. Only units *larger* than the base
     * unit (factor ≥ 1) are returned — smaller sub-units are not shown.
     * Inconsistent cycles are detected and rejected (returns []).
     */
    public function resolveBreakdownConversions(): array
    {
        $baseUnitId = $this->base_unit_id;
        if (!$baseUnitId) {
            return [];
        }

        // 1. Product-specific rules — priority
        $rules = $this->relationLoaded('unitConversions')
            ? $this->unitConversions
            : $this->unitConversions()->get();

        // 2. Global rules — fallback
        if ($rules->isEmpty()) {
            $rules = static::$pageCtx['rules'] ?? UnitConversion::query()->get();
        }

        if ($rules->isEmpty()) {
            return []; // nothing to convert — don't guess
        }

        // Load unit names/abbreviations in one query
        $unitIds = $rules->pluck('from_unit_id')
            ->merge($rules->pluck('to_unit_id'))
            ->unique()
            ->toArray();
        $units = static::$pageCtx['units'] ?? Unit::whereIn('id', $unitIds)->get()->keyBy('id');

        // Build bidirectional graph for BFS.
        // Rule "A → B, factor F" means 1 A = F B.
        //   A→B edge weight F  (multiply by F going A→B)
        //   B→A edge weight 1/F (multiply by 1/F going B→A)
        $graph = [];
        foreach ($rules as $rule) {
            $from = (int) $rule->from_unit_id;
            $to   = (int) $rule->to_unit_id;
            $factor = (float) $rule->conversion_factor;
            if ($factor <= 0 || $from === $to) {
                continue;
            }

            $graph[$from][] = [$to, $factor];
            $graph[$to][]   = [$from, 1.0 / $factor];
        }

        // BFS from base_unit.
        // bfsFactor[unitId] = how many `unitId` units equal 1 base_unit.
        // base_units_per_container = 1 / bfsFactor (for non-base units).
        $bfsFactor = [$baseUnitId => 1.0];
        $visited   = [$baseUnitId => true];
        $queue     = [$baseUnitId];
        $hasCycle  = false;

        while (!empty($queue)) {
            $current = (int) array_shift($queue);
            if (!isset($graph[$current])) {
                continue;
            }

            foreach ($graph[$current] as [$next, $edgeFactor]) {
                $expected = $bfsFactor[$current] * $edgeFactor;
                if (isset($visited[$next])) {
                    // Already visited — check for inconsistent factor (cycle)
                    if (abs($bfsFactor[$next] - $expected) > 1e-6) {
                        $hasCycle = true;
                    }
                    continue;
                }
                $bfsFactor[$next] = $expected;
                $visited[$next]   = true;
                $queue[]           = $next;
            }
        }

        if ($hasCycle) {
            return [];
        }

        // Collect units larger than the base unit (factor ≥ 1)
        $result = [];
        foreach ($bfsFactor as $unitId => $unitFactor) {
            if ($unitId === $baseUnitId || $unitFactor <= 0) {
                continue;
            }

            $baseUnitsPerContainer = 1.0 / $unitFactor;
            if ($baseUnitsPerContainer < 1) {
                continue; // skip units smaller than base (e.g. sub-units like Pcs when base is Dus)
            }

            $unit = $units[$unitId] ?? null;
            $result[] = [
                'unit_id'            => $unitId,
                'unit_name'          => $unit?->name ?? 'Unknown',
                'unit_abbreviation'  => $unit?->abbreviation,
                'factor'             => (float) round($baseUnitsPerContainer, 6),
            ];
        }

        // Smallest container first so remainder flows naturally to the next unit
        usort($result, fn($a, $b) => $a['factor'] <=> $b['factor']);

        return $result;
    }

    /**
     * K96b: satuan jual kasir = satuan dasar + satuan kemasan (1 DUS = 12 PCS). Satuan dasar selalu pertama.
     * Hanya bila produk punya konversi; tanpa konversi = [] (kasir tanpa pemilih satuan).
     *
     * @return array<int, array{unit_id:int, name:string, abbreviation:?string, factor:float}>
     */
    public function saleUnits(): array
    {
        $conv = $this->resolveBreakdownConversions();
        if (! $conv) {
            return [];
        }
        $out = [[
            'unit_id' => (int) $this->base_unit_id,
            'name' => $this->baseUnit?->name ?? 'Pcs',
            'abbreviation' => $this->baseUnit?->abbreviation,
            'factor' => 1.0,
        ]];
        foreach ($conv as $c) {
            $out[] = ['unit_id' => (int) $c['unit_id'], 'name' => $c['unit_name'], 'abbreviation' => $c['unit_abbreviation'], 'factor' => (float) $c['factor']];
        }

        return $out;
    }

    public function getImageUrlAttribute(): ?string
    {
        return static::mediaUrl($this->image_path);
    }

    /** K134: foto rak milik produk (kolom products.rack_image_path); null = pakai foto rak. */
    public function getRackImageUrlAttribute(): ?string
    {
        return static::mediaUrl($this->rack_image_path);
    }

    private static function mediaUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return url('/media/' . preg_replace('#^storage/#', '', ltrim($path, '/')));
    }


    // ========== Relationships ==========

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function rackLocation(): BelongsTo
    {
        return $this->belongsTo(RackLocation::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(ProductAlias::class);
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ProductUnitConversion::class);
    }

    public function motorcycleTypes(): BelongsToMany
    {
        return $this->belongsToMany(MotorcycleType::class, 'product_motorcycle_types');
    }

    public function substitutes(): BelongsToMany
    {
        return $this->belongsToMany(
            Product::class,
            'product_substitutes',
            'product_id',
            'substitute_product_id'
        );
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'product_suppliers')
            ->withPivot(['last_purchase_price', 'last_purchased_at'])
            ->withTimestamps();
    }

    public function bundle(): HasOne
    {
        return $this->hasOne(Bundle::class);
    }

    public function serviceBom(): HasMany
    {
        return $this->hasMany(ServiceBom::class, 'service_product_id');
    }

    public function stockBatches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(ProductDetail::class);
    }

    public function defaultDetail(): HasOne
    {
        return $this->hasOne(ProductDetail::class)->where('is_default', true);
    }

    // ========== Accessors ==========

    public function getFormattedPriceTiersAttribute(): array
    {
        return [
            'tier_1' => (float) $this->price_tier_1,
            'tier_2' => (float) $this->price_tier_2,
            'tier_3' => (float) $this->price_tier_3,
            'tier_4' => (float) $this->price_tier_4,
        ];
    }

    /** Per-entity stock sums preloaded for this product by the list endpoint, else null. */
    private function ctxSums(): ?array
    {
        $ctx = static::$pageCtx;
        return $ctx !== null && isset($ctx['ids'][$this->id]) ? ($ctx['sums'][$this->id] ?? []) : null;
    }

    public function getTotalStockAttribute(): float
    {
        if (($sums = $this->ctxSums()) !== null) {
            return (float) array_sum($sums);
        }
        return (float) $this->stockBatches()->sum('quantity_remaining');
    }

    /**
     * True when this product has an associated Bundle record (virtual bundle product).
     * Safe to read without N+1: only inspects the eager-loaded 'bundle' relation.
     */
    public function getIsBundleAttribute(): bool
    {
        if (!$this->relationLoaded('bundle')) {
            return false;
        }
        return $this->bundle !== null;
    }

    // ========== Price Code (Sandi Harga) ==========

    /**
     * Generate price code from HPP (average modal price).
     * Formula from Google Spreadsheet "Generator Sandi Harga":
     * Round up to nearest 1000 → divide by appropriate magnitude
     * → map digits 0-9 to letters (0→H,1→L,2→A,3→K,4→U,5→B,6→E,7→R,8→S,9→I)
     * → compress double letters (LL→L2, etc.) → append magnitude suffix (6/5/4).
     */
    public function getPriceCodeAttribute(): ?string
    {
        $value = $this->hpp;
        if ($value === null || $value === '') {
            return null;
        }

        $price = (float) $value;
        if ($price <= 0) {
            return null;
        }

        // Round UP to nearest 1000 (ceiling)
        $rounded = ceil($price / 1000) * 1000;

        // Determine number and magnitude
        if (fmod($rounded, 1000000) == 0) {
            $num = $rounded / 1000000;
            $suffix = '6';
        } elseif (fmod($rounded, 100000) == 0) {
            $num = $rounded / 100000;
            $suffix = '5';
        } elseif (fmod($rounded, 10000) == 0 && ($rounded / 10000) < 100) {
            $num = $rounded / 10000;
            $suffix = '4';
        } else {
            $num = $rounded / 1000;
            $suffix = '';
        }

        // Digit-to-letter mapping
        $map = ['H', 'L', 'A', 'K', 'U', 'B', 'E', 'R', 'S', 'I'];
        $code = '';
        foreach (str_split((string) $num) as $digit) {
            $code .= $map[(int) $digit];
        }

        // Compress double letters (LL→L2, AA→A2, etc.)
        $pairs = ['LL', 'AA', 'KK', 'UU', 'BB', 'EE', 'RR', 'SS', 'II', 'HH'];
        $replacements = ['L2', 'A2', 'K2', 'U2', 'B2', 'E2', 'R2', 'S2', 'I2', 'H2'];
        $code = str_replace($pairs, $replacements, $code);

        return 'KODE ' . $code . $suffix;
    }

    // ========== HPP Encryption ==========

    public function setHppAttribute($value): void
    {
        $this->attributes['hpp_encrypted'] = $value === null
            ? null
            : Crypt::encryptString((string) $value);
    }

    public function getHppAttribute(): ?string
    {
        $value = $this->attributes['hpp_encrypted'] ?? null;
        return $value ? Crypt::decryptString($value) : null;
    }

    /**
     * K214: satu-satunya penentu siapa yang boleh melihat modal = izin `lihat_harga_modal` (super_admin selalu).
     * moduleNames() di-cache per request, jadi tak ada query per baris produk.
     */
    public static function hppVisibleTo(?User $user): bool
    {
        return $user !== null && ($user->isSuperAdmin() || in_array('lihat_harga_modal', $user->moduleNames(), true));
    }

    /** Selain super_admin, pemegang izin harus memasukkan password admin untuk membuka tampilan Harga Modal. */
    public static function hppRequiresAdminUnlock(?User $user): bool
    {
        return $user !== null && ! $user->isSuperAdmin() && self::hppVisibleTo($user);
    }

    /** Harga Modal asli dikirim ke super_admin atau ke gudang/kasir yang sudah lolos verifikasi password admin di sesi ini. */
    public static function hppRevealedTo(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }
        if (! self::hppRequiresAdminUnlock($user)) {
            return false;
        }

        return (int) session('hpp_unlocked_until', 0) > time();
    }

    /** K178: saring produk yang belum punya kategori dan/atau merk (NULL, yatim, kosong, atau "-"). */
    public function scopeMissingMeta($query, string $mode): void
    {
        $missingCategory = function ($q) {
            $q->whereNull('products.category_id')
                ->orWhereDoesntHave('category', fn ($c) => $c->whereRaw("TRIM(COALESCE(name, '')) NOT IN ('', '-')"));
        };
        $missingBrand = function ($q) {
            $q->whereNull('products.brand_id')
                ->orWhereDoesntHave('brand', fn ($b) => $b->whereRaw("TRIM(COALESCE(name, '')) NOT IN ('', '-')"));
        };

        if ($mode === 'category') {
            $query->where($missingCategory);
        } elseif ($mode === 'brand') {
            $query->where($missingBrand);
        } elseif ($mode === 'both') {
            $query->where($missingCategory)->where($missingBrand);
        } elseif ($mode === 'any') {
            $query->where(fn ($q) => $q->where($missingCategory)->orWhere($missingBrand));
        }
    }

    // ========== Scopes ==========

    /**
     * K34/K65: every whitespace-separated word must match name/sku/search_text/keterangan(specification)/kata kunci/alias/barcode (AND),
     * ordered by relevance (exact code, exact name/alias, name prefix, name contains phrase) before
     * any existing ordering. LIKE per word because FULLTEXT is unreliable for 1-2 char words.
     */
    public function scopeSearch($query, string $term): void
    {
        $term = trim($term);
        if ($term === '') {
            return;
        }
        $esc = fn ($v) => '%' . addcslashes($v, '\\%_') . '%';

        foreach (preg_split('/\s+/', $term) as $word) {
            $like = $esc($word);
            $query->where(function ($q) use ($like) {
                $q->where('products.name', 'like', $like)
                    ->orWhere('products.sku', 'like', $like)
                    ->orWhere('products.search_text', 'like', $like)
                    ->orWhere('products.specification', 'like', $like) // K65: Keterangan
                    ->orWhere('products.keywords', 'like', $like)      // K65: Kata Kunci
                    ->orWhereExists(fn ($m) => $m->selectRaw('1')->from('brands')  // K96a: cari lewat nama merk
                        ->whereColumn('brands.id', 'products.brand_id')->where('brands.name', 'like', $like))
                    ->orWhereExists(fn ($a) => $a->selectRaw('1')->from('product_aliases')
                        ->whereColumn('product_aliases.product_id', 'products.id')->where('alias', 'like', $like))
                    ->orWhereExists(fn ($b) => $b->selectRaw('1')->from('product_barcodes')
                        ->whereColumn('product_barcodes.product_id', 'products.id')->where('barcode', 'like', $like));
            });
        }

        $base = $query->getQuery();
        $existing = $base->orders ?? [];
        $base->orders = null;
        $base->orderByRaw(
            'CASE WHEN products.sku = ? OR EXISTS (SELECT 1 FROM product_barcodes pb WHERE pb.product_id = products.id AND pb.barcode = ?) THEN 0'
            . ' WHEN products.name = ? OR EXISTS (SELECT 1 FROM product_aliases pa WHERE pa.product_id = products.id AND pa.alias = ?) THEN 1'
            . ' WHEN products.name LIKE ? THEN 2 WHEN products.name LIKE ? THEN 3 ELSE 4 END',
            [$term, $term, $term, $term, addcslashes($term, '\\%_') . '%', $esc($term)]
        );
        foreach ($existing as $o) {
            $base->orders[] = $o;
        }
        // later ->orderBy('name') calls append after the relevance rank
    }

    // ========== K213: kode produk terhapus ==========

    /** Kode produk terhapus diberi akhiran ini + id, supaya barcode & kode item aslinya bisa dipakai lagi. */
    public const DELETED_CODE_MARK = '~dihapus-';

    /** Kode seperti sebelum dihapus, untuk ditampilkan di dokumen lama. */
    public static function displayCode(?string $code): ?string
    {
        return $code === null ? null : preg_replace('/' . self::DELETED_CODE_MARK . '\d+$/', '', $code);
    }

    public function getSkuAttribute(?string $value): ?string
    {
        return static::displayCode($value);
    }

    /** Aman diulang. Query builder: kolom asli (bukan accessor), tanpa event. Hanya untuk produk yang sudah dihapus. */
    public static function releaseCodes(int $id): void
    {
        $suffix = self::DELETED_CODE_MARK . $id;
        foreach ([['products', 'sku', 'id'], ['product_barcodes', 'barcode', 'product_id']] as [$table, $column, $key]) {
            foreach (DB::table($table)->where($key, $id)->pluck($column, 'id') as $rowId => $code) {
                if (! str_ends_with($code, $suffix)) {
                    DB::table($table)->where('id', $rowId)->update([$column => mb_substr($code, 0, 255 - strlen($suffix)) . $suffix]);
                }
            }
        }
    }

    // ========== Boot ==========

    public const PRICE_TIERS = ['price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4'];

    /** Varian utama: yang is_default, kalau tidak ada id terkecil. */
    public function mainDetail(): ?ProductDetail
    {
        return $this->details()->orderByDesc('is_default')->orderBy('id')->first();
    }

    public static function generateSku(): string
    {
        return 'SKU-' . strtoupper(uniqid());
    }

    protected static function booted(): void
    {
        // Auto-generate SKU if empty (M2-B3)
        static::creating(function (Product $product) {
            if (empty($product->sku)) {
                $product->sku = static::generateSku();
            }
            $product->rebuildSearchText();
        });

        static::updating(function (Product $product) {
            $product->rebuildSearchText();
        });

        // K217: harga varian utama selalu ikut harga produk (harga yang dipakai kasir).
        static::updated(function (Product $product) {
            if ($product->wasChanged(self::PRICE_TIERS) && ($detail = $product->mainDetail())) {
                // query builder: tanpa event, jadi tidak berbalik ke ProductDetail::saving
                ProductDetail::whereKey($detail->id)->update(array_intersect_key($product->getAttributes(), array_flip(self::PRICE_TIERS)));
            }
        });

        // K213: hapus lewat model saja; $relasi->delete() (query) tidak memicu event ini.
        static::deleted(fn (Product $product) => static::releaseCodes($product->id));
    }

    /**
     * Rebuild the denormalized search_text column for FULLTEXT index (M2-B8).
     */
    public function rebuildSearchText(): void
    {
        $parts = [
            $this->name,
            $this->sku,
            $this->brand?->name,
            $this->category?->name,
        ];

        // Include aliases
        if ($this->relationLoaded('aliases')) {
            foreach ($this->aliases as $alias) {
                $parts[] = $alias->alias;
            }
        }

        // Include barcodes
        if ($this->relationLoaded('barcodes')) {
            foreach ($this->barcodes as $barcode) {
                $parts[] = $barcode->barcode;
            }
        }

        $this->attributes['search_text'] = implode(' ', array_filter($parts));
    }
}