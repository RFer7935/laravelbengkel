# Panduan Pasang Bengkel Pro (PC Windows, Docker Desktop)

Aplikasi berjalan di PC ini. Staf membukanya lewat browser dari PC/HP lain di jaringan toko (Wi-Fi/LAN yang sama). Tidak perlu internet untuk dipakai sehari-hari; internet hanya dibutuhkan saat pemasangan pertama (mengunduh aplikasi) dan saat update.

## 1. Persiapan (sekali saja)
1. Pasang **Docker Desktop** (mode WSL2). Buka Docker Desktop sampai statusnya "running".
2. Di Docker Desktop: Settings > General > centang **Start Docker Desktop when you sign in** agar otomatis menyala setelah PC dinyalakan.
3. Ekstrak file zip paket ke folder tetap, misalnya `C:\bengkel-pro`. Jangan dipindah-pindah setelahnya.
4. Buka file `.env.production.example`, salin menjadi `.env` (atau biarkan 1-PASANG.bat yang menyalin), lalu pastikan baris `APP_KEY=` terisi dari pembuat aplikasi. **Jangan ubah APP_KEY setelah ada data**, data harga modal tidak bisa dibaca lagi jika kunci berubah.

## 2. Pasang
1. Klik kanan **1-PASANG.bat**, pilih **Run as administrator** (agar port 80 dibuka di Windows Firewall untuk jaringan Private).
2. Tunggu sampai muncul tulisan SELESAI dan alamat IP (contoh `192.168.1.20`). Pemasangan pertama beberapa menit.
3. Tunggu 1-2 menit, lalu buka `http://localhost` di PC ini.

## 3. Akses dari PC/HP staf
Buka browser, ketik `http://<IP-PC-ini>` (contoh `http://192.168.1.20`). Agar alamat tidak berubah, atur IP statis/reservasi DHCP di router untuk PC ini. Jaringan Wi-Fi harus bertipe **Private** (Settings > Network > properties > Private).

## 4. Sehari-hari
- **2-NYALAKAN.bat** menyalakan, **3-MATIKAN.bat** mematikan (data aman). Setelah PC restart dan Docker Desktop menyala, aplikasi menyala sendiri.
- **PENTING: ganti password semua akun bawaan** (admin, kasir, gudang, dll.) setelah login pertama.

## 5. Backup
- Klik **4-BACKUP-DB.bat** minimal tiap hari sebelum toko tutup. Hasil ada di folder `backup\bengkel-TAHUNBULANTANGGAL-JAMMENIT.sql`.
- Salin folder `backup` ke flashdisk atau cloud secara berkala. Backup yang hanya ada di PC ini tidak aman jika PC rusak.
- **5-PULIHKAN-DB.bat** mengembalikan data dari satu file backup (akan meminta Anda mengetik YA; data setelah backup itu hilang).

## 6. Update dari pembuat aplikasi
Aplikasi diunduh dari GitHub Container Registry (lihat **PANDUAN-GHCR.md**, bagian Operator, untuk membuat token dan login pertama).
1. Jalankan **6-UPDATE.bat**. Data di-backup otomatis, versi terbaru diunduh, lalu aplikasi dinyalakan ulang. **Jangan hapus `.env` dan folder `backup`.**
2. Kembali ke versi lama atau mengunci versi: **7-GANTI-VERSI.bat**.

## 7. Masalah umum
| Gejala | Penyebab / solusi |
|---|---|
| "Docker Desktop belum jalan" | Buka Docker Desktop, tunggu sampai running. |
| Port 80 sudah dipakai (error `bind ... 80`) | Biasanya IIS atau Skype. Matikan layanan itu, atau ubah `APP_PORT=8080` di `.env` lalu jalankan 2-NYALAKAN.bat; alamatnya menjadi `http://IP:8080` (buka juga port itu di firewall). |
| PC lain tidak bisa buka | Jalankan 1-PASANG.bat sebagai Administrator (firewall), pastikan satu jaringan dan profil jaringan Private, cek IP dengan `ipconfig`. |
| Halaman error 502 / kosong sesaat setelah menyala | Normal 1-2 menit saat database menyala. Tunggu lalu muat ulang. |
| Ingin melihat error | Buka Command Prompt di folder ini: `docker compose logs app` |
| Lupa menyalakan setelah restart | Pastikan Docker Desktop menyala (lihat langkah 1.2), atau jalankan 2-NYALAKAN.bat. |

## Hal teknis
Database tidak terbuka ke jaringan (hanya dipakai internal). Data tersimpan di Docker volume `bengkel-pro_db_data` dan `bengkel-pro_app_storage` (foto produk, backup dari aplikasi). Menghapus volume = menghapus data; jangan jalankan `docker compose down -v`.
