# Brief Task — Revisi POS BengkelPro v2.0 (Bagian Fikry)

## 0. Aturan Kerja (WAJIB DIPATUHI AGENT)

1. Dokumen ini dibagi menjadi STAGE 0 sampai STAGE 5. Kerjakan **satu stage dalam satu waktu**, sesuai urutan.
2. Setelah menyelesaikan satu stage, **BERHENTI**. Jangan lanjut ke stage berikutnya. Laporkan:
   - Apa yang sudah diubah (file, migration, route, endpoint).
   - Bagaimana cara menguji perubahan tersebut secara manual.
   - Risiko atau efek samping yang ditemukan selama pengerjaan.
3. Lanjut ke stage berikutnya **hanya setelah** ada persetujuan eksplisit dari saya (Fikry) di chat/task tracker. Tidak ada asumsi "kemungkinan besar disetujui".
4. Jika di tengah stage menemukan ambiguitas terhadap spesifikasi di bawah, **jangan menebak**. Tulis pertanyaan konkret dan tunggu jawaban sebelum menulis kode untuk bagian yang ambigu itu.
5. Jangan menyentuh/refactor kode di luar cakupan item yang sedang dikerjakan, kecuali itu bug blocking yang berkaitan langsung.
6. Setiap perubahan pada endpoint `/api/*` harus dicek terhadap catatan berikut: **seluruh route di bawah prefix `/api` saat ini tidak punya middleware auth** (kecuali `api/warehouse/*` dan `api/notifications/low-stock`). Ini bukan pekerjaan yang saya minta di brief ini, tapi jangan menambah endpoint baru tanpa auth jika itu menyentuh data sensitif (harga modal, diskon, HPP) — tandai sebagai risiko, jangan diam-diam dibiarkan.

## 1. Sumber Kebenaran

- Spesifikasi 30 item revisi: `revisi pos.txt`.
- Peta kode saat ini (route → view → controller → model/table): `docs/feature_mapping.md` (hasil audit langsung ke kode, per 2 Agustus 2026).
- Pembagian kerja: dari 30 item, teman mengerjakan **15 item** (7, 11, 14, 1, 4, 5, 12, 18, 10, 24, 28, 9, 29, 8, 23). Saya (Fikry) mengerjakan **sisanya, 15 item**: **2, 3, 6, 13, 15, 16, 17, 19, 20, 21, 22, 25, 26, 27, 30**.
- Brief ini HANYA mencakup 15 item bagian saya. Jangan mengerjakan item milik teman meskipun tampak berkaitan — koordinasikan lewat saya kalau ada overlap (contoh: item 21 "import/export Excel" milik saya berpotensi beririsan dengan item 24 "edit lewat pesanan" milik teman di modul yang sama).

## 2. Catatan Sebelum Mulai

Beberapa item di daftar 30 revisi ditulis singkat dan multitafsir. Sebelum agent mulai coding, saya perlu jawab dulu poin-poin "Pertanyaan" di tiap stage di bawah supaya agent tidak membangun sesuatu berdasarkan tebakan.

## 3. Tahapan Kerja

Urutan stage disusun berdasarkan dependensi: perbaikan bug dan fondasi dulu (agar tidak mengganggu pekerjaan berikutnya), lalu tax engine (karena dipakai POS), baru fitur POS, baru purchasing/bon, lalu master data/import-export, terakhir HR.

---

### STAGE 0 — Bug fix dan fondasi data (risiko rendah, blocking)

**Item:**
- **#3 — Bug Sidebar** (deskripsi di daftar revisi tidak menyebutkan bug spesifiknya)
- **#20 — Data Order Bisa null**

**Cakupan teknis:**
- #3: telusuri komponen sidebar Blade (kemungkinan partial yang dipakai lintas dashboard: admin/kasir/gudang/pegawai). Reproduksi dulu, baru perbaiki.
- #20: kemungkinan terkait kolom `sales.notes`, `sales.down_payment`, atau alur draft order yang tidak boleh mewajibkan semua field terisi saat order belum final. Cek `Sale` model dan `Api\SaleController@store`.

