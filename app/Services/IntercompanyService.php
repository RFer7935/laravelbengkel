<?php

namespace App\Services;

use App\Exceptions\JournalException;
use App\Models\Entity;
use App\Models\IntercompanyEntry;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\StockBatch;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * K95d: tagihan antar entitas. Semua uang kasir masuk ENTITAS ABC, sedangkan barang berasal dari
 * batch milik pemilik (MSY/BLM/DNL) atau SALDO AWAL. Akun: 1-1260 Piutang Antar Entitas,
 * 2-1400 Utang Antar Entitas. Dasar penagihan dipilih lewat setting `intercompany_basis`.
 */
class IntercompanyService
{
    public const BASIS_SALE_PRICE = 'sale_price'; // pendapatan barang milik pemilik batch
    public const BASIS_HPP = 'hpp';               // pendapatan barang milik ABC, pemilik ditagih sebesar HPP
    public const SETTING_KEY = 'intercompany_basis';
    public const MEMO_JASA = 'jasa';
    public const SERVICE_SPLIT_KEY = 'service_revenue_split'; // K95h: equal_owners (default) | abc
    public const NI_SPLIT_KEY = 'non_inventory_revenue_split'; // K151: per_product (default) | equal_owners
    public const NI_SPLIT_SINCE_KEY = 'non_inventory_revenue_split_since'; // waktu saklar dinyalakan; penjualan sebelumnya tak berubah

    public function __construct(protected JournalService $journalService)
    {
    }

    public static function basis(): string
    {
        $v = (string) Setting::get(self::SETTING_KEY, self::BASIS_SALE_PRICE);
        return $v === self::BASIS_HPP ? self::BASIS_HPP : self::BASIS_SALE_PRICE;
    }

    public static function serviceSplit(): string
    {
        return Setting::get(self::SERVICE_SPLIT_KEY, 'equal_owners') === 'abc' ? 'abc' : 'equal_owners';
    }

    public static function nonInventorySplit(): string
    {
        return Setting::get(self::NI_SPLIT_KEY, 'per_product') === 'equal_owners' ? 'equal_owners' : 'per_product';
    }

    /** K151: saklar global aktif untuk penjualan pada $at (null = sekarang); penjualan lama tetap seperti saat dibuat. */
    public static function nonInventorySplitAll(?Carbon $at = null): bool
    {
        if (self::nonInventorySplit() !== 'equal_owners') {
            return false;
        }
        $since = Setting::get(self::NI_SPLIT_SINCE_KEY);

        return ! $since || ! $at || $at->greaterThanOrEqualTo(Carbon::parse($since));
    }

    /**
     * K95h: pembagian pendapatan jasa (+ PPN jasa) ke pemilik, sama rata, urut MSY, BLM, DNL; sisa pembulatan
     * ke pemilik terakhir. Satu-satunya tempat aturan ini. Kosong bila setting `abc` atau belum ada pemilik.
     *
     * @return array<int,array{rev: float, tax: float}> ownerEntityId => bagian
     */
    public function serviceShares(float $revenue, float $tax): array
    {
        if (self::serviceSplit() !== 'equal_owners' || ($revenue < 0.005 && $tax < 0.005)) {
            return [];
        }
        $ids = Entity::active()->owners()->bookable()->pluck('id')->all();
        if (! $ids) {
            return [];
        }
        $eq = array_fill_keys($ids, 1 / count($ids));
        $rev = $this->allocate($revenue, $eq);
        // K97c: PPN jasa hanya jatuh ke pemilik PKP (rata di antara mereka).
        $pkpIds = array_values(array_filter($ids, fn ($id) => app(PkpService::class)->isPkp($id)));
        $tx = $pkpIds ? $this->allocate($tax, array_fill_keys($pkpIds, 1 / count($pkpIds))) : [];

        return array_map(fn ($id) => ['rev' => $rev[$id], 'tax' => $tx[$id] ?? 0.0], array_combine($ids, $ids));
    }

    /**
     * Entitas pemilik batch bila ia pemilik/SALDO-AWAL; null = dipegang ABC (batch tanpa pemilik
     * atau pemilik legacy), jadi tidak perlu tagihan antar entitas.
     */
    public function ownerId(?StockBatch $batch): ?int
    {
        $entity = $batch?->entity;
        return $entity && in_array($entity->kind, [Entity::KIND_OWNER, Entity::KIND_OPENING], true) ? (int) $entity->id : null;
    }

