<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Sale;
use App\Models\SalesReturn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K95f: Laporan Mutasi per Entitas. Membaca batch_movements (K95b), intercompany_entries (K95d)
 * dan jurnal ABC. Method aggregate() dan allocate() murni (tanpa DB) agar bisa diuji.
 */
class EntityMutationReportService
{
    /** Jenis gerakan yang mengimbangi penjualan (dilaporkan netto di kolom penjualan). */
    private const SALE_TYPES = ['sale', 'sale_void', 'sale_edit_release', 'return'];

    private const TRANSFER_TYPES = ['transfer_in', 'transfer_out'];

    public function ready(): bool
    {
        return Schema::hasTable('batch_movements');
    }

    /**
     * @param array{from:string,to:string,entity_id?:?int,warehouse_id?:?int,search?:?string,group?:string} $f
     */
    public function mutation(array $f): array
    {
        if (! $this->ready()) {
            return ['ready' => false, 'sections' => []];
        }

        $group = $f['group'] ?? 'total';
        $keepTransfer = ! empty($f['warehouse_id']); // tanpa filter gudang, transfer saling meniadakan

        $base = fn () => $this->baseQuery($f);

        $opening = [];
        foreach ($base()->where('m.moved_at', '<', $f['from'] . ' 00:00:00')
            ->selectRaw('m.entity_id, m.product_id, SUM(m.qty) q, SUM(m.qty * m.unit_cost) v')
            ->groupBy('m.entity_id', 'm.product_id')->get() as $r) {
            $opening[$r->entity_id . '|' . $r->product_id] = [(float) $r->q, (float) $r->v];
        }

        $period = $base()->whereBetween('m.moved_at', [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'])
            ->selectRaw('m.entity_id, m.product_id, DATE(m.moved_at) d, m.type, SUM(m.qty) q, SUM(m.qty * m.unit_cost) v')
            ->groupBy('m.entity_id', 'm.product_id', DB::raw('DATE(m.moved_at)'), 'm.type')
            ->get()->map(fn ($r) => (array) $r)->all();

        if (! $keepTransfer) {
            $period = array_values(array_filter($period, fn ($r) => ! in_array($r['type'], self::TRANSFER_TYPES, true)));
        }

        $agg = $this->aggregate($opening, $period, $group);

        $products = DB::table('products')
            ->whereIn('id', collect($agg)->flatMap(fn ($e) => collect($e['buckets'])->flatMap(fn ($b) => array_column($b['rows'], 'product_id')))->unique()->all())
            ->get(['id', 'sku', 'name'])->keyBy('id');
        $entities = Entity::whereIn('id', array_keys($agg))->get()->keyBy('id');

        $sections = [];
        foreach ($this->orderedEntities($f['entity_id'] ?? null) as $e) {
            if (! isset($agg[$e->id])) {
                continue;
            }
            $s = $agg[$e->id];
            foreach ($s['buckets'] as &$b) {
                foreach ($b['rows'] as &$row) {
                    $p = $products[$row['product_id']] ?? null;
                    $row['sku'] = \App\Models\Product::displayCode($p->sku ?? ''); // K213
                    $row['name'] = $p->name ?? ('#' . $row['product_id']);
                }
                unset($row);
                usort($b['rows'], fn ($x, $y) => strcmp($x['name'], $y['name']));
            }
            unset($b);
            $sections[] = ['entity' => ['id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'kind' => $e->kind]] + $s;
        }

        return ['ready' => true, 'group' => $group, 'sections' => $sections];
    }

    /**
     * Potong baris mutasi per entitas ke halaman aktif (25 / 50 / 100 baris per halaman)
     * tanpa mengubah total entitas atau subtotal periode yang sudah dihitung penuh.
     *
     * @param  array<int|string,int|string>  $pages  entity_id => halaman
     */
    public function paginateMutation(array $report, int $perPage = 25, array $pages = []): array
    {
        $perPage = in_array($perPage, [25, 50, 100], true) ? $perPage : 25;
        if (empty($report['ready']) || empty($report['sections'])) {
            return $report + ['per_page' => $perPage];
        }

        $sections = [];
        foreach ($report['sections'] as $s) {
            $origBuckets = $s['buckets'] ?? [];
            $flat = [];
            $bucketLastIdx = [];
            foreach ($origBuckets as $bi => $b) {
                foreach ($b['rows'] as $r) {
                    $flat[] = ['bucket_idx' => $bi, 'row' => $r];
                    $bucketLastIdx[$bi] = count($flat) - 1;
                }
            }

            $total = count($flat);
            $lastPage = max(1, (int) ceil($total / $perPage));
            $eid = $s['entity']['id'];
            $rawPage = $pages[$eid] ?? $pages[(string) $eid] ?? 1;
            $page = max(1, min($lastPage, (int) $rawPage));
            $offset = ($page - 1) * $perPage;
            $slice = array_slice($flat, $offset, $perPage, true);

            $grouped = [];
            foreach ($slice as $idx => $item) {
                $bi = $item['bucket_idx'];
                if (! isset($grouped[$bi])) {
                    $grouped[$bi] = [
                        'label' => $origBuckets[$bi]['label'],
                        'rows' => [],
                        'subtotal' => $origBuckets[$bi]['subtotal'],
                        'show_subtotal' => false,
                    ];
                }
                $grouped[$bi]['rows'][] = $item['row'];
                if (($bucketLastIdx[$bi] ?? -1) === $idx) {
                    $grouped[$bi]['show_subtotal'] = true;
                }
            }

            $s['buckets'] = array_values($grouped);
            $s['bucket_count'] = count($origBuckets);
            $s['pagination'] = [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
                'from' => $total > 0 ? $offset + 1 : 0,
                'to' => min($offset + $perPage, $total),
            ];
            $sections[] = $s;
        }

        $report['sections'] = $sections;
        $report['per_page'] = $perPage;

        return $report;
    }

    /**
     * Murni. $opening: "entity|product" => [qty, nilai] sebelum periode.
     * $period: baris {entity_id, product_id, d (Y-m-d), type, q, v}.
     * Hasil per entitas: buckets[label].rows + subtotal, serta total entitas.
     * Sisa per bucket = saldo awal + semua gerakan sampai akhir bucket itu.
     */
    public function aggregate(array $opening, array $period, string $group = 'total'): array
    {
        $cells = []; // [entity][product][bucket] => flow
        foreach ($period as $r) {
            $b = $this->bucket($r['d'], $group);
            $c = &$cells[$r['entity_id']][$r['product_id']][$b];
            $c ??= ['in_qty' => 0.0, 'in_val' => 0.0, 'sale_qty' => 0.0, 'out_qty' => 0.0, 'out_val' => 0.0, 'net_qty' => 0.0, 'net_val' => 0.0];
            $q = (float) $r['q'];
            $v = (float) $r['v'];
            $c['net_qty'] += $q;
            $c['net_val'] += $v;
            if (in_array($r['type'], self::SALE_TYPES, true)) {
                $c['sale_qty'] -= $q;
                $c['out_val'] -= $v;
            } elseif ($q >= 0) {
                $c['in_qty'] += $q;
                $c['in_val'] += $v;
            } else {
                $c['out_qty'] -= $q;
                $c['out_val'] -= $v;
            }
            unset($c);
        }
        // entitas/produk yang hanya punya saldo awal tetap muncul dengan bucket terakhir kosong
        foreach ($opening as $k => [$q, $v]) {
            if (abs($q) > 0.00001 || abs($v) > 0.005) {
                [$e, $p] = explode('|', $k);
                $cells[(int) $e][(int) $p] ??= [];
            }
        }

        $out = [];
        foreach ($cells as $eid => $prods) {
            $labels = [];
            foreach ($prods as $bs) {
                $labels = array_merge($labels, array_keys($bs));
            }
            $labels = array_values(array_unique($labels));
            sort($labels);
            if (! $labels) {
                $labels = ['Total periode'];
            }

            $buckets = [];
            $lastLabel = end($labels);
            $total = $this->zero();
            $running = []; // product => [qty, val]
            foreach ($labels as $lab) {
                $rows = [];
                $sub = $this->zero();
                foreach ($prods as $pid => $bs) {
                    $running[$pid] ??= $opening[$eid . '|' . $pid] ?? [0.0, 0.0];
                    $f = $bs[$lab] ?? null;
                    if ($f) {
                        $running[$pid][0] += $f['net_qty'];
                        $running[$pid][1] += $f['net_val'];
                    }
                    $last = $lab === $lastLabel;
                    // baris ditampilkan bila ada gerakan, atau ini bucket terakhir dan masih ada sisa
                    if (! $f && ! ($last && (abs($running[$pid][0]) > 0.00001 || abs($running[$pid][1]) > 0.005))) {
                        continue;
                    }
                    $row = [
                        'product_id' => $pid,
                        'in_qty' => $f['in_qty'] ?? 0.0, 'in_val' => $f['in_val'] ?? 0.0,
                        'sale_qty' => $f['sale_qty'] ?? 0.0, 'out_qty' => $f['out_qty'] ?? 0.0,
                        'out_val' => $f['out_val'] ?? 0.0,
                        'end_qty' => $running[$pid][0], 'end_val' => $running[$pid][1],
                    ];
                    $rows[] = $row;
                    foreach (['in_qty', 'in_val', 'sale_qty', 'out_qty', 'out_val', 'end_qty', 'end_val'] as $k) {
                        $sub[$k] += $row[$k];
                    }
                }
                // sisa subtotal dihitung dari semua barang, termasuk yang tak bergerak di bucket ini
                $sub['end_qty'] = array_sum(array_column($running, 0));
                $sub['end_val'] = array_sum(array_column($running, 1));
                $buckets[] = ['label' => $lab, 'rows' => $rows, 'subtotal' => $sub];
                foreach (['in_qty', 'in_val', 'sale_qty', 'out_qty', 'out_val'] as $k) {
                    $total[$k] += $sub[$k];
                }
            }
            // sisa entitas = sisa di akhir periode (bukan jumlah sisa per bucket)
            $total['end_qty'] = array_sum(array_column($running, 0));
            $total['end_val'] = array_sum(array_column($running, 1));
            $out[$eid] = ['buckets' => $buckets, 'total' => $total];
        }

        return $out;
    }

    /** Murni. Alokasi pendapatan jasa; sisa pembulatan masuk ke entitas pertama. */
    public function allocate(float $amount, array $percents): array
    {
        $sum = array_sum($percents);
        $res = [];
        foreach ($percents as $k => $p) {
            $res[$k] = $sum > 0 ? round($amount * $p / $sum, 2) : 0.0;
        }
        if ($res && $sum > 0) {
            $first = array_key_first($res);
            $res[$first] = round($res[$first] + ($amount - array_sum($res)), 2);
        }

        return $res;
    }

    /**
     * @param array{from:string,to:string} $f
     * @param array<string,float>|null $custom kode pemilik => persen; null = rata
     */
    public function abc(array $f, ?array $custom = null): array
    {
        $abc = Entity::where('code', 'ABC')->first();
        $owners = Entity::owners()->bookable()->get();
        $res = ['ready' => (bool) $abc, 'kas' => ['cash' => 0.0, 'bank' => 0.0, 'total' => 0.0], 'jasa' => ['total' => 0.0, 'allocation' => []], 'intercompany' => []];
        if (! $abc) {
            return $res;
        }

        $lines = fn () => DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.entity_id', $abc->id)
            ->whereBetween('j.entry_date', [$f['from'], $f['to']]);

        $kas = $lines()->where('j.reference_type', Sale::class)->whereIn('a.code', ['1-1110', '1-1120'])
            ->selectRaw('a.code, SUM(l.debit) d, SUM(l.credit) c')->groupBy('a.code')->get()->keyBy('code');
        $cash = (float) (($kas['1-1110']->d ?? 0) - ($kas['1-1110']->c ?? 0));
        $bank = (float) (($kas['1-1120']->d ?? 0) - ($kas['1-1120']->c ?? 0));
        // K95h F4: uang yang dikembalikan ke pelanggan (retur) tampil terpisah + angka bersih
        $ref = $lines()->where('j.reference_type', SalesReturn::class)->whereIn('a.code', ['1-1110', '1-1120'])
            ->whereNotIn('j.reference_id', SalesReturn::onlyTrashed()->select('id')) // K162: retur yang dihapus
            ->selectRaw('a.code, SUM(l.debit) d, SUM(l.credit) c')->groupBy('a.code')->get()->keyBy('code');
        $refCash = (float) (($ref['1-1110']->c ?? 0) - ($ref['1-1110']->d ?? 0));
        $refBank = (float) (($ref['1-1120']->c ?? 0) - ($ref['1-1120']->d ?? 0));
        $res['kas'] = [
            'cash' => $cash, 'bank' => $bank, 'total' => $cash + $bank,
            'refund_cash' => $refCash, 'refund_bank' => $refBank, 'refund_total' => $refCash + $refBank,
            'net_cash' => $cash - $refCash, 'net_bank' => $bank - $refBank, 'net_total' => $cash + $bank - $refCash - $refBank,
        ];

        // Jasa: dibagi rata ke pemilik (K95h) -> baca langsung dari 4-2000 tiap pemilik; setting `abc` -> alokasi tampilan seperti K95f.
        $jasaQ = fn (?int $entityId) => (float) DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.code', '4-2000')->whereBetween('j.entry_date', [$f['from'], $f['to']])
            ->when($entityId, fn ($q) => $q->where('j.entity_id', $entityId))
            ->selectRaw('COALESCE(SUM(l.credit) - SUM(l.debit), 0) n')->value('n');
        if (IntercompanyService::serviceSplit() === 'equal_owners') {
            $jasa = $jasaQ(null);
            foreach ($owners as $o) {
                $amt = $jasaQ($o->id);
                $res['jasa']['allocation'][] = ['code' => $o->code, 'name' => $o->name, 'percent' => $jasa > 0 ? round($amt / $jasa * 100, 2) : 0.0, 'amount' => $amt];
            }
            $res['jasa']['total'] = $jasa;
            $res['jasa']['custom'] = false;
            $res['jasa']['auto'] = true;
        } else {
            $jasa = $jasaQ($abc->id);
            $pct = [];
            foreach ($owners as $o) {
                $pct[$o->code] = $custom === null ? 1.0 : (float) ($custom[$o->code] ?? 0);
            }
            $alloc = $this->allocate($jasa, $pct);
            $total = array_sum($pct) ?: 1;
            foreach ($owners as $o) {
                $res['jasa']['allocation'][] = ['code' => $o->code, 'name' => $o->name, 'percent' => round($pct[$o->code] / $total * 100, 2), 'amount' => $alloc[$o->code] ?? 0.0];
            }
            $res['jasa']['total'] = $jasa;
            $res['jasa']['custom'] = $custom !== null;
            $res['jasa']['auto'] = false;
        }

        // K95h F1: posisi bersih dua arah per pihak (pemilik + SALDO-AWAL/MODAL AWAL), setoran ikut terhitung.
        if (Schema::hasTable('intercompany_entries')) {
            $ic = app(IntercompanyService::class);
            foreach ($this->orderedEntities() as $e) {
                $before = date('Y-m-d', strtotime($f['from'] . ' -1 day'));
                $open = $ic->position($e->id, null, $before)['net'];
                $mv = $ic->position($e->id, $f['from'], $f['to']);
                $res['intercompany'][] = [
                    'code' => $e->code,
                    'name' => $e->modalLabel(),
                    'opening' => $open, 'increase' => $mv['increase'], 'decrease' => $mv['decrease'],
                    'by_basis' => $mv['by_basis'], 'closing' => round($open + $mv['net'], 2),
                ];
            }
        }

        // K97a: saldo kas tiap kantong Modal Awal (terlama dulu) + total gabungan
        $os = app(OwnerSettlementService::class);
        $pools = Entity::active()->pools()->get()->map(fn ($p) => ['code' => $p->code, 'name' => $p->modalLabel(), 'cash' => $os->cash($p->id)])->all();
        $res['modal_awal'] = ['pools' => $pools, 'total' => round(array_sum(array_column($pools, 'cash')), 2)];

        return $res;
    }

    /** Urutan bagian: pemilik (MSY, BLM, DNL) lalu SALDO AWAL; ABC punya bagian sendiri. */
    public function orderedEntities(?int $onlyId = null)
    {
        return Entity::bookable()->whereIn('kind', [Entity::KIND_OWNER, Entity::KIND_OPENING])
            ->when($onlyId, fn ($q) => $q->where('entities.id', $onlyId))->get();
    }

    /** Baris datar untuk CSV/Excel. */
    public function flatten(array $report): array
    {
        $head = ['Entitas', 'Periode', 'SKU', 'Barang', 'Qty Masuk', 'Nilai Masuk', 'Qty Keluar (Jual)', 'Qty Keluar Lain', 'Nilai Keluar (HPP)', 'Qty Sisa', 'Nilai Sisa'];
        $rows = [$head];
        foreach ($report['sections'] ?? [] as $s) {
            foreach ($s['buckets'] as $b) {
                foreach ($b['rows'] as $r) {
                    $rows[] = [$s['entity']['name'], $b['label'], $r['sku'], $r['name'], $r['in_qty'], $r['in_val'], $r['sale_qty'], $r['out_qty'], $r['out_val'], $r['end_qty'], $r['end_val']];
                }
            }
            $t = $s['total'];
            $rows[] = ['Subtotal ' . $s['entity']['name'], '', '', '', $t['in_qty'], $t['in_val'], $t['sale_qty'], $t['out_qty'], $t['out_val'], $t['end_qty'], $t['end_val']];
        }

        return $rows;
    }

    private function baseQuery(array $f)
    {
        return DB::table('batch_movements as m')
            ->join('products as p', 'p.id', '=', 'm.product_id')
            ->when(! empty($f['entity_id']), fn ($q) => $q->where('m.entity_id', $f['entity_id']))
            ->when(! empty($f['warehouse_id']), fn ($q) => $q->where('m.warehouse_id', $f['warehouse_id']))
            ->when(! empty($f['search']), function ($q) use ($f) {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $f['search']) . '%';
                $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.sku', 'like', $like));
            });
    }

    private function bucket(string $date, string $group): string
    {
        return match ($group) {
            'day' => $date,
            'month' => substr($date, 0, 7),
            'year' => substr($date, 0, 4),
            default => 'Total periode',
        };
    }

    private function zero(): array
    {
        return ['in_qty' => 0.0, 'in_val' => 0.0, 'sale_qty' => 0.0, 'out_qty' => 0.0, 'out_val' => 0.0, 'end_qty' => 0.0, 'end_val' => 0.0];
    }
}