**Pertanyaan yang harus saya jawab dulu:**
1. Bug sidebar-nya seperti apa — tampilan patah, menu hilang, salah role, atau error JS? Kalau ada screenshot/video, lampirkan.
2. "Data Order Bisa null" — null di field mana? Konteksnya order yang belum dibayar penuh (down payment/bon), atau order draft yang belum ada barangnya sama sekali?

**Definition of done:**
- Bug sidebar tidak muncul lagi di 4 role (super_admin, kasir, gudang, pegawai).
- Tidak ada regresi pada validasi `Api\SaleController@store` untuk order yang memang harus lengkap (order yang sudah completed).

**STOP setelah stage ini — tunggu approval.**

---

### STAGE 1 — Tax Engine

**Item:**
- **#15 — Pajaknya bisa diubah-ubah**
- **#16 — Selector (include, exclude, no pajak)**

**Cakupan teknis:**
- Feature mapping mencatat M3 Price Engine punya 1 item berstatus ⚠️ (M3-3, harga per tipe motor, field `price_code` ada tapi mapping belum terverifikasi) — pajak kemungkinan bersinggungan dengan area ini, perlu dicek dulu apakah sudah ada kolom/tabel untuk rate pajak atau harus dibuat baru (migration baru).
- #16 butuh state per transaksi/per item: pajak termasuk harga (include), pajak ditambahkan (exclude), atau tanpa pajak. Ini mempengaruhi kalkulasi di POS (`pos-transaction`) dan kemungkinan `SaleItem`.

**Pertanyaan yang harus saya jawab dulu:**
1. Pajak ini berlaku per transaksi, per item, atau per entitas (Andi/Budi/Ceci)?
2. Nilai pajak dikelola di mana — `admin/settings` sebagai satu rate global yang bisa diubah, atau per produk?
3. "no pajak" berarti dikecualikan permanen (misal barang tertentu) atau opsional per transaksi oleh kasir?

**Definition of done:**
- Rate pajak bisa diubah dari UI admin tanpa deploy ulang.
- Kalkulasi total di POS benar untuk ketiga mode selector (include/exclude/no pajak), termasuk pembulatan.
- Ditulis unit test untuk kalkulasi pajak (minimal untuk 3 mode di atas).

**STOP setelah stage ini — tunggu approval.**

---

### STAGE 2 — POS Core

**Item:**
- **#2 — Ticketing order dan mode beli pada kasir (POS)**
- **#17 — Tab POS order (bisa buka beberapa tab langsung untuk handle order)**
- **#19 — Mode POS (Beli langsung / Pasang Sekalian)**

**Cakupan teknis:**
- Halaman: `pos-transaction`. Catatan penting dari audit: `dashboard-cashier` masih pakai localStorage (prototipe lama, belum sinkron DB) — pastikan pekerjaan ini dilakukan di `pos-transaction` yang sudah server-side, **bukan** `dashboard-cashier`.
- #17 (multi-tab) butuh state management di sisi frontend (Vanilla JS, tidak ada framework) — tiap tab = satu order/keranjang terpisah yang belum di-submit ke `Api\SaleController@store`. Perlu desain state lokal (bukan localStorage untuk data transaksi final, sesuai temuan audit sebelumnya soal ketergantungan localStorage).
- #19 "Pasang Sekalian" kemungkinan terkait modul jasa/servis (field `mechanic_id`, `plate_number`, `motorcycle_type` di tabel `sales`, dan `ServiceBom`) — beli barang sekaligus include jasa pemasangan.
- #2 "ticketing order" — kemungkinan nomor antrian/ticket per transaksi, cek relasi dengan modul pegawai/antrean (`pegawai/antrean`) yang menurut audit masih placeholder "belum ada fungsionalitas". Kalau ticketing ini terkait antrean pegawai, ini bisa jadi butuh membangun fitur baru dari nol, bukan revisi kecil — flag ini ke saya dulu.