    /**
     * K98a: pemilik NPWP barang Non-Inventaris (tanpa batch), diperlakukan seperti satu potongan barang milik pemilik
     * tanpa HPP. null = bukan Non-Inventaris / pemilik kosong atau bukan pemilik/SALDO-AWAL (dipegang ABC).
     */
    public function nonInventoryOwner(?Product $product): ?int
    {
        if (! $product || ! $product->isNonInventory() || ! $product->owner_entity_id) {
            return null;
        }
        $kind = Entity::whereKey($product->owner_entity_id)->value('kind');

        return in_array($kind, [Entity::KIND_OWNER, Entity::KIND_OPENING], true) ? (int) $product->owner_entity_id : null;
    }

    /**
     * K147: pemilik barang Non-Inventaris sebagai daftar potongan sama rata. Bagi rata (owner_split) = semua pemilik
     * aktif, urut sama dengan serviceShares; selain itu satu pemilik (nonInventoryOwner) atau kosong (dipegang ABC).
     *
     * K151: $at = waktu penjualan; saklar global Pengaturan membagi rata SEMUA Non-Inventaris untuk penjualan sesudah dinyalakan.
     *
     * @return int[]
     */
    public function nonInventoryOwners(?Product $product, ?Carbon $at = null): array
    {
        if ($product && $product->isNonInventory() && ($product->owner_split || self::nonInventorySplitAll($at))) {
            $ids = Entity::active()->owners()->bookable()->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($ids) {
                return $ids;
            }
        }
        $one = $this->nonInventoryOwner($product);

        return $one ? [$one] : [];
    }

    /** Bagi $total ke kunci menurut $shares (jumlah 1), dibulatkan 2 desimal, sisa ke kunci terakhir. */
    public function allocate(float $total, array $shares): array
    {
        $out = [];
        $left = round($total, 2);
        $keys = array_keys($shares);
        $last = end($keys);
        foreach ($keys as $k) {
            $out[$k] = $k === $last ? $left : round($total * $shares[$k], 2);
            $left = round($left - $out[$k], 2);
        }
        return $out;
    }

    /**
     * Pecah penjualan per pemilik slice batch. Kunci 0 = dipegang ABC.
     * hpp: nilai HPP; v: bobot pendapatan barang (bersih PPN); t: bobot PPN. v dan t sudah dinormalkan (jumlah 1).
     * Kosong bila penjualan tidak mengandung slice milik pemilik.
     *
     * @return array{hpp: array<int,float>, v: array<int,float>, t: array<int,float>}
     */
    public function saleSplit(Sale $sale): array
    {
        $sale->loadMissing('items.product', 'items.itemBatches.stockBatch.entity');
        $include = ($sale->tax_mode ?? 'exclude') === 'include';
        $hpp = [];
        $v = [];
        $t = [];
        $allTax = (float) $sale->items->sum('tax_amount');
        $pkp = app(PkpService::class);

        foreach ($sale->items as $item) {
            $hppItem = [];
            $qtyTotal = 0.0;
            foreach ($item->itemBatches as $slice) {
                $key = $this->ownerId($slice->stockBatch) ?? 0;
                $q = (float) $slice->quantity_deducted;
                $hppItem[$key] = ($hppItem[$key] ?? 0) + $q;
                $hpp[$key] = ($hpp[$key] ?? 0) + (float) $slice->hpp_at_sale * $q;
                $qtyTotal += $q;
            }
            if ($item->product && $item->product->product_type === 'service') {
                continue;
            }
            $net = (float) $item->subtotal - ($include ? (float) $item->tax_amount : 0);
            $tax = $allTax > 0 ? (float) $item->tax_amount : $net; // item tanpa kolom pajak: pakai bobot nilai
            if ($qtyTotal <= 0) {
                // K98a: Non-Inventaris = potongan milik pemilik produk dengan HPP 0 (biaya sudah dibukukan saat beli)
                // K147: Non-Inventaris bagi rata = satu potongan sama besar per pemilik
                $niOwners = $this->nonInventoryOwners($item->product, $sale->created_at) ?: [0];
                foreach ($niOwners as $niOwner) {
                    if ($niOwner) {
                        $hpp[$niOwner] = $hpp[$niOwner] ?? 0.0;
                    }
                }
                $hppItem = array_fill_keys($niOwners, 1.0);
                $qtyTotal = (float) count($niOwners);
            }
            // K97c: PPN hanya melekat pada potongan milik entitas PKP; semua PKP -> sama dengan sebelumnya.
            $qPkp = array_sum(array_filter($hppItem, fn ($q, $key) => $pkp->goodsPkp($key ?: null), ARRAY_FILTER_USE_BOTH));
            foreach ($hppItem as $key => $q) {
                $v[$key] = ($v[$key] ?? 0) + $net * $q / $qtyTotal;
                if ($qPkp > 0 && $pkp->goodsPkp($key ?: null)) {
                    $t[$key] = ($t[$key] ?? 0) + $tax * $q / $qPkp;
                }
            }
        }

        $norm = function (array $w): array {
            $sum = array_sum($w);
            return $sum > 0 ? array_map(fn ($x) => $x / $sum, $w) : [];
        };
        $hasOwner = count(array_filter(array_keys($hpp), fn ($k) => $k !== 0)) > 0;

        return $hasOwner
            ? ['hpp' => array_map(fn ($x) => round($x, 2), $hpp), 'v' => $norm($v), 't' => $norm($t)]
            : ['hpp' => [], 'v' => [], 't' => []];
    }

