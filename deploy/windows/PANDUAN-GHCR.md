# Panduan Image GHCR Bengkel Pro

Aplikasi tidak lagi dibangun di PC klien. GitHub Actions membangun image `ghcr.io/rfer7935/bengkel-pro` (privat) setiap ada tag rilis `v*`; PC klien hanya mengunduhnya (`docker compose pull`).

Alur: pemilik repo membuat tag -> GitHub membangun dan menyimpan image -> operator menjalankan `6-UPDATE.bat` di PC klien.

---

## A. Pemilik repo (RFer7935) - sekali saja

1. **Aktifkan Actions**: repo `RFer7935/laravelbengkel` > tab **Actions**. Jika ada tombol "I understand my workflows, enable them", klik.
2. **Izin workflow**: Settings > Actions > General > **Workflow permissions** > pilih **Read and write permissions** > Save. (Workflow sudah meminta `packages: write` sendiri; pengaturan ini jaring pengaman bila organisasi membatasi default.)
3. **Gabungkan cabang** `deploy/ghcr` ke cabang utama (isi: `.github/workflows/image.yml` dan folder `deploy/windows`). Tag hanya memicu workflow yang ada di commit yang ditandai.
4. **Rilis pertama** (di laptop yang sudah punya kode terbaru):
   ```
   git tag v2026.11.28
   git push origin v2026.11.28
   ```
   Pantau di tab Actions: job "Build image GHCR". Bisa juga dijalankan manual: Actions > Build image GHCR > **Run workflow** (hasilnya hanya tag `latest`).
5. **Setelah run pertama berhasil**, buka profil/organisasi > **Packages** > `bengkel-pro` > **Package settings**:
   - **Danger Zone > Change visibility** pastikan **Private** (paket baru dari repo privat otomatis privat; repo publik menghasilkan paket publik, jadi cek).
   - **Manage Actions access**: pastikan repo `laravelbengkel` terdaftar dengan peran **Write** (agar rilis berikutnya bisa menimpa).
   - **Manage access / Invite teams or people**: tambahkan akun **fauj1x** (peran **Read**), dan akun lain yang boleh mengunduh.
6. **Rilis berikutnya**: cukup buat tag baru, misalnya `v2026.12.05`. Tag `latest` ikut berpindah ke versi terbaru. Gunakan nama tag unik; jangan memakai ulang tag lama.

**Tes otomatis**: setiap push ke cabang `fikri`/`main` dan setiap pull request menjalankan seluruh tes PHPUnit di GitHub (tab **Actions** > **Tests**, bisa juga dijalankan manual lewat **Run workflow**). Image GHCR hanya dibangun bila tes lulus untuk tag tersebut; jika tes gagal, job "Build image GHCR" tidak berjalan.

Bila build gagal: buka log job. Penyebab lazim: font Bunny (internet) atau `npm ci` / `composer install` gagal; jalankan ulang lewat "Re-run jobs".

---

## B. Operator (yang memasang di PC klien)

### B1. Buat token baca (sekali)
1. Login GitHub dengan akun yang sudah diberi akses paket (mis. fauj1x).
2. Settings > Developer settings > Personal access tokens > **Tokens (classic)** > Generate new token (classic).
3. Beri nama (mis. `bengkel-klien`), pilih masa berlaku, centang **hanya `read:packages`**. Generate, salin token (ditampilkan sekali).
   - Alternatif: fine-grained token dengan izin Packages: read (hanya jika paket berada di akun/organisasi yang memilih token itu).
4. Simpan token di tempat aman. Token ini hanya bisa mengunduh, tidak bisa mengubah kode.

### B2. Pasang baru di PC klien
1. Ekstrak `bengkel-pro-ghcr-<tanggal>.zip` ke `C:\bengkel-pro`.
2. Salin `.env.production.example` menjadi `.env`, isi `APP_KEY` dari pembuat aplikasi.
3. Klik kanan `1-PASANG.bat` > Run as administrator. Jika belum login ke GHCR, skrip meminta **username GitHub** dan lalu **password = token** dari B1 (bukan sandi GitHub). Login tersimpan di Docker Desktop, tidak perlu lagi.

### B3. Update ke versi terbaru
Jalankan `6-UPDATE.bat`: backup otomatis, unduh image terbaru, nyalakan ulang, tampilkan versi yang berjalan. Migrasi database berjalan otomatis saat aplikasi menyala.
Update juga bisa berjalan otomatis tiap hari tanpa operator, lihat B6.

