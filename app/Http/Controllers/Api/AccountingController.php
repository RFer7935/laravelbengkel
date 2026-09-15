<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\Sale;
use App\Models\Expense;
use App\Models\GoodsReceiving;
use App\Models\StockBatch;
use App\Models\SaleItemBatch;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AccountingController extends Controller
{
    /**
     * Revisi #12 (standarisasi COA): trial balance/general ledger di controller ini
     * MENYIMULASIKAN saldo langsung dari tabel operasional (Sale/Expense/StockBatch/
     * Payroll) berdasarkan kode akun — tidak ada tabel jurnal sungguhan. Sebelumnya
     * hardcode ke 21 kode lama (mis. '4101'); sekarang dipetakan ke kode PDF resmi.
     * Kode lama tetap ada di DB (is_active=false, lihat AccountingSeeder) tapi TIDAK
     * lagi dipakai simulasi ini karena hanya akun is_active=true yang di-loop.
     *
     * Peta kode lama -> kode PDF baru (didokumentasikan agar audit trail jelas):
     *   4101 (Pendapatan Jasa Servis)      -> 4-2000 PENDAPATAN JASA
     *   4102 (Pendapatan Penjualan Produk) -> 4-1100 PENDAPATAN JUAL
     *   5101 (HPP)                         -> 5-1300 HARGA POKOK PENJUALAN
     *   5201 (Beban Gaji)                  -> 6-3001 BIAYA GAJI PEGAWAI
     *   5202 (Beban Sewa)                  -> 6-1101 BIAYA SEWA
     *   5203 (Beban Listrik & Air)         -> 6-1100 BIAYA LISTRIK/AIR/TELEPON
     *   5204 (Beban ATK & Operasional)     -> 6-1102 BIAYA ATK
     *   5205 (Beban Pemasaran)             -> 6-2000 BIAYA PEMASARAN (Header — dipakai
     *                                          sbg key agregasi tampilan, bukan posting)
     *   5206 (Penyusutan Peralatan)        -> 6-5001 BIAYA PENYUSUTAN
     *   1301 (Persediaan Suku Cadang)      -> 1-2010 PERSEDIAAN BARANG
     *   1101 (Kas Tunai)                   -> 1-1110 KAS KECIL
     */
    private const CODE_PENDAPATAN_JASA = '4-2000';
    private const CODE_PENDAPATAN_JUAL = '4-1100';
    private const CODE_HPP = '5-1300';
    private const CODE_BEBAN_GAJI = '6-3001';
    private const CODE_BEBAN_SEWA = '6-1101';
    private const CODE_BEBAN_LISTRIK = '6-1100';
    private const CODE_BEBAN_ATK = '6-1102';
    private const CODE_BEBAN_PEMASARAN = '6-2000';
    private const CODE_BEBAN_PENYUSUTAN = '6-5001';
    private const CODE_PERSEDIAAN = '1-2010';
    private const CODE_KAS = '1-1110';
    // Additional accounts for balanced trial balance
    private const CODE_HUTANG_USAHA = '2-1101';
    private const CODE_PPN_MASUKAN = '1-1410';
    private const CODE_PPN_KELUARAN = '2-4110';

    /**
     * Batas atas EKSKLUSIF suatu periode (hari pertama periode berikutnya).
     *
     * Sebelumnya endDate dihitung sebagai tanggal tanpa jam (mis. date('Y-m-t', ...)
     * -> "2026-08-31"), lalu dipakai sebagai batas ATAS whereBetween. MySQL
     * membandingkan tanggal tanpa jam itu sebagai "2026-08-31 00:00:00", sehingga
     * SETIAP transaksi yang terjadi setelah tengah malam pada hari terakhir
     * bulan/tahun yang sedang dilaporkan hilang dari trial balance/general ledger
     * tanpa error apa pun. Dengan batas EKSKLUSIF (hari pertama periode berikutnya)
     * dan perbandingan `>= start` DAN `< end`, seluruh hari terakhir periode ikut
     * terhitung, termasuk detik-detik menjelang tengah malam berikutnya.
     */
    /**
     * Hari pertama periode (batas ATAS EKSKLUSIF adalah periode berikutnya).
     *
     * Wajib nol-padded (mis. "2026-08-01", bukan "2026-8-01") karena SQLite
     * membandingkan datetime TEXT secara leksikografis. Bulan tak ter-padding
     * membuat '2026-8-01' > '2026-08-31 23:59:59' ('8' > '0' pada indeks ke-5),
     * sehingga transaksi akhir bulan tak pernah terjangkau. MySQL memakai parser
     * date-anda yang toleran sehingga bug tidak kelihatan hanya di sana.
     */
    private static function periodStart(int $year, int $month, string $period = 'monthly'): string
    {
        return $period === 'yearly'
            ? sprintf('%04d-01-01', $year)
            : sprintf('%04d-%02d-01', $year, $month);
    }

    private static function periodEndExclusive(string $startDate, string $period = 'monthly'): string
    {
        return $period === 'yearly'
            ? date('Y-m-d', strtotime($startDate . ' +1 year'))
            : date('Y-m-d', strtotime($startDate . ' +1 month'));
    }

    /**
     * Get chart of accounts.
     */
    public function chartOfAccounts(Request $request): JsonResponse
    {
        $query = ChartOfAccount::where('is_active', true);

        if ($request->entity_id) {
            $query->where(function ($q) use ($request) {
                $q->where('entity_id', $request->entity_id)
                  ->orWhereNull('entity_id');
            });
        }

        $accounts = $query->orderBy('code')->get();

        return response()->json([
            'accounts' => $accounts,
            'total' => $accounts->count(),
        ]);
    }

    /**
     * Trial balance konsolidasi + internal breakdown.
     * Default: seluruh badan usaha.
     * Dengan entity_id: internal scope per gudang + disclaimer.
     */
    public function trialBalance(Request $request): JsonResponse
    {
        $period = $request->period ?? 'monthly';
        $month = $request->month ?? now()->month;
        $year = $request->year ?? now()->year;
        $entityId = $request->entity_id;

        $scope = $entityId ? 'internal' : 'consolidated';
        $disclaimer = $entityId ? 'Analisis internal per gudang — bukan laporan keuangan.' : null;

        // Determine entities for internal breakdown
        if ($entityId) {
            $entities = Entity::where('id', $entityId)->get();
        } else {
            $entities = Entity::all();
        }

        // Consolidated balances (all entities + NULL)
        $consolidated = $this->calculateConsolidatedBalances($period, $month, $year);

        // Internal breakdown per entity
        $internalBreakdown = [];
        foreach ($entities as $entity) {
            $balances = $this->calculateEntityBalances($entity, $period, $month, $year);

            $internalBreakdown[] = [
                'entity_id'   => $entity->id,
                'entity_name' => $entity->name,
                'accounts'    => $balances['accounts'],
                'total_debit' => $balances['total_debit'],
                'total_credit' => $balances['total_credit'],
                'disclaimer'  => 'Analisis internal per gudang — bukan laporan keuangan.',
            ];
        }

        $response = [
            'consolidated'       => [
                'accounts'     => $consolidated['accounts'],
                'total_debit'  => $consolidated['total_debit'],
                'total_credit' => $consolidated['total_credit'],
                'is_balanced'  => $consolidated['is_balanced'],
            ],
            'internal_breakdown' => $internalBreakdown,
            'scope'              => $scope,
            'period'             => $period,
            'month'              => $month,
            'year'               => $year,
        ];

        if ($disclaimer) {
            $response['disclaimer'] = $disclaimer;
        }

        return response()->json($response);
    }

    /**
     * General ledger (Buku Besar) for a specific account.
     * Default: seluruh badan usaha (tidak ada filter entity_id).
     * Dengan entity_id: internal scope + disclaimer.
     */
    public function generalLedger(Request $request): JsonResponse
    {
        $request->validate([
            'account_id' => 'required|exists:chart_of_accounts,id',
        ]);

        $account = ChartOfAccount::findOrFail($request->account_id);
        $entityId = $request->entity_id;
        $month = $request->month ?? now()->month;
        $year = $request->year ?? now()->year;

        $startDate = self::periodStart((int) $year, (int) $month);
        $endDate = self::periodEndExclusive($startDate);

        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        // Determine scope
        $scope = $entityId ? 'internal' : 'consolidated';
        $disclaimer = $entityId ? 'Analisis internal per gudang — bukan laporan keuangan.' : null;

        // Based on account type, pull transactions from operational tables
        switch ($account->type) {
            case 'revenue':
                // Pendapatan Jasa Servis (4101) or Penjualan Produk (4102)
                $revenueData = $this->getRevenueEntries($account, $entityId, $startDate, $endDate);
                $entries = $revenueData['entries'];
                $totalDebit = $revenueData['total_debit'];
                $totalCredit = $revenueData['total_credit'];
                break;

            case 'expense':
                $expenseData = $this->getExpenseEntries($account, $entityId, $startDate, $endDate);
                $entries = $expenseData['entries'];
                $totalDebit = $expenseData['total_debit'];
                $totalCredit = $expenseData['total_credit'];
                break;

            case 'asset':
                $assetData = $this->getAssetEntries($account, $entityId, $startDate, $endDate);
                $entries = $assetData['entries'];
                $totalDebit = $assetData['total_debit'];
                $totalCredit = $assetData['total_credit'];
                break;

            default:
                $entries = [];
        }

        $response = [
            'account'     => $account,
            'period'      => ['month' => (int)$month, 'year' => (int)$year],
            'scope'       => $scope,
            'entries'     => $entries,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'balance'     => $totalDebit - $totalCredit,
        ];

        if ($disclaimer) {
            $response['disclaimer'] = $disclaimer;
        }

        return response()->json($response);
    }

    /**
     * Tax report (SPT) per entity.
     * Monthly omzet & pembelian for SPT reporting.
     */
    public function taxReport(Request $request): JsonResponse
    {
        $entityId = $request->entity_id;
        $year = $request->year ?? now()->year;

        $entities = $entityId
            ? Entity::where('id', $entityId)->get()
            : Entity::all();

        $result = [];
        $taxRate = (float) Setting::get('tax_rate', 11);

        foreach ($entities as $entity) {
            $monthlyData = [];

            for ($m = 1; $m <= 12; $m++) {
                $startDate = self::periodStart((int) $year, (int) $m);
                $endDate = self::periodEndExclusive($startDate);

                // Monthly omzet & PPN (completed sales) — scope per entity via stock_batches
                // Use subtotal for omzet (DPP), tax_amount stored per transaction
                $monthlyOmzetAndTax = DB::table('sale_item_batches')
                    ->join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                    ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('stock_batches.entity_id', $entity->id)
                    ->where('sales.status', 'completed')
                    ->where('sales.created_at', '>=', $startDate)
                    ->where('sales.created_at', '<', $endDate)
                    ->select(
                        DB::raw('SUM(sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal) as omzet'),
                        DB::raw('SUM(sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.tax_amount) as ppn')
                    )
                    ->first();

                $monthlyOmzet = $monthlyOmzetAndTax->omzet ?? 0;
                $monthlyPpn = $monthlyOmzetAndTax->ppn ?? 0;

                // Monthly purchases (goods receiving) — calculate from items
                $monthlyPembelian = DB::table('goods_receiving_items')
                    ->join('goods_receivings', 'goods_receivings.id', '=', 'goods_receiving_items.receiving_id')
                    ->where('goods_receivings.entity_id', $entity->id)
                    ->where('goods_receivings.created_at', '>=', $startDate)
                    ->where('goods_receivings.created_at', '<', $endDate)
                    ->select(DB::raw('COALESCE(SUM(goods_receiving_items.quantity * goods_receiving_items.purchase_price), 0) as total'))
                    ->first()
                    ->total ?? 0;

                $monthlyData[] = [
                    'month'            => $m,
                    'month_name'       => date('F', mktime(0, 0, 0, $m, 1)),
                    'omzet'            => (float) $monthlyOmzet,
                    'pembelian'        => (float) $monthlyPembelian,
                    'ppn_omzet'        => (float) $monthlyPpn,
                    'ppn_pembelian'    => round((float) $monthlyPembelian * $taxRate / 100, 2),
                ];
            }

            $yearTotalOmzet = array_sum(array_column($monthlyData, 'omzet'));
            $yearTotalPembelian = array_sum(array_column($monthlyData, 'pembelian'));
            $yearTotalPpn = array_sum(array_column($monthlyData, 'ppn_omzet'));

            $result[] = [
                'entity_id'          => $entity->id,
                'entity_name'        => $entity->name,
                'year'               => (int)$year,
                'monthly'            => $monthlyData,
                'year_total_omzet'   => $yearTotalOmzet,
                'year_total_pembelian' => $yearTotalPembelian,
                'ppn_terutang'       => (float) $yearTotalPpn,
                'ppn_masukan'        => round($yearTotalPembelian * $taxRate / 100, 2),
            ];
        }

        return response()->json([
            'entities' => $result,
            'year' => (int)$year,
        ]);
    }

/**
     * Saldo awal & modal awal report.
     * Default: konsolidasi (seluruh badan usaha).
     * Dengan entity_id: internal per gudang + disclaimer.
     */
    public function initialBalance(Request $request): JsonResponse
    {
        $entityId = $request->entity_id;

        $equityAccounts = ChartOfAccount::where('type', 'equity')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $assetAccounts = ChartOfAccount::where('type', 'asset')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        if ($entityId) {
            // Internal scope — filter per entity
            $equityAccounts = ChartOfAccount::where('type', 'equity')
                ->where(function ($q) use ($entityId) {
                    $q->where('entity_id', $entityId)
                        ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $assetAccounts = ChartOfAccount::where('type', 'asset')
                ->where(function ($q) use ($entityId) {
                    $q->where('entity_id', $entityId)
                        ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $entity = Entity::find($entityId);
            $inventoryValue = StockBatch::where('entity_id', $entityId)
                ->where('quantity_remaining', '>', 0)
                ->select(DB::raw('COALESCE(SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)), 0) as total'))
                ->first()
                ->total ?? 0;

            $cashFromSales = Sale::where('status', 'completed')->sum('grand_total');

            return response()->json([
                'scope'               => 'internal',
                'entity_id'           => $entityId,
                'entity_name'         => $entity?->name,
                'equity_accounts'     => $equityAccounts,
                'asset_accounts'      => $assetAccounts,
                'inventory_value'     => (float) $inventoryValue,
                'cash_from_sales'     => (float) $cashFromSales,
                'estimated_net_worth' => (float) ($inventoryValue + $cashFromSales),
                'disclaimer'          => 'Analisis internal per gudang — bukan laporan keuangan.',
            ]);
        }

        // Consolidated — all entities + NULL
        $consolidatedInventory = StockBatch::where('quantity_remaining', '>', 0)
            ->select(DB::raw('COALESCE(SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)), 0) as total'))
            ->first()
            ->total ?? 0;

        $consolidatedCash = Sale::where('status', 'completed')->sum('grand_total');
        $consolidatedNetWorth = (float) $consolidatedInventory + (float) $consolidatedCash;

        // Internal breakdown per entity
        $internalBreakdown = [];
        $entities = Entity::all();
        foreach ($entities as $entity) {
            $entityEquityAccounts = ChartOfAccount::where('type', 'equity')
                ->where(function ($q) use ($entity) {
                    $q->where('entity_id', $entity->id)
                        ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $entityAssetAccounts = ChartOfAccount::where('type', 'asset')
                ->where(function ($q) use ($entity) {
                    $q->where('entity_id', $entity->id)
                        ->orWhereNull('entity_id');
                })
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $inventoryValue = StockBatch::where('entity_id', $entity->id)
                ->where('quantity_remaining', '>', 0)
                ->select(DB::raw('COALESCE(SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)), 0) as total'))
                ->first()
                ->total ?? 0;

            $cashFromSales = Sale::where('status', 'completed')->sum('grand_total');

            $internalBreakdown[] = [
                'entity_id'           => $entity->id,
                'entity_name'         => $entity->name,
                'equity_accounts'     => $entityEquityAccounts,
                'asset_accounts'      => $entityAssetAccounts,
                'inventory_value'     => (float) $inventoryValue,
                'cash_from_sales'     => (float) $cashFromSales,
                'estimated_net_worth' => (float) ($inventoryValue + $cashFromSales),
                'disclaimer'          => 'Analisis internal per gudang — bukan laporan keuangan.',
            ];
        }

        return response()->json([
            'scope'            => 'consolidated',
            'equity_accounts'  => $equityAccounts,
            'asset_accounts'   => $assetAccounts,
            'inventory_value'  => (float) $consolidatedInventory,
            'cash_from_sales'  => (float) $consolidatedCash,
            'estimated_net_worth' => $consolidatedNetWorth,
            'internal_breakdown' => $internalBreakdown,
        ]);
    }

    // ─────────── PRIVATE HELPERS ───────────

    private function calculateEntityBalances(Entity $entity, string $period, int $month, int $year): array
    {
        $startDate = self::periodStart((int) $year, (int) $month, $period);
        $endDate = self::periodEndExclusive($startDate, $period);

        $accounts = ChartOfAccount::where(function ($q) use ($entity) {
                $q->where('entity_id', $entity->id)
                  ->orWhereNull('entity_id');
            })
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $resultAccounts = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($accounts as $account) {
            $balance = 0;

            switch ($account->code) {
                case self::CODE_PENDAPATAN_JASA:
                    $balance = (float) Sale::where('status', 'completed')
                        ->whereHas('items.product', fn($q) => $q->where('product_type', 'service'))
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('grand_total');
                    break;

                case self::CODE_PENDAPATAN_JUAL:
                    // Pendapatan produk per entitas — proporsional per batch
                    // (qty_deducted × unit_penjualan), bukan subtotal utuh per item
                    // yang terhitung berulang di setiap baris batch.
                    // sale_items.subtotal sudah termasuk diskon per item, jadi porsi
                    // ini mencerminkan nilai yang benar-benar dibayar.
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum(DB::raw('sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal'));
                    break;

                case self::CODE_HPP:
                    // HPP = Σ (hpp_at_sale_per_unit × quantity_deducted)
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum(DB::raw('sale_item_batches.hpp_at_sale * sale_item_batches.quantity_deducted'));
                    break;

                case self::CODE_BEBAN_GAJI:
                    $balance = (float) \App\Models\Payroll::where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('net_salary');
                    break;

                case self::CODE_BEBAN_SEWA:
                case self::CODE_BEBAN_LISTRIK:
                case self::CODE_BEBAN_ATK:
                case self::CODE_BEBAN_PEMASARAN:
                    $cats = self::expenseCategoryKeywords($account->code);
                    $balance = (float) Expense::where('entity_id', $entity->id)
                        ->where('status', 'approved')
                        ->where(function ($q) use ($cats) {
                            foreach ($cats as $c) {
                                $q->orWhere('category', 'like', "%{$c}%");
                            }
                        })
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('amount');
                    break;

                case self::CODE_BEBAN_PENYUSUTAN:
                    $balance = 0; // Simplified — not implemented yet
                    break;

                case self::CODE_PERSEDIAAN:
                    // Ponytail: pakai unit_cost (setelah diskon) untuk HPP yang benar
                    $balance = (float) StockBatch::where('entity_id', $entity->id)
                        ->where('quantity_remaining', '>', 0)
                        ->select(DB::raw('COALESCE(SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)), 0) as total'))
                        ->first()
                        ->total ?? 0;
                    break;

                case self::CODE_KAS:
                    // Kas = prorat grand_total per entity (sama pola CODE_PENDAPATAN_JUAL)
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum(DB::raw('sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal'));
                    break;

                // Additional accounts for balanced trial balance
                case self::CODE_HUTANG_USAHA:
                    // Accounts Payable per entity
                    $balance = (float) GoodsReceiving::where('entity_id', $entity->id)
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('total_akhir');
                    break;

                case self::CODE_PPN_MASUKAN:
                    // PPN Input per entity
                    $balance = (float) GoodsReceiving::where('entity_id', $entity->id)
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->where('pajak_nominal', '>', 0)
                        ->sum('pajak_nominal');
                    break;

                case self::CODE_PPN_KELUARAN:
                    // PPN Output per entity (from product sales linked to this entity)
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('stock_batches.entity_id', $entity->id)
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum('sales.tax_amount');
                    break;
            }

            $isDebit = $account->normal_balance === 'debit';
            $displayBalance = $balance;

            if ($isDebit) {
                $totalDebit += $displayBalance;
            } else {
                $totalCredit += $displayBalance;
            }

            $resultAccounts[] = [
                'id'             => $account->id,
                'code'           => $account->code,
                'name'           => $account->name,
                'type'           => $account->type,
                'normal_balance' => $account->normal_balance,
                'balance'        => $displayBalance,
            ];
        }

        return [
            'accounts'     => $resultAccounts,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    /**
     * Trial balance konsolidasi — semua entitas + akun entity_id NULL.
     * Akun disajikan per kode (unik), jumlah di-aggregate lintas seluruh entitas.
     *
     * Perlu diperhatikan: payroll dan service revenue TIDAK dijumlah-per-entitas
     * (sama seperti di calculateEntityBalances tiap entitas, angka ini sama untuk
     * semua entitas). Di sini dihitung SEKALI saja.
     */
    private function calculateConsolidatedBalances(string $period, int $month, int $year): array
    {
        $startDate = self::periodStart((int) $year, (int) $month, $period);
        $endDate = self::periodEndExclusive($startDate, $period);

        // Get unique account codes (across all entities + NULL).
        // Use pluck to avoid MySQL only_full_group_by issues.
        $accounts = ChartOfAccount::where('is_active', true)
            ->orderBy('code')
            ->get()
            ->keyBy('code');

        $resultAccounts = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($accounts as $code => $account) {
            $balance = 0;

            switch ($code) {
                case self::CODE_PENDAPATAN_JASA:
                    // Service revenue - ALL service sales (not per entity)
                    $balance = (float) Sale::where('status', 'completed')
                        ->whereHas('items.product', fn($q) => $q->where('product_type', 'service'))
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('grand_total');
                    break;

                case self::CODE_PENDAPATAN_JUAL:
                    // Product revenue - ALL entities (no entity filter)
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum(DB::raw('sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0) * sale_items.subtotal'));
                    break;

                case self::CODE_HPP:
                    // HPP - ALL entities (no entity filter)
                    $balance = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                        ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('sales.status', 'completed')
                        ->where('sales.created_at', '>=', $startDate)
                        ->where('sales.created_at', '<', $endDate)
                        ->sum(DB::raw('sale_item_batches.hpp_at_sale * sale_item_batches.quantity_deducted'));
                    break;

                case self::CODE_BEBAN_GAJI:
                    // Payroll - counted ONCE (not per entity)
                    $balance = (float) \App\Models\Payroll::where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('net_salary');
                    break;

                case self::CODE_BEBAN_SEWA:
                case self::CODE_BEBAN_LISTRIK:
                case self::CODE_BEBAN_ATK:
                case self::CODE_BEBAN_PEMASARAN:
                    $cats = self::expenseCategoryKeywords($code);
                    $balance = (float) Expense::where('status', 'approved')
                        ->where(function ($q) use ($cats) {
                            foreach ($cats as $c) {
                                $q->orWhere('category', 'like', "%{$c}%");
                            }
                        })
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('amount');
                    break;

                case self::CODE_BEBAN_PENYUSUTAN:
                    $balance = 0;
                    break;

                case self::CODE_PERSEDIAAN:
                    // Inventory - ALL entities (including NULL entity_id)
                    $balance = (float) StockBatch::where('quantity_remaining', '>', 0)
                        ->select(DB::raw('COALESCE(SUM(quantity_remaining * COALESCE(unit_cost, purchase_price)), 0) as total'))
                        ->first()
                        ->total ?? 0;
                    break;

                case self::CODE_KAS:
                    // Cash - ALL sales grand_total (prorat total = 1.0 across all entities)
                    $balance = (float) Sale::where('status', 'completed')
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('grand_total');
                    break;

                // Additional accounts for balanced trial balance
                case self::CODE_HUTANG_USAHA:
                    // Accounts Payable - sum of all goods receiving totals
                    $balance = (float) GoodsReceiving::sum('total_akhir');
                    break;

                case self::CODE_PPN_MASUKAN:
                    // PPN Input - sum from goods receiving
                    $balance = (float) GoodsReceiving::where('pajak_nominal', '>', 0)
                        ->sum('pajak_nominal');
                    break;

                case self::CODE_PPN_KELUARAN:
                    // PPN Output - sum from completed sales
                    $balance = (float) Sale::where('status', 'completed')
                        ->where('created_at', '>=', $startDate)
                        ->where('created_at', '<', $endDate)
                        ->sum('tax_amount');
                    break;
            }

            $isDebit = $account->normal_balance === 'debit';
            $displayBalance = $balance;

            if ($isDebit) {
                $totalDebit += $displayBalance;
            } else {
                $totalCredit += $displayBalance;
            }

            $resultAccounts[] = [
                'id'             => null, // consolidated view
                'code'           => $account->code,
                'name'           => $account->name,
                'type'           => $account->type,
                'normal_balance' => $account->normal_balance,
                'balance'        => $displayBalance,
            ];
        }

        $isBalanced = abs($totalDebit - $totalCredit) < 0.01;

        return [
            'accounts'      => $resultAccounts,
            'total_debit'   => $totalDebit,
            'total_credit'  => $totalCredit,
            'is_balanced'   => $isBalanced,
        ];
    }

    private function getRevenueEntries(ChartOfAccount $account, ?int $entityId, string $startDate, string $endDate): array
    {
        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        $sales = Sale::with(['items.product', 'cashier'])
            ->where('status', 'completed')
            ->where('created_at', '>=', $startDate)
            ->where('created_at', '<', $endDate)
            ->get();

        foreach ($sales as $sale) {
            $amount = (float) $sale->grand_total;

            $description = $account->code === self::CODE_PENDAPATAN_JASA
                ? "Pendapatan Jasa Servis - {$sale->invoice_number}"
                : "Penjualan Produk - {$sale->invoice_number}";

            if ($account->code === self::CODE_PENDAPATAN_JUAL) {
                // Only count product revenue
                $amount = (float) $sale->items->filter(fn($i) => $i->product && $i->product->product_type !== 'service')
                    ->sum('subtotal');
            } elseif ($account->code === self::CODE_PENDAPATAN_JASA) {
                $amount = (float) $sale->items->filter(fn($i) => $i->product && $i->product->product_type === 'service')
                    ->sum('subtotal');
            }

            if ($amount <= 0) continue;

            $entries[] = [
                'date'        => $sale->created_at->format('Y-m-d'),
                'reference'   => $sale->invoice_number,
                'description' => $description,
                'debit'       => 0,
                'credit'      => $amount,
                'source'      => 'sales',
            ];

            $totalCredit += $amount;
        }

        return [
            'entries'      => $entries,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    private function getExpenseEntries(ChartOfAccount $account, ?int $entityId, string $startDate, string $endDate): array
    {
        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        if ($account->code === self::CODE_BEBAN_GAJI) {
            // Beban Gaji
            $payrolls = \App\Models\Payroll::where('created_at', '>=', $startDate)
                ->where('created_at', '<', $endDate)
                ->get();
            foreach ($payrolls as $p) {
                $entries[] = [
                    'date'        => $p->created_at->format('Y-m-d'),
                    'reference'   => "GJL-{$p->id}",
                    'description' => "Beban Gaji - {$p->period}",
                    'debit'       => (float) $p->net_salary,
                    'credit'      => 0,
                    'source'      => 'payroll',
                ];
                $totalDebit += (float) $p->net_salary;
            }
        } elseif (in_array($account->code, [
            self::CODE_BEBAN_SEWA, self::CODE_BEBAN_LISTRIK, self::CODE_BEBAN_ATK, self::CODE_BEBAN_PEMASARAN,
        ])) {
            $cats = self::expenseCategoryKeywords($account->code);

            $expenses = Expense::where('status', 'approved')
                ->when($entityId, fn($q) => $q->where('entity_id', $entityId))
                ->where(function ($q) use ($cats) {
                    foreach ($cats as $c) {
                        $q->orWhere('category', 'like', "%{$c}%");
                    }
                })
                ->where('created_at', '>=', $startDate)
                ->where('created_at', '<', $endDate)
                ->get();

            foreach ($expenses as $e) {
                $entries[] = [
                    'date'        => $e->created_at->format('Y-m-d'),
                    'reference'   => "EXP-{$e->id}",
                    'description' => $e->description,
                    'debit'       => (float) $e->amount,
                    'credit'      => 0,
                    'source'      => 'expense',
                ];
                $totalDebit += (float) $e->amount;
            }
        }

        return [
            'entries'      => $entries,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    /**
     * Kata kunci kategori Expense per akun biaya (dipakai calculateEntityBalances & getExpenseEntries).
     */
    private static function expenseCategoryKeywords(string $code): array
    {
        return [
            self::CODE_BEBAN_SEWA      => ['sewa'],
            self::CODE_BEBAN_LISTRIK   => ['listrik', 'air', 'utilitas'],
            self::CODE_BEBAN_ATK       => ['atk', 'alat tulis', 'operasional'],
            self::CODE_BEBAN_PEMASARAN => ['pemasaran', 'iklan', 'promosi'],
        ][$code] ?? [];
    }

    private function getAssetEntries(ChartOfAccount $account, ?int $entityId, string $startDate, string $endDate): array
    {
        $entries = [];
        $totalDebit = 0;
        $totalCredit = 0;

        if ($account->code === self::CODE_PERSEDIAAN) {
            // Persediaan — use stock batches as asset entries
            $batches = StockBatch::where('quantity_remaining', '>', 0)
                ->when($entityId, fn($q) => $q->where('entity_id', $entityId))
                ->where('created_at', '>=', $startDate)
                ->where('created_at', '<', $endDate)
                ->get();

            foreach ($batches as $b) {
                // Ponytail: gunakan unit_cost sebagai harga pokok bersih
                $value = (float) ($b->quantity_remaining * ($b->unit_cost ?? $b->purchase_price));
                if ($value <= 0) continue;

                $entries[] = [
                    'date'        => $b->created_at->format('Y-m-d'),
                    'reference'   => "PO-{$b->receiving_id}",
                    'description' => 'Persediaan: ' . ($b->product->name ?? 'Produk#' . $b->product_id),
                    'debit'       => $value,
                    'credit'      => 0,
                    'source'      => 'stock',
                ];
                $totalDebit += $value;
            }
        }

        if ($account->code === self::CODE_KAS) {
            // Kas — prorat per sale berdasarkan porsi qty per entitas (sama pola CODE_PENDAPATAN_JUAL)
            // untuk menghindari kas masih penuh perusahaan pada entitas yang tidak mengakui seluruh sale.
            $sales = Sale::where('status', 'completed')
                ->where('created_at', '>=', $startDate)
                ->where('created_at', '<', $endDate)
                ->get();
            foreach ($sales as $s) {
                $entityShare = (float) SaleItemBatch::join('stock_batches', 'stock_batches.id', '=', 'sale_item_batches.stock_batch_id')
                    ->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')
                    ->where('sale_items.sale_id', $s->id)
                    ->where('stock_batches.entity_id', $entityId)
                    ->sum(DB::raw('sale_item_batches.quantity_deducted / NULLIF(sale_items.quantity, 0)'));
                $entityShare = min(1.0, max(0.0, $entityShare));
                $amount = (float) $s->grand_total * $entityShare;
                if ($amount <= 0) continue;
                $entries[] = [
                    'date'        => $s->created_at->format('Y-m-d'),
                    'reference'   => $s->invoice_number,
                    'description' => "Penerimaan Kas - {$s->invoice_number}",
                    'debit'       => $amount,
                    'credit'      => 0,
                    'source'      => 'sales',
                ];
                $totalDebit += $amount;
            }
        }

        return [
            'entries'      => $entries,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    // ==========================================
    // COA CRUD (for Settings management)
    // ==========================================

    /**
     * Get all accounts (including inactive) for management.
     */
    public function allAccounts(Request $request): JsonResponse
    {
        $query = ChartOfAccount::with('entity');

        if ($request->entity_id) {
            $query->where('entity_id', $request->entity_id);
        }

        $accounts = $query->orderBy('code')->get();

        return response()->json([
            'accounts' => $accounts,
            'total'    => $accounts->count(),
        ]);
    }

    /**
     * Create a new account.
     */
    public function storeAccount(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code'          => 'required|string|max:20',
            'name'          => 'required|string|max:100',
            'type'          => 'required|in:asset,liability,equity,revenue,expense',
            'node_type'     => 'nullable|in:header,detail',
            'parent_id'     => 'nullable|integer|exists:chart_of_accounts,id',
            'currency'      => 'nullable|string|max:3',
            'is_cash_bank'  => 'boolean',
            'normal_balance'=> 'required|in:debit,credit',
            'description'   => 'nullable|string|max:255',
            'entity_id'     => 'nullable|exists:entities,id',
            'is_active'     => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exists = ChartOfAccount::where('code', $request->code)
            ->where('entity_id', $request->entity_id)
            ->exists();

        if ($exists) {
            return response()->json([
                'errors' => ['code' => ['Kode akun sudah ada untuk entitas ini.']],
            ], 422);
        }

        if ($parentError = $this->validateParent($request->parent_id)) {
            return $parentError;
        }

        $nodeType = $request->node_type ?? 'detail';

        $account = ChartOfAccount::create([
            'code'           => $request->code,
            'name'           => $request->name,
            'type'           => $request->type,
            'node_type'      => $nodeType,
            'parent_id'      => $request->parent_id,
            'currency'       => $request->currency ?? ($nodeType === 'detail' ? 'IDR' : null),
            'is_cash_bank'   => $nodeType === 'detail' ? (bool) $request->boolean('is_cash_bank') : false,
            'normal_balance' => $request->normal_balance,
            'description'    => $request->description,
            'entity_id'      => $request->entity_id,
            'is_active'      => $request->is_active ?? true,
        ]);

        return response()->json($account->load('entity'), 201);
    }

    /**
     * Guard: akun Header tidak boleh dijadikan induk untuk posting/hierarki campur —
     * hanya akun Header yang boleh menjadi parent_id akun lain.
     */
    private function validateParent($parentId): ?JsonResponse
    {
        if (! $parentId) {
            return null;
        }

        $parent = ChartOfAccount::find($parentId);

        if (! $parent || $parent->node_type !== 'header') {
            return response()->json([
                'errors' => ['parent_id' => ['Induk akun harus berupa akun bertipe Header.']],
            ], 422);
        }

        return null;
    }

    /**
     * Walk the NEW parent's ancestry chain looking for $account's own id -- catches
     * indirect cycles (A -> parent B -> parent C -> parent back to A), not just the
     * direct self-parent case updateAccount() already rejects on its own.
     */
    private function detectParentCycle(ChartOfAccount $account, int $newParentId): ?JsonResponse
    {
        $current = ChartOfAccount::find($newParentId);
        $guard = 0;
        while ($current) {
            if ($guard++ > 50) {
                // Existing hierarchy is already unexpectedly deep/broken -- refuse rather
                // than loop forever or silently accept a possibly-corrupt chain.
                return response()->json([
                    'errors' => ['parent_id' => ['Rantai induk akun ini terlalu dalam atau tidak wajar -- perubahan ditolak untuk keamanan.']],
                ], 422);
            }
            if ($current->id === $account->id) {
                return response()->json([
                    'errors' => ['parent_id' => ['Akun ini tidak bisa dijadikan induk untuk akun tersebut -- akan membuat siklus (akun menjadi induk dari dirinya sendiri lewat rantai turunannya).']],
                ], 422);
            }
            $current = $current->parent_id ? ChartOfAccount::find($current->parent_id) : null;
        }
        return null;
    }

    /**
     * Update an account.
     */
    public function updateAccount(Request $request, $id): JsonResponse
    {
        $account = ChartOfAccount::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'code'          => 'sometimes|required|string|max:20',
            'name'          => 'sometimes|required|string|max:100',
            'type'          => 'sometimes|required|in:asset,liability,equity,revenue,expense',
            'node_type'     => 'sometimes|required|in:header,detail',
            'parent_id'     => 'nullable|integer|exists:chart_of_accounts,id',
            'currency'      => 'nullable|string|max:3',
            'is_cash_bank'  => 'boolean',
            'normal_balance'=> 'sometimes|required|in:debit,credit',
            'description'   => 'nullable|string|max:255',
            'entity_id'     => 'nullable|exists:entities,id',
            'is_active'     => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Check unique code if changed
        if ($request->code && $request->code !== $account->code) {
            $exists = ChartOfAccount::where('code', $request->code)
                ->where('entity_id', $request->entity_id ?? $account->entity_id)
                ->where('id', '!=', $id)
                ->exists();
            if ($exists) {
                return response()->json([
                    'errors' => ['code' => ['Kode akun sudah ada untuk entitas ini.']],
                ], 422);
            }
        }

        if ($request->filled('parent_id')) {
            if ((int) $request->parent_id === (int) $id) {
                return response()->json([
                    'errors' => ['parent_id' => ['Akun tidak boleh menjadi induk dari dirinya sendiri.']],
                ], 422);
            }
            if ($parentError = $this->validateParent($request->parent_id)) {
                return $parentError;
            }
            if ($cycleError = $this->detectParentCycle($account, (int) $request->parent_id)) {
                return $cycleError;
            }
        }

        if ($request->has('node_type') && $request->node_type === 'detail' && $account->node_type === 'header') {
            $hasChildren = ChartOfAccount::where('parent_id', $account->id)->exists();
            if ($hasChildren) {
                return response()->json([
                    'errors' => ['node_type' => ['Akun ini masih punya anak akun di bawahnya -- pindahkan atau hapus anak akunnya dulu sebelum mengubah tipe jadi Detail. Header dengan anak akun harus tetap Header supaya hierarki tidak rusak.']],
                ], 422);
            }
        }

        $account->update($request->only([
            'code', 'name', 'type', 'node_type', 'parent_id', 'currency', 'is_cash_bank',
            'normal_balance', 'description', 'entity_id', 'is_active',
        ]));

        return response()->json($account->fresh()->load('entity'));
    }

    /**
     * Delete (deactivate) an account.
     */
    public function destroyAccount($id): JsonResponse
    {
        $account = ChartOfAccount::findOrFail($id);
        $account->update(['is_active' => false]);

        return response()->json(['message' => 'Akun dinonaktifkan.']);
    }
}