    /**
     * Posting jurnal sisi pemilik sebuah penjualan (satu jurnal per pemilik) + baris buku bantu.
     * Jurnal sisi ABC dibuat pemanggil. Dipanggil di dalam transaksi DB pemanggil.
     *
     * @param  array<int,array>  $ownerLines  ownerEntityId => baris jurnal (kurang dari 2 baris = dilewati)
     * @param  array<int,float>  $icAmounts   ownerEntityId => jumlah tagihan ABC -> pemilik
     * @return array<int,JournalEntry>        ownerEntityId => jurnal
     */
    public function postSaleSplit(Sale $sale, string $refPrefix, string $sourceType, array $ownerLines, array $icAmounts, string $basis, string $description, $date): array
    {
        $date = Carbon::parse($date);
        $posted = [];
        foreach ($ownerLines as $ownerId => $lines) {
            if (count($lines) < 2) {
                continue;
            }
            $posted[$ownerId] = $this->journalService->createEntry([
                'entity_id'      => $ownerId,
                'reference_type' => $refPrefix . $ownerId,
                'reference_id'   => $sale->id,
                'entry_date'     => $date->format('Y-m-d'),
                'posting_period' => $date->format('Y-m'),
                'description'    => $description,
                'created_by'     => $sale->cashier_id,
            ], $lines);
        }
        $abcId = Entity::abc()->id;
        foreach ($icAmounts as $ownerId => $amount) {
            if (abs($amount) >= 0.005) {
                $this->record($abcId, $ownerId, $amount, $basis, $sourceType, $sale->id, $date, $description, isset($posted[$ownerId]) ? $posted[$ownerId]->id : null);
            }
        }
        return $posted;
    }

