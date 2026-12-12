<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\DamagedItem;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\Supplier;
use App\Models\JournalEntry;
use App\Models\PhysicalStockLog;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K132: Barang Rusak (Retur). Barang void bertanda Rusak tidak kembali ke stok; nilainya parkir di 1-2050
 * (jurnal void: SaleJournalService::createForDamagedVoid) dan dicatat di damaged_items sampai:
 *  - diretur ke supplier: Dr 2-1101 Utang Usaha / Cr 1-2050 (stock_batches TIDAK disentuh, barang sudah keluar), atau
 *  - dibuang: Dr 6-4003 Beban Barang Rusak / Cr 1-2050.
 * Jurnal tiap baris memakai buku yang sama dengan jurnal void-nya (buku pemilik batch, selain itu ABC).
 */
class DamagedItemService
{
    public const RETUR_REF = 'damaged_retur';
    public const BUANG_REF = 'damaged_buang';
    public const CLAIM_ACCOUNT = '1-1240';
    public const RECLASS_REF = 'sale_damaged_reclass';

    public function __construct(protected JournalService $journal, protected IntercompanyService $ic)
    {
    }

    /** Void: satu baris per (item bon, produk, gudang, pemilik, supplier). Idempoten per item bon. @return int baris baru */
    public function recordFromVoid(Sale $sale): int
    {
        $sale->loadMissing('items.itemBatches.stockBatch.entity');
        $created = 0;
        foreach ($sale->items->where('is_damaged', true) as $item) {
            if (DamagedItem::where('sale_item_id', $item->id)->exists()) {
                continue;
            }
            $groups = [];
            foreach ($item->itemBatches as $slice) {
                $b = $slice->stockBatch;
                if (! $b) {
                    continue;
                }
                $owner = $this->ic->ownerId($b);
                $key = $b->product_id . '|' . $b->warehouse_id . '|' . ($owner ?? 0) . '|' . ($b->supplier_id ?? 0) . '|' . ($b->receiving_id ?? 0);
                $g = &$groups[$key];
                $g ??= ['product_id' => $b->product_id, 'warehouse_id' => $b->warehouse_id, 'entity_id' => $b->entity_id,
                    'owner_id' => $owner, 'supplier_id' => $b->supplier_id ?: ($b->receiving?->supplier_id), 'receiving_id' => $b->receiving_id, 'qty' => 0.0, 'total' => 0.0];
                $g['qty'] += (float) $slice->quantity_deducted;
                $g['total'] += (float) $slice->hpp_at_sale * (float) $slice->quantity_deducted;
                unset($g);
            }
            foreach ($groups as $g) {
                if ($g['qty'] <= 0) {
                    continue;
                }
                DamagedItem::create([
                    'product_id' => $g['product_id'], 'warehouse_id' => $g['warehouse_id'], 'entity_id' => $g['entity_id'],
                    'owner_id' => $g['owner_id'], 'supplier_id' => $g['supplier_id'], 'receiving_id' => $g['receiving_id'],
                    'sale_id' => $sale->id, 'sale_item_id' => $item->id, 'invoice_number' => $sale->invoice_number,
                    'quantity' => $g['qty'], 'unit_cost' => round($g['total'] / $g['qty'], 4), 'total_cost' => round($g['total'], 2),
                    'status' => DamagedItem::PENDING,
                ]);
                $created++;
            }
        }

        return $created;
    }

    /**
     * Retur ke supplier / buang untuk baris yang masih menunggu. Semua-atau-tidak-sama-sekali.
     *
     * @param  'retur'|'buang' $action
     * @throws \DomainException baris tak ditemukan / sudah diproses (pesan siap tampil)
     * @throws \App\Exceptions\JournalException
     */
    public function resolve(array $ids, string $action, ?int $supplierId, ?string $date, ?string $note, int $userId): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $retur = $action === 'retur';
        $on = $date ? Carbon::parse($date) : now();

