<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\StockBatch;
use Illuminate\Support\Collection;

/**
 * K204 "Harga Modal Faktur": modal per pcs yang dihitung HANYA dari faktur pembelian (bon masuk).
 * Satu rumus untuk kartu produk, popup riwayat, kolom form penerimaan, detail bon, dan pencarian.
 * Hanya membaca: tidak pernah mengubah stok, batch, Harga Modal manual, maupun unit_cost (HPP penjualan).
 *
 * Rumus per pcs: (harga setelah semua potongan item) - porsi Potongan Faktur + (Biaya Lain / total pcs faktur)
 * + porsi PPN (hanya mode exclude; include = sudah ada di harga). Jumlah modal x pcs seluruh baris = total_akhir bon.
 */
class InvoiceCostService
{
    /** Batas rantai pindah gudang (TRF-n -> TRF-m -> ... -> batch bon) agar tidak berputar. */
    private const MAX_HOPS = 8;

    /**
     * Rumus murni. $lines = [key => ['total' => total baris setelah semua potongan item, 'pcs' => jumlah pcs]].
     * Mengembalikan per key (semua PER PCS): base, pot, biaya, ppn, modal (null bila pcs <= 0).
     * Potongan Faktur dan PPN dibagi sesuai nilai baris (sama dengan pembagian jurnal persediaan);
     * Biaya Lain dibagi rata per pcs (permintaan Ko). $pajakNominal hanya dipakai pada mode exclude.
     */
    public static function allocate(array $lines, float $pot, float $biaya, ?string $taxMode, float $pajakNominal): array
    {
        $sumTotal = 0.0;
        $sumPcs = 0.0;
        foreach ($lines as $l) {
            $sumTotal += (float) $l['total'];
            $sumPcs += max(0.0, (float) $l['pcs']);
        }

        $net = []; // nilai baris sesudah potongan faktur + biaya lain, sebelum PPN
        foreach ($lines as $k => $l) {
            $total = (float) $l['total'];
            $pcs = max(0.0, (float) $l['pcs']);
            $weight = $sumTotal > 0 ? $total / $sumTotal : ($sumPcs > 0 ? $pcs / $sumPcs : 0.0);
            $potShare = $pot * $weight;
            $biayaShare = $sumPcs > 0 ? $biaya * $pcs / $sumPcs : 0.0;
            $net[$k] = ['total' => $total, 'pcs' => $pcs, 'pot' => $potShare, 'biaya' => $biayaShare, 'net' => $total - $potShare + $biayaShare];
        }
        $taxable = array_sum(array_column($net, 'net'));
        $exclude = ($taxMode ?: 'exclude') === 'exclude';

        $out = [];
        foreach ($net as $k => $n) {
            if ($n['pcs'] <= 0) {
                $out[$k] = ['base' => null, 'pot' => null, 'biaya' => null, 'ppn' => null, 'modal' => null];
                continue;
            }
            $ppn = ($exclude && $taxable > 0) ? $pajakNominal * $n['net'] / $taxable : 0.0;
            $out[$k] = [
                'base'  => $n['total'] / $n['pcs'],
                'pot'   => $n['pot'] / $n['pcs'],
                'biaya' => $n['biaya'] / $n['pcs'],
                'ppn'   => $ppn / $n['pcs'],
                'modal' => ($n['net'] + $ppn) / $n['pcs'],
            ];
        }

        return $out;
    }

    /**
     * Modal per pcs setiap item sebuah bon: [item_id => ['pcs','harga','diskon','pot','biaya','ppn','modal']] (semua per pcs, 4 desimal).
     * harga - diskon - pot + biaya + ppn = modal. Dipakai detail bon dan popup.
     */
    public function forReceiving(GoodsReceiving $receiving, ?Collection $items = null): array
    {
        $items ??= $receiving->items()->orderBy('id')->get();
        $lines = [];
        foreach ($items as $it) {
            $lines[$it->id] = ['total' => (float) $it->total_price, 'pcs' => $this->pcs($it)];
        }
        $alloc = self::allocate($lines, (float) $receiving->pot_faktur, (float) $receiving->biaya_lain, $receiving->tax_mode, (float) $receiving->pajak_nominal);

        $rows = [];
        foreach ($items as $it) {
            $a = $alloc[$it->id];
            $pcs = $this->pcs($it);
            $r4 = fn ($v) => $v === null ? null : round($v, 4);
            $rows[$it->id] = [
                'pcs'    => $pcs,
                'harga'  => $pcs > 0 ? round((float) $it->purchase_price * (float) $it->quantity / $pcs, 4) : null,
                'diskon' => $pcs > 0 ? round((float) $it->purchase_price * (float) $it->quantity / $pcs - $a['base'], 4) : null,
                'pot'    => $r4($a['pot']),
                'biaya'  => $r4($a['biaya']),
                'ppn'    => $r4($a['ppn']),
                'modal'  => $r4($a['modal']),
            ];
        }

        return $rows;
    }

