<?php

namespace App\Services;

use App\Models\BatchMovement;
use App\Models\StockDocumentItem;
use App\Models\StockOpnameItem;
use App\Support\Tanggal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * K205: Laporan Mutasi Stok = satu baris per barang di dokumen Item Masuk / Item Keluar / Pindah Gudang (stock_documents,
 * K103b) dan per barang di riwayat Stock Opname (stock_opname_items, termasuk baris koreksi/opname susulan).
 * Faktur penerimaan barang BUKAN bagian "Item Masuk" di sini (laporan pembelian terpisah). Dokumen batal tidak dihitung
 * karena efek stoknya sudah dibalik.
 */
class StockMutationReportService
{
    /** Urutan tab; laporan baru (mis. faktur pembelian) cukup ditambah di sini + COLUMNS. */
    public const TABS = ['in' => 'Item Masuk', 'out' => 'Item Keluar', 'transfer' => 'Transfer Item', 'opname' => 'Stock Opname'];

    private const COLUMNS = [
        'in' => ['number' => 'NOMOR TRANSAKSI', 'warehouse' => 'GUDANG', 'at' => 'TANGGAL & WAKTU', 'barcode' => 'BARCODE', 'name' => 'NAMA ITEM', 'qty' => 'JUMLAH', 'hpp' => 'HPP', 'note' => 'KETERANGAN'],
        'out' => ['number' => 'NOMOR TRANSAKSI', 'warehouse' => 'GUDANG', 'at' => 'TANGGAL & WAKTU', 'barcode' => 'BARCODE', 'name' => 'NAMA ITEM', 'qty' => 'JUMLAH', 'hpp' => 'HPP', 'note' => 'KETERANGAN'],
        'transfer' => ['number' => 'NO TRANSAKSI', 'warehouse' => 'DARI', 'to_warehouse' => 'TUJUAN', 'at' => 'TANGGAL & WAKTU', 'barcode' => 'BARCODE', 'name' => 'NAMA ITEM', 'qty' => 'JUMLAH', 'note' => 'KETERANGAN'],
        'opname' => ['warehouse' => 'GUDANG', 'at' => 'TANGGAL & WAKTU', 'barcode' => 'BARCODE', 'name' => 'NAMA ITEM', 'before' => 'SEBELUM', 'physical' => 'FISIK', 'diff' => 'SELISIH', 'unit' => 'SATUAN'],
    ];

    /** Kolom angka (rata kanan, format angka); sisanya teks. */
    public const NUMERIC = ['qty', 'hpp', 'before', 'physical', 'diff'];

    /** Kolom yang dijumlahkan di baris TOTAL per tab. */
    private const TOTAL = ['in' => 'qty', 'out' => 'qty', 'transfer' => 'qty', 'opname' => 'diff'];

    /** @return array<string,string> kunci => judul; kolom HPP hilang bila pengguna tak boleh melihat modal. */
    public function columns(string $tab, bool $withHpp): array
    {
        $cols = self::COLUMNS[$tab];
        if (! $withHpp) {
            unset($cols['hpp']);
        }

        return $cols;
    }

    public function totalKey(string $tab): string
    {
        return self::TOTAL[$tab];
    }

    /** Query satu-baris-per-barang, sudah terurut (terbaru dulu) dan tersaring. */
    public function query(string $tab, array $f): Builder
    {
        return $tab === 'opname' ? $this->opnameQuery($f) : $this->documentQuery($tab, $f);
    }

    public function total(string $tab, array $f): float
    {
        $col = $tab === 'opname' ? 'stock_opname_items.difference' : 'stock_document_items.qty';

        return round((float) $this->query($tab, $f)->reorder()->sum($col), 4);
    }

    /** Ubah satu halaman/potongan hasil query menjadi baris tampilan (kunci = kunci kolom). */
    public function rows(string $tab, Collection $items, bool $withHpp): array
    {
        return $tab === 'opname' ? $this->opnameRows($items) : $this->documentRows($tab, $items, $withHpp);
    }

