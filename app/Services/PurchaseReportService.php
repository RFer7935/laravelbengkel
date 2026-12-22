<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Support\Tanggal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * K206: Laporan Pembelian dari bon Penerimaan Barang. Tanggal = received_date (tanggal faktur). Bon CBD yang barangnya
 * masih di jalan ikut (sama dengan Rekap Pembelian per Supplier). Bon yang dihapus sudah tidak ada barisnya, retur ke
 * supplier tidak mengurangi.
 * Tunai = pembayaran supplier bertanggal <= tanggal faktur (maks. sebesar bon); Kredit = Total Akhir - Tunai.
 * PPN harga "include" sudah tersimpan di pajak_nominal dan TIDAK ditambahkan lagi ke total_akhir.
 */
class PurchaseReportService
{
    public const TABS = ['detail' => 'Detail', 'harian' => 'Harian', 'entitas' => 'Rekap per Entitas', 'supplier' => 'Rekap per Supplier'];

    /** Kolom tab rekap: kunci => judul. Kolom di TEXT_COLUMNS teks, sisanya angka. */
    public const COLUMNS = [
        'harian' => ['name' => 'Tanggal', 'trx' => 'Jml Trx', 'total' => 'Total Transaksi', 'tunai' => 'Jml Bayar Tunai', 'kredit' => 'Jml Bayar Kredit'],
        'entitas' => ['name' => 'Entitas', 'trx' => 'Jml Trx', 'qty' => 'Jml Item', 'pot' => 'Pot', 'pajak' => 'Pajak', 'biaya' => 'Biaya', 'total' => 'Total Akhir'],
        'supplier' => ['name' => 'Supplier', 'trx' => 'Jml Nota', 'qty' => 'Item', 'value' => 'Total Nilai', 'total' => 'Total Akhir'],
    ];

    public const MONEY = ['total', 'tunai', 'kredit', 'pot', 'pajak', 'biaya', 'value', 'price'];

    private const GROUP = ['harian' => 'received_date', 'entitas' => 'entity_id', 'supplier' => 'supplier_id'];

