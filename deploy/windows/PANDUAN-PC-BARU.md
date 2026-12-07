# Pasang Bengkel Pro di PC baru (satu berkas)

Paket `bengkel-pro-PASANG-PCBARU-<tanggal>.zip` hanya berisi satu berkas: `PASANG-BENGKEL-PRO.bat`. Berkas itu berisi token unduhan dan kunci aplikasi, jadi jangan dikirim ke orang lain dan jangan diunggah ke tempat umum.

## Langkah
1. **Ekstrak** zip ke folder biasa (mis. Desktop). Jangan dijalankan dari dalam zip.
2. Klik dua kali **PASANG-BENGKEL-PRO.bat**. Klik **Yes** pada jendela izin Administrator. Internet harus menyala.
3. Jika Docker Desktop belum ada, pemasang mengunduh dan memasangnya sendiri. Setelah itu muncul pesan **PC harus di-restart**: restart, tunggu Docker Desktop menyala (ikon paus di pojok kanan bawah), lalu **klik dua kali PASANG-BENGKEL-PRO.bat lagi**. Pemasangan dilanjutkan, aman diulang kapan saja.
4. Tunggu sampai muncul tulisan SELESAI dan browser terbuka di `http://localhost`. Alamat untuk PC/HP lain ikut ditampilkan.
5. Semua berkas ada di `C:\BengkelPro` (termasuk 2-NYALAKAN, 3-MATIKAN, 4-BACKUP-DB, 5-PULIHKAN-DB, 6-UPDATE, 7-GANTI-VERSI, 8-AUTO-UPDATE, 9-ATUR-AUTO-UPDATE).

Database di PC baru masih **kosong**. Pindahkan data dari server lama:

## Pindah data dari server lama
1. Di **server lama**: klik `4-BACKUP-DB.bat`. Hasilnya `backup\bengkel-TAHUNBULANTANGGAL-JAMMENIT.sql`.
2. Salin file `.sql` itu (flashdisk) ke folder `C:\BengkelPro\backup` di **PC baru**.
3. Di PC baru: klik `5-PULIHKAN-DB.bat`, ketik nama file, lalu ketik `YA`. Data lama menggantikan isi PC baru.
4. Buka `http://localhost` dan login dengan akun yang sama seperti di server lama.

Sebaiknya saat pindahan, toko berhenti input di server lama setelah backup (data sesudahnya tidak ikut). Ganti ke PC baru setelah pulihkan selesai.

## Sehari-hari
Sama dengan server lama: lihat `PANDUAN-PASANG.md` bagian 4 sampai 7 (nyalakan, matikan, backup tiap hari, update). Untuk update otomatis harian, klik biasa `9-ATUR-AUTO-UPDATE.bat`.

## Masalah umum
| Gejala | Solusi |
|---|---|
| "Mesin Docker belum menyala" | Restart PC, buka Docker Desktop sampai running, jalankan pemasang lagi. Aktifkan virtualisasi (SVM/VT-x) di BIOS bila masih gagal. |
| "Login ke ghcr.io ditolak" | Token kedaluwarsa: minta paket pemasang baru dari pembuat aplikasi. |
| Docker minta akun Windows masuk grup `docker-users` | Keluar dari Windows lalu masuk lagi, jalankan pemasang lagi. |
| Windows Defender / SmartScreen memperingatkan | Berkas ini dibuat sendiri (belum bertanda tangan); pilih "More info" lalu "Run anyway". |