**Pertanyaan yang harus saya jawab dulu:**
1. "Ticketing order" itu nomor antrian pelanggan, atau status order (draft/proses/selesai)? Kalau nomor antrian, apakah ini nge-link ke `pegawai/antrean` yang masih placeholder?
2. "Mode beli" pada kasir — beda dengan item #19 "Mode POS (Beli langsung/Pasang Sekalian)", atau ini istilah yang sama disebut dua kali di daftar revisi? Perlu dipastikan supaya tidak dikerjakan dobel.
3. Berapa maksimal tab yang bisa dibuka bersamaan di #17? Perlu batas wajar (misal 5-10) untuk mencegah state jadi berat di browser.

**Definition of done:**
- Kasir bisa membuka lebih dari satu order sekaligus dalam tab terpisah tanpa data tercampur antar tab.
- Mode "Beli langsung" dan "Pasang Sekalian" menghasilkan alur checkout yang benar sesuai definisi masing-masing (setelah dikonfirmasi lewat pertanyaan di atas).
- Tidak ada regresi pada checkout existing yang sudah pakai server-side price resolution dan CSRF-safe checkout (hasil kerja sebelumnya).

**STOP setelah stage ini — tunggu approval.**

---

### STAGE 3 — Purchasing / Bon

**Item:**
- **#6 — Harga barang bisa diinput dari bon**
- **#25 — Pembelian bisa diskon input (tampilan row langsung / import lewat Excel)**
- **#26 — Bon bisa disortir berdasarkan tanggal & gudang**
- **#27 — Diskon bisa beberapa tahap**

**Cakupan teknis:**
- Model terkait: `GoodsReceiving`, `GoodsReceivingItem`, `StockBatch` (kolom `purchase_price`, `received_at`, `entity_id`, `rack_location_id`). Endpoint terkait: `POST /api/warehouse/receiving`, `POST /api/warehouse/receiving-batch`, `GET /api/warehouse/receiving-history`, `GET /api/warehouse/purchase-summary`.
- Catatan audit: `goods_receivings` **tidak punya kolom `total_amount`** — total pembelian selama ini dihitung dari items. Kalau #25 (diskon) menambah komponen baru ke perhitungan total, pastikan cara hitung total tetap konsisten dengan pola ini, atau putuskan sadar untuk menambah kolom (butuh migration, harus didiskusikan dulu karena ini keputusan skema, bukan sekadar fitur).
- #27 "diskon beberapa tahap" — perlu didefinisikan dulu apakah ini diskon bertingkat per baris (misal diskon 10% lalu diskon tambahan 5% dari sisa) atau diskon bertahap berdasarkan kuantitas/nilai pembelian.
- #26 sortir bon — kemungkinan penambahan parameter query di `getReceivingHistory` untuk `sort_by=date|warehouse` dan filter `entity_id`/`rack_location_id`.

**Pertanyaan yang harus saya jawab dulu:**
1. #27 diskon bertahap: bertingkat (stacking) atau bertahap per kuantitas (tiered pricing)? Contoh konkret akan sangat membantu.
2. #25 "tampilan row langsung diimport lewat Excel" — apakah user upload Excel berisi kolom diskon per baris barang, lalu sistem parsing dan menampilkan sebagai baris yang bisa diedit sebelum disimpan? Konfirmasi format Excel yang diharapkan (header kolom apa saja).
3. Apakah menambah kolom `discount_amount`/`total_amount` ke `goods_receivings`/`goods_receiving_items` diperbolehkan (butuh migration baru), atau harus dihitung on-the-fly tanpa ubah skema?

**Definition of done:**
- Input harga barang dari bon tersimpan dan konsisten dengan `StockBatch.purchase_price` yang dipakai FIFO.
- Diskon pembelian (single dan bertahap, sesuai definisi yang dikonfirmasi) terhitung benar di total bon.
- Riwayat bon bisa difilter/diurutkan per tanggal dan per gudang tanpa error di data lama (yang belum punya diskon).

**STOP setelah stage ini — tunggu approval.**

---

### STAGE 4 — Master Data & Import/Export

**Item:**
- **#21 — Edit data via row + import & export Excel**
- **#22 — Barcode bisa lebih dari 2 per barang**
- **#30 — Kode yang digenerate dari Excel khusus barang ori (bisa di-on/off)**