    /**
     * Harga Modal Faktur beberapa produk sekaligus: modal per pcs TERTINGGI (K208) di antara
     * lapisan faktur yang stoknya masih ada. null = tidak ada (belum pernah difaktur, hanya Saldo Awal / Item Masuk, atau lapisan faktur habis).
     *
     * @return array<int, float|null>
     */
    public function activeCosts(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        $out = array_fill_keys($productIds, null);
        if (! $productIds) {
            return $out;
        }

        $layers = $this->layers($productIds, false);
        $ctx = $this->context($layers);
        foreach ($layers->groupBy('product_id') as $pid => $group) {
            $out[$pid] = $this->layerRow($this->activeLayer($group, $ctx), $ctx)['modal'] ?? null;
        }

        return $out;
    }

    /**
     * K210: urutan potong stok lapisan faktur di antara $batchIds: modal per pcs tertinggi dulu, seri = yang tertua
     * (sama dengan activeLayer). Batch tanpa faktur / modal tak terhitung tidak ikut. Sisa stok tidak disaring:
     * pemanggil (FifoStockService) sudah memilih batchnya, termasuk yang 0 saat simulasi ubah bon.
     *
     * @return array<int, float> batch_id => modal, sudah berurutan
     */
    public function modalByBatch(int $productId, array $batchIds): array
    {
        $layers = $this->layers([$productId], false, $batchIds);
        $ctx = $this->context($layers);
        $out = [];
        foreach ($layers as $l) {
            $modal = $this->layerRow($l, $ctx)['modal'] ?? null;
            if ($modal !== null) {
                $out[$l['batch_id']] = $modal;
            }
        }
        arsort($out); // stabil: modal sama tetap urut tertua

        return $out;
    }

    /**
     * Riwayat + perhitungan satu produk untuk popup.
     * layers = lapisan faktur (yang masih ada stok dulu, lalu paling baru yang habis); calculation = langkah hitung lapisan aktif.
     */
    public function productHistory(int $productId): array
    {
        $layers = $this->layers([$productId], true);
        $ctx = $this->context($layers);
        $active = $this->activeLayer($layers, $ctx);
        $warehouses = \App\Models\Warehouse::whereIn('id', $layers->pluck('warehouse_id')->filter()->unique())->pluck('name', 'id');

        $rows = $layers->map(function ($l) use ($ctx, $active, $warehouses) {
            $r = $this->layerRow($l, $ctx);
            $rec = $ctx['receivings'][$l['receiving_id']];

            return [
                'batch_id'       => $l['batch_id'],
                'active'         => $active !== null && $active['batch_id'] === $l['batch_id'],
                'received_date'  => $rec->received_date?->format('d/m/Y'),
                'no_faktur'      => $rec->no_faktur ?: $rec->receipt_number,
                'receipt_number' => $rec->receipt_number,
                'supplier'       => $rec->supplier?->name ?? '-',
                'warehouse'      => $warehouses[$l['warehouse_id']] ?? '-',
                'qty_in'         => $l['qty_in'],
                'qty_left'       => $l['qty_left'],
                'modal'          => $r['modal'] ?? null,
            ];
        })->values()->all();

        return [
            'product_id'  => $productId,
            'cost'        => $active ? ($this->layerRow($active, $ctx)['modal'] ?? null) : null,
            'layers'      => $rows,
            'calculation' => $active ? $this->explain($active, $ctx) : null,
        ];
    }

    // ───────────────────────── internal ─────────────────────────

    /** K208: lapisan aktif = modal per pcs tertinggi di antara yang masih ada stok; seri = yang tertua ($layers sudah urut tertua). */
    private function activeLayer(Collection $layers, array $ctx): ?array
    {
        $best = null;
        $bestModal = -INF;
        foreach ($layers as $l) {
            if ($l['qty_left'] <= 0) {
                continue;
            }
            $modal = $this->layerRow($l, $ctx)['modal'] ?? null;
            if ($best === null || ($modal !== null && $modal > $bestModal)) {
                $best = $l;
                $bestModal = $modal ?? -INF;
            }
        }

        return $best;
    }

    private function pcs(GoodsReceivingItem $it): float
    {
        return (float) ($it->quantity_in_base_unit ?: $it->quantity);
    }

    private static function transferSource(StockBatch $b): ?int
    {
        return preg_match('/^TRF-(\d+)$/', (string) $b->batch_code, $m) ? (int) $m[1] : null;
    }

