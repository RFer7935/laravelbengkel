<?php

namespace App\Services;

use App\Exceptions\JournalException;
use App\Models\Entity;
use App\Models\IntercompanyEntry;
use App\Models\JournalEntry;
use App\Models\OwnerSettlement;
use App\Models\Sale;
use App\Models\SalesReturn;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * K95h: Setoran Tutup Toko. ENTITAS ABC hanya pos pengumpul uang; saat tutup toko uangnya diserahkan
 * ke pemilik barang (MSY/BLM/DNL) atau ke Modal Awal (SALDO-AWAL).
 *   ABC   : Dr 2-1400 / Cr kas      Pemilik : Dr kas / Cr 1-1260
 * Buku bantu: baris NEGATIF source_type OwnerSettlement (debitur ABC, kreditur penerima).
 */
class OwnerSettlementService
{
    public const SOURCE = 'OwnerSettlement';
    public const OWNER_REF = 'owner_settlement_to';
    public const CASH_ACCOUNTS = ['1-1110', '1-1120'];

    public function __construct(protected JournalService $journals, protected IntercompanyService $ic)
    {
    }

    /** Penerima setoran: pemilik (MSY, BLM, DNL) lalu SALDO-AWAL (Modal Awal). */
    public function creditors()
    {
        return Entity::active()->bookable()->whereIn('kind', [Entity::KIND_OWNER, Entity::KIND_OPENING])->get();
    }

    public static function label(Entity $e): string
    {
        return $e->modalLabel();
    }

    /**
     * Pilihan "Dibayar dari": semua entitas pembukuan, SALDO-AWAL berlabel Modal Awal, dengan saldo kasnya
     * (hanya peringatan di UI, tidak memblokir).
     *
     * @return array<int,array{id:int,code:string,name:string,kind:string,label:string,cash:float}>
     */
    public function payerOptions(): array
    {
        $pools = Entity::active()->pools()->get();
        $auto = $pools->count() ? [[ // K97a: kantong terlama dikuras dulu, kurang saldo = peringatan
            'id' => ModalAwalService::AUTO, 'code' => 'AUTO', 'name' => 'MODAL AWAL (otomatis)', 'kind' => 'auto',
            'label' => 'MODAL AWAL (otomatis, terlama dulu)', 'cash' => round($pools->sum(fn ($p) => $this->cash($p->id)), 2),
        ]] : [];

        return array_merge(Entity::active()->bookable()->get()->map(fn ($e) => [
            'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'kind' => $e->kind,
            'label' => self::label($e), 'cash' => $this->cash($e->id),
        ])->all(), $auto);
    }

    /** Sisa tagihan ABC ke $creditorId: posisi bersih dua arah (lihat IntercompanyService::position). */
    public function outstanding(int $creditorId): float
    {
        return $this->ic->position($creditorId)['net'];
    }

    /** Saldo kas/bank sebuah entitas (debit - kredit) dari seluruh jurnal. */
    public function cash(int $entityId, array $codes = self::CASH_ACCOUNTS, ?string $asOf = null): float
    {
        $q = DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.entity_id', $entityId)->whereIn('a.code', $codes)
            ->when($asOf, fn ($w) => $w->whereDate('j.entry_date', '<=', $asOf)); // K97f: saldo per tanggal (akhir tahun)

        return round((float) $q->sum('l.debit') - (float) $q->sum('l.credit'), 2);
    }