**Cakupan teknis:**
- #22: tabel `product_barcodes` sudah mendukung relasi multi-barcode per produk menurut skema di feature mapping. Perlu dicek apakah batasannya ada di validasi controller (`Api\ProductController`) atau di UI form yang membatasi ke 2 input. Kalau skema sudah mendukung, ini kemungkinan perbaikan validasi/UI saja, bukan migration baru — cek dulu sebelum asumsi butuh migration.
- #21: fitur edit-inline per baris + import/export Excel untuk master data (produk, kemungkinan juga kategori/brand/supplier). Perlu didefinisikan cakupannya: hanya tabel `products`, atau semua master data (`categories`, `brands`, `suppliers`, `units`, dst)?
- #30: "kode ori" — istilah spesifik yang belum jelas rujukannya ke kolom mana. Kemungkinan `Product.price_code` atau field lain terkait produk original (bukan custom/branded). Toggle on/off berarti butuh flag di level sistem (`system_settings`) atau per-import job.

**Pertanyaan yang harus saya jawab dulu:**
1. #21 cakupannya tabel apa saja? Kalau semua master data, ini pekerjaan besar — sebaiknya dipecah lagi jadi sub-stage per tabel.
2. #22: konfirmasi dulu — cek apakah form tambah/edit produk saat ini benar-benar membatasi ke 2 barcode, atau labelnya saja yang menyesatkan (kemungkinan sudah bisa lebih dari 2 tapi UI tidak menunjukkan tombol tambah).
3. #30: tolong jelaskan "kode ori" itu apa dan contoh formatnya, karena istilah ini tidak ada padanan jelas di skema/kode saat ini (`price_code` kandidat terdekat, tapi belum pasti).

**Definition of done:**
- Import/export Excel untuk cakupan tabel yang sudah dikonfirmasi berjalan tanpa korupsi data (validasi baris gagal ditampilkan jelas ke user, bukan silent fail).
- Produk bisa punya lebih dari 2 barcode tervalidasi (tidak ada barcode duplikat lintas produk).
- Toggle kode ori berfungsi dan tidak mengubah data yang sudah ada saat dinonaktifkan.

**STOP setelah stage ini — tunggu approval.**

---

### STAGE 5 — HR

**Item:**
- **#13 — Kalender kehadiran (Pegawai & dashboard)**

**Cakupan teknis:**
- Model/endpoint terkait: `Attendance`, `Api\AttendanceController` (termasuk `storeBulk`). Dashboard pegawai (`dashboard-pegawai`) saat ini datanya dari `/api/kasbons`, `/api/attendances` — kalender kemungkinan tampilan baru di atas data yang sudah ada, bukan skema baru.
- Perlu dicek apakah `pegawai/riwayat` yang menurut audit masih placeholder ("Modul Dalam Pengembangan") adalah tempat yang tepat untuk kalender ini, atau ini fitur terpisah di dashboard.

**Pertanyaan yang harus saya jawab dulu:**
1. Kalender ini read-only (menampilkan riwayat hadir/tidak hadir) atau juga dipakai untuk input kehadiran manual oleh admin/pegawai?
2. Ditaruh di halaman placeholder `pegawai/riwayat`, atau di dashboard utama pegawai/admin?

**Definition of done:**
- Kalender menampilkan data kehadiran akurat sesuai tabel `attendances`, per pegawai dan per periode.
- Tidak ada konflik UI dengan modul lain di dashboard yang sama.

**STOP setelah stage ini — tunggu approval final untuk keseluruhan pekerjaan.**

---

## 4. Ringkasan Urutan

| Stage | Item | Fokus |
|---|---|---|
| 0 | 3, 20 | Bug fix & fondasi data |
| 1 | 15, 16 | Tax engine |
| 2 | 2, 17, 19 | POS core |
| 3 | 6, 25, 26, 27 | Purchasing/Bon |
| 4 | 21, 22, 30 | Master data & import/export |
| 5 | 13 | HR — kalender kehadiran |

**Total: 15 item, dikerjakan bertahap, tiap stage butuh approval eksplisit sebelum lanjut.**
