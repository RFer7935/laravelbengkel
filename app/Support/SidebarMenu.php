<?php

namespace App\Support;

use App\Models\User;

/**
 * K99a: satu-satunya sumber menu sidebar kasir/gudang/pegawai.
 * Menu = menu dasar peran + setiap modul yang diberikan admin (hak akses peran),
 * dengan aturan akses yang SAMA dengan middleware rute (tautan tampil tak pernah berujung 403).
 */
class SidebarMenu
{
    /** Urutan menu dasar tiap peran (kunci = kunci `active` halaman). */
    private const BASE = [
        'kasir' => ['dasbor', 'pos', 'pelanggan', 'master-data', 'pengeluaran', 'absensi', 'piutang', 'setoran'],
        'gudang' => ['dasbor', 'penerimaan', 'rak', 'stock-opname', 'stock-report', 'mutation-report', 'barang-rusak', 'master-data'],
        'pegawai' => ['dasbor', 'antrean', 'riwayat', 'stok'],
    ];

    private const HOME = [
        'kasir' => ['dashboard.cashier', 'module_dashboard_kasir'],
        'gudang' => ['dashboard.warehouse', 'module_dashboard_gudang'],
        'pegawai' => ['dashboard.pegawai', 'module_dashboard_pegawai'],
    ];

    private const LABELS = ['kasir' => ['master-data' => 'Inventaris']];

    /** Urutan di sini = urutan menu tambahan (modul yang diberikan di luar menu dasar). */
    private const ITEMS = [
        'pos' => ['route' => 'pos.transaction', 'label' => 'Transaksi (POS)', 'perm' => 'module_pos', 'roles' => null, 'icon' => ['M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z']],
        'pelanggan' => ['route' => 'admin.customer', 'label' => 'Data Pelanggan', 'perm' => 'module_pelanggan', 'roles' => null, 'icon' => ['M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z']],
        'master-data' => ['route' => 'admin.master-data', 'label' => 'Data Master', 'perm' => 'module_master_data', 'roles' => null, 'icon' => ['m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9']],
        'penerimaan' => ['route' => 'warehouse.receiving', 'label' => 'Penerimaan Barang', 'perm' => 'module_penerimaan', 'roles' => null, 'icon' => ['M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3']],
        'rak' => ['route' => 'warehouse.transfer', 'label' => 'Transfer Item Antar Gudang', 'perm' => ['module_rak', 'transfer_stok'], 'roles' => null, 'icon' => ['M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5']],
        'stock-opname' => ['route' => 'warehouse.stock-opname', 'label' => 'Stock Opname', 'perm' => 'module_stok_opname', 'roles' => null, 'icon' => ['M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.03 0 1.9.693 2.166 1.638m-7.377 12.408-.077.077c-.3.3-.777.285-1.07-.034l-2.25-2.25a.75.75 0 1 1 1.06-1.06l1.72 1.72 8.28-8.28a.75.75 0 1 1 1.06 1.06l-9.13 9.13Z']],
        'stock-report' => ['route' => 'warehouse.stock-report', 'label' => 'Laporan Stok', 'perm' => 'module_laporan_stok', 'roles' => null, 'icon' => ['M7.5 14.25v2.25m3-4.5v4.5m3-6.75v6.75m3-9v9M6 20.25h12A2.25 2.25 0 0 0 20.25 18V6A2.25 2.25 0 0 0 18 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25Z']],
        'mutation-report' => ['route' => 'warehouse.mutation-report', 'label' => 'Laporan Mutasi Stok', 'perm' => 'module_laporan_stok', 'roles' => null, 'icon' => ['M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z']],
        'barang-rusak' => ['route' => 'warehouse.barang-rusak', 'label' => 'Barang Rusak (Retur)', 'perm' => 'module_barang_rusak', 'roles' => null, 'icon' => ['M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z']],
        'item-stok' => ['route' => 'warehouse.item-stok', 'label' => 'Item Masuk / Keluar', 'perm' => ['item_masuk', 'item_keluar'], 'roles' => null, 'icon' => ['M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5']],
        'pengeluaran' => ['route' => 'cashier.expense', 'label' => 'Pengeluaran', 'perm' => 'module_expense', 'roles' => null, 'icon' => ['M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-5.625-12h14.25c.621 0 1.125.504 1.125 1.125v17.25c0 .621-.504 1.125-1.125 1.125H4.125c-.621 0-1.125-.504-1.125-1.125V3.375c0-.621.504-1.125 1.125-1.125Z']],
        'absensi' => ['route' => 'cashier.attendance', 'label' => 'Absensi & Kasbon', 'perm' => 'module_karyawan', 'roles' => null, 'icon' => ['M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z']],
        'piutang' => ['route' => 'cashier.receivables', 'label' => 'Piutang Pelanggan', 'perm' => null, 'roles' => ['super_admin', 'kasir'], 'icon' => ['M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75m3.75-12.75h-2.25a1.5 1.5 0 0 0-1.5 1.5v3m0 0h-6m5.08-12a.75.75 0 1 1 0 1.5h-2a.75.75 0 0 1 0-1.5h2Z']],
        'setoran' => ['route' => 'admin.setoran', 'label' => 'Setoran Tutup Toko', 'perm' => null, 'roles' => ['super_admin', 'kasir'], 'icon' => ['M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z']],
        'antrean' => ['route' => 'pegawai.antrean', 'label' => 'Antrean Servis', 'perm' => 'module_antrean', 'roles' => null, 'icon' => ['M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z', 'M12 10v4l2 2']],
        'riwayat' => ['route' => 'pegawai.riwayat', 'label' => 'Riwayat Pengerjaan', 'perm' => 'module_antrean', 'roles' => null, 'icon' => ['M19 21H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h7.59a2 2 0 0 1 1.41.59l4.41 4.41A2 2 0 0 1 19 10.41V19a2 2 0 0 1-2 2Z', 'M9 11h6M9 15h6M9 7h6']],
        'stok' => ['route' => 'pegawai.stok', 'label' => 'Cek Stok', 'perm' => 'module_stok_pegawai', 'roles' => null, 'icon' => ['M21 21l-4.35-4.35m1.14-4.65A7.5 7.5 0 1 1 10.5 3a7.5 7.5 0 0 1 7.5 7.5Z']],
    ];

    private const HOME_ICON = ['m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25'];

    /** @return list<array{key:string,href:string,label:string,icon:list<string>}> */
    public static function for(User $user, string $role): array
    {
        $base = self::BASE[$role] ?? self::BASE['pegawai'];
        $role = isset(self::BASE[$role]) ? $role : 'pegawai';
        $order = array_merge($base, array_diff(array_keys(self::ITEMS), $base));
        $names = $user->moduleNames();
        $out = [];

        foreach ($order as $key) {
            if ($key === 'dasbor') {
                [$route, $perm] = self::HOME[$role];
                $item = ['route' => $route, 'label' => 'Beranda', 'perm' => $perm, 'roles' => null, 'icon' => self::HOME_ICON];
            } else {
                $item = self::ITEMS[$key];
                $item['label'] = self::LABELS[$role][$key] ?? $item['label'];
            }

            $allowed = $item['roles'] !== null ? $user->hasRole($item['roles']) : array_intersect((array) $item['perm'], $names) !== [];
            if ($allowed) {
                $out[] = ['key' => $key, 'href' => route($item['route']), 'label' => $item['label'], 'icon' => $item['icon']];
            }
        }

        return $out;
    }
}