    /**
     * Data halaman: per penerima sisa tagihan + rincian tanggal $date (modal HPP, omzet, jasa), dan kas ABC.
     * Modal sudah termasuk di dalam omzet bila dasar tagihan = harga jual; bila dasar = HPP, omzet 0 dan modal = tagihan barang.
     */
    public function overview(string $date): array
    {
        $abc = Entity::abc();
        $rows = [];
        foreach ($this->creditors() as $e) {
            $day = $this->dayEntries($e->id, $date);
            $sum = fn (string $col) => (float) $day->filter(fn ($x) => self::column($x) === $col)->sum(fn ($x) => (float) $x->amount);
            $jasa = $sum('jasa');
            $omzet = $sum('omzet');
            $hppBill = $sum('modal');
            $modal = $hppBill + $this->hppOnOwnerBooks($e->id, $date);
            $rows[] = [
                'entity_id'   => $e->id,
                'code'        => $e->code,
                'name'        => self::label($e),
                'kind'        => $e->kind,
                'outstanding' => $this->outstanding($e->id),
                'today'       => [
                    'modal' => round($modal, 2), 'omzet' => round($omzet, 2), 'jasa' => round($jasa, 2),
                    'total' => round($omzet + $hppBill + $jasa, 2),
                ],
                'cash'        => $this->cash($e->id),
            ];
        }

        return [
            'date'     => $date,
            'creditors' => $rows,
            'abc_cash' => ['cash' => $this->cash($abc->id, ['1-1110']), 'bank' => $this->cash($abc->id, ['1-1120'])],
            // K97a: total gabungan semua kantong Modal Awal (tiap kantong sudah tampil sebagai baris penerima)
            'modal_awal_total' => round(collect($rows)->where('kind', Entity::KIND_OPENING)->sum('cash'), 2),
        ];
    }

    /** K145: baris buku bantu penjualan/retur ABC -> $entityId pada $date. Sumber tunggal kolom Modal/Omzet/Jasa (tabel DAN rincian). */
    private function dayEntries(int $entityId, string $date)
    {
        return IntercompanyEntry::where('debtor_entity_id', Entity::abc()->id)->where('creditor_entity_id', $entityId)
            ->whereDate('entry_date', $date)->whereIn('source_type', ['sale', 'sale_return'])->get();
    }

    /** jasa | omzet (dasar harga jual) | modal (dasar HPP); null = bukan salah satunya. */
    private static function column(IntercompanyEntry $x): ?string
    {
        if ($x->memo === IntercompanyService::MEMO_JASA) {
            return 'jasa';
        }

        return match ($x->basis) {
            IntercompanyService::BASIS_SALE_PRICE => 'omzet',
            IntercompanyService::BASIS_HPP => 'modal',
            default => null,
        };
    }

    /** HPP barang terjual yang dibukukan di buku pemilik (dasar harga jual) pada tanggal tsb, bersih retur. */
    private function hppOnOwnerBooks(int $entityId, string $date): float
    {
        return (float) $this->hppBookRows($entityId, $date)->sum('net');
    }

    /** Per jurnal pemilik: HPP 5-1300 (debit - kredit) penjualan/retur pada tanggal tsb. */
    private function hppBookRows(int $entityId, string $date)
    {
        return DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.entity_id', $entityId)->where('a.code', '5-1300')->whereDate('j.entry_date', $date)
            ->where(fn ($w) => $w->where('j.reference_type', 'like', SaleJournalService::OWNER_REF_PREFIX . '%')
                ->orWhere('j.reference_type', 'like', SaleReturnService::OWNER_REF_PREFIX . '%'))
            ->groupBy('j.id', 'j.reference_type', 'j.reference_id')
            ->selectRaw('j.reference_type, j.reference_id, SUM(l.debit) - SUM(l.credit) as net')->get();
    }