        return DB::transaction(function () use ($ids, $retur, $supplierId, $on, $note, $userId) {
            $rows = DamagedItem::whereIn('id', $ids)->lockForUpdate()->with('product')->get();
            if ($rows->count() !== count($ids)) {
                throw new \DomainException('Ada barang rusak yang tidak ditemukan.');
            }
            foreach ($rows as $d) {
                if ($d->status !== DamagedItem::PENDING) {
                    throw new \DomainException('Barang rusak ' . ($d->product?->name ?? '#' . $d->id) . ' (' . $d->invoice_number . ') sudah diproses.');
                }
            }
            if ($retur) {
                // Baris dari bon mengurangi utang bon itu, jadi harus diretur ke supplier bon tersebut.
                foreach ($rows as $d) {
                    $billSupplier = $d->receiving_id ? GoodsReceiving::whereKey($d->receiving_id)->value('supplier_id') : null;
                    if ($billSupplier && (int) $billSupplier !== (int) $supplierId) {
                        $name = Supplier::withTrashed()->whereKey($billSupplier)->value('name');
                        throw new \DomainException('Barang ' . ($d->product?->name ?? '#' . $d->id) . ' (' . $d->invoice_number . ') berasal dari bon supplier ' . $name . '; retur ke supplier itu.');
                    }
                }
            }
            foreach ($rows as $d) {
                $this->postResolution($d, $retur, $on, $supplierId);
                $d->update([
                    'status' => $retur ? DamagedItem::RETURNED : DamagedItem::DISCARDED,
                    'resolved_at' => $on->toDateString(), 'resolved_by' => $userId,
                    'resolved_supplier_id' => $retur ? $supplierId : null, 'note' => $note,
                ]);
                $this->trace($d, $retur, $on, $userId);
            }

            return $rows->count();
        });
    }

    private function postResolution(DamagedItem $d, bool $retur, Carbon $on, ?int $supplierId): JournalEntry
    {
        $amount = round((float) $d->total_cost, 2);
        $owner = (int) ($d->owner_id ?? 0);
        $base = $retur ? self::RETUR_REF : self::BUANG_REF;
        $supplierName = $retur && $supplierId ? Supplier::withTrashed()->whereKey($supplierId)->value('name') : null;
        $label = $retur ? 'Retur barang rusak ke supplier ' . $supplierName . ', bon ' : 'Buang barang rusak ';
        // Retur dari bon: kurangi utang bon (2-1101, dibaca outstandingFor). Tanpa bon: klaim ke supplier (1-1240), utang tak disentuh.
        $debit = $retur ? ($d->receiving_id ? '2-1101' : self::CLAIM_ACCOUNT) : SaleJournalService::DAMAGED_EXPENSE_ACCOUNT;

        return $this->journal->createEntry([
            'entity_id'      => $owner ?: Entity::abc()->id,
            'reference_type' => $owner ? $base . '_ic_' . $owner : $base,
            'reference_id'   => $d->id,
            'entry_date'     => $on->format('Y-m-d'),
            'posting_period' => $on->format('Y-m'),
            'description'    => $label . $d->invoice_number,
            'created_by'     => auth()->id(),
        ], [
            ['account_code' => $debit, 'debit' => $amount, 'credit' => 0, 'memo' => $label . $d->invoice_number, 'sort_order' => 1],
            ['account_code' => SaleJournalService::DAMAGED_PENDING_ACCOUNT, 'debit' => 0, 'credit' => $amount,
                'memo' => 'Keluar dari barang rusak ' . $d->invoice_number, 'sort_order' => 2],
        ]);
    }

    /** Baris info di kartu stok (qty 0, seperti void_damaged) + jejak audit. */
    private function trace(DamagedItem $d, bool $retur, Carbon $on, int $userId): void
    {
        $qty = rtrim(rtrim(number_format((float) $d->quantity, 4, '.', ''), '0'), '.');
        $stock = (float) (Product::find($d->product_id)?->total_stock ?? 0);
        PhysicalStockLog::record([
            'product_id'     => $d->product_id,
            'entity_id'      => $d->entity_id,
            'warehouse_id'   => $d->warehouse_id,
            'rack_id'        => Product::where('id', $d->product_id)->value('rack_location_id'),
            'reference_type' => DamagedItem::class,
            'reference_id'   => $d->id,
            'event_type'     => $retur ? 'damaged_retur' : 'damaged_buang',
            'qty_before'     => $stock,
            'qty_change'     => 0,
            'qty_after'      => $stock,
            'notes'          => ($retur ? 'Rusak diretur ke supplier' : 'Rusak dibuang') . ' (bon ' . $d->invoice_number . '): ' . $qty . ' unit, tanggal ' . $on->format('d/m/Y'),
            'user_id'        => $userId,
        ]);
        AuditLog::create([
            'user_id' => $userId, 'action' => $retur ? 'Retur Barang Rusak' : 'Buang Barang Rusak', 'module' => 'Warehouse',
            'subject_type' => DamagedItem::class, 'subject_id' => $d->id,
            'new_values' => ['invoice' => $d->invoice_number, 'product_id' => $d->product_id, 'quantity' => $d->quantity,
                'total_cost' => $d->total_cost, 'supplier_id' => $d->resolved_supplier_id, 'tanggal' => $on->toDateString()],
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * Pasang data lama (void Rusak K130 di v2026.12.25): buat baris menunggu_retur dan pindahkan beban 6-4003-nya
     * ke 1-2050 dengan satu jurnal penyesuaian per buku per bon. Idempoten; tidak melempar bila bagan akun belum ada.
     *
     * @return array{rows:int, reclass:int}
     */
    public function backfill(): array
    {
        $out = ['rows' => 0, 'reclass' => 0];
        if (! Schema::hasTable('damaged_items') || ! Schema::hasTable('chart_of_accounts')) {
            return $out;
        }
        $pending = ChartOfAccount::where('code', SaleJournalService::DAMAGED_PENDING_ACCOUNT)->whereNull('entity_id')->first();
        $expense = ChartOfAccount::where('code', SaleJournalService::DAMAGED_EXPENSE_ACCOUNT)->whereNull('entity_id')->first();
        if (! $pending || ! $expense) {
            return $out;
        }

        $sales = Sale::where('status', Sale::STATUS_VOIDED)->whereHas('items', fn ($q) => $q->where('is_damaged', true))->get();
        foreach ($sales as $sale) {
            DB::transaction(function () use ($sale, $pending, $expense, &$out) {
                $out['rows'] += $this->recordFromVoid($sale);
                foreach (DamagedItem::where('sale_id', $sale->id)->distinct()->pluck('owner_id') as $owner) {
                    $owner = (int) $owner;
                    $k130Type = $owner ? SaleJournalService::DAMAGED_OWNER_REF_PREFIX . $owner : SaleJournalService::DAMAGED_REF_TYPE;
                    $type = $owner ? self::RECLASS_REF . '_ic_' . $owner : self::RECLASS_REF;
                    if (JournalEntry::where('reference_type', $type)->where('reference_id', $sale->id)->exists()) {
                        continue;
                    }
                    $old = JournalEntry::where('reference_type', $k130Type)->where('reference_id', $sale->id)->first();
                    $amount = $old ? (float) DB::table('journal_lines')->where('journal_entry_id', $old->id)->where('account_id', $expense->id)->sum('debit') : 0.0;
                    if ($amount <= 0) {
                        continue; // jurnal baru K132 (sudah di 1-2050) atau tidak ada jurnal K130
                    }
                    $on = now();
                    $this->journal->createEntry([
                        'entity_id' => $owner ?: Entity::abc()->id, 'reference_type' => $type, 'reference_id' => $sale->id,
                        'entry_date' => $on->format('Y-m-d'), 'posting_period' => $on->format('Y-m'),
                        'description' => 'Reklasifikasi barang rusak void ' . $sale->invoice_number, 'created_by' => $sale->voided_by,
                    ], [
                        ['account_code' => SaleJournalService::DAMAGED_PENDING_ACCOUNT, 'debit' => round($amount, 2), 'credit' => 0,
                            'memo' => 'Barang rusak menunggu retur ' . $sale->invoice_number, 'sort_order' => 1],
                        ['account_code' => SaleJournalService::DAMAGED_EXPENSE_ACCOUNT, 'debit' => 0, 'credit' => round($amount, 2),
                            'memo' => 'Balik beban barang rusak ' . $sale->invoice_number, 'sort_order' => 2],
                    ]);
                    $out['reclass']++;
                }
            });
        }

        return $out;
    }
}