    /**
     * Lapisan faktur satu/lebih produk, urut tanggal faktur lalu id batch.
     * Lapisan = batch yang ber-receiving_id, atau hasil pindah gudang (batch_code TRF-n) yang ditelusuri sampai batch bon asalnya.
     * Batch Saldo Awal (entitas kind opening), Item Masuk, opname, dan penyesuaian tidak ber-receiving_id sehingga tidak ikut.
     *
     * @return Collection<int, array>
     */
    private function layers(array $productIds, bool $withExhausted, ?array $onlyIds = null): Collection
    {
        $cols = ['id', 'product_id', 'warehouse_id', 'entity_id', 'receiving_id', 'batch_code', 'quantity_received', 'quantity_remaining', 'received_at'];
        $mine = StockBatch::whereIn('product_id', $productIds)
            ->where(fn ($q) => $q->whereNotNull('receiving_id')->orWhere('batch_code', 'like', 'TRF-%'))
            ->when($onlyIds !== null, fn ($q) => $q->whereIn('id', $onlyIds))
            ->when($onlyIds === null && ! $withExhausted, fn ($q) => $q->where('quantity_remaining', '>', 0))
            ->get($cols);

        // Telusuri rantai pindah gudang: ambil batch sumbernya (maks MAX_HOPS tingkat).
        $known = $mine->keyBy('id');
        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            $need = [];
            foreach ($known as $b) {
                $src = (! $b || $b->receiving_id) ? null : self::transferSource($b);
                if ($src && ! $known->has($src)) {
                    $need[$src] = true;
                }
            }
            if (! $need) {
                break;
            }
            foreach (StockBatch::whereIn('id', array_keys($need))->get($cols) as $s) {
                $known->put($s->id, $s);
            }
            foreach (array_keys($need) as $id) {
                $known->has($id) || $known->put($id, null); // sumber sudah dihapus: jangan dicari lagi
            }
        }

        $openingIds = Entity::where('kind', Entity::KIND_OPENING)->pluck('id')->all();
        $rows = [];
        foreach ($mine as $b) {
            $origin = $b;
            for ($i = 0; $i <= self::MAX_HOPS && $origin && ! $origin->receiving_id; $i++) {
                $src = self::transferSource($origin);
                $origin = $src ? $known->get($src) : null;
            }
            if (! $origin || ! $origin->receiving_id || in_array($b->entity_id, $openingIds, true) || in_array($origin->entity_id, $openingIds, true)) {
                continue;
            }
            $rows[] = [
                'batch_id'     => (int) $b->id,
                'origin_id'    => (int) $origin->id,
                'product_id'   => (int) $b->product_id,
                'warehouse_id' => $b->warehouse_id ? (int) $b->warehouse_id : null,
                'receiving_id' => (int) $origin->receiving_id,
                'qty_in'       => (float) $b->quantity_received,
                'qty_left'     => (float) $b->quantity_remaining,
                'transferred'  => $origin->id !== $b->id,
            ];
        }

        $recs = GoodsReceiving::whereIn('id', array_unique(array_column($rows, 'receiving_id')))->get(['id', 'received_date'])->keyBy('id');
        $layers = collect($rows)
            ->filter(fn ($r) => $recs->has($r['receiving_id'])) // bon sudah terhapus: lapisan yatim tidak dihitung
            ->map(fn ($r) => $r + ['sort_date' => (string) $recs[$r['receiving_id']]->received_date?->toDateString()])
            ->sort(fn ($a, $b) => [$a['sort_date'], $a['batch_id']] <=> [$b['sort_date'], $b['batch_id']])
            ->values();

        if ($withExhausted) { // popup: semua yang masih ada stok + 10 yang habis paling baru
            $left = $layers->filter(fn ($l) => $l['qty_left'] > 0);
            $gone = $layers->filter(fn ($l) => $l['qty_left'] <= 0)->slice(-10);
            $layers = $left->concat($gone)->sort(fn ($a, $b) => [$a['sort_date'], $a['batch_id']] <=> [$b['sort_date'], $b['batch_id']])->values();
        }