    /**
     * Posisi bersih ABC terhadap $counterpartyId pada rentang tanggal (batas inklusif, null = tanpa batas).
     * Positif = ABC berutang ke pihak itu. = SUM(debitur ABC, kreditur X) - SUM(debitur X, kreditur ABC).
     * Satu-satunya perhitungan: dipakai halaman Setoran dan laporan mutasi entitas.
     *
     * @return array{increase: float, decrease: float, net: float, by_basis: array<int,array{basis:string,amount:float}>}
     */
    public function position(int $counterpartyId, ?string $from = null, ?string $to = null): array
    {
        $abcId = Entity::abc()->id;
        $rows = DB::table('intercompany_entries')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('debtor_entity_id', $abcId)->where('creditor_entity_id', $counterpartyId))
                ->orWhere(fn ($w) => $w->where('debtor_entity_id', $counterpartyId)->where('creditor_entity_id', $abcId)))
            ->when($from, fn ($q) => $q->where('entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('entry_date', '<=', $to))
            ->selectRaw('basis, SUM(CASE WHEN debtor_entity_id = ? THEN amount ELSE -amount END) n', [$abcId])
            ->groupBy('basis')->get();

        return [
            'increase' => round((float) $rows->where('n', '>', 0)->sum('n'), 2),
            'decrease' => round((float) $rows->where('n', '<', 0)->sum('n'), 2),
            'net'      => round((float) $rows->sum('n'), 2),
            'by_basis' => $rows->map(fn ($r) => ['basis' => $r->basis, 'amount' => round((float) $r->n, 2)])->values()->all(),
        ];
    }

    /** Basis yang dipakai penjualan ini dulu (dari buku bantu), null bila tak pernah ditagihkan. */
    public function basisOf(string $sourceType, int $sourceId): ?string
    {
        return IntercompanyEntry::where('source_type', $sourceType)->where('source_id', $sourceId)->value('basis');
    }

    public function record(
        int $debtorId,
        int $creditorId,
        float $amount,
        string $basis,
        string $sourceType,
        int $sourceId,
        $date,
        string $memo,
        ?int $journalEntryId = null
    ): IntercompanyEntry {
        return IntercompanyEntry::create([
            'debtor_entity_id'   => $debtorId,
            'creditor_entity_id' => $creditorId,
            'amount'             => round($amount, 2),
            'basis'              => $basis,
            'source_type'        => $sourceType,
            'source_id'          => $sourceId,
            'journal_entry_id'   => $journalEntryId,
            'entry_date'         => Carbon::parse($date)->toDateString(),
            'memo'               => $memo,
        ]);
    }

    /**
     * Balik sisa tagihan sebuah sumber (void/ubah/retur penuh): satu baris -net per pasangan.
     * Aman dipanggil berulang karena yang dibalik adalah saldo bersih.
     *
     * @param  array<int,int>  $reversalJournalByCreditor  creditor_entity_id => id jurnal pembalik
     */
    public function reverseSource(string $sourceType, int $sourceId, $date, string $memo, array $reversalJournalByCreditor = []): void
    {
        $nets = IntercompanyEntry::where('source_type', $sourceType)->where('source_id', $sourceId)
            ->selectRaw("debtor_entity_id, creditor_entity_id, basis, CASE WHEN memo = 'jasa' THEN 1 ELSE 0 END as is_jasa, SUM(amount) as net")
            ->groupBy('debtor_entity_id', 'creditor_entity_id', 'basis', DB::raw("CASE WHEN memo = 'jasa' THEN 1 ELSE 0 END"))
            ->get();
        foreach ($nets as $n) {
            if (abs((float) $n->net) < 0.005) {
                continue;
            }
            // baris jasa dibalik dengan memo 'jasa' juga, supaya rincian jasa di Setoran ikut nol
            $this->record((int) $n->debtor_entity_id, (int) $n->creditor_entity_id, -(float) $n->net, $n->basis,
                $sourceType, $sourceId, $date, $n->is_jasa ? self::MEMO_JASA : $memo, $reversalJournalByCreditor[$n->creditor_entity_id] ?? null);
        }
    }

    /**
     * Entitas $payer membayar kewajiban/biaya milik $beneficiary.
     *   Payer       : Dr 1-1260 / Cr $payerCreditAccount (kas)
     *   Beneficiary : Dr $beneficiaryDebitAccount / Cr 2-1400
     * Jurnal beneficiary memakai referensi ($sourceType, $sourceId) supaya pencarian lama tetap menemukannya.
     * Dipanggil di dalam transaksi DB pemanggil.
     */
    public function settle(
        Entity $payer,
        Entity $beneficiary,
        float $amount,
        string $sourceType,
        int $sourceId,
        Carbon $date,
        string $memo,
        string $beneficiaryDebitAccount,
        string $payerCreditAccount = '1-1110',
        ?int $createdBy = null
    ): JournalEntry {
        if ($payer->id === $beneficiary->id) {
            throw new JournalException('Penyelesaian antar entitas butuh dua entitas berbeda.');
        }
        $amount = round($amount, 2);
        $this->postPayerLeg($payer, $beneficiary, $amount, $sourceType, $sourceId, $date, $memo, $payerCreditAccount, $createdBy);
        $entry = $this->journalService->createEntry($this->header($beneficiary->id, $sourceType, $sourceId, $date, $memo, $createdBy), [
            ['account_code' => $beneficiaryDebitAccount, 'debit' => $amount, 'credit' => 0, 'memo' => $memo, 'sort_order' => 1],
            ['account_code' => '2-1400', 'debit' => 0, 'credit' => $amount, 'memo' => 'Ditalangi ' . $payer->name, 'sort_order' => 2],
        ]);
        $this->record($beneficiary->id, $payer->id, $amount, 'settle', $sourceType, $sourceId, $date, $memo, $entry->id);

        return $entry;
    }

    /**
     * K97a: beberapa penalang sekaligus (Modal Awal otomatis, terlama dulu). Jurnal beneficiary SATU persis seperti
     * settle() (referensi $sourceType/$sourceId); tiap penalang satu jurnal 'ic_payer:<sourceType>@<payerId>':
     * Dr 1-1260 / Cr tiap akun kas yang dipakai. Dipanggil di dalam transaksi DB pemanggil.
     *
     * @param  array<int,array{0:Entity,1:array<string,float>}>  $slices  [[penalang, [akunKas => jumlah]], ...]
     */
    public function settleMany(array $slices, Entity $beneficiary, string $sourceType, int $sourceId, Carbon $date, string $memo, string $beneficiaryDebitAccount, ?int $createdBy = null): JournalEntry
    {
        $amount = round(collect($slices)->sum(fn ($sl) => array_sum($sl[1])), 2);
        $entry = $this->journalService->createEntry($this->header($beneficiary->id, $sourceType, $sourceId, $date, $memo, $createdBy), [
            ['account_code' => $beneficiaryDebitAccount, 'debit' => $amount, 'credit' => 0, 'memo' => $memo, 'sort_order' => 1],
            ['account_code' => '2-1400', 'debit' => 0, 'credit' => $amount, 'memo' => 'Ditalangi Modal Awal', 'sort_order' => 2],
        ]);
        $this->postPayerSlices($slices, $beneficiary, $sourceType, $sourceId, $date, $memo, $createdBy, $entry->id);

        return $entry;
    }

    /** Sisi penalang untuk settleMany(): satu jurnal + satu baris buku bantu per penalang. */
    public function postPayerSlices(array $slices, Entity $beneficiary, string $sourceType, int $sourceId, Carbon $date, string $memo, ?int $createdBy, int $beneficiaryJournalId): void
    {
        foreach ($slices as [$payer, $accounts]) {
            $sum = round(array_sum($accounts), 2);
            $lines = [['account_code' => '1-1260', 'debit' => $sum, 'credit' => 0, 'memo' => 'Talangan untuk ' . $beneficiary->name, 'sort_order' => 1]];
            foreach ($accounts as $code => $amt) {
                $lines[] = ['account_code' => $code, 'debit' => 0, 'credit' => round($amt, 2), 'memo' => $memo, 'sort_order' => count($lines) + 1];
            }
            $this->journalService->createEntry($this->header($payer->id, 'ic_payer:' . $sourceType . '@' . $payer->id, $sourceId, $date, $memo, $createdBy), $lines);
            $this->record($beneficiary->id, $payer->id, $sum, 'settle', $sourceType, $sourceId, $date, $memo, $beneficiaryJournalId);
        }
    }

    /**
     * Sisi penalang saja: payer Dr 1-1260 / Cr kas. Pemanggil membukukan sisi beneficiary sendiri
     * (mis. jurnal gaji ABC yang kredit kasnya diganti 2-1400) lalu memanggil record().
     */
    public function postPayerLeg(Entity $payer, Entity $beneficiary, float $amount, string $sourceType, int $sourceId, Carbon $date, string $memo, string $payerCreditAccount = '1-1110', ?int $createdBy = null): JournalEntry
    {
        $amount = round($amount, 2);

        return $this->journalService->createEntry($this->header($payer->id, 'ic_payer:' . $sourceType, $sourceId, $date, $memo, $createdBy), [
            ['account_code' => '1-1260', 'debit' => $amount, 'credit' => 0, 'memo' => 'Talangan untuk ' . $beneficiary->name, 'sort_order' => 1],
            ['account_code' => $payerCreditAccount, 'debit' => 0, 'credit' => $amount, 'memo' => $memo, 'sort_order' => 2],
        ]);
    }

    private function header(int $entityId, string $refType, int $sourceId, Carbon $date, string $memo, ?int $createdBy): array
    {
        return [
            'entity_id'      => $entityId,
            'reference_type' => $refType,
            'reference_id'   => $sourceId,
            'entry_date'     => $date->format('Y-m-d'),
            'posting_period' => $date->format('Y-m'),
            'description'    => $memo,
            'created_by'     => $createdBy ?? auth()->id(),
        ];
    }
}
