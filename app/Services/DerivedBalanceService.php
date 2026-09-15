<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\Sale;
use App\Models\Expense;
use App\Models\GoodsReceiving;
use App\Models\StockBatch;
use App\Models\SaleItemBatch;
use App\Models\Payroll;
use Illuminate\Support\Facades\DB;

/**
 * Service untuk perhitungan saldo turunan (dari tabel transaksi operasional).
 *
 * Digunakan oleh AccountingController untuk trial balance / general ledger,
 * serta oleh OpeningBalanceCommand untuk menghitung selisih saldo transaksi.
 *
 * Saldo selalu dikembalikan sebagai magnitude positif dalam arah
 * normal_balance akun (debit untuk asset/expense, kredit untuk liability/equity/revenue).
 */
class DerivedBalanceService
{
    // Konstanta kode akun - dipakai untuk switch-case perhitungan
    public const CODE_PENDAPATAN_JASA = '4-2000';
    public const CODE_PENDAPATAN_JUAL = '4-1100';
    public const CODE_HPP = '5-1300';
    public const CODE_BEBAN_GAJI = '6-3001';
    public const CODE_BEBAN_SEWA = '6-1101';
    public const CODE_BEBAN_LISTRIK = '6-1100';
    public const CODE_BEBAN_ATK = '6-1102';
    public const CODE_BEBAN_PEMASARAN = '6-2000';
    public const CODE_BEBAN_PENYUSUTAN = '6-5001';
    public const CODE_PERSEDIAAN = '1-2010';
    public const CODE_KAS = '1-1110';
    public const CODE_HUTANG_USAHA = '2-1101';
    public const CODE_PPN_MASUKAN = '1-1410';
    public const CODE_PPN_KELUARAN = '2-4110';

    /**
     * Hitung saldo turunan untuk SEMUA akun aktif untuk periode tertentu.
     *
     * @param string $startDate  Tanggal awal (inclusive) format Y-m-d H:i:s
     * @param string $endDateExclusive  Tanggal akhir (exclusive) format Y-m-d H:i:s
     * @return array  [code => balance] balance = magnitude positif dalam arah normal_balance
     */
    public function balancesForPeriod(string $startDate, string $endDateExclusive): array
    {
        $accounts = ChartOfAccount::where('is_active', true)
            ->orderBy('code')
            ->get()
            ->keyBy('code');

        $result = [];
        foreach ($accounts as $code => $account) {
            $result[$code] = $this->computeAccountBalance($account, $startDate, $endDateExclusive);
        }

        return $result;
    }

    /**
     * Hitung saldo turunan kumulatif SEMUA akun aktif sampai tanggal tertentu.
     *
     * Digunakan oleh OpeningBalanceCommand untuk menghitung saldo turunan
     * "s.d. --date" (setiap hari sampai tanggal tersebut).
     *
     * Untuk akun yang bersifat point-in-time (persediaan, utang), tanggal tidak
     * dipakai - saldo tetap jadi state terkini.
     *
     * @param string $date  Tanggal potong (inclusive) format Y-m-d
     * @return array  [code => balance] balance = magnitude positif dalam arah normal_balance
     */
    public function balancesToDate(string $date): array
    {
        // Karena "s.d. --date" artinya cumulative sampai tanggal tersebut,
        // kita gunakan rentang dari epoch sampai hari setelah tanggal (exclusive)
        $start = '1970-01-01 00:00:00';
        $end   = date('Y-m-d H:i:s', strtotime($date . ' +1 day'));
        return $this->balancesForPeriod($start, $end);
    }

    /**
     * Hitung saldo turunan untuk satu akun saja, konsolidasi (semua entitas).
     *
     * @param ChartOfAccount $account
     * @param string $startDate
     * @param string $endDateExclusive
     * @return float  Magnitude positif dalam arah normal_balance
     */
    public function accountBalance(ChartOfAccount $account, string $startDate, string $endDateExclusive): float
    {
        return $this->computeAccountBalance($account, $startDate, $endDateExclusive);
    }