    /**
     * K145: dari mana angka sel tabel Setoran. Memakai sumber yang SAMA dengan overview() (dayEntries + hppBookRows),
     * jadi total rincian = angka sel. Hanya baca.
     *
     * @param  string  $column  modal | omzet | jasa | total
     * @return array{entity_id:int,name:string,date:string,column:string,total:float,lines:array}
     */
    public function breakdown(int $entityId, string $date, string $column): array
    {
        $e = $this->creditors()->firstWhere('id', $entityId);
        if (! $e) {
            throw ValidationException::withMessages(['entity_id' => ['Penerima setoran tidak valid.']]);
        }
        // satu baris per nota (penjualan/retur): omzet, jasa, modal_bill (tagihan dasar HPP), modal_books (HPP di buku pemilik)
        $notes = [];
        $blank = ['omzet' => 0.0, 'jasa' => 0.0, 'modal_bill' => 0.0, 'modal_books' => 0.0];
        foreach ($this->dayEntries($e->id, $date) as $x) {
            $k = ($x->source_type === 'sale' ? 'sale' : 'return') . ':' . $x->source_id;
            $col = self::column($x);
            if ($col) {
                $f = $col === 'modal' ? 'modal_bill' : $col;
                $notes[$k] = ($notes[$k] ?? $blank);
                $notes[$k][$f] += (float) $x->amount;
            }
        }
        foreach ($this->hppBookRows($e->id, $date) as $r) {
            $k = (str_starts_with($r->reference_type, SaleJournalService::OWNER_REF_PREFIX) ? 'sale' : 'return') . ':' . $r->reference_id;
            $notes[$k] = ($notes[$k] ?? $blank);
            $notes[$k]['modal_books'] += (float) $r->net;
        }

        $amountOf = fn (array $n) => match ($column) {
            'omzet' => $n['omzet'], 'jasa' => $n['jasa'], 'modal' => $n['modal_bill'] + $n['modal_books'],
            default => $n['omzet'] + $n['modal_bill'] + $n['jasa'], // total = tanpa HPP buku pemilik, sama dengan overview()
        };
        $notes = array_filter($notes, fn ($n) => abs($amountOf($n)) >= 0.005);

        $saleIds = $returnIds = [];
        foreach (array_keys($notes) as $k) {
            [$t, $id] = explode(':', $k);
            $t === 'sale' ? $saleIds[] = (int) $id : $returnIds[] = (int) $id;
        }
        $returns = SalesReturn::withTrashed()->with('sale:id,invoice_number')->whereIn('id', $returnIds)->get()->keyBy('id');
        $sales = Sale::with('items.product.bundle', 'items.itemBatches.stockBatch.entity')
            ->whereIn('id', array_merge($saleIds, $returns->pluck('sale_id')->all()))->get()->keyBy('id');

        $lines = [];
        foreach ($notes as $k => $n) {
            [$t, $id] = explode(':', $k);
            $id = (int) $id;
            if ($t === 'sale') {
                $sale = $sales[$id] ?? null;
                $lines[] = [
                    'type' => 'sale', 'source_id' => $id, 'sale_id' => $id, 'invoice' => $sale?->invoice_number ?? ('#' . $id),
                    'at' => $sale?->created_at?->format('Y-m-d H:i') ?? $date,
                    'amount' => round($amountOf($n), 2), 'parts' => array_map(fn ($v) => round($v, 2), $n),
                    'items' => $sale ? $this->itemLines($sale, $e->id, $column) : [],
                ];
            } else {
                $ret = $returns[$id] ?? null;
                $lines[] = [
                    'type' => 'return', 'source_id' => $id, 'sale_id' => $ret?->sale_id, 'invoice' => 'Retur ' . ($ret?->sale?->invoice_number ?? ('#' . $id)),
                    'at' => $ret?->refunded_at?->format('Y-m-d H:i') ?? $date,
                    'amount' => round($amountOf($n), 2), 'parts' => array_map(fn ($v) => round($v, 2), $n),
                    'items' => [['name' => 'Retur penjualan', 'sku' => null, 'kind' => 'Retur', 'qty' => null, 'omzet' => null, 'modal' => null,
                        'reason' => 'Retur mengurangi tagihan ke penerima yang sama dengan penjualan aslinya.']],
                ];
            }
        }
        usort($lines, fn ($a, $b) => [$a['at'], $a['source_id']] <=> [$b['at'], $b['source_id']]);

        return [
            'entity_id' => $e->id, 'name' => self::label($e), 'date' => $date, 'column' => $column,
            'total' => round(array_sum(array_column($lines, 'amount')), 2), 'lines' => $lines,
        ];
    }

