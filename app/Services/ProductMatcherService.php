<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProductMatcherService
{
    /**
     * Match a single import row against the product master.
     *
     * @param array{kode_item:?string, barcode:?string, judul_item:?string, nama_item:?string} $row
     * @return array{
     *   status: 'cocok'|'ambigu'|'tidak_cocok',
     *   matched_via: 'barcode'|'sku'|'barcode_di_kode_item'|'alias'|null,
     *   product: array{id:int, sku:string, name:string}|null,
     *   product_detail: array{id:int, title:?string, barcode:?string}|null,
     *   varian_kandidat: array<int, array{id:int, title:?string, barcode:?string}>,
     *   catatan: string
     * }
     */
    public function match(array $row): array
    {
        return $this->resolve($row, $this->buildMaps([$row]));
    }

    /**
     * Bulk match: collect all codes/barcodes once (whereIn), resolve in memory.
     *
     * Kunci hasil = indeks baris masukan.
     *
     * @param array<int, array{kode_item:?string, barcode:?string, judul_item:?string, nama_item:?string}> $rows
     * @return array<int, array{
     *   status: 'cocok'|'ambigu'|'tidak_cocok',
     *   matched_via: 'barcode'|'sku'|'barcode_di_kode_item'|'alias'|null,
     *   product: array{id:int, sku:string, name:string}|null,
     *   product_detail: array{id:int, title:?string, barcode:?string}|null,
     *   varian_kandidat: array<int, array{id:int, title:?string, barcode:?string}>,
     *   catatan: string
     * }>
     */
    public function matchMany(array $rows): array
    {
        $maps = $this->buildMaps($rows);
        $results = [];
        foreach ($rows as $idx => $row) {
            $results[$idx] = $this->resolve($row, $maps);
        }

        return $results;
    }

    /**
     * Build in-memory lookup maps from the barcodes/kode_item values found in $rows.
     * One query per table via whereIn — never per row.
     *
     * @return array{
     *   products: \Illuminate\Support\Collection<int, array{id:int, sku:string, name:string}>,
     *   byBarcode: array<string, array{product_id:int, product_detail_id:int|null, barcode:string}>,
     *   bySku: array<string, int>,
     *   byAlias: array<string, int>,
     *   detailById: array<int, array{id:int, product_id:int, title:string|null}>,
     *   variants: array<int, array<int, array{id:int, title:?string, barcode:?string}>>,
     * }
     */
    protected function buildMaps(array $rows): array
    {
        // Keys used to look up barcodes: the barcode field AND kode_item (2b treats kode_item as a barcode).
        $codeKeys = [];
        foreach ($rows as $r) {
            $bc = $this->clean($r['barcode'] ?? null);
            if ($bc !== null) {
                $codeKeys[strtolower($bc)] = $bc;
            }
            $kb = $this->clean($r['kode_item'] ?? null);
            if ($kb !== null) {
                $codeKeys[strtolower($kb)] = $kb;
            }
        }

        $byBarcode = [];
        $productIds = [];
        if (! empty($codeKeys)) {
            $bcRows = DB::table('product_barcodes')
                ->select('product_id', 'product_detail_id', 'barcode')
                ->whereIn(DB::raw('LOWER(TRIM(barcode))'), array_keys($codeKeys))
                ->get();
            foreach ($bcRows as $b) {
                $key = strtolower(trim((string) $b->barcode));
                $byBarcode[$key] = [
                    'product_id' => $b->product_id,
                    'product_detail_id' => $b->product_detail_id,
                    'barcode' => $b->barcode,
                ];
                $productIds[] = $b->product_id;
            }
        }

        $bySku = [];
        if (! empty($codeKeys)) {
            $skuRows = DB::table('products')
                ->select('id', 'sku', 'name')
                ->whereIn(DB::raw('LOWER(TRIM(sku))'), array_keys($codeKeys))
                ->get();
            foreach ($skuRows as $p) {
                $bySku[strtolower(trim((string) $p->sku))] = $p->id;
                $productIds[] = $p->id;
            }
        }

        $byAlias = [];
        if (! empty($codeKeys)) {
            $aliasRows = DB::table('product_aliases')
                ->select('product_id', 'alias')
                ->whereIn(DB::raw('LOWER(TRIM(alias))'), array_keys($codeKeys))
                ->get();
            foreach ($aliasRows as $a) {
                $byAlias[strtolower(trim((string) $a->alias))] = $a->product_id;
                $productIds[] = $a->product_id;
            }
        }

        $productIds = array_values(array_unique(array_filter($productIds)));

        $products = collect();
        if (! empty($productIds)) {
            $products = DB::table('products')
                ->select('id', 'sku', 'name')
                ->whereIn('id', $productIds)
                ->get()
                ->map(fn ($p) => ['id' => (int) $p->id, 'sku' => (string) $p->sku, 'name' => (string) $p->name])
                ->keyBy('id');
        }

        $detailById = [];
        $variants = [];
        if (! empty($productIds)) {
            $detailRows = DB::table('product_details')
                ->select('id', 'product_id', 'title')
                ->whereIn('product_id', $productIds)
                ->orderBy('is_default', 'desc')
                ->orderBy('id')
                ->get();

            foreach ($detailRows as $d) {
                $detailById[$d->id] = [
                    'id' => (int) $d->id,
                    'product_id' => (int) $d->product_id,
                    'title' => $d->title,
                ];
            }

            // One barcode per detail (first) for display / variant selection.
            $bcByDetail = [];
            $detailIds = $detailRows->pluck('id')->all();
            if (! empty($detailIds)) {
                foreach (
                    DB::table('product_barcodes')
                        ->select('product_detail_id', 'barcode')
                        ->whereIn('product_detail_id', $detailIds)
                        ->get() as $b
                ) {
                    if (! isset($bcByDetail[$b->product_detail_id])) {
                        $bcByDetail[$b->product_detail_id] = $b->barcode;
                    }
                }
            }

            foreach ($detailRows as $d) {
                $variants[(int) $d->product_id][] = [
                    'id' => (int) $d->id,
                    'title' => $d->title,
                    'barcode' => $bcByDetail[$d->id] ?? null,
                ];
            }
        }

        return [
            'products' => $products,
            'byBarcode' => $byBarcode,
            'bySku' => $bySku,
            'byAlias' => $byAlias,
            'detailById' => $detailById,
            'variants' => $variants,
        ];
    }

    /**
     * Core resolution logic shared by match() and matchMany().
     *
     * @param array{products: \Illuminate\Support\Collection, byBarcode: array, bySku: array, byAlias: array, detailById: array, variants: array} $maps
     * @return array{status: string, matched_via: ?string, product: ?array, product_detail: ?array, varian_kandidat: array, catatan: string}
     */
    protected function resolve(array $row, array $maps): array
    {
        $kb = $this->clean($row['kode_item'] ?? null);
        $bc = $this->clean($row['barcode'] ?? null);
        $jt = $this->clean($row['judul_item'] ?? null);
        $nm = $this->clean($row['nama_item'] ?? null);

        $productShape = static fn (?array $p): ?array => $p === null
            ? null
            : ['id' => (int) $p['id'], 'sku' => (string) $p['sku'], 'name' => (string) $p['name']];

        // ---- Phase A: direct barcode ----
        if ($bc !== null) {
            $bk = strtolower($bc);
            if (isset($maps['byBarcode'][$bk])) {
                $rec = $maps['byBarcode'][$bk];
                $product = $maps['products'][$rec['product_id']] ?? null;
                $pdid = $rec['product_detail_id'];
                $detail = null;
                if ($pdid !== null && isset($maps['detailById'][$pdid])) {
                    $d = $maps['detailById'][$pdid];
                    $detail = ['id' => (int) $d['id'], 'title' => $d['title'], 'barcode' => $bc];
                }
                $catatan = '';
                if ($product !== null && $kb !== null
                    && strtolower(trim((string) $product['sku'])) !== strtolower(trim($kb))) {
                    $catatan .= "Peringatan: kode_item '{$kb}' tidak cocok dengan SKU '{$product['sku']}' produk yang ditemukan lewat barcode.";
                }
                $catatan .= $this->namaWarning($product['name'] ?? '', $nm);
                return [
                    'status' => 'cocok',
                    'matched_via' => 'barcode',
                    'product' => $productShape($product),
                    'product_detail' => $detail,
                    'varian_kandidat' => [],
                    'catatan' => $catatan,
                ];
            }
        }

        // ---- Phase B: match kode_item (sku -> barcode_di_kode_item -> alias) ----
        $product = null;
        $variant = null;
        $via = null;

        if ($kb !== null) {
            $kk = strtolower($kb);
            if (isset($maps['bySku'][$kk])) {
                $pid = $maps['bySku'][$kk];
                $product = $maps['products'][$pid] ?? null;
                $via = 'sku';
            } elseif (isset($maps['byBarcode'][$kk])) {
                // kode_item is actually a registered barcode.
                $rec = $maps['byBarcode'][$kk];
                $pid = $rec['product_id'];
                $pdid = $rec['product_detail_id'];
                $product = $maps['products'][$pid] ?? null;
                $d = ($pdid !== null && isset($maps['detailById'][$pdid])) ? $maps['detailById'][$pdid] : null;
                if ($d !== null) {
                    $variant = ['id' => (int) $d['id'], 'title' => $d['title'], 'barcode' => $kb];
                }
                $via = 'barcode_di_kode_item';
            } elseif (isset($maps['byAlias'][$kk])) {
                $pid = $maps['byAlias'][$kk];
                $product = $maps['products'][$pid] ?? null;
                $via = 'alias';
            }
        }

        // ---- Phase C: product not found ----
        if ($product === null) {
            $sought = [];
            if ($kb !== null) {
                $sought[] = "kode_item='{$kb}'";
            }
            if ($bc !== null) {
                $sought[] = "barcode='{$bc}'";
            }
            $context = $nm !== null ? " (nama_item='{$nm}')" : '';
            return [
                'status' => 'tidak_cocok',
                'matched_via' => null,
                'product' => null,
                'product_detail' => null,
                'varian_kandidat' => [],
                'catatan' => 'Tidak cocok: tidak ditemukan produk untuk '
                    . implode('; ', $sought !== [] ? $sought : ['(kosong)']) . $context,
            ];
        }

        // ---- Variant already resolved via barcode_di_kode_item (2b) ----
        if ($variant !== null) {
            return [
                'status' => 'cocok',
                'matched_via' => $via,
                'product' => $productShape($product),
                'product_detail' => $variant,
                'varian_kandidat' => [],
                'catatan' => $this->namaWarning($product['name'] ?? '', $nm),
            ];
        }

        // ---- Phase D: choose variant ----
        $pid = $product['id'];
        $variants = $maps['variants'][$pid] ?? [];

        // 4e: no variants at all.
        if (empty($variants)) {
            return [
                'status' => 'cocok',
                'matched_via' => $via,
                'product' => $productShape($product),
                'product_detail' => null,
                'varian_kandidat' => [],
                'catatan' => "Produk ditemukan (via {$via}) tetapi tidak memiliki varian/detail." . $this->namaWarning($product['name'] ?? '', $nm),
            ];
        }

        // Pre-compute which provided hints actually match a variant.
        [$bcMatched, $jtMatched] = $this->variantHintsMatch($variants, $bc, $jt);

        $chosen = $this->pickVariant($variants, $bc, $jt);
        $count = count($variants);

        if ($chosen !== null) {
            // A variant was selected. Warn about any *provided* hint that did not match.
            $catatan = '';
            if ($bc !== null && ! $bcMatched) {
                $catatan .= "Peringatan: barcode '{$bc}' tidak cocok dengan varian yang dipilih.";
            }
            if ($jt !== null && ! $jtMatched) {
                $catatan .= "Peringatan: judul_item '{$jt}' tidak cocok dengan varian yang dipilih.";
            }
            $catatan .= $this->namaWarning($product['name'] ?? '', $nm);
            return [
                'status' => 'cocok',
                'matched_via' => $via,
                'product' => $productShape($product),
                'product_detail' => $chosen,
                'varian_kandidat' => [],
                'catatan' => $catatan,
            ];
        }

        // No variant could be chosen.
        if ($count === 1) {
            // Shouldn't normally happen (4c always returns the lone variant), but keep safe.
            $v = $variants[0];
            $catatan = '';
            if ($bc !== null) {
                $catatan .= "Peringatan: barcode '{$bc}' tidak cocok dengan varian yang tersedia.";
            }
            if ($jt !== null) {
                $catatan .= "Peringatan: judul_item '{$jt}' tidak cocok dengan varian yang tersedia.";
            }
            $catatan .= $this->namaWarning($product['name'] ?? '', $nm);
            return [
                'status' => 'cocok',
                'matched_via' => $via,
                'product' => $productShape($product),
                'product_detail' => ['id' => (int) $v['id'], 'title' => $v['title'], 'barcode' => $v['barcode']],
                'varian_kandidat' => [],
                'catatan' => $catatan,
            ];
        }

        // >1 variant, none matched -> ambiguous; operator must choose from all variants.
        $candidates = array_values($variants);
        $sought = [];
        if ($bc !== null) {
            $sought[] = "barcode='{$bc}'";
        }
        if ($jt !== null) {
            $sought[] = "judul_item='{$jt}'";
        }
        $detail = $sought !== []
            ? " " . implode('; ', $sought) . " tidak cocok dengan varian mana pun dari {$count} varian produk {$product['sku']}; pilih varian secara manual."
            : " barcode dan judul_item kosong — harus pilih varian (harga tiap varian bisa berbeda).";
        $catatan = "Produk ditemukan (via {$via}) memiliki {$count} varian," . $detail . $this->namaWarning($product['name'] ?? '', $nm);

        return [
            'status' => 'ambigu',
            'matched_via' => $via,
            'product' => $productShape($product),
            'product_detail' => null,
            'varian_kandidat' => $candidates,
            'catatan' => $catatan,
        ];
    }

    /**
     * Pick a single variant following priority:
     *   a. barcode (if not already resolved by Phase A)
     *   b. judul_item: exact title, then LIKE (single match only)
     *   c. the only variant when the product has exactly one
     * Returns null when no single variant can be chosen.
     *
     * @param array<int, array{id:int, title:?string, barcode:?string}> $variants
     */
    protected function pickVariant(array $variants, ?string $barcode, ?string $judul): ?array
    {
        // 4a: barcode.
        if ($barcode !== null) {
            $bk = strtolower($barcode);
            foreach ($variants as $v) {
                if ($v['barcode'] !== null && strtolower($v['barcode']) === $bk) {
                    return ['id' => (int) $v['id'], 'title' => $v['title'], 'barcode' => $v['barcode']];
                }
            }
        }

        // 4b: judul exact, then LIKE.
        if ($judul !== null) {
            $jl = strtolower($judul);
            foreach ($variants as $v) {
                if ($v['title'] !== null && strtolower($v['title']) === $jl) {
                    return ['id' => (int) $v['id'], 'title' => $v['title'], 'barcode' => $v['barcode']];
                }
            }
            $like = [];
            foreach ($variants as $v) {
                if ($v['title'] !== null && stripos($v['title'], $jl) !== false) {
                    $like[] = ['id' => (int) $v['id'], 'title' => $v['title'], 'barcode' => $v['barcode']];
                }
            }
            // Multiple LIKE hits -> cannot guess, leave to the caller.
            if (count($like) === 1) {
                return $like[0];
            }
        }

        // 4c: single variant.
        if (count($variants) === 1) {
            $v = $variants[0];
            return ['id' => (int) $v['id'], 'title' => $v['title'], 'barcode' => $v['barcode']];
        }

        return null;
    }

    /**
     * Determine whether the provided barcode/judul_item hint matches any variant.
     *
     * @param array<int, array{id:int, title:?string, barcode:?string}> $variants
     * @return array{0:bool, 1:bool} [barcodeMatched, judulMatched]
     */
    protected function variantHintsMatch(array $variants, ?string $barcode, ?string $judul): array
    {
        $bcMatched = false;
        if ($barcode !== null) {
            $bk = strtolower($barcode);
            foreach ($variants as $v) {
                if ($v['barcode'] !== null && strtolower($v['barcode']) === $bk) {
                    $bcMatched = true;
                    break;
                }
            }
        }

        $jtMatched = false;
        if ($judul !== null) {
            $jl = strtolower($judul);
            foreach ($variants as $v) {
                if ($v['title'] !== null && strtolower($v['title']) === $jl) {
                    $jtMatched = true;
                    break;
                }
            }
            if (! $jtMatched) {
                foreach ($variants as $v) {
                    if ($v['title'] !== null && stripos($v['title'], $jl) !== false) {
                        $jtMatched = true;
                        break;
                    }
                }
            }
        }

        return [$bcMatched, $jtMatched];
    }

    /**
     * Warn (never reject) when nama_item shares no significant word (>=4 letters)
     * with the product name. Returns '' when there is nothing to warn about.
     */
    protected function namaWarning(string $productName, ?string $namaItem): string
    {
        if ($namaItem === null || $namaItem === '') {
            return '';
        }

        $prodWords = $this->words($productName);
        $itemWords = $this->words($namaItem);

        // Without comparable vocabularies we cannot infer a mismatch; stay quiet.
        if ($prodWords === [] || $itemWords === []) {
            return '';
        }

        if (empty(array_intersect($prodWords, $itemWords))) {
            return " Peringatan: nama_item '{$namaItem}' tidak berbagi kata bermakna (>=4 huruf) dengan nama produk '{$productName}'.";
        }

        return '';
    }

    /**
     * Extract significant words (>=4 letters), lowercased, unique.
     */
    protected function words(string $s): array
    {
        preg_match_all('/[\p{L}]{4,}/u', $s, $m);
        if (empty($m[0])) {
            return [];
        }

        return array_values(array_unique(array_map('strtolower', $m[0])));
    }

    /** Trim a string value; treat null/empty as null. */
    protected function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $t = trim($value);

        return $t === '' ? null : $t;
    }
}