        return $layers;
    }

    /** Data bon + item + urutan batch per (bon, produk) untuk lapisan-lapisan ini; satu kali query per jenis. */
    private function context(Collection $layers): array
    {
        $rids = $layers->pluck('receiving_id')->unique()->values()->all();
        $receivings = GoodsReceiving::with('supplier:id,name')->whereIn('id', $rids)->get()->keyBy('id');
        $items = GoodsReceivingItem::with('unit:id,name,abbreviation')->whereIn('receiving_id', $rids)->orderBy('id')->get()->groupBy('receiving_id');
        $rows = [];
        foreach ($receivings as $rid => $rec) {
            $rows[$rid] = $this->forReceiving($rec, $items->get($rid, collect()));
        }
        // item ke-n sebuah produk dalam bon <-> batch ke-n produk itu (dibuat berurutan; pola yang sama dengan ReceivingEditController)
        $order = [];
        StockBatch::whereIn('receiving_id', $rids)->whereIn('product_id', $layers->pluck('product_id')->unique()->all())
            ->orderBy('id')->get(['id', 'receiving_id', 'product_id'])
            ->each(function ($b) use (&$order) {
                $order[$b->receiving_id][$b->product_id][] = (int) $b->id;
            });

        return ['receivings' => $receivings, 'items' => $items, 'rows' => $rows, 'order' => $order];
    }

    /** Baris perhitungan item yang berpasangan dengan batch bon asal lapisan (selisih jumlah item/batch: rata-rata berbobot pcs). */
    private function layerRow(array $layer, array $ctx): array
    {
        return $this->itemFor($layer, $ctx)[1] ?? [];
    }

    private function itemFor(array $layer, array $ctx): array
    {
        $mine = ($ctx['items']->get($layer['receiving_id']) ?? collect())->where('product_id', $layer['product_id'])->values();
        if ($mine->isEmpty()) {
            return [null, null];
        }
        $idx = array_search($layer['origin_id'], $ctx['order'][$layer['receiving_id']][$layer['product_id']] ?? [], true);
        if ($idx !== false && isset($mine[$idx])) {
            $it = $mine[$idx];

            return [$it, $ctx['rows'][$layer['receiving_id']][$it->id]];
        }
        // pasangan tak ditemukan: rata-rata berbobot pcs semua baris produk ini di bon tsb
        $pcs = 0.0;
        $sum = 0.0;
        foreach ($mine as $it) {
            $r = $ctx['rows'][$layer['receiving_id']][$it->id];
            if ($r['modal'] !== null) {
                $pcs += $r['pcs'];
                $sum += $r['modal'] * $r['pcs'];
            }
        }

        return [null, $pcs > 0 ? ['modal' => round($sum / $pcs, 4)] : null];
    }

    /** Langkah hitung lapisan aktif (semua nilai per pcs). */
    private function explain(array $layer, array $ctx): array
    {
        [$it, $r] = $this->itemFor($layer, $ctx);
        $rec = $ctx['receivings'][$layer['receiving_id']];
        if (! $it || empty($r['pcs'])) {
            return ['available' => false, 'modal' => $r['modal'] ?? null, 'steps' => []];
        }
        $mode = $rec->tax_mode ?: 'exclude';
        $disc = collect([$it->discount_percent, $it->second_discount_percent, $it->third_discount_percent, $it->fourth_discount_percent])
            ->filter(fn ($d) => (float) $d > 0)->map(fn ($d) => rtrim(rtrim(number_format((float) $d, 2, ',', '.'), '0'), ',') . '%')->implode(' + ');
        $unit = $it->unit?->abbreviation ?: $it->unit?->name ?: 'satuan';
        $totalPcs = (float) ($ctx['items']->get($rec->id) ?? collect())->sum(fn ($x) => $this->pcs($x));
        $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');

        return [
            'available'      => true,
            'receipt_number' => $rec->receipt_number,
            'no_faktur'      => $rec->no_faktur,
            'tax_mode'       => $mode,
            'pcs'            => $r['pcs'],
            'modal'          => $r['modal'],
            'steps'          => [
                ['label' => 'Harga beli per pcs', 'sign' => '', 'value' => $r['harga'],
                    'note' => 'Faktur: ' . $fmt($it->quantity) . ' ' . $unit . ' x Rp ' . $fmt($it->purchase_price) . ' = ' . $fmt($r['pcs']) . ' pcs'],
                ['label' => 'Potongan item' . ($disc !== '' ? ' (' . $disc . ')' : ''), 'sign' => '-', 'value' => $r['diskon'], 'note' => $disc === '' ? 'Tanpa potongan item' : 'Potongan bertingkat dihitung berurutan'],
                ['label' => 'Potongan faktur (porsi)', 'sign' => '-', 'value' => $r['pot'], 'note' => 'Rp ' . $fmt($rec->pot_faktur) . ' dibagi sesuai nilai barang'],
                ['label' => 'Biaya lain (rata per pcs)', 'sign' => '+', 'value' => $r['biaya'], 'note' => 'Rp ' . $fmt($rec->biaya_lain) . ' / ' . $fmt($totalPcs) . ' pcs seluruh faktur'],
                ['label' => 'PPN', 'sign' => '+', 'value' => $r['ppn'],
                    'note' => match ($mode) {
                        'include' => 'Harga sudah termasuk PPN, tidak ditambah lagi',
                        'non'     => 'Faktur tanpa PPN',
                        default   => 'PPN Rp ' . $fmt($rec->pajak_nominal) . ' ditambahkan, dibagi sesuai nilai barang',
                    }],
                ['label' => 'Harga Modal Faktur per pcs', 'sign' => '=', 'value' => $r['modal'], 'note' => ''],
            ],
        ];
    }
}