    private function documentQuery(string $tab, array $f): Builder
    {
        $like = fn (string $v) => addcslashes($v, '\\%_') . '%';

        return StockDocumentItem::query()
            ->join('stock_documents as d', 'd.id', '=', 'stock_document_items.stock_document_id')
            ->join('products as p', 'p.id', '=', 'stock_document_items.product_id')
            ->where('d.type', $tab)->where('d.status', 'posted')
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('d.doc_date', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('d.doc_date', '<=', $v))
            ->when($f['no_from'] ?? null, fn ($q, $v) => $q->where('d.number', '>=', strtoupper(trim($v))))
            // "s.d. MSK-20261221" harus ikut memuat semua nomor berawalan itu (MSK-20261221-001, ...)
            ->when($f['no_to'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('d.number', '<=', strtoupper(trim($v)))->orWhere('d.number', 'like', $like(strtoupper(trim($v))))))
            ->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where('d.warehouse_id', $v))
            ->when($tab === 'transfer' ? ($f['to_warehouse_id'] ?? null) : null, fn ($q, $v) => $q->where('d.to_warehouse_id', $v))
            ->when($f['category_id'] ?? null, fn ($q, $v) => $q->where('p.category_id', $v))
            ->when($f['brand_id'] ?? null, fn ($q, $v) => $q->where('p.brand_id', $v))
            ->select('stock_document_items.*')
            ->orderByDesc('d.doc_date')->orderByDesc('d.id')
            ->orderBy('stock_document_items.sort_order')->orderBy('stock_document_items.id')
            ->with(['document.warehouse', 'document.toWarehouse', 'product.barcodes']);
    }

    private function opnameQuery(array $f): Builder
    {
        // Tanggal = saat baris dicatat (baris koreksi/opname susulan punya waktunya sendiri), sama dengan kolom TANGGAL & WAKTU.
        return StockOpnameItem::query()
            ->join('stock_opnames as o', 'o.id', '=', 'stock_opname_items.stock_opname_id')
            ->join('products as p', 'p.id', '=', 'stock_opname_items.product_id')
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('stock_opname_items.created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('stock_opname_items.created_at', '<=', $v))
            ->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where('o.warehouse_id', $v))
            ->when($f['category_id'] ?? null, fn ($q, $v) => $q->where('p.category_id', $v))
            ->when($f['brand_id'] ?? null, fn ($q, $v) => $q->where('p.brand_id', $v))
            ->select('stock_opname_items.*')
            ->orderByDesc('stock_opname_items.created_at')->orderByDesc('stock_opname_items.id')
            ->with(['opname.warehouse', 'product' => fn ($q) => $q->withTrashed(), 'product.barcodes', 'product.baseUnit']);
    }

    private function documentRows(string $tab, Collection $items, bool $withHpp): array
    {
        $cost = $withHpp && $tab !== 'transfer' ? $this->unitCosts($items->pluck('id')->all()) : [];

        return $items->map(function (StockDocumentItem $i) use ($tab, $withHpp, $cost) {
            $d = $i->document;
            $row = [
                'number' => $d->number,
                'warehouse' => $d->warehouse?->name ?? '-',
                'at' => Tanggal::fmtJam($d->doc_date->copy()->setTimeFrom($d->created_at)), // jam dokumen = jam dibuat (sama dengan stok batch)
                'barcode' => $this->barcode($i->product),
                'name' => $i->product?->name ?? '-',
                'qty' => (float) $i->qty,
                'note' => implode(' - ', array_filter([$d->note, $i->note])),
            ];
            if ($tab === 'transfer') {
                $row['to_warehouse'] = $d->toWarehouse?->name ?? '-';
            }
            if ($withHpp && $tab !== 'transfer') {
                $row['hpp'] = $cost[$i->id] ?? ($i->unit_price !== null ? (float) $i->unit_price : null);
            }

            return $row;
        })->all();
    }

    private function opnameRows(Collection $items): array
    {
        return $items->map(fn (StockOpnameItem $i) => [
            'warehouse' => $i->opname?->warehouse?->name ?? '-',
            'at' => Tanggal::fmtJam($i->created_at),
            'barcode' => $this->barcode($i->product),
            'name' => $i->product?->name ?? '-',
            'before' => (float) $i->system_stock,
            'physical' => (float) $i->physical_stock,
            'diff' => (float) $i->difference,
            'unit' => $i->product?->baseUnit?->abbreviation ?? $i->product?->baseUnit?->name ?? '',
        ])->all();
    }

    /** Barcode utama = yang paling dulu didaftarkan (sama dengan detail dokumen stok). */
    private function barcode($product): string
    {
        return (string) ($product?->barcodes->sortBy('id')->first()?->barcode ?? '');
    }

    /**
     * HPP satuan baris dokumen = rata-rata tertimbang unit_cost batch yang benar-benar dimasuki/dipotong baris itu
     * (batch_movements berreferensi baris). Item Keluar bisa memotong beberapa batch berharga beda.
     *
     * @return array<int,float> id baris => HPP
     */
    private function unitCosts(array $itemIds): array
    {
        $by = [];
        BatchMovement::where('reference_type', StockDocumentItem::class)->whereIn('reference_id', $itemIds)
            ->get(['reference_id', 'qty', 'unit_cost'])
            ->each(function ($m) use (&$by) {
                $by[$m->reference_id][0] = ($by[$m->reference_id][0] ?? 0) + abs($m->qty);
                $by[$m->reference_id][1] = ($by[$m->reference_id][1] ?? 0) + abs($m->qty) * $m->unit_cost;
            });

        return collect($by)->filter(fn ($v) => $v[0] > 0)->map(fn ($v) => round($v[1] / $v[0], 2))->all();
    }
}
