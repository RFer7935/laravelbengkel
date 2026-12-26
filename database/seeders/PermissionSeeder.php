<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Define module-level permissions
        $permissions = [
            // Dashboard modules
            ['name' => 'module_dashboard_admin',   'label' => 'Dashboard Admin',          'group' => 'Dashboard'],
            ['name' => 'module_dashboard_kasir',   'label' => 'Dashboard Kasir',          'group' => 'Dashboard'],
            ['name' => 'module_dashboard_gudang',  'label' => 'Dashboard Gudang',         'group' => 'Dashboard'],
            ['name' => 'module_dashboard_pegawai', 'label' => 'Dashboard Pegawai',        'group' => 'Dashboard'],

            // Core modules
            ['name' => 'module_master_data',       'label' => 'Data Master',              'group' => 'Operasional'],
            ['name' => 'module_pos',               'label' => 'Transaksi POS',            'group' => 'Operasional'],
            ['name' => 'module_gudang',            'label' => 'Warehouse / Gudang',       'group' => 'Operasional'],
            ['name' => 'module_antrean',           'label' => 'Antrean Servis',           'group' => 'Operasional'],
            ['name' => 'module_stok_pegawai',      'label' => 'Cek Stok Pegawai',         'group' => 'Operasional'],
            ['name' => 'module_produk',            'label' => 'Produk',                   'group' => 'Operasional'],
            ['name' => 'module_penerimaan',        'label' => 'Penerimaan Barang',        'group' => 'Operasional'],
            ['name' => 'module_rak',               'label' => 'Perpindahan Rak',          'group' => 'Operasional'],
            ['name' => 'module_stok_opname',       'label' => 'Stok Opname',              'group' => 'Operasional'],
            ['name' => 'module_laporan_stok',      'label' => 'Laporan Stok',             'group' => 'Operasional'],
            ['name' => 'module_barang_rusak',      'label' => 'Barang Rusak (Retur)',     'group' => 'Operasional'], // K132

            // Admin modules
            ['name' => 'module_karyawan',          'label' => 'Manajemen Karyawan',       'group' => 'Administrasi'],
            ['name' => 'module_expense',           'label' => 'OPEX / Pengeluaran',       'group' => 'Administrasi'],
            ['name' => 'module_pelanggan',         'label' => 'Data Pelanggan',           'group' => 'Administrasi'],
            ['name' => 'module_laporan',           'label' => 'Laporan & Analitik',       'group' => 'Administrasi'],
            ['name' => 'module_katalog',           'label' => 'Katalog Ekspor',           'group' => 'Administrasi'],

            // System modules
            ['name' => 'module_pengaturan',        'label' => 'Pengaturan Sistem',        'group' => 'Sistem'],
            ['name' => 'module_pajak_baca',        'label' => 'Pembacaan Pajak/PPN',      'group' => 'Sistem'],
            ['name' => 'module_backup',            'label' => 'Backup & Restore',         'group' => 'Sistem'],
            ['name' => 'module_pengguna',          'label' => 'Manajemen Pengguna',       'group' => 'Sistem'],
            ['name' => 'module_audit_log',         'label' => 'Log Audit',                'group' => 'Sistem'],

            // K92e: hak ubah/batal, default hanya super_admin; admin yang menambahkan ke kasir/gudang
            ['name' => 'ubah_bon_penjualan',       'label' => 'Ubah Bon Penjualan (lunas & pending)', 'group' => 'Hak Ubah & Batal'],
            ['name' => 'ubah_bon_masuk',           'label' => 'Ubah Bon Masuk / Faktur Penerimaan',   'group' => 'Hak Ubah & Batal'],
            ['name' => 'ubah_item_keluar',         'label' => 'Ubah Item Keluar',                     'group' => 'Hak Ubah & Batal'],
            ['name' => 'batal_opname',             'label' => 'Batalkan / Koreksi Stok Opname',       'group' => 'Hak Ubah & Batal'],

            // K100c: saklar lihat Kartu Stok; default kasir + gudang (perilaku lama), pegawai tidak
            ['name' => 'lihat_kartu_stok',         'label' => 'Lihat Kartu Stok',                     'group' => 'Hak Ubah & Batal'],

            // K214: saklar lihat Harga Modal & Modal Faktur; default kasir + gudang (perilaku lama)
            ['name' => 'lihat_harga_modal',        'label' => 'Lihat Harga Modal & Modal Faktur (buka-tutup sandi)', 'group' => 'Hak Ubah & Batal'],

            // K110: hapus data referensi (lookup & rak); bawaan hanya super_admin
            ['name' => 'hapus_data_referensi',     'label' => 'Hapus Data Referensi (Lookup & Rak)',  'group' => 'Hak Ubah & Batal'],

            // K109: akses Item Masuk / Item Keluar untuk kasir; bawaan mati (hanya super_admin lewat sync semua izin)
            ['name' => 'item_masuk',               'label' => 'Item Masuk (tanpa faktur)',            'group' => 'Akses Tambahan Kasir'],
            ['name' => 'item_keluar',              'label' => 'Item Keluar',                          'group' => 'Akses Tambahan Kasir'],

            // tambah item ke bon langganan aktif; bawaan kasir ON
            ['name' => 'bon_langganan',            'label' => 'Tambah Item ke Bon Langganan Aktif',   'group' => 'Akses Tambahan Kasir'],
            // duplikasi/tambah item baru; bawaan kasir + gudang ON
            ['name' => 'tambah_item_baru',         'label' => 'Tambah Item Baru (Duplikasi Item)',    'group' => 'Akses Tambahan Kasir'],
            // tambah/edit item bon pengerjaan (motor masih dikerjakan); bawaan kasir ON
            ['name' => 'bon_pengerjaan',           'label' => 'Tambah/Edit Item Bon Pengerjaan',      'group' => 'Akses Tambahan Kasir'],
            // transfer item antar gudang untuk kasir; bawaan MATI
            ['name' => 'transfer_stok',            'label' => 'Transfer Item Antar Gudang',           'group' => 'Akses Tambahan Kasir'],
            // K143: ubah harga modal (HPP) produk manual; bawaan kasir + gudang ON (sama dengan migrasi)
            ['name' => 'ubah_hpp_produk',          'label' => 'Ubah Harga Modal (HPP) Produk',        'group' => 'Hak Ubah & Batal'],
            // K162: hapus (batalkan) riwayat retur konsumen; bawaan hanya super_admin (sync semua izin)
            ['name' => 'hapus_retur',              'label' => 'Hapus Riwayat Retur',                  'group' => 'Hak Ubah & Batal'],
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm['name']], $perm);
        }

        // Default role assignments
        $allPermissions = Permission::pluck('id')->toArray();

        // super_admin gets everything
        $superAdmin = Role::where('name', 'super_admin')->first();
        if ($superAdmin) {
            $superAdmin->permissions()->sync($allPermissions);
        }

        // kasir gets: dashboard kasir, POS, expense, customer, HR (attendance/kasbon), produk (product API)
        $kasir = Role::where('name', 'kasir')->first();
        if ($kasir) {
            $kasirPerms = Permission::whereIn('name', [
                'lihat_kartu_stok',
                'lihat_harga_modal',
                'module_dashboard_kasir',
                'module_pos',
                'module_expense',
                'module_pelanggan',
                'module_karyawan',
                'module_produk',
                'module_pajak_baca',
                'bon_langganan', // kasir default bisa menambah ke bon langganan aktif
                'tambah_item_baru', // sama dengan migrasi: kasir + gudang bawaan ON
                'bon_pengerjaan', // kasir default bisa menambah/mengubah item bon pengerjaan
                // transfer_stok & ubah_hpp_produk tidak di sini: Ubah HPP hanya admin (K178)
            ])->pluck('id')->toArray();
            $kasir->permissions()->sync($kasirPerms);
        }

        // gudang gets: dashboard gudang, warehouse, receiving, rack, stock opname, stock report, master data, produk
        $gudang = Role::where('name', 'gudang')->first();
        if ($gudang) {
            $gudangPerms = Permission::whereIn('name', [
                'lihat_kartu_stok',
                'lihat_harga_modal',
                'module_dashboard_gudang',
                'module_gudang',
                'module_penerimaan',
                'module_rak',
                'module_stok_opname',
                'module_laporan_stok',
                'module_barang_rusak', // K132
                'module_master_data',
                'module_produk',
                'module_pajak_baca',
                'tambah_item_baru',
            ])->pluck('id')->toArray();
            $gudang->permissions()->sync($gudangPerms);
        }

        // pegawai gets: dashboard pegawai + antrean (antrean/riwayat) + stok_pegawai (stok) + pajak_baca (tax read)
        // module_gudang and module_karyawan removed (K15a) — pegawai no longer gets warehouse/admin privileges
        $pegawai = Role::where('name', 'pegawai')->first();
        if ($pegawai) {
            $pegawaiPerms = Permission::whereIn('name', [
                'module_dashboard_pegawai',
                'module_antrean',
                'module_stok_pegawai',
                'module_pajak_baca',
            ])->pluck('id')->toArray();
            $pegawai->permissions()->sync($pegawaiPerms);
        }
    }
}