    /**
     * K145: barang di satu penjualan yang jatuh ke $entityId, beserta alasannya. Pemilik ditentukan dengan aturan yang sama
     * dengan IntercompanyService::saleSplit (pemilik batch via ownerId, Non-Inventaris via nonInventoryOwner).
     * Hanya penjelasan; nilai tagihan yang sah ada di baris nota.
     */
    private function itemLines(Sale $sale, int $entityId, string $column): array
    {
        $out = [];
        $include = ($sale->tax_mode ?? 'exclude') === 'include';
        foreach ($sale->items as $item) {
            $p = $item->product;
            $name = $item->custom_print_name ?: ($p?->name ?? 'Item');
            $base = ['name' => $name, 'sku' => $p?->sku];
            if ($p && $p->product_type === 'service') {
                if (in_array($column, ['jasa', 'total'], true)) {
                    $out[] = $base + ['kind' => 'Jasa', 'qty' => (float) $item->quantity, 'omzet' => null, 'modal' => null,
                        'reason' => 'Bagi rata jasa antar pemilik (bagianmu = nilai nota di atas).'];
                }
                continue;
            }
            if ($column === 'jasa') {
                continue;
            }
            $byKey = [];
            $qtyTotal = 0.0;
            $hpp = 0.0;
            foreach ($item->itemBatches as $slice) {
                $key = $this->ic->ownerId($slice->stockBatch) ?? 0;
                $q = (float) $slice->quantity_deducted;
                $byKey[$key] = ($byKey[$key] ?? 0) + $q;
                $qtyTotal += $q;
                if ($key === $entityId) {
                    $hpp += (float) $slice->hpp_at_sale * $q;
                }
            }
            $ni = false;
            $niSplit = false;
            $niGlobal = false;
            if ($qtyTotal <= 0) {
                $ni = $p && $p->isNonInventory();
                $byKey = array_fill_keys($this->ic->nonInventoryOwners($p, $sale->created_at) ?: [0], 1.0); // K147: bagi rata = tiap pemilik 1 bagian
                $qtyTotal = (float) count($byKey);
                $niSplit = count($byKey) > 1;
                $niGlobal = $niSplit && ! $p->owner_split;
            }
            $share = ($byKey[$entityId] ?? 0) / $qtyTotal;
            if ($share <= 0) {
                continue;
            }
            $net = (float) $item->subtotal - ($include ? (float) $item->tax_amount : 0);
            $kind = $item->bundle_product_id ? 'Bundling' : ($ni ? 'Non-Inventaris' : 'Barang');
            $reason = $niSplit
                ? 'Bagi rata 3 pemilik (' . ($niGlobal ? 'pengaturan Non-Inventaris' : 'Non-Inventaris') . '): omzet dibagi sama besar ke semua pemilik, sisa pembulatan ke pemilik terakhir. Tanpa batch stok jadi modal Rp 0.'
                : ($ni
                ? 'Pemilik Non-Inventaris: mengikuti kolom Pemilik produk (bawaan: bon masuk terakhir, kalau belum ada MSY). Tanpa batch stok jadi modal Rp 0.'
                : (Entity::whereKey($entityId)->value('kind') === Entity::KIND_OPENING ? 'Pemilik batch stok: Modal Awal (stok Saldo Awal).' : 'Pemilik batch stok.'));
            $out[] = $base + ['kind' => $kind, 'qty' => round((float) $item->quantity * $share, 4), 'omzet' => round($net * $share, 2),
                'modal' => round($hpp, 2), 'reason' => $reason, 'non_inventory' => $ni];
        }

        return $out;
    }