    /** Bon tersaring, tanpa urutan. */
    public function bons(array $f): Builder
    {
        $from = strtoupper(trim($f['no_from'] ?? ''));
        $to = strtoupper(trim($f['no_to'] ?? ''));
        // "s.d. X" ikut memuat semua nomor berawalan X (sama dengan K205)
        $range = fn (string $col) => function ($w) use ($col, $from, $to) {
            if ($from !== '') {
                $w->where($col, '>=', $from);
            }
            if ($to !== '') {
                $w->where(fn ($x) => $x->where($col, '<=', $to)->orWhere($col, 'like', addcslashes($to, '\\%_') . '%'));
            }
        };

        return GoodsReceiving::query()
            ->whereDate('received_date', '>=', $f['from'])
            ->whereDate('received_date', '<=', $f['to'])
            ->when($from !== '' || $to !== '', fn ($q) => $q->where(function ($w) use ($range, $from, $to) {
                $w->where($range('receipt_number'));
                // no_faktur hanya bila dua batas diisi; satu batas saja akan menyeret nomor faktur supplier yang acak
                if ($from !== '' && $to !== '') {
                    $w->orWhere($range('no_faktur'));
                }
            }))
            ->when($f['supplier_id'] ?? null, fn ($q, $v) => $q->where('supplier_id', $v))
            ->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where('warehouse_id', $v))
            ->when($f['entity_id'] ?? null, fn ($q, $v) => $q->where('entity_id', $v))
            ->when($f['taxed'] ?? false, fn ($q) => $q->where('tax_mode', '!=', 'non')->where('pajak_nominal', '>', 0));
    }

    /** Bon berurutan (terlama dulu) lengkap dengan barisnya, untuk tab Detail. */
    public function detail(array $f): Builder
    {
        return $this->bons($f)
            ->orderBy('received_date')->orderBy('receipt_number')->orderBy('id')
            ->with([
                'supplier' => fn ($q) => $q->withTrashed(),
                'entity',
                'items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'items.unit',
                'items.product' => fn ($q) => $q->withTrashed(),
                'items.product.barcodes',
            ]);
    }

    public function lineCount(array $f): int
    {
        return GoodsReceivingItem::whereIn('receiving_id', $this->bons($f)->select('id'))->count();
    }

    public function bonBlocks(Collection $bons): array
    {
        return $bons->map(function (GoodsReceiving $b) {
            $items = $b->items->values()->map(fn (GoodsReceivingItem $i, int $n) => [
                'no' => $n + 1,
                // barcode utama = yang paling dulu didaftarkan (sama dengan K205)
                'barcode' => (string) ($i->product?->barcodes->sortBy('id')->first()?->barcode ?? ''),
                'name' => $i->product?->name ?? '-',
                'qty' => (float) $i->quantity,
                'unit' => $i->unit?->abbreviation ?? $i->unit?->name ?? '',
                'price' => (float) $i->purchase_price,
                'disc' => $this->discount($i),
                'total' => (float) $i->total_price,
            ])->all();

            return [
                'number' => $b->receipt_number,
                'faktur' => (string) $b->no_faktur,
                'date' => Tanggal::fmt($b->received_date),
                'entity' => $b->entity?->name ?? '-',
                'supplier' => $b->supplier?->name ?? '-',
                'items' => $items,
                'qty' => array_sum(array_column($items, 'qty')),
                'value' => round(array_sum(array_column($items, 'total')), 2),
                'pot' => (float) $b->pot_faktur,
                'pajak' => (float) $b->pajak_nominal,
                'include' => $b->tax_mode === 'include',
                'biaya' => (float) $b->biaya_lain,
                'total' => (float) $b->total_akhir,
            ];
        })->all();
    }

    /** "28", "28+5", "0+5"; kosong bila tanpa potongan. */
    private function discount(GoodsReceivingItem $i): string
    {
        $levels = array_map('floatval', [$i->discount_percent, $i->second_discount_percent, $i->third_discount_percent, $i->fourth_discount_percent]);
        while ($levels && end($levels) == 0) {
            array_pop($levels);
        }

        return implode('+', $levels);
    }

    /** Baris tab rekap (harian/entitas/supplier), dijumlah di SQL. */
    public function recap(string $tab, array $f): array
    {
        $key = self::GROUP[$tab];
        $rows = $this->aggregate($f, $key);
        $names = match ($tab) {
            'entitas' => Entity::pluck('name', 'id'),
            'supplier' => Supplier::withTrashed()->pluck('name', 'id'),
            default => null,
        };
        $rows = $rows->map(fn ($r) => ['name' => $names ? ($names[$r->{$key}] ?? '-') : Tanggal::fmt($r->{$key})] + $this->numbers($r));

        return match ($tab) {
            'harian' => $rows->all(), // sudah urut tanggal dari SQL
            'entitas' => $rows->sortBy('name')->values()->all(),
            'supplier' => $rows->sortByDesc('value')->values()->all(), // sama dengan Rekap di halaman Laporan
        };
    }

    /** Total keseluruhan sesuai filter; sumber yang sama dipakai keempat tab. */
    public function totals(array $f): array
    {
        return $this->numbers($this->aggregate($f, null)->first());
    }

    private function numbers(object $r): array
    {
        $total = round((float) $r->total, 2);
        $tunai = round((float) $r->tunai, 2);

        return [
            'trx' => (int) $r->trx,
            'qty' => (float) $r->qty,
            'value' => round((float) $r->value, 2),
            'pot' => round((float) $r->pot, 2),
            'pajak' => round((float) $r->pajak, 2),
            'biaya' => round((float) $r->biaya, 2),
            'total' => $total,
            'tunai' => $tunai,
            'kredit' => round($total - $tunai, 2),
        ];
    }

    private function aggregate(array $f, ?string $key): Collection
    {
        $paid = SupplierPayment::query()
            ->join('goods_receivings as g', 'g.id', '=', 'supplier_payments.goods_receiving_id')
            ->whereColumn('supplier_payments.paid_at', '<=', 'g.received_date')
            ->selectRaw('supplier_payments.goods_receiving_id as bon_id, SUM(supplier_payments.amount) as paid')
            ->groupBy('supplier_payments.goods_receiving_id');
        $lines = GoodsReceivingItem::query()
            ->selectRaw('receiving_id, SUM(quantity) as qty, SUM(total_price) as value')
            ->groupBy('receiving_id');

        return $this->bons($f)->toBase()
            ->leftJoinSub($paid, 'p', 'p.bon_id', '=', 'goods_receivings.id')
            ->leftJoinSub($lines, 'l', 'l.receiving_id', '=', 'goods_receivings.id')
            ->selectRaw('COUNT(*) as trx, SUM(l.qty) as qty, SUM(l.value) as value, SUM(pot_faktur) as pot,'
                . ' SUM(pajak_nominal) as pajak, SUM(biaya_lain) as biaya, SUM(total_akhir) as total,'
                . ' SUM(CASE WHEN COALESCE(p.paid, 0) > total_akhir THEN total_akhir ELSE COALESCE(p.paid, 0) END) as tunai')
            ->when($key, fn ($q) => $q->addSelect("goods_receivings.$key")->groupBy("goods_receivings.$key")->orderBy("goods_receivings.$key"))
            ->get();
    }
}
