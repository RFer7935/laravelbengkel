<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * COA standar (revisi #12) ditranskripsi dari
 * "DAFTAR AKUN / PERKIRAAN — Toko Sparepart & Bengkel Motor, Jl. Raya Ciracas"
 * (docs/daftar akun - perkiraan.pdf, dicetak 15/08/2026, 3 halaman, 128 akun).
 *
 * Akun ini bersifat SHARED (entity_id = null) — satu buku akun untuk seluruh
 * gudang/entitas, mengikuti konvensi entity_id nullable yang sudah dipakai
 * di ChartOfAccount/AccountingController ('orWhereNull(entity_id)').
 * Semantik entity_id TIDAK diubah oleh seeder ini.
 *
 * 21 akun lama di AccountingSeeder (kode 4 digit datar spt '1101') tetap ada
 * dan hanya dinonaktifkan (is_active=false) — TIDAK dihapus/ditimpa — demi
 * histori/audit trail. Lihat AccountingSeeder.php.
 *
 * Kode bersuffix literal "X" (mis. 1-122X01) adalah kode apa adanya dari
 * software akuntansi sumber, ditranskripsi verbatim, BUKAN wildcard.
 */
class ChartOfAccountsPdfSeeder extends Seeder
{
    /**
     * Peta grup kode (digit pertama sebelum "-") -> tipe akuntansi standar (5 nilai).
     * Keputusan desain (disetujui orchestrator): account_type TETAP 5 nilai standar;
     * 8 grup PDF (termasuk HPP & Biaya Lain, yg scr akuntansi = expense) disimpan
     * terpisah di kolom `group_code` (1-8) murni untuk tampilan/filter UI.
     */
    private const GROUP_TYPE_MAP = [
        1 => 'asset',
        2 => 'liability',
        3 => 'equity',
        4 => 'revenue',
        5 => 'expense', // HPP
        6 => 'expense', // BIAYA
        7 => 'revenue', // PENDAPATAN LAIN
        8 => 'expense', // BIAYA LAIN
    ];

    /**
     * Akun kontra (saldo normal berlawanan dari default tipe grupnya) — sesuai
     * konvensi akuntansi baku, bukan tebakan: akumulasi penyusutan adalah
     * kontra-aset (kredit), potongan/retur jual adalah kontra-pendapatan (debit),
     * potongan pembelian adalah kontra-HPP/expense (kredit).
     */
    private const CONTRA_NORMAL_BALANCE = [
        '1-5201'    => 'credit', // AKUMULASI PENYUSUTAN BANGUNAN
        '1-5301'    => 'credit', // AKUMULASI PENYUSUTAN KENDARAAN
        '1-5401'    => 'credit', // AKUMULASI PENYUSUTAN PERALATAN
        '4-1500'    => 'debit',  // POTONGAN JUAL
        '4-1600'    => 'debit',  // RETUR JUAL
        '5-199X01'  => 'credit', // POTONGAN PEMBELIAN
    ];

    /**
     * Kode dgn suffix literal "X" tidak mengikuti pola 4-digit rapi, jadi
     * parent-nya ditentukan eksplisit dari posisi baris di PDF (bukan diagram
     * digit), bukan tebakan — setiap kode ini hanya muncul di bawah satu
     * section Header yang jelas, tanpa Header lain di antaranya.
     */
    private const PARENT_OVERRIDE = [
        '1-122X01'  => '1-1200',
        '1-1499X01' => '1-1400',
        '1-9699X01' => '1-9000',
        '2-2100X01' => '2-2000',
        '2-3699X01' => '2-3000',
        '2-499X01'  => '2-4000',
        '5-199X01'  => '5-1000',
        '7-699X01'  => '7-0000',
        '7-699X02'  => '7-0000',
    ];

    /** [code, name, node_type, is_cash_bank] */
    private const ACCOUNTS = [
        // 1-0000 AKTIVA
        ['1-0000', 'AKTIVA', 'header', false],
        ['1-1000', 'AKTIVA LANCAR', 'header', false],
        ['1-1100', 'KAS & BANK', 'header', false],
        ['1-1110', 'KAS KECIL', 'detail', true],
        ['1-1120', 'BANK BCA', 'detail', true],
        ['1-1121', 'BANK MANDIRI', 'detail', true],
        ['1-1122', 'BANK BRI', 'detail', true],
        ['1-1130', 'BANK BNI', 'detail', true],
        ['1-1140', 'KAS BIAYA PROMOSI', 'detail', true],
        ['1-1141', 'KAS DEPOSIT', 'detail', true],
        ['1-1200', 'PIUTANG', 'header', false],
        ['1-1210', 'PIUTANG USAHA', 'detail', false],
        ['1-1211', 'PIUTANG KONSINYASI', 'detail', false],
        ['1-1212', 'PIUTANG PPN', 'detail', false],
        ['1-1220', 'PIUTANG KARTU KREDIT', 'detail', false],
        ['1-122X01', 'PIUTANG E-MONEY', 'detail', false],
        ['1-1400', 'PAJAK PEMBELIAN', 'header', false],
        ['1-1410', 'PPN MASUKAN', 'detail', false],
        ['1-1421', 'PAJAK DIBAYAR DIMUKA', 'detail', false],
        ['1-1499X01', 'PPh 23 DIBAYAR DIMUKA', 'detail', false],
        ['1-2000', 'PERSEDIAAN', 'header', false],
        ['1-2010', 'PERSEDIAAN BARANG', 'detail', false],
        ['1-2030', 'CABANG A', 'detail', false],
        ['1-2035', 'CABANG B', 'detail', false],
        ['1-2040', 'CABANG C', 'detail', false],
        ['1-2390', 'POTONGAN BELI DAN BIAYA LAIN', 'detail', false],
        ['1-3000', 'PERAKITAN', 'header', false],
        ['1-3010', 'PERSEDIAAN BARANG DALAM PROSES', 'detail', false],
        ['1-4000', 'KONSINYASI KELUAR', 'header', false],
        ['1-4010', 'BARANG-BARANG KONSINYASI', 'detail', false],
        ['1-5000', 'AKTIVA TETAP', 'header', false],
        ['1-5100', 'TANAH', 'detail', false],
        ['1-5200', 'BANGUNAN', 'detail', false],
        ['1-5201', 'AKUMULASI PENYUSUTAN BANGUNAN', 'detail', false],
        ['1-5300', 'KENDARAAN', 'detail', false],
        ['1-5301', 'AKUMULASI PENYUSUTAN KENDARAAN', 'detail', false],
        ['1-5400', 'PERALATAN', 'detail', false],
        ['1-5401', 'AKUMULASI PENYUSUTAN PERALATAN', 'detail', false],
        ['1-9000', 'PEMBAYARAN DIMUKA', 'header', false],
        ['1-9100', 'UANG MUKA PESANAN PEMBELIAN', 'detail', false],
        ['1-9101', 'DANA DEPOSIT DI SUPLIER', 'detail', false],
        ['1-9699X01', 'DANA DEPOSIT KONSINYASI MASUK DI SUPPLIER', 'detail', false],

        // 2-0000 KEWAJIBAN
        ['2-0000', 'KEWAJIBAN', 'header', false],
        ['2-1000', 'KEWAJIBAN LANCAR', 'header', false],
        ['2-1100', 'HUTANG', 'header', false],
        ['2-1101', 'HUTANG USAHA', 'detail', false],
        ['2-1130', 'HUTANG KARTU KREDIT', 'detail', false],
        ['2-1140', 'HUTANG KONSINYASI', 'detail', false],
        ['2-1200', 'HUTANG GAJI', 'detail', false],
        ['2-1300', 'HUTANG SALES', 'detail', false],
        ['2-1500', 'PROSES PERAKITAN', 'header', false],
        ['2-1501', 'HUTANG GAJI PROSES PERAKITAN', 'detail', false],
        ['2-1510', 'HUTANG BIAYA OVERHEAD PROSES PERAKITAN', 'detail', false],
        ['2-2000', 'HUTANG NON OPERASIONAL', 'header', false],
        ['2-2100X01', 'HUTANG TITIPAN ONGKIR', 'detail', false],
        ['2-3000', 'PENDAPATAN DITERIMA DIMUKA', 'header', false],
        ['2-3100', 'UANG MUKA PESANAN PENJUALAN', 'detail', false],
        ['2-3101', 'DEPOSIT PELANGGAN', 'detail', false],
        ['2-3699X01', 'DEPOSIT PELANGGAN KONSINYASI KELUAR', 'detail', false],
        ['2-4000', 'HUTANG PAJAK', 'header', false],
        ['2-4110', 'PPN KELUARAN', 'detail', false],
        ['2-4120', 'HUTANG PAJAK', 'detail', false],
        ['2-499X01', 'PPN BARANG MEWAH', 'detail', false],
        ['2-6000', 'BARANG KONSINYASI MASUK', 'header', false],
        ['2-6100', 'BARANG-BARANG KONSINYASI', 'detail', false],

        // 3-0000 MODAL
        ['3-0000', 'MODAL', 'header', false],
        ['3-1000', 'MODAL', 'detail', false],
        ['3-2000', 'LABA DITAHAN', 'detail', false],
        ['3-3000', 'LABA TAHUN BERJALAN', 'detail', false],
        ['3-8000', 'PRIVE', 'detail', false],
        ['3-9000', 'HISTORICAL BALANCING', 'detail', false],

        // 4-0000 PENDAPATAN
        ['4-0000', 'PENDAPATAN', 'header', false],
        ['4-1000', 'PENDAPATAN DAGANG', 'header', false],
        ['4-1100', 'PENDAPATAN JUAL', 'detail', false],
        ['4-1101', 'PENDAPATAN KONSINYASI', 'detail', false],
        ['4-1500', 'POTONGAN JUAL', 'detail', false],
        ['4-1600', 'RETUR JUAL', 'detail', false],
        ['4-1700', 'BIAYA', 'detail', false],
        ['4-2000', 'PENDAPATAN JASA', 'detail', false],

        // 5-0000 HPP
        ['5-0000', 'HPP', 'header', false],
        ['5-1000', 'HPP', 'header', false],
        ['5-1300', 'HARGA POKOK PENJUALAN', 'detail', false],
        ['5-199X01', 'POTONGAN PEMBELIAN', 'detail', false],
        ['5-2000', 'LAIN-LAIN', 'header', false],
        ['5-2100', 'KERUGIAN PIUTANG', 'detail', false],
        ['5-2200', 'PENGATURAN STOK', 'detail', false],
        ['5-2201', 'ITEM MASUK', 'detail', false],
        ['5-2202', 'ITEM KELUAR', 'detail', false],

        // 6-0000 BIAYA
        ['6-0000', 'BIAYA', 'header', false],
        ['6-1000', 'BIAYA UMUM', 'header', false],
        ['6-1100', 'BIAYA LISTRIK/AIR/TELEPON', 'detail', false],
        ['6-1101', 'BIAYA SEWA', 'detail', false],
        ['6-1102', 'BIAYA ATK', 'detail', false],
        ['6-1103', 'BIAYA BUNGA PINJAMAN', 'detail', false],
        ['6-1104', 'BIAYA INTERNET', 'detail', false],
        ['6-1105', 'BIAYA PENGIRIMAN', 'detail', false],
        ['6-1500', 'KERUGIAN PIUTANG', 'detail', false],
        ['6-2000', 'BIAYA PEMASARAN', 'header', false],
        ['6-2001', 'BIAYA IKLAN', 'detail', false],
        ['6-2002', 'BIAYA PROMOSI', 'detail', false],
        ['6-3000', 'BIAYA GAJI DAN UPAH', 'header', false],
        ['6-3001', 'BIAYA GAJI PEGAWAI', 'detail', false],
        ['6-3010', 'BIAYA UPAH KERJA', 'detail', false],
        ['6-3020', 'BIAYA KOMISI', 'detail', false],
        ['6-4000', 'BIAYA OPERASIONAL', 'header', false],
        ['6-4001', 'BIAYA BELI BAHAN BAKU', 'detail', false],
        ['6-4002', 'BIAYA OVERHEAD', 'detail', false],
        ['6-5000', 'BIAYA PENYUSUTAN', 'header', false],
        ['6-5001', 'BIAYA PENYUSUTAN', 'detail', false],
        ['6-9000', 'BIAYA NON INVENTORY', 'header', false],
        ['6-9001', 'BIAYA BELANJA NON INVENTORY', 'detail', false],

        // 7-0000 PENDAPATAN LAIN
        ['7-0000', 'PENDAPATAN LAIN', 'header', false],
        ['7-1000', 'LABA SELISIH KURS', 'detail', false],
        ['7-2000', 'PENDAPATAN JASA', 'detail', false],
        ['7-3000', 'PENDAPTAN LAIN', 'detail', false], // sic — typo di PDF asli, ditranskripsi verbatim
        ['7-4000', 'KERINGANAN HUTANG', 'detail', false],
        ['7-5000', 'PENDAPATAN SEWA APARTEMEN', 'detail', false],
        ['7-699X01', 'PENDAPATAN PEMBULATAN', 'detail', false],
        ['7-699X02', 'PENDAPATAN DONASI', 'detail', false],

        // 8-0000 BIAYA LAIN
        ['8-0000', 'BIAYA LAIN', 'header', false],
        ['8-1000', 'BIAYA LAIN', 'detail', false],
        ['8-2000', 'RUGI SELISIH KURS', 'detail', false],
    ];

    public function run(): void
    {
        $expectedTotal = count(self::ACCOUNTS);
        $headerCount = count(array_filter(self::ACCOUNTS, fn($a) => $a[2] === 'header'));
        $detailCount = $expectedTotal - $headerCount;

        // Verifikasi silang wajib sebelum seeding (brief: ketelitian kritis).
        // Dihitung ulang per grup dari PDF: 42+23+6+8+9+23+8+3 = 122 (33 Header, 89 Detail).
        if ($expectedTotal !== 122 || $headerCount !== 33 || $detailCount !== 89) {
            throw new \RuntimeException(
                "Verifikasi jumlah akun PDF gagal: total={$expectedTotal} (harus 122), ".
                "header={$headerCount} (harus 33), detail={$detailCount} (harus 89)."
            );
        }

        $codeToId = [];

        // Pass 1: insert semua akun tanpa parent_id dulu (parent mungkin belum punya id).
        foreach (self::ACCOUNTS as [$code, $name, $nodeType, $isCashBank]) {
            $group = (int) substr($code, 0, 1);
            $accountType = self::GROUP_TYPE_MAP[$group];
            $normalBalance = self::CONTRA_NORMAL_BALANCE[$code]
                ?? (in_array($accountType, ['asset', 'expense']) ? 'debit' : 'credit');

            $account = ChartOfAccount::updateOrCreate(
                ['code' => $code, 'entity_id' => null],
                [
                    'name'           => $name,
                    'type'           => $accountType,
                    'node_type'      => $nodeType,
                    'currency'       => $nodeType === 'detail' ? 'IDR' : null,
                    'is_cash_bank'   => $isCashBank,
                    'group_code'     => $group,
                    'normal_balance' => $normalBalance,
                    'description'    => null,
                    'is_active'      => true,
                    'entity_id'      => null,
                ]
            );

            $codeToId[$code] = $account->id;
        }

        // Pass 2: resolve parent_id sekarang semua id sudah ada.
        foreach (self::ACCOUNTS as [$code, $name, $nodeType]) {
            $parentCode = $this->resolveParentCode($code);

            if ($parentCode === null) {
                continue; // akun root (X-0000), tidak punya parent.
            }

            if (! isset($codeToId[$parentCode])) {
                throw new \RuntimeException("Parent '{$parentCode}' untuk akun '{$code}' tidak ditemukan di daftar akun.");
            }

            DB::table('chart_of_accounts')
                ->where('id', $codeToId[$code])
                ->update(['parent_id' => $codeToId[$parentCode]]);
        }

        $this->command?->info("Chart of Accounts (PDF standar) seeded: {$expectedTotal} akun ({$headerCount} Header, {$detailCount} Detail).");

        // --- Tambahan lokal: akun 5-1600 RETUR PEMBELIAN ---
        // BUKAN bagian dari PDF sumber (PDF hanya punya potongan beli 5-199X01).
        // 5-1600 adalah kontra-HPP (credit balance) — tambahan lokal untuk transaksi retur pembelian.
        // Diletakkan di luar ACCOUNTS agar verifikasi jumlah 122/33/89 tetap tajam.
        $returPembelian = ChartOfAccount::updateOrCreate(
            ['code' => '5-1600', 'entity_id' => null],
            [
                'name'           => 'RETUR PEMBELIAN',
                'type'           => 'expense',
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 5,
                'normal_balance' => 'credit',
                'description'    => null,
                'is_active'      => true,
                'entity_id'      => null,
            ]
        );

        // Parent: 5-1000 HPP (sudah ada di ACCOUNTS, jadi pasti ada di $codeToId)
        if (isset($codeToId['5-1000'])) {
            DB::table('chart_of_accounts')
                ->where('id', $returPembelian->id)
                ->update(['parent_id' => $codeToId['5-1000']]);
        }

        // --- Tambahan lokal: akun 1-1230 PIUTANG KARYAWAN ---
        // AKUN BARU paket F2 (defect A2). BUKAN bagian dari PDF sumber.
        // Akun aset (debit balance), parent 1-1200 PIUTANG, entity_id = NULL.
        // Diluar ACCOUNTS agar verifikasi jumlah 122/33/89 tetap tajam.
        $piutangKaryawan = ChartOfAccount::updateOrCreate(
            ['code' => '1-1230', 'entity_id' => null],
            [
                'name'           => 'PIUTANG KARYAWAN',
                'type'           => 'asset',
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 1,
                'normal_balance' => 'debit',
                'description'    => null,
                'is_active'      => true,
                'entity_id'      => null,
            ]
        );

        // Parent: 1-1200 PIUTANG (sudah ada di ACCOUNTS, jadi pasti ada di $codeToId)
        if (isset($codeToId['1-1200'])) {
            DB::table('chart_of_accounts')
                ->where('id', $piutangKaryawan->id)
                ->update(['parent_id' => $codeToId['1-1200']]);
        }

        // --- Tambahan lokal: akun 1-2020 PERSEDIAAN DALAM PERJALANAN (K92d) ---
        // Bon masuk CBD: barang sudah dibayar/dihutang tapi belum datang. Aset, parent 1-2000.
        $dalamPerjalanan = ChartOfAccount::updateOrCreate(
            ['code' => '1-2020', 'entity_id' => null],
            [
                'name'           => 'PERSEDIAAN DALAM PERJALANAN',
                'type'           => 'asset',
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 1,
                'normal_balance' => 'debit',
                'description'    => 'Barang bon masuk CBD yang belum datang',
                'is_active'      => true,
                'entity_id'      => null,
            ]
        );
        if (isset($codeToId['1-2000'])) {
            DB::table('chart_of_accounts')
                ->where('id', $dalamPerjalanan->id)
                ->update(['parent_id' => $codeToId['1-2000']]);
        }

        // --- Tambahan lokal (K132 rev 1): 1-1240 PIUTANG RETUR SUPPLIER. BUKAN bagian dari PDF sumber. ---
        // Retur barang rusak ke supplier untuk barang tanpa bon utang (Saldo Awal / Item Masuk / opname): klaim, bukan pengurang utang.
        $piutangRetur = ChartOfAccount::updateOrCreate(
            ['code' => '1-1240', 'entity_id' => null],
            [
                'name'           => 'PIUTANG RETUR SUPPLIER',
                'type'           => 'asset',
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 1,
                'normal_balance' => 'debit',
                'description'    => 'Klaim retur barang rusak ke supplier yang tidak punya bon utang',
                'is_active'      => true,
                'entity_id'      => null,
            ]
        );
        if (isset($codeToId['1-1200'])) {
            DB::table('chart_of_accounts')->where('id', $piutangRetur->id)->update(['parent_id' => $codeToId['1-1200']]);
        }

        // --- Tambahan lokal (K132): 1-2050 PERSEDIAAN BARANG RUSAK (MENUNGGU RETUR). BUKAN bagian dari PDF sumber. ---
        // Barang void bertanda Rusak parkir di sini sampai diretur ke supplier (Cr akun ini) atau dibuang (ke 6-4003).
        $barangRusak = ChartOfAccount::updateOrCreate(
            ['code' => '1-2050', 'entity_id' => null],
            [
                'name'           => 'PERSEDIAAN BARANG RUSAK (MENUNGGU RETUR)',
                'type'           => 'asset',
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 1,
                'normal_balance' => 'debit',
                'description'    => 'Barang rusak dari void yang belum diretur ke supplier atau dibuang',
                'is_active'      => true,
                'entity_id'      => null,
            ]
        );
        if (isset($codeToId['1-2000'])) {
            DB::table('chart_of_accounts')->where('id', $barangRusak->id)->update(['parent_id' => $codeToId['1-2000']]);
        }

        // --- Tambahan lokal: akun 2-4130 HUTANG PPh 21 ---
        // AKUN BARU kuartal-4 (K10). BUKAN bagian dari PDF sumber.
        // Akun liabilitas (credit balance), parent 2-4000 HUTANG PAJAK, entity_id = NULL.
        $hutangPph21 = ChartOfAccount::updateOrCreate(
            ['code' => '2-4130', 'entity_id' => null],
            [
                'name'           => 'HUTANG PPh 21',
                'type'           => 'liability',
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 2,
                'normal_balance' => 'credit',
                'description'    => 'PPh 21 withholding on payroll',
                'is_active'      => true,
                'entity_id'      => null,
            ]
        );

        // Parent: 2-4000 HUTANG PAJAK (sudah ada di ACCOUNTS, jadi pasti ada di $codeToId)
        if (isset($codeToId['2-4000'])) {
            DB::table('chart_of_accounts')
                ->where('id', $hutangPph21->id)
                ->update(['parent_id' => $codeToId['2-4000']]);
        }

        // --- Tambahan lokal (K95d): akun antar entitas. BUKAN bagian dari PDF sumber. ---
        foreach ([
            ['1-1260', 'PIUTANG ANTAR ENTITAS', 'asset', 'debit', '1-1200'],
            ['2-1400', 'UTANG ANTAR ENTITAS', 'liability', 'credit', '2-1100'],
            ['5-1310', 'PEMBELIAN BARANG NON-INVENTARIS', 'expense', 'debit', '5-1000'], // K98a
        ] as [$code, $name, $type, $normal, $parentCode]) {
            $account = ChartOfAccount::updateOrCreate(
                ['code' => $code, 'entity_id' => null],
                [
                    'name'           => $name,
                    'type'           => $type,
                    'node_type'      => 'detail',
                    'currency'       => 'IDR',
                    'is_cash_bank'   => false,
                    'group_code'     => (int) substr($code, 0, 1),
                    'normal_balance' => $normal,
                    'description'    => 'Tagihan antar entitas pembukuan (K95d)',
                    'is_active'      => true,
                    'entity_id'      => null,
                ]
            );
            if (isset($codeToId[$parentCode])) {
                DB::table('chart_of_accounts')->where('id', $account->id)->update(['parent_id' => $codeToId[$parentCode]]);
            }
        }

        // --- Tambahan lokal (K130): 6-4003 BEBAN BARANG RUSAK. BUKAN bagian dari PDF sumber. ---
        // HPP barang yang di-void sebagai Rusak (tidak kembali ke stok) dipindah dari HPP ke akun ini.
        $bebanRusak = ChartOfAccount::updateOrCreate(
            ['code' => '6-4003', 'entity_id' => null],
            [
                'name'           => 'BEBAN BARANG RUSAK',
                'type'           => 'expense',
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 6,
                'normal_balance' => 'debit',
                'description'    => 'HPP barang rusak dari void transaksi',
                'is_active'      => true,
                'entity_id'      => null,
            ]
        );
        if (isset($codeToId['6-4000'])) {
            DB::table('chart_of_accounts')->where('id', $bebanRusak->id)->update(['parent_id' => $codeToId['6-4000']]);
        }
    }

    /**
     * Turunkan kode parent dari struktur numerik kode ("G-ABCD"): coba
     * truncate ke tingkat AB00, lalu A000, lalu root G-0000 — ambil kandidat
     * pertama yang ADA di daftar akun dan bertipe Header (akun D tidak boleh
     * jadi induk). Kode ber-suffix "X" pakai PARENT_OVERRIDE eksplisit.
     */
    private function resolveParentCode(string $code): ?string
    {
        if (isset(self::PARENT_OVERRIDE[$code])) {
            return self::PARENT_OVERRIDE[$code];
        }

        [$group, $digits] = explode('-', $code, 2);

        if ($digits === '0000') {
            return null; // root grup, mis. "4-0000"
        }

        $accountsByCode = collect(self::ACCOUNTS)->keyBy(fn($a) => $a[0]);

        $candidates = [
            $group . '-' . substr($digits, 0, 3) . '0', // AB C0
            $group . '-' . substr($digits, 0, 2) . '00', // A B00
            $group . '-' . substr($digits, 0, 1) . '000', // A000
            $group . '-0000',
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === $code) {
                continue;
            }
            $found = $accountsByCode->get($candidate);
            if ($found && $found[2] === 'header') {
                return $candidate;
            }
        }

        return $group . '-0000';
    }
}
