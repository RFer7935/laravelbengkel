# Instaler Bengkel Pro (pasang ulang / PC pengganti kapan saja)

`bengkel-pro-INSTALER-<tanggal>.zip` adalah kit serah-terima: hanya berisi satu berkas, `PASANG-BENGKEL-PRO.bat`. Simpan di Google Drive pribadi. Kapan pun PC rusak, diganti, atau Bengkel Pro perlu dipasang ulang, ekstrak zip dan klik dua kali berkasnya. Docker Desktop dipasang otomatis bila belum ada.

Berkas itu berisi token unduhan dan kunci aplikasi (rahasia). Simpan di folder Drive yang **tidak dibagikan ke siapa pun**; jangan dikirim lewat WhatsApp/email atau diunggah ke tempat umum.

## Pasang (PC baru atau PC pengganti)
1. **Ekstrak** zip ke folder biasa (mis. Desktop). Jangan dijalankan dari dalam zip.
2. Klik dua kali **PASANG-BENGKEL-PRO.bat**. Klik **Yes** pada izin Administrator. Internet harus menyala.
3. Jika Docker Desktop belum ada, pemasang mengunduh dan memasangnya sendiri. Setelah itu muncul pesan **PC harus di-restart**: restart, tunggu Docker Desktop menyala (ikon paus di pojok kanan bawah), lalu **klik dua kali PASANG-BENGKEL-PRO.bat lagi**. Aman diulang kapan saja.
4. Tunggu tulisan SELESAI dan browser terbuka di `http://localhost`. Alamat untuk PC/HP lain ikut ditampilkan.
5. Semua berkas ada di `C:\BengkelPro` (2-NYALAKAN, 3-MATIKAN, 4-BACKUP-DB, 5-PULIHKAN-DB, 6-UPDATE, 7-GANTI-VERSI, 8-AUTO-UPDATE, 9-ATUR-AUTO-UPDATE).

Pemasang selalu mengunduh versi terbaru yang sudah dirilis (`APP_IMAGE_TAG=latest`), jadi zip lama tetap memasang aplikasi terbaru selama token di dalamnya masih berlaku.

## Instaler saja = database KOSONG: simpan backup di Drive
Pemasang hanya memasang aplikasi. Data (penjualan, stok, pelanggan) ada di backup.
- Klik `4-BACKUP-DB.bat` tiap hari; hasilnya `C:\BengkelPro\backup\bengkel-TAHUNBULANTANGGAL-JAMMENIT.sql`.
- Salin file backup terbaru ke folder Drive pribadi yang sama dengan zip instaler, secara berkala. Tanpa backup di luar PC, PC rusak = data hilang.

## Pulihkan data ke PC baru
1. Salin file `.sql` backup terbaru ke `C:\BengkelPro\backup` di PC baru.
2. Klik `5-PULIHKAN-DB.bat`, ketik nama file, lalu ketik `YA`. Data lama menggantikan isi PC baru.
3. Buka `http://localhost` dan login dengan akun yang sama seperti sebelumnya.

Jika memindahkan dari server yang masih hidup: hentikan input di server lama setelah backup (data sesudahnya tidak ikut).

## Sehari-hari
Lihat `PANDUAN-PASANG.md` bagian 4 sampai 7 (nyalakan, matikan, backup, update). Update otomatis harian: klik biasa `9-ATUR-AUTO-UPDATE.bat`.

## Masalah umum
| Gejala | Solusi |
|---|---|
| "Mesin Docker belum menyala" | Restart PC, buka Docker Desktop sampai running, jalankan pemasang lagi. Aktifkan virtualisasi (SVM/VT-x) di BIOS bila masih gagal. |
| "Login ke ghcr.io ditolak" | Token di dalam instaler sudah kedaluwarsa atau dicabut. Minta zip instaler baru ke pembuat aplikasi, lalu **ganti zip lama di Drive** dengan yang baru. |
| Docker minta akun Windows masuk grup `docker-users` | Keluar dari Windows lalu masuk lagi, jalankan pemasang lagi. |
| Windows Defender / SmartScreen memperingatkan | Berkas dibuat sendiri (belum bertanda tangan); pilih "More info" lalu "Run anyway". |