### B4. Kembali ke versi lama (rollback) / kunci versi
Jalankan `7-GANTI-VERSI.bat`, ketik tag (mis. `v2026.11.28`, atau `latest`). Skrip backup dulu, menulis `APP_IMAGE_TAG` di `.env` (salinan lama: `.env.bak`), lalu unduh dan nyalakan ulang.
Catatan: migrasi database tidak otomatis mundur. Bila versi lama bermasalah dengan data, pulihkan backup lewat `5-PULIHKAN-DB.bat`.
Selama `APP_IMAGE_TAG` berisi tag tetap, `6-UPDATE.bat` tidak akan pindah versi; kembalikan ke `latest` dengan `7-GANTI-VERSI.bat`.

### B5. Masalah umum
| Gejala | Solusi |
|---|---|
| `denied` / `unauthorized` saat pull | Token salah/kedaluwarsa atau akun belum diberi akses paket. Jalankan `docker login ghcr.io` ulang; minta pemilik repo cek langkah A5. |
| `manifest unknown` | Tag tidak ada. Cek daftar tag di halaman paket GitHub. |
| Gagal unduh, internet putus | Aplikasi lama tetap jalan; ulangi saat internet ada. |

### B6. Update otomatis
Setiap hari (default jam **05:30**) PC memeriksa versi baru lewat Windows Task Scheduler. Bila ada, skrip membuat backup, lalu mengunduh dan menyalakan ulang **hanya aplikasi** (database MySQL tidak pernah diperbarui otomatis). Bila backup gagal atau unduh gagal, aplikasi lama dibiarkan jalan.
- **Aktifkan / ubah jam / matikan / lihat status**: klik biasa (bukan Run as administrator) `9-ATUR-AUTO-UPDATE.bat`, pilih menu 1, 2, atau 3. Status menampilkan jadwal berikutnya, hasil terakhir, dan 15 baris terakhir log.
- **Dilewati** bila `APP_IMAGE_TAG` di `.env` dikunci ke tag tertentu (lihat B4), atau bila aplikasi sedang dimatikan lewat `3-MATIKAN.bat`.
- **Log**: `logs\auto-update.log` di folder instalasi. Bila tertulis gagal unduh, login ulang: `docker login ghcr.io -u RFer7935` (password = token B1).
- **Syarat**: PC menyala, pengguna Windows yang mengaktifkan sudah login, dan Docker Desktop jalan (disarankan "Start Docker Desktop when you sign in"). Bila PC mati pada jam itu, pemeriksaan jalan begitu PC menyala.
- Jika seseorang menjalankan `docker compose pull` sendiri tanpa `up -d`, pemeriksaan otomatis tidak akan menyalakan ulang untuk versi itu (image sudah terunduh, jadi dianggap tidak berubah); gunakan `6-UPDATE.bat`.
- Pemeriksaan sekarang juga bisa dilakukan tangan: klik `8-AUTO-UPDATE.bat`.

---

## C. Migrasi PC klien yang sudah terpasang (versi build lokal)

Data aman: nama proyek compose (`bengkel-pro`) tidak berubah sehingga volume `bengkel-pro_db_data` dan `bengkel-pro_app_storage` dipakai lagi. Jangan jalankan `docker compose down -v`.

1. Pastikan rilis pertama (A4) sudah jadi dan operator punya token (B1).
2. Jalankan `4-BACKUP-DB.bat` (cadangan manual sebelum mulai).
3. Ekstrak paket `bengkel-pro-ghcr-<tanggal>.zip` ke folder terpisah, lalu **salin hanya**: `docker-compose.yml`, semua `*.bat`, `PANDUAN-*.md`, `.env.production.example` ke folder instalasi (`C:\bengkel-pro`), timpa yang lama. **Jangan menimpa atau menghapus** `.env`, folder `backup`, dan `init`.
4. Buka `.env` dengan Notepad, tambahkan satu baris di akhir: `APP_IMAGE_TAG=latest` (atau tag rilis).
5. Buka Command Prompt di folder itu dan login sekali: `docker login ghcr.io -u <username-github>` (password = token).
6. Jalankan `docker compose pull` lalu `docker compose up -d`. (Atau cukup `6-UPDATE.bat` yang melakukan keduanya setelah backup.) Aplikasi menyala dengan image baru, database dan foto produk tetap.
7. Cek `http://localhost`, login, dan lihat data lama.
8. Setelah yakin normal, hapus image lama hasil build lokal untuk melepas ruang disk: `docker image rm bengkel-pro-app:latest` lalu `docker image prune` (hanya membuang image tanpa kontainer; volume data tidak tersentuh).
