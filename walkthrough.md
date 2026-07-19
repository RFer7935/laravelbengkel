# Walkthrough — M11: Sistem Monitoring, Backup & Katalog

Kami telah berhasil mengimplementasikan seluruh fitur dalam **Modul M11 — Sistem Monitoring, Backup & Katalog** untuk BengkelPro v2.0. Berikut adalah rangkuman dari apa yang telah dikerjakan dan diverifikasi.

## ⚙ Ringkasan Perubahan

### 1. Sistem Monitoring Server (Fitur #1 & #2)
- **Presence & Online Users**:
  - Menambahkan kolom `last_activity_at` di tabel `users`.
  - Membuat middleware [TrackUserActivity.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/app/Http/Middleware/TrackUserActivity.php) dengan mekanisme *throttling* (update DB maksimal 30 detik sekali per user) untuk melacak aktivitas user secara real-time.
  - Mendaftarkan middleware tersebut ke dalam grup middleware `web` di [bootstrap/app.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/bootstrap/app.php).
  - Membuat API endpoint `/api/server/online-users` and `/api/server/heartbeat`.
- **Server Health Dashboard**:
  - Membuat [ServerHealthController.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/app/Http/Controllers/Api/ServerHealthController.php) yang memantau penggunaan RAM PHP, RAM Sistem (membaca `/proc/meminfo`), kapasitas penyimpanan disk (`disk_free_space`), beban CPU, serta metadata database.
  - Memperbarui dashboard admin ([dashboard-admin.blade.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/resources/views/dashboard-admin.blade.php)) untuk menampilkan panel real-time gauge untuk Memory, Disk, CPU, Database, serta daftar user yang sedang online dengan indikator hijau aktif.
  - Menambahkan AJAX heartbeat dan auto-refresh stats setiap 30 detik di sisi client.

### 2. Auto-Backup & Portable File (Fitur #3 & #4)
- **Artisan Commands**:
  - Membuat [BackupDatabaseCommand.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/app/Console/Commands/BackupDatabaseCommand.php) untuk membackup database MySQL ke format kompresi `.sql.gz` menggunakan `mysqldump` & `gzencode`.
  - Membuat [CleanupOldBackupsCommand.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/app/Console/Commands/CleanupOldBackupsCommand.php) untuk menghapus backup yang berusia lebih dari 7 hari.
- **Catch-up Backup**:
  - Sistem otomatis memeriksa timestamp backup terakhir di file `.last_backup` saat user admin mengakses dashboard. Jika server/PC sempat mati dan backup terlewati > 6 jam, sistem akan menjalankan catch-up backup di background.
- **Halaman Manajemen Backup**:
  - Membuat controller [BackupController.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/app/Http/Controllers/Api/BackupController.php) untuk melayani aksi list, create manual, download, restore, dan delete backup.
  - Membuat halaman admin [backup.blade.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/resources/views/admin/backup.blade.php) yang modern dengan tab Backup Database & Export Excel.

### 3. Excel Multi-Sheet Export (Fitur #5)
- **Automated & Manual Export**:
  - Menginstal dependency `phpoffice/phpspreadsheet` untuk manipulasi file excel.
  - Membuat [AutoExportCommand.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/app/Console/Commands/AutoExportCommand.php) dan controller [ExportController.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/app/Http/Controllers/Api/ExportController.php) untuk mengeksport seluruh data bisnis (Produk, Transaksi, Pelanggan, Stok per Entitas, Pengeluaran, Payroll) ke dalam satu file Excel multi-sheet.
  - Menambahkan fitur filter tanggal untuk export Transaksi & Pengeluaran.
- **Uncomment Relationship**:
  - Mengaktifkan relasi `sales()` pada model [Customer.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/app/Models/Customer.php) untuk kelancaran ekspor data pelanggan.

### 4. Katalog Harga & Stok PDF & Excel (Fitur #6)
- **Katalog Generator**:
  - Menginstal `barryvdh/laravel-dompdf` untuk konversi dokumen ke PDF.
  - Membuat [CatalogController.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/app/Http/Controllers/Api/CatalogController.php) untuk filter dan generate file PDF/Excel katalog.
  - Membuat view template PDF yang rapi dan profesional di [catalog-pdf.blade.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/resources/views/exports/catalog-pdf.blade.php).
  - Membuat halaman manajemen katalog [catalog.blade.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/resources/views/admin/catalog.blade.php) yang dilengkapi preview tabel produk, form header bengkel, serta filter kategori/brand/stok.

### 5. Registrasi & Menu Utama
- Mendaftarkan menu baru **"Backup & Export"** serta **"Katalog Produk"** lengkap dengan pembatas (*divider*) visual di [sidebar-admin.blade.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/resources/views/partials/sidebar-admin.blade.php).
- Mengintegrasikan semua command ke scheduler di [console.php](file:///media/neverphile/Local%20Disk3/Clone/laravelbengkel/routes/console.php):
  - Backup otomatis berjalan setiap 6 jam + harian jam 03:00.
  - Auto-export Excel berjalan harian jam 23:59.
  - Cleanup file backup berjalan harian jam 04:00.

---

## ✓ Hasil Verifikasi & Pengujian

Seluruh fitur telah diuji secara manual di dalam container Docker Sail dengan hasil memuaskan:

1. **Database Backup**:
   - Berhasil memicu backup manual dan otomatis melalui CLI.
   - Output file `.sql.gz` tersimpan di `storage/app/backups/`.
   - Ukuran file backup sangat efisien (terkompresi gzip).
2. **Business Data Export**:
   - Berhasil mengeksport seluruh database ke file Excel multi-sheet.
   - Format penamaan dinamis dan terstruktur dengan rapi.
3. **Presence & Online Users**:
   - User online terdeteksi secara instan di dashboard admin, lengkap dengan status dot hijau aktif.