    /**
     * Hitung saldo for a single account for a specific period.
     * Returns a positive magnitude in the direction of the account's normal balance.
     */
    protected function computeAccountBalance(ChartOfAccount $account, string $startDate, string $endDateExclusive): float
    {
        $balance = 0.0;

        switch ($account->code) {
            case self::CODE_PENDAPATAN_JASA:
                $balance = (float) Sale::where('status', 'completed')
                    ->whereHas('items.product', fn($q) => $q->where('product_type', 'service'))
                    ->where('created_at', '>=', $startDate)
                    ->where('created_at', '<', $endDateExclusive)
                    ->sum('grand_total');
                break;

            case self::CODE_PENDAPATAN_JUAL:
                $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                    ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sales.status', 'completed')
                    ->where('sales.created_at', '>=', $startDate)
                    ->where('sales.created_at', '<', $endDateExclusive)
                    ->sum(DB::raw('sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal'));
                break;

            case self::CODE_HPP:
                $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                    ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sales.status', 'completed')
                    ->where('sales.created_at', '>=', $startDate)
                    ->where('sales.created_at', '<', $endDateExclusive)
                    ->sum(DB::raw('sale_item_batches.hpp_at_sale * sale_item_batches.quantity_deducted'));
                break;

            case self::CODE_BEBAN_GAJI:
                $balance = (float) Payroll::where('created_at', '>=', $startDate)
                    ->where('created_at', '<', $endDateExclusive)
                    ->sum('net_salary');
                break;

            case self::CODE_BEBAN_SEWA:
            case self::CODE_BEBAN_LISTRIK:
            case self::CODE_BEBAN_ATK:
            case self::CODE_BEBAN_PEMASARAN:
                $cats = $this->expenseCategoryKeywords($account->code);
                $balance = (float) Expense::where('status', 'approved')
                    ->where(function ($q) use ($cats) {
                        foreach ($cats as $c) {
                            $q->orWhere('category', 'like', "%{$c}%");
                        }
                    })
                    ->where('created_at', '>=', $startDate)
                    ->where('created_at', '<', $endDateExclusive)
                    ->sum('amount');
                break;

            case self::CODE_BEBAN_PENYUSUTAN:
                // Simplified — not implemented yet
                $balance = 0.0;
                break;

            case self::CODE_PERSEDIAAN:
                // Persediaan: state terkini (tidak tergantung rentang tanggal)
                $balance = (float) StockBatch::where('quantity_remaining', '>', 0)
                    ->select(DB::raw('COALESCE(SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)), 0) as total'))
                    ->first()
                    ->total ?? 0;
                break;

            case self::CODE_KAS:
                // Kas: grand_total sales completed (konsolidasi semua entitas)
                $balance = (float) Sale::where('status', 'completed')
                    ->where('created_at', '>=', $startDate)
                    ->where('created_at', '<', $endDateExclusive)
                    ->sum('grand_total');
                break;

            case self::CODE_HUTANG_USAHA:
                // Utang usaha: total_akhir dari semua goods receiving (state terkini)
                $balance = (float) GoodsReceiving::sum('total_akhir');
                break;

            case self::CODE_PPN_MASUKAN:
                // PPN masukan: pajak_nominal dari goods receiving (state terkini)
                $balance = (float) GoodsReceiving::where('pajak_nominal', '>', 0)
                    ->sum('pajak_nominal');
                break;

            case self::CODE_PPN_KELUARAN:
                // PPN keluaran: tax_amount dari completed sales
                $balance = (float) Sale::where('status', 'completed')
                    ->where('created_at', '>=', $startDate)
                    ->where('created_at', '<', $endDateExclusive)
                    ->sum('tax_amount');
                break;

            default:
                // Untuk akun lain yang tidak eksplisit dipetakan,
                // gunakan journal_lines sebagai sumber kebenaran jika ada.
                // Ini adalah fallback - tidak semua akun memiliki transaksi operasional terpisah.
                break;
        }

        return $balance;
    }

    /**
     * Kata kunci kategori expense per kode akun biaya.
     * Dipakai untuk mapping kategori UI ke akun beban.
     */
    protected function expenseCategoryKeywords(string $code): array
    {
        return [
            self::CODE_BEBAN_SEWA      => ['sewa'],
            self::CODE_BEBAN_LISTRIK   => ['listrik', 'air', 'utilitas'],
            self::CODE_BEBAN_ATK       => ['atk', 'alat tulis', 'operasional'],
            self::CODE_BEBAN_PEMASARAN => ['pemasaran', 'iklan', 'promosi'],
        ][$code] ?? [];
    }

    /**
     * Hitung total debit dan credit (dalam arah normal) untuk seluruh akun.
     *
     * @param string $startDate
     * @param string $endDateExclusive
     * @return array ['total_debit' => float, 'total_credit' => float, 'accounts' => array]
     */
    public function trialBalanceForPeriod(string $startDate, string $endDateExclusive): array
    {
        $balances = $this->balancesForPeriod($startDate, $endDateExclusive);

        $accounts = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach (ChartOfAccount::where('is_active', true)
            ->orderBy('code')
            ->get() as $account) {
            $balance = $balances[$account->code] ?? 0.0;

            if ($account->normal_balance === 'debit') {
                $totalDebit += $balance;
            } else {
                $totalCredit += $balance;
            }

            $accounts[] = [
                'id'             => $account->id,
                'code'           => $account->code,
                'name'           => $account->name,
                'type'           => $account->type,
                'normal_balance' => $account->normal_balance,
                'balance'        => $balance,
            ];
        }

        return [
            'accounts'     => $accounts,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }
}