    /**
     * Posting satu setoran. @throws ValidationException bila melebihi sisa tagihan atau kas ABC.
     */
    public function post(int $toEntityId, float $amount, string $date, string $cashAccount, ?string $note, ?int $userId): OwnerSettlement
    {
        $to = $this->creditors()->firstWhere('id', $toEntityId);
        if (! $to) {
            throw ValidationException::withMessages(['to_entity_id' => ['Penerima setoran tidak valid.']]);
        }
        if (! in_array($cashAccount, self::CASH_ACCOUNTS, true)) {
            throw ValidationException::withMessages(['cash_account_code' => ['Akun kas tidak valid.']]);
        }
        $amount = round($amount, 2);
        $abc = Entity::abc();

        return DB::transaction(function () use ($to, $amount, $date, $cashAccount, $note, $userId, $abc) {
            // kunci baris ABC supaya dua setoran bersamaan tidak sama-sama lolos cek sisa
            Entity::whereKey($abc->id)->lockForUpdate()->first();
            $outstanding = $this->outstanding($to->id);
            if ($amount <= 0 || $amount > $outstanding + 0.004) {
                throw ValidationException::withMessages(['amount' => [
                    'Setoran ' . self::label($to) . ' melebihi sisa tagihan (Rp ' . number_format($outstanding, 0, ',', '.') . ').',
                ]]);
            }
            $cash = $this->cash($abc->id, [$cashAccount]);
            if ($amount > $cash + 0.004) {
                throw ValidationException::withMessages(['amount' => [
                    'Saldo ' . $cashAccount . ' Entitas ABC hanya Rp ' . number_format($cash, 0, ',', '.') . '.',
                ]]);
            }

            $d = Carbon::parse($date);
            $s = OwnerSettlement::create([
                'settlement_date' => $d->toDateString(), 'from_entity_id' => $abc->id, 'to_entity_id' => $to->id,
                'amount' => $amount, 'cash_account_code' => $cashAccount, 'note' => $note, 'user_id' => $userId,
            ]);
            $memo = 'Setoran Tutup Toko ke ' . self::label($to);
            $head = fn (int $entityId, string $ref) => [
                'entity_id' => $entityId, 'reference_type' => $ref, 'reference_id' => $s->id,
                'entry_date' => $d->format('Y-m-d'), 'posting_period' => $d->format('Y-m'),
                'description' => $memo, 'created_by' => $userId,
            ];
            $abcEntry = $this->journals->createEntry($head($abc->id, OwnerSettlement::class), [
                ['account_code' => '2-1400', 'debit' => $amount, 'credit' => 0, 'memo' => $memo, 'sort_order' => 1],
                ['account_code' => $cashAccount, 'debit' => 0, 'credit' => $amount, 'memo' => $memo, 'sort_order' => 2],
            ]);
            $ownerEntry = $this->journals->createEntry($head($to->id, self::OWNER_REF), [
                ['account_code' => $cashAccount, 'debit' => $amount, 'credit' => 0, 'memo' => 'Setoran dari ' . $abc->name, 'sort_order' => 1],
                ['account_code' => '1-1260', 'debit' => 0, 'credit' => $amount, 'memo' => 'Setoran dari ' . $abc->name, 'sort_order' => 2],
            ]);
            $this->ic->record($abc->id, $to->id, -$amount, 'setoran', self::SOURCE, $s->id, $d, $memo, $ownerEntry->id);
            $s->update(['abc_journal_entry_id' => $abcEntry->id, 'owner_journal_entry_id' => $ownerEntry->id]);

            return $s;
        });
    }

    /** Batalkan setoran: jurnal dicerminkan, buku bantu dibalik; tagihan kembali. */
    public function void(OwnerSettlement $s, ?int $userId): OwnerSettlement
    {
        if ($s->voided_at) {
            throw ValidationException::withMessages(['id' => ['Setoran ini sudah dibatalkan.']]);
        }

        return DB::transaction(function () use ($s, $userId) {
            $now = now();
            foreach (array_filter([$s->abc_journal_entry_id, $s->owner_journal_entry_id]) as $id) {
                $orig = JournalEntry::with('lines')->findOrFail($id);
                $lines = [];
                foreach ($orig->lines as $i => $l) {
                    $lines[] = ['account_id' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit,
                        'memo' => 'Pembatalan setoran', 'sort_order' => $i + 1];
                }
                $this->journals->createEntry([
                    'entity_id' => $orig->entity_id, 'reference_type' => JournalEntry::class, 'reference_id' => $orig->id,
                    'entry_date' => $now->format('Y-m-d'), 'posting_period' => $now->format('Y-m'),
                    'description' => 'Pembatalan Setoran Tutup Toko #' . $s->id, 'created_by' => $userId,
                ], $lines);
            }
            $this->ic->reverseSource(self::SOURCE, $s->id, $now, 'Pembatalan Setoran Tutup Toko #' . $s->id);
            $s->update(['voided_at' => $now]);

            return $s;
        });
    }
}
