# BengkelPro v2.0 — Dokumentasi Sistem Lengkap

> **Dibuat:** 2026-08-13  
> **Status:** Production (server-side, MySQL)  
> **Scope:** Arsitektur, fitur, endpoint API, database, middleware, alur kerja

---

## Daftar Isi

1. [Gambaran Umum](#1-gambaran-umum)
2. [Tech Stack](#2-tech-stack)
3. [Arsitektur Sistem](#3-arsitektur-sistem)
4. [Struktur Direktori](#4-struktur-direktori)
5. [Autentikasi & Otorisasi](#5-autentikasi--otorisasi)
6. [Modul M1 — Multi-Entitas & FIFO](#6-modul-m1--multi-entitas--fifo)
7. [Modul M2 — Master Data](#7-modul-m2--master-data)
8. [Modul M3 — Price Engine](#8-modul-m3--price-engine)
9. [Modul M4 — Manajemen Customer](#9-modul-m4--manajemen-customer)
10. [Modul M5 — Point of Sales (POS)](#10-modul-m5--point-of-sales-pos)
11. [Modul M6 — Gudang & Stok](#11-modul-m6--gudang--stok)
12. [Modul M7 — Human Resource (HRIS)](#12-modul-m7--human-resource-hris)
13. [Modul M8 — OPEX Management](#13-modul-m8--opex-management)
14. [Modul M9 — Laporan & Analitik](#14-modul-m9--laporan--analitik)
15. [Modul M10 — Keamanan & RBAC](#15-modul-m10--keamanan--rbac)
16. [Akuntansi & COA](#16-akuntansi--coa)
17. [Referensi API Endpoint](#17-referensi-api-endpoint)
18. [Database — ERD & Tabel](#18-database--erd--tabel)
19. [Middleware Stack](#19-middleware-stack)
20. [Services Layer](#20-services-layer)
21. [Dependensi Antar Modul](#21-dependensi-antar-modul)

---

## 1. Gambaran Umum

**BengkelPro** adalah sistem manajemen bengkel motor berbasis web yang dibangun dengan **Laravel 13**. Sistem ini dirancang untuk mengelola operasi bengkel motor multi-entitas (3 pemilik bisnis: Andi, Budi, Ceci) dengan fitur lengkap:

- **POS (Point of Sales)** dengan pencarian produk full-text, kalkulasi harga otomatis, dan cetak struk thermal
- **Manajemen Stok** dengan algoritma FIFO absolut untuk deduction stok per batch/entitas
- **HRIS Mini** (absensi, payroll, komisi montir, kasbon, hutang jangka panjang)
- **OPEX Management** dengan approval workflow
- **Laporan & Analitik** termasuk Laba/Rugi per entitas, leaderboard montir, audit trail
- **Akuntansi** dengan Chart of Account (COA), Neraca Saldo, Buku Besar, dan laporan SPT
- **RBAC** granular dengan 3 role + permission module-level

### Pengguna Target
| Peran | Tanggung Jawab Utama |
|-------|---------------------|
| **Super Admin** | Pengelola penuh: laporan, payroll, master data, approval kasbon/OPEX |
| **Kasir / Frontdesk** | Transaksi POS, absensi, input pengeluaran harian |
| **Staf Gudang** | Penerimaan barang, perpindahan rak, stock opname |
| **Montir** | Lihat antrian servis (direncanakan) |

---

## 2. Tech Stack

| Layer | Teknologi | Versi |
|-------|-----------|-------|
| **Backend Framework** | Laravel | 13.x |
| **Runtime** | PHP | 8.3+ |
| **Database** | MySQL | 8.0+ |
| **ORM** | Eloquent | — |
| **Frontend CSS** | TailwindCSS | v4 (via Vite) |
| **Frontend JS** | Vanilla JavaScript | ES2022+ |
| **Build Tool** | Vite + `laravel-vite-plugin` | 8.x |
| **Auth** | Laravel Breeze (session-based) | — |
| **PDF / Export** | PhpOffice (Excel), DomPDF (PDF) | — |
| **Timezone** | Asia/Jakarta | — |
| **Container** | Docker / Laravel Sail | — |

### Alasan Memilih MySQL 8
- Row-level locking (InnoDB) → multi-terminal POS tidak saling memblokir
- Native `FULLTEXT` index → pencarian produk cepat lintas nama/brand/alias
- Window functions (`ROW_NUMBER`, `SUM OVER`) → query FIFO lebih efisien
- Paling umum di hosting Laravel Indonesia

---

## 3. Arsitektur Sistem

### Pola Arsitektur
```
Browser ──HTTP──► Laravel Router (web.php)
                       │
                       ├─► Blade View (render HTML + embedded JS)
                       │       │
                       │       └─► Fetch API ke /api/* endpoint
                       │
                       └─► API Controller (JSON response)
                               │
                               ├─► Eloquent Model / DB
                               └─► Service Layer (FifoStockService, dll.)
```

**BengkelPro menggunakan pola "Blade + Fetch API":**
- Laravel merender Blade template sebagai halaman HTML penuh
- Semua data dinamis dimuat melalui `fetch()` ke endpoint `/api/*` (JSON)
- Tidak ada SPA framework — murni Vanilla JavaScript
- Tidak ada Vue/React/Alpine.js

### Diagram Alur Request
```mermaid
sequenceDiagram
    Browser->>Laravel: GET /pos-transaction
    Laravel->>Blade: render pos-transaction.blade.php
    Blade->>Browser: HTML + CSS + JS
    Browser->>Laravel: fetch('/api/products/search?q=...')
    Laravel->>Controller: ProductController@search()
    Controller->>MySQL: SELECT FULLTEXT query
    MySQL->>Controller: rows
    Controller->>Browser: JSON response
    Browser->>DOM: render product grid
```

---

## 4. Struktur Direktori

```
laravelbengkel/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/                    ← 29 API controller
│   │   │   ├── Admin/                  ← Entity, User CRUD
│   │   │   ├── Inventory/              ← Product, Stock
│   │   │   ├── Pos/                    ← POS controller
│   │   │   ├── Auth/                   ← Login/Logout
│   │   │   ├── AuditLogController.php
│   │   │   └── WarehouseController.php
│   │   └── Middleware/
│   │       ├── EnsureRole.php          ← Role + permission guard
│   │       ├── HideHpp.php             ← Sembunyikan HPP dari kasir
│   │       ├── TrackAudit.php          ← Catat semua mutasi (non-GET)
│   │       └── TrackUserActivity.php   ← Heartbeat session
│   ├── Models/                         ← 35+ Eloquent model
│   ├── Services/
│   │   ├── FifoStockService.php        ← Algoritma FIFO absolut
│   │   └── BackupSchedulerService.php
│   ├── Providers/
│   │   └── AppServiceProvider.php      ← Set timezone, force HTTPS
│   └── View/
├── resources/views/
│   ├── admin/                          ← 8 halaman admin
│   ├── cashier/                        ← halaman kasir
│   ├── warehouse/                      ← 4 halaman gudang
│   ├── hr/                             ← halaman HR
│   ├── partials/                       ← sidebar, head, navbar
│   ├── layouts/                        ← layout utama
│   ├── dashboard-admin.blade.php
│   ├── dashboard-cashier.blade.php
│   ├── dashboard-warehouse.blade.php
│   ├── pos-transaction.blade.php
│   └── ...
├── routes/
│   ├── web.php                         ← semua route web + api
│   └── auth.php                        ← login/logout
├── database/
│   ├── migrations/
│   ├── seeders/
│   └── factories/
└── docs/                               ← dokumentasi proyek
```

---

## 5. Autentikasi & Otorisasi

### Autentikasi
- **Engine:** Laravel Breeze (session-based)
- **Guard:** `auth` middleware Laravel standar
- **Login:** `POST /login` → validasi credentials → session
- **Logout:** `POST /logout`
- Login page: `resources/views/auth/login.blade.php`

### Role System

Tiga role tersedia sebagai enum di tabel `users`:

| Role | Nilai DB | Akses |
|------|----------|-------|
| Super Admin | `super_admin` | Full access semua modul |
| Kasir | `kasir` | POS, absensi, input OPEX |
| Staf Gudang | `gudang` | Penerimaan barang, rak, stock opname |

### Middleware EnsureRole (`app/Http/Middleware/EnsureRole.php`)

Mendukung dua mode pengecekan:

```php
// Mode role (legacy)
Route::middleware('role:super_admin,gudang')

// Mode permission granular (baru)
Route::middleware('role:permission:module_gudang')
```

Logika: jika parameter dimulai `permission:` → cek `user->hasPermission()`, jika tidak → cek `user->hasRole()`. User cukup memiliki **salah satu** dari role/permission yang disebutkan.

### Middleware HideHpp (`app/Http/Middleware/HideHpp.php`)
Menghapus field `purchase_price` (HPP) dari response JSON sebelum dikirim ke browser, jika user adalah role `kasir`.

### Permission Granular (M10)
Admin bisa mengatur permission per modul untuk setiap role melalui:
- `GET /api/permissions` — daftar semua permission
- `GET /api/roles/{role}/permissions` — permission aktif per role
- `PUT /api/roles/{role}/permissions` — update permission

---

## 6. Modul M1 — Multi-Entitas & FIFO

### Konsep
Bengkel memiliki **3 entitas bisnis** (Andi, Budi, Ceci) yang berbagi gudang fisik tapi memiliki stok & keuangan terpisah. Setiap penerimaan barang diikat ke satu entitas → membentuk **batch stok per entitas**.

### Tabel Utama
| Tabel | Fungsi |
|-------|--------|
| `entities` | Master 3 entitas (Andi/Budi/Ceci) |
| `stock_batches` | Setiap batch penerimaan = 1 record dengan `entity_id` |
| `sale_item_batches` | Detail batch yang dikurangi per item transaksi |

### Algoritma FIFO Absolut (`FifoStockService`)

**File:** `app/Services/FifoStockService.php`

```
deductStock(product, qty, saleItem)
    ├── Jika Virtual Bundle → loop setiap komponen → deductProductStock()
    ├── Jika Service BOM   → loop setiap material BOM → deductProductStock()
    └── Jika Produk biasa  → deductProductStock()

deductProductStock(product, qty, saleItem)
    1. Fetch semua batch aktif (quantity_remaining > 0)
       ORDER BY received_at ASC, id ASC   ← FIFO: batch terlama duluan
       LOCK FOR UPDATE                     ← cegah race condition multi-terminal
    2. Validasi total stok tersedia ≥ qty
    3. Loop batch → kurangi quantity_remaining
    4. Catat ke sale_item_batches (quantity_deducted, hpp_at_sale)
    5. Repeat sampai qty terpenuhi
```

**Fitur khusus:**
- `lockForUpdate()` memastikan atomic deduction — tidak ada double-deduct
- Deduction bisa lintas entitas (stok Andi dipakai transaksi Budi jika stok Budi habis)
- `hpp_at_sale` di `sale_item_batches` menyimpan snapshot HPP saat transaksi (bukan nilai saat ini)

### Pandangan Stok Kasir (M1-4)
Kasir hanya melihat **total agregat stok** dari semua entitas, bukan breakdown per entitas. Pemisahan entitas tersembunyi dari kasir.

---

## 7. Modul M2 — Master Data

### M2-A: Tabel Referensi (Lookup)

| Fitur | Endpoint | View |
|-------|----------|------|
| Kategori produk | `/api/categories` | admin/master-data |
| Merk / Brand | `/api/brands` | admin/master-data |
| Tipe Motor | `/api/motorcycle-types` | admin/master-data |
| Lokasi Rak | `/api/rack-locations` | admin/master-data |
| Supplier | `/api/suppliers` | admin/master-data |
| Satuan & Konversi | `/api/units` | admin/master-data |

Semua endpoint menggunakan `apiResource` (GET list, GET detail, POST, PUT, DELETE).

### M2-B: Master Produk

**Endpoint:** `GET /api/products/search` + `apiResource /api/products`

**Tabel `products`** menyimpan:
- `sku` — kode unik (auto-generate jika tidak ada barcode)
- `product_type` — `product` | `service`
- `price_tier_1` s/d `price_tier_4` — matriks harga 4 tier
- `min_stock_threshold` + `is_flagged_for_alert` — pengaturan alert stok minimum
- `rack_location_id` — FK ke rak penyimpanan

**Tabel pendukung produk:**
| Tabel | Isi |
|-------|-----|
| `product_barcodes` | Multi-barcode per produk |
| `product_aliases` | Alias/keyword pencarian alternatif |
| `product_motorcycle_types` | Pivot: kompatibilitas tipe motor |
| `product_substitutes` | Pivot: produk pengganti |
| `product_suppliers` | Harga beli per supplier + timestamp |

**Pencarian Full-Text (M5-1):**
MySQL `FULLTEXT` index pada kolom `name`, `brand`, `alias` → query `MATCH(...) AGAINST(...)`.

### M2-C: Bundling & BOM

**Paket Bundling (Virtual SKU):**
- Tabel `bundles` → FK ke `products` (product_type = 'product')
- Tabel `bundle_components` → daftar komponen + qty
- Saat dijual, `FifoStockService` otomatis deduct stok setiap komponen

**BOM Jasa (Service Bill of Materials):**
- Tabel `service_bom` → FK service_product → material_product + qty (decimal, misal 0.25 botol)
- Saat jasa dijual, bahan habis pakai dikurangi otomatis sesuai BOM

---

## 8. Modul M3 — Price Engine

### 4-Tier Pricing

| Tier | Segment Pelanggan | Margin |
|------|-------------------|--------|
| 1 | Konsumen Biasa (Retail/HET) | Tertinggi |
| 2 | Sesama Bengkel (Wholesale) | Standar |
| 3 | Langganan Sesama Bengkel (Loyalty) | Diskon |
| 4 | Bengkel Dealer Resmi (B2B/Kontrak) | Tipis |

### Aturan Anti-Fraud (M3-2)
Kasir **tidak bisa mengubah harga** secara manual. Harga 100% dikontrol sistem berdasarkan tier pelanggan yang dipilih.

### Auto-Refresh Harga (M3-3)
Saat kasir memilih/mengganti customer di POS:
1. Tier customer dibaca dari DB
2. Semua item di keranjang direcalculate menggunakan `price_tier_{n}` dari tabel produk
3. Subtotal, diskon, dan grand total diperbarui di UI secara real-time

### Tax Engine (M3 Extension)
- Rate PPN disimpan di tabel `settings` (key: `tax_rate`)
- Endpoint: `GET /api/tax-settings`, `PUT /api/tax-settings`
- Mode: `include` (harga sudah termasuk pajak), `exclude` (pajak ditambahkan), `none` (tidak kena pajak)
- Rate bisa diubah dari UI admin tanpa deploy ulang

---

## 9. Modul M4 — Manajemen Customer

### Fitur
| Fitur | Keterangan |
|-------|------------|
| CRUD Customer | Nama, telepon, alamat, tipe bisnis |
| Assign Tier Harga | Map customer ke salah satu dari 4 price tier |
| Riwayat Transaksi | Histori pembelian per customer |

### Endpoint
```
GET    /api/customers              ← daftar customer
POST   /api/customers              ← tambah customer
GET    /api/customers/{id}         ← detail customer
PUT    /api/customers/{id}         ← edit customer
DELETE /api/customers/{id}         ← hapus customer
GET    /api/customers/{id}/history ← riwayat transaksi customer
```

### Tabel `customers`
```sql
id, name, phone, address,
business_type ENUM('retail','bengkel','langganan','dealer'),
price_tier TINYINT(1-4),
timestamps
```

---

## 10. Modul M5 — Point of Sales (POS)

### Halaman
- **URL:** `/pos-transaction`
- **View:** `resources/views/pos-transaction.blade.php`
- **Akses:** `role:super_admin,kasir`

### Fitur Lengkap

| Kode | Fitur | Implementasi |
|------|-------|--------------|
| M5-1 | Full-text search produk | MySQL FULLTEXT: nama, brand, alias, tipe motor |
| M5-2 | Grid hasil pencarian 12 kolom | Overlay full-viewport: kode, barcode, brand, kategori, nama, rak, stok, HET, harga tier, motor, alias, catatan |
| M5-3 | Keyboard shortcut | Navigasi tanpa mouse, minimal klik |
| M5-4 | Pilih customer (awal/tengah transaksi) | Trigger auto-refresh semua harga di keranjang |
| M5-5 | Override nama cetak per baris | Nama custom di struk, DB tidak berubah |
| M5-6 | Diskon per item (Rp / %) | `discount_amount` + `discount_type` di `sale_items` |
| M5-7 | Diskon global per transaksi (Rp / %) | `discount_amount` + `discount_type` di `sales` |
| M5-8 | Kalkulasi PPN | `tax_amount` tersimpan di `sales` |
| M5-9 | Metadata transaksi | Kasir ID, Montir ID, nomor plat, tipe motor |
| M5-10 | Filter montir dari absensi real-time | Hanya montir dengan status "hadir" hari ini |
| M5-11 | Cetak struk thermal | Format thermal printer |
| M5-12 | Cetak ulang struk | Reprint dari riwayat |
| M5-13 | Void / cancel transaksi | Log alasan + kasir yang void + PIN konfirmasi |
| M5-14 | Riwayat transaksi harian | Daftar transaksi hari ini (kasir) |

### Alur Checkout
```
1. Kasir pilih customer (opsional) → harga auto-refresh
2. Cari produk → tambah ke keranjang
3. Set diskon per item (opsional)
4. Set diskon global (opsional)
5. Pilih montir + input plat & tipe motor (jika ada jasa)
6. Konfirmasi pembayaran (cash/QRIS)
7. POST /api/sales → FifoStockService::deductStock() per item
8. Cetak struk thermal
```

### Endpoint POS
```
GET    /api/sales              ← riwayat transaksi
GET    /api/sales/{id}         ← detail transaksi
POST   /api/sales              ← buat transaksi baru (trigger FIFO deduction)
PUT    /api/sales/{id}/status  ← update status
POST   /api/sales/{id}/void    ← void transaksi
GET    /api/stock-batches/available ← cek stok tersedia
```

### Payload POST /api/sales
```json
{
  "customer_id": 5,
  "cashier_id": 2,
  "mechanic_id": 3,
  "plate_number": "B 1234 XYZ",
  "motorcycle_type": "Honda Beat 2023",
  "discount_amount": 10000,
  "discount_type": "fixed",
  "tax_amount": 5500,
  "payment_method": "cash",
  "cash_received": 200000,
  "items": [
    {
      "product_id": 42,
      "quantity": 2,
      "unit_price": 45000,
      "custom_print_name": "Oli Prima XP",
      "discount_amount": 0,
      "discount_type": "fixed"
    }
  ]
}
```

---

## 11. Modul M6 — Gudang & Stok

### Halaman & Akses
| Route | View | Akses |
|-------|------|-------|
| `/dashboard-warehouse` | `dashboard-warehouse.blade.php` | super_admin, gudang |
| `/warehouse/receiving` | `warehouse/receiving.blade.php` | super_admin, gudang |
| `/warehouse/rack` | `warehouse/rack.blade.php` | super_admin, gudang |
| `/warehouse/stock-opname` | `warehouse/stock-opname.blade.php` | super_admin, gudang |
| `/warehouse/stock-report` | `warehouse/stock-report.blade.php` | super_admin, gudang |

### Fitur
| Kode | Fitur | Keterangan |
|------|-------|------------|
| M6-1 | Form Bon Pembelian / Penerimaan Barang | Membuat batch stok baru + FK ke entitas |
| M6-2 | Konversi unit otomatis | Dus → Pcs via tabel `unit_conversions` |
| M6-3 | Perpindahan antar rak | Update `rack_location_id` di produk |
| M6-4 | Stock Opname | Input qty fisik → sistem hitung selisih → adjustment |
| M6-5 | Riwayat penerimaan barang | Per supplier/periode |
| M6-6 | Rekap pembelian per supplier | Laporan pengeluaran pembelian |

### Endpoint Warehouse API
```
GET  /api/warehouse/products              ← daftar produk untuk gudang
GET  /api/warehouse/suppliers             ← daftar supplier
GET  /api/warehouse/entities              ← daftar entitas
GET  /api/warehouse/rack-locations        ← daftar rak
GET  /api/warehouse/rack-history          ← riwayat perpindahan rak
GET  /api/warehouse/receiving-history     ← riwayat penerimaan
GET  /api/warehouse/purchase-summary      ← rekap pembelian
GET  /api/warehouse/stock-report          ← laporan stok
GET  /api/warehouse/dashboard-stats       ← statistik dashboard gudang
POST /api/warehouse/receiving             ← tambah penerimaan barang
POST /api/warehouse/rack-transfer         ← pindah rak
POST /api/warehouse/stock-opname          ← input stock opname
GET  /api/warehouse/search-products       ← cari produk
GET  /api/warehouse/product-notes         ← catatan produk
POST /api/warehouse/product-notes         ← tambah catatan produk
GET  /api/warehouse/product-stock-detail  ← detail stok per batch
POST /api/warehouse/stock-move            ← pindah stok
POST /api/warehouse/receiving-batch       ← penerimaan batch (multi-item)
POST /api/warehouse/import-excel          ← import Excel
POST /api/warehouse/import-excel-preview  ← preview sebelum import
```

**Semua `/api/warehouse/*` endpoint MEMILIKI auth middleware** (berbeda dengan endpoint `/api/*` lainnya yang belum semua punya auth).

### Alur Penerimaan Barang
```
1. Staf gudang isi form: supplier, entitas, tanggal, daftar produk+qty+harga beli
2. POST /api/warehouse/receiving
3. Controller:
   a. Buat record goods_receivings
   b. Buat goods_receiving_items per baris
   c. Buat stock_batches (1 batch per produk per penerimaan)
   d. Set batch.entity_id = entitas yang dipilih
4. Stok produk bertambah (quantity_remaining di batch)
```

---

## 12. Modul M7 — Human Resource (HRIS)

### Fitur HR

| Kode | Fitur | Keterangan |
|------|-------|------------|
| M7-1 | CRUD Master Pegawai | Nama, jabatan, gaji pokok |
| M7-2 | Absensi Harian | Hadir/Izin/Sakit/Alpha, jam masuk-keluar |
| M7-3 | Riwayat Absensi | Per pegawai, per bulan |
| M7-4 | Kalkulasi Komisi Montir | Unit servis × tarif komisi → insentif |
| M7-5 | Generate Payroll Bulanan | Gaji pokok + komisi − potongan hutang/kasbon |
| M7-6 | Riwayat Payroll | Slip gaji per bulan per pegawai |
| M7-7 | Ledger Kasbon | Pinjaman satu kali, persetujuan admin, pelunasan |
| M7-8 | Ledger Hutang Jangka Panjang | Cicilan + auto-deduct dari payroll |

### Endpoint HR
```
GET  /api/employees/summary           ← ringkasan semua pegawai
GET  /api/employees/{id}/timeline     ← timeline aktivitas pegawai
CRUD /api/employees                   ← CRUD pegawai

CRUD /api/attendances                 ← CRUD absensi
POST /api/attendances/bulk            ← input absensi massal

GET  /api/commissions                 ← daftar komisi
POST /api/commissions                 ← tambah komisi
GET  /api/commissions/{id}
DELETE /api/commissions/{id}

GET  /api/payrolls/preview            ← preview payroll sebelum generate
CRUD /api/payrolls (no update)        ← generate & view payroll

CRUD /api/kasbons                     ← CRUD kasbon
POST /api/kasbons/{id}/approve        ← setujui kasbon
POST /api/kasbons/{id}/reject         ← tolak kasbon

CRUD /api/debts                       ← CRUD hutang jangka panjang
```

### Formula Payroll
```
Net Salary = Base Salary + Commission Total - Debt Deductions (auto) - Kasbon Deductions
```

### Tabel HR
| Tabel | Isi |
|-------|-----|
| `employees` | Data pegawai, FK ke `users` (nullable) |
| `attendances` | Absensi per hari per pegawai |
| `commissions` | Komisi per servis per montir |
| `payrolls` | Slip gaji bulanan |
| `kasbons` | Kasbon (pinjaman satu kali) + status (pending/approved/rejected) |
| `debts` | Hutang jangka panjang |
| `debt_installments` | Cicilan per bulan |

---

## 13. Modul M8 — OPEX Management

### Fitur OPEX
| Kode | Fitur | Keterangan |
|------|-------|------------|
| M8-1 | Form input pengeluaran operasional | Kategori: listrik, internet, perawatan, dll |
| M8-2 | Upload foto struk/kwitansi | File storage, audit trail PT |
| M8-3 | Alokasi beban per entitas | Charge ke 1 entitas atau shared (nullable entity_id) |
| M8-4 | Rekap OPEX per kategori/periode | Laporan pengeluaran operasional |

### Approval Workflow
```
Kasir → input expense (status: pending)
Admin → review di /admin/expense
Admin → POST /api/expenses/{id}/approve OR /api/expenses/{id}/reject
```

### Endpoint OPEX
```
GET  /api/expenses/stats              ← breakdown OPEX per kategori/alokasi
POST /api/expenses/{id}/approve       ← setujui pengeluaran
POST /api/expenses/{id}/reject        ← tolak pengeluaran
CRUD /api/expenses                    ← CRUD pengeluaran operasional
```

### Tabel `expenses` (Implementasi Aktual)
```sql
id, entity_id (FK, nullable=shared),
description, category, amount DECIMAL,
allocation_type, status ENUM('pending','approved','rejected'),
expense_date DATE, receipt_image VARCHAR,
notes TEXT, created_by FK users,
approved_by FK users, approved_at DATETIME,
timestamps, softdeletes
```

### Relasi ke Dashboard Admin
Dashboard admin (`/dashboard-admin`) memuat `fetch('/api/expenses/stats')` untuk menampilkan total OPEX di stat card.

---

## 14. Modul M9 — Laporan & Analitik

### Halaman Laporan
- **URL:** `/admin/report`
- **View:** `admin/report.blade.php`
- **Akses:** `super_admin` only

Report dibagi dalam **5 tab**:
1. Penjualan
2. Stok & Pembelian
3. HR & Komisi
4. OPEX
5. Akuntansi & SPT

### Fitur Laporan
| Kode | Fitur | Keterangan |
|------|-------|------------|
| M9-1 | Laba/Rugi per entitas | Segmentasi berdasarkan FIFO batch |
| M9-2 | Pendapatan produk vs jasa | Breakdown jenis income |
| M9-3 | Stok aktual (stock on hand) | Qty tersedia per produk, filter per entitas |
| M9-4 | Rekap penjualan per periode | Harian/mingguan/bulanan |
| M9-5 | Rekap pembelian per supplier | Dari data penerimaan |
| M9-6 | Rekap OPEX per periode | Dari data OPEX |
| M9-7 | Leaderboard performa montir | Kendaraan ditangani, tipe servis, total revenue |
| M9-8 | Laporan transaksi void | Audit trail semua void |

### Endpoint Report
```
GET /api/reports/dashboard-stats   ← stat untuk dashboard admin
GET /api/reports/profit-loss       ← laporan L/R per entitas
GET /api/reports/stock-actual      ← stok on hand
GET /api/reports/void-transactions ← daftar transaksi void
```

### Export Excel/PDF
```
GET /api/export/all           ← export semua data
GET /api/export/products      ← export produk
GET /api/export/sales         ← export penjualan
GET /api/export/customers     ← export customer
GET /api/export/inventory     ← export inventori
GET /api/export/expenses      ← export OPEX
GET /api/export/payroll       ← export payroll
```

---

## 15. Modul M10 — Keamanan & RBAC

### Fitur Security
| Kode | Fitur | Implementasi |
|------|-------|--------------|
| M10-1 | CRUD User & Role | `/admin/users` (Laravel Resource) |
| M10-2 | Role Super Admin | Full access semua modul |
| M10-3 | Role Kasir | POS, absensi, OPEX harian; HPP tersembunyi |
| M10-4 | Role Staf Gudang | Terima barang, rak, stock opname |
| M10-5 | Enkripsi/hide HPP dari kasir | Middleware `HideHpp.php` |
| M10-6 | Selective low-stock notification | Alert hanya untuk `is_flagged_for_alert = true` |
| M10-7 | Audit log aktivitas user | Middleware `TrackAudit.php` |

### Matrix Akses Role

| Modul / Akses | Super Admin | Kasir | Staf Gudang |
|---------------|:-----------:|:-----:|:-----------:|
| POS Transaksi | ✅ | ✅ | ❌ |
| HPP & Harga Modal | ✅ | ❌ | ❌ |
| Laporan L/R per Entitas | ✅ | ❌ | ❌ |
| Persetujuan Kasbon/OPEX | ✅ | ❌ | ❌ |
| Penerimaan Barang | ✅ | ❌ | ✅ |
| Perpindahan Rak | ✅ | ❌ | ✅ |
| Stock Opname | ✅ | ❌ | ✅ |
| Input OPEX Harian | ✅ | ✅ | ❌ |
| Absensi | ✅ | ✅ | ❌ |
| Laporan & Analitik | ✅ | ❌ | ❌ |
| Manajemen User & Role | ✅ | ❌ | ❌ |
| Manajemen Entitas | ✅ | ❌ | ❌ |
| Master Data | ✅ | ❌ | ✅ |

### Audit Log
- **Middleware:** `TrackAudit.php` — terpasang pada semua request non-GET
- **Tabel:** `audit_logs`
- **Data dicatat:** user_id, method (POST/PUT/DELETE), modul, request body (kecuali password), IP address, user agent
- **View Audit:** `GET /audit-logs` → `AuditLogController@index`

### Low-Stock Notification (M10-6)
```
GET /api/notifications/low-stock
```
Hanya mengirim alert untuk produk dengan `is_flagged_for_alert = true` AND `stock < min_stock_threshold`. Ini di-load oleh semua dashboard yang login.

---

## 16. Akuntansi & COA

### Chart of Account (COA)
- **17 akun per entitas × 3 entitas = 51 akun total**
- Kode akun: 1101–5206
- Tipe: `asset`, `liability`, `equity`, `revenue`, `expense`
- Normal balance: `debit` atau `credit`

### Tab Laporan Akuntansi (di `/admin/report` Tab 5)
| Sub-tab | Endpoint | Isi |
|---------|----------|-----|
| Buku Besar | `GET /api/accounting/general-ledger` | Journal entries per akun dari sales/expenses/stock/payroll |
| Neraca Saldo | `GET /api/accounting/trial-balance` | Balance per entitas (sales, expenses, stock batches, payroll) |
| Laporan SPT | `GET /api/accounting/tax-report` | 12 bulan: omzet + pembelian per entitas, PPN 11% |
| Saldo & Modal Awal | `GET /api/accounting/initial-balance` | Inventori + kas + ekuitas |

### Endpoint COA Management
```
GET    /api/accounting/chart-of-accounts   ← daftar COA (filter by entity_id)
GET    /api/accounting/accounts/all        ← semua akun tanpa filter
POST   /api/accounting/accounts            ← tambah akun baru
PUT    /api/accounting/accounts/{id}       ← edit akun
DELETE /api/accounting/accounts/{id}       ← hapus akun
```

---

## 17. Referensi API Endpoint

### Ringkasan Semua Endpoint

> **Catatan Keamanan:** Endpoint di bawah prefix `/api/*` (kecuali `/api/warehouse/*` dan `/api/notifications/low-stock`) **TIDAK memiliki middleware auth**. Ini diketahui dan akan diperbaiki di fase berikutnya.

#### Master Data (M2)
| Method | Endpoint | Controller | Fungsi |
|--------|----------|------------|--------|
| CRUD | `/api/categories` | CategoryController | Kategori produk |
| CRUD | `/api/brands` | BrandController | Merk produk |
| CRUD | `/api/motorcycle-types` | MotorcycleTypeController | Tipe motor |
| CRUD | `/api/rack-locations` | RackLocationController | Lokasi rak |
| CRUD | `/api/suppliers` | SupplierController | Supplier |
| CRUD | `/api/units` | UnitController | Satuan |
| GET | `/api/products/search` | ProductController@search | Full-text search |
| CRUD | `/api/products` | ProductController | Produk |
| CRUD | `/api/bundles` | BundleController | Paket bundling |

#### Customer (M4)
| Method | Endpoint | Controller | Fungsi |
|--------|----------|------------|--------|
| CRUD | `/api/customers` | CustomerController | CRUD customer |
| GET | `/api/customers/{id}/history` | CustomerController@history | Riwayat transaksi |

#### POS (M5)
| Method | Endpoint | Controller | Fungsi |
|--------|----------|------------|--------|
| GET | `/api/sales` | SaleController@index | Daftar transaksi |
| GET | `/api/sales/{id}` | SaleController@show | Detail transaksi |
| POST | `/api/sales` | SaleController@store | Buat transaksi + FIFO deduct |
| PUT | `/api/sales/{id}/status` | SaleController@updateStatus | Update status |
| POST | `/api/sales/{id}/void` | SaleController@void | Void transaksi |
| GET | `/api/stock-batches/available` | StockBatchController@available | Cek stok |

#### HR (M7)
| Method | Endpoint | Controller | Fungsi |
|--------|----------|------------|--------|
| GET | `/api/employees/summary` | EmployeeController@summary | Ringkasan pegawai |
| GET | `/api/employees/{id}/timeline` | EmployeeController@timeline | Timeline pegawai |
| CRUD | `/api/employees` | EmployeeController | CRUD pegawai |
| CRUD | `/api/attendances` | AttendanceController | CRUD absensi |
| POST | `/api/attendances/bulk` | AttendanceController@storeBulk | Absensi massal |
| GET/POST/DELETE | `/api/commissions` | CommissionController | Komisi |
| GET | `/api/payrolls/preview` | PayrollController@preview | Preview payroll |
| CRUD (no update) | `/api/payrolls` | PayrollController | Generate payroll |
| CRUD | `/api/kasbons` | KasbonController | Kasbon |
| POST | `/api/kasbons/{id}/approve` | KasbonController@approve | Setujui kasbon |
| POST | `/api/kasbons/{id}/reject` | KasbonController@reject | Tolak kasbon |
| CRUD | `/api/debts` | DebtController | Hutang jangka panjang |

#### OPEX (M8)
| Method | Endpoint | Controller | Fungsi |
|--------|----------|------------|--------|
| GET | `/api/expenses/stats` | ExpenseController@stats | Statistik OPEX |
| POST | `/api/expenses/{id}/approve` | ExpenseController@approve | Setujui |
| POST | `/api/expenses/{id}/reject` | ExpenseController@reject | Tolak |
| CRUD | `/api/expenses` | ExpenseController | CRUD pengeluaran |

#### Report (M9)
| Method | Endpoint | Controller | Fungsi |
|--------|----------|------------|--------|
| GET | `/api/reports/dashboard-stats` | ReportController@dashboardStats | Statistik dashboard |
| GET | `/api/reports/profit-loss` | ReportController@profitLoss | Laporan L/R |
| GET | `/api/reports/stock-actual` | ReportController@stockActual | Stok on hand |
| GET | `/api/reports/void-transactions` | ReportController@voidTransactions | Transaksi void |

#### Akuntansi & COA
| Method | Endpoint | Controller | Fungsi |
|--------|----------|------------|--------|
| GET | `/api/accounting/chart-of-accounts` | AccountingController@chartOfAccounts | Daftar COA |
| GET | `/api/accounting/trial-balance` | AccountingController@trialBalance | Neraca saldo |
| GET | `/api/accounting/general-ledger` | AccountingController@generalLedger | Buku besar |
| GET | `/api/accounting/tax-report` | AccountingController@taxReport | Laporan SPT |
| GET | `/api/accounting/initial-balance` | AccountingController@initialBalance | Saldo awal |
| GET | `/api/accounting/accounts/all` | AccountingController@allAccounts | Semua akun |
| POST | `/api/accounting/accounts` | AccountingController@storeAccount | Tambah akun |
| PUT | `/api/accounting/accounts/{id}` | AccountingController@updateAccount | Edit akun |
| DELETE | `/api/accounting/accounts/{id}` | AccountingController@destroyAccount | Hapus akun |

#### Tax Settings
| Method | Endpoint | Fungsi |
|--------|----------|--------|
| GET | `/api/tax-settings` | Baca rate PPN saat ini |
| PUT | `/api/tax-settings` | Update rate PPN |

#### Sistem & Utilitas
| Method | Endpoint | Fungsi |
|--------|----------|--------|
| GET | `/api/server/health` | Status server |
| GET | `/api/server/online-users` | User online saat ini |
| POST | `/api/server/heartbeat` | Update last activity |
| GET | `/api/backups` | Daftar backup |
| GET | `/api/backups/status` | Status backup |
| POST | `/api/backups/create` | Buat backup DB |
| POST | `/api/backups/create-media` | Buat backup media/file |
| GET | `/api/backups/download/{filename}` | Download backup |
| DELETE | `/api/backups/{filename}` | Hapus backup |
| POST | `/api/backups/restore/{filename}` | Restore backup |
| GET | `/api/announcements/active` | Pengumuman aktif |
| CRUD | `/api/announcements` | CRUD pengumuman |
| GET | `/api/permissions` | Daftar permission |
| GET | `/api/roles/{role}/permissions` | Permission per role |
| PUT | `/api/roles/{role}/permissions` | Update permission role |

---

## 18. Database — ERD & Tabel

### Entity-Relationship Diagram (Ringkasan)

```mermaid
erDiagram
    users ||--o{ sales : "kasir"
    users ||--o{ audit_logs : "creates"
    users ||--o{ goods_receivings : "receives"

    entities ||--o{ stock_batches : "owns"
    entities ||--o{ goods_receivings : "receives_for"
    entities ||--o{ expenses : "charged_to"

    products ||--o{ product_barcodes : "has"
    products ||--o{ product_aliases : "aliased_as"
    products ||--o{ stock_batches : "stocked_as"
    products ||--o{ sale_items : "sold_as"

    categories ||--o{ products : "classifies"
    brands ||--o{ products : "branded"
    suppliers ||--o{ goods_receivings : "supplies"

    sales ||--o{ sale_items : "contains"
    sale_items ||--o{ sale_item_batches : "deducts_from"
    stock_batches ||--o{ sale_item_batches : "deducted_by"

    goods_receivings ||--o{ goods_receiving_items : "has"
    goods_receiving_items }|--|| products : "for"

    employees ||--o{ attendances : "has"
    employees ||--o{ payrolls : "generates"
    employees ||--o{ kasbons : "takes"
    employees ||--o{ debts : "owes"

    bundles ||--o{ bundle_components : "has"
    bundle_components }|--|| products : "component"

    chart_of_accounts }|--|| entities : "belongs_to"
```

### Tabel Utama — Kolom Penting

#### `users`
```
id, name, username (unique), email, password,
role ENUM(super_admin, kasir, gudang),
is_active BOOL, timestamps
```

#### `entities`
```
id, name (Andi/Budi/Ceci), description, is_active, timestamps
```

#### `products`
```
id, sku (unique), name, category_id FK, brand_id FK,
base_unit_id FK, rack_location_id FK,
product_type ENUM(product, service),
price_tier_1..4 DECIMAL,
min_stock_threshold INT, is_flagged_for_alert BOOL,
notes TEXT, timestamps
```

#### `stock_batches`
```
id, product_id FK, entity_id FK, supplier_id FK,
receiving_id FK, purchase_price DECIMAL (HPP),
quantity_received DECIMAL, quantity_remaining DECIMAL,
unit_id FK, received_at TIMESTAMP, timestamps
```

#### `sales`
```
id, invoice_number (unique), customer_id FK,
cashier_id FK, mechanic_id FK,
plate_number, motorcycle_type,
subtotal, discount_amount, discount_type ENUM(fixed,percentage),
tax_amount, grand_total,
payment_method ENUM(cash,qris),
cash_received, change_amount,
status ENUM(completed,voided),
void_reason TEXT, voided_by FK, voided_at,
timestamps
```

#### `sale_items`
```
id, sale_id FK, product_id FK,
custom_print_name (nama override di struk),
quantity, unit_price,
discount_amount, discount_type,
subtotal, price_tier_used TINYINT
```

#### `sale_item_batches`
```
id, sale_item_id FK, stock_batch_id FK,
quantity_deducted DECIMAL, hpp_at_sale DECIMAL
```

#### `expenses`
```
id, entity_id FK (nullable=shared),
description, category, amount DECIMAL,
allocation_type, status ENUM(pending,approved,rejected),
expense_date DATE, receipt_image VARCHAR,
notes TEXT, created_by FK, approved_by FK,
approved_at DATETIME, timestamps, softdeletes
```

#### `chart_of_accounts`
```
id, code VARCHAR, name VARCHAR,
type ENUM(asset,liability,equity,revenue,expense),
normal_balance ENUM(debit,credit),
description TEXT, is_active BOOL,
entity_id FK (nullable),
UNIQUE(code, entity_id)
```

---

## 19. Middleware Stack

| Middleware | File | Fungsi |
|-----------|------|--------|
| `auth` | Laravel built-in | Cek user sudah login |
| `role:X,Y` | `EnsureRole.php` | Cek role atau permission |
| `HideHpp` | `HideHpp.php` | Filter field HPP dari response kasir |
| `TrackAudit` | `TrackAudit.php` | Log semua mutasi (POST/PUT/DELETE) |
| `TrackUserActivity` | `TrackUserActivity.php` | Update last_seen untuk online-users tracking |

### Penerapan di web.php
```
Semua route utama:     auth
Gudang + Admin:        auth + role:super_admin,gudang
Kasir + Admin:         auth + role:super_admin,kasir
Admin only:            auth + role:super_admin
/api/warehouse/*:      auth + role:super_admin,gudang (via middleware group)
/api/notifications/*:  auth
/api/* (lainnya):      ⚠️ TIDAK ada auth
```

---

## 20. Services Layer

### `FifoStockService`
**File:** `app/Services/FifoStockService.php`

Satu-satunya business logic service yang complex. Dipanggil oleh `SaleController@store` saat transaksi berhasil.

```php
// Interface
$service->deductStock(Product $product, float $quantity, SaleItem $saleItem): void
```

Algoritma internal:
1. Resolve tipe produk (Bundle / Service BOM / Standar)
2. Fetch batches `ORDER BY received_at ASC` dengan `lockForUpdate()`
3. Validasi stok cukup, lempar `RuntimeException` jika tidak
4. Kurangi `quantity_remaining` per batch secara berurutan (FIFO)
5. Insert record `sale_item_batches` untuk setiap batch yang terkena deduction

### `BackupSchedulerService`
**File:** `app/Services/BackupSchedulerService.php`

Mengelola scheduling dan eksekusi backup database otomatis. Dipanggil oleh `BackupController`.

---

## 21. Dependensi Antar Modul

```mermaid
graph TD
    M10[M10: RBAC & Security]
    M1[M1: Multi-Entitas & FIFO]
    M2A[M2-A: Referensi]
    M2B[M2-B: Produk]
    M2C[M2-C: Bundling & BOM]
    M3[M3: Price Engine]
    M4[M4: Customer]
    M6[M6: Gudang & Stok]
    M7A[M7-A: Absensi]
    M7B[M7-B: Payroll & Komisi]
    M5[M5: POS]
    M8[M8: OPEX]
    M9[M9: Laporan]
    COA[COA: Akuntansi]

    M10 --> M2A
    M10 --> M1
    M1 --> M6
    M2A --> M2B
    M2B --> M2C
    M2B --> M3
    M3 --> M4
    M4 --> M5
    M2C --> M5
    M7A --> M5
    M1 --> M5
    M6 --> M5
    M5 --> M7B
    M5 --> M9
    M1 --> M8
    M8 --> M9
    M7B --> M9
    M6 --> M9
    M9 --> COA

    style M10 fill:#dc2626,color:#fff
    style M1 fill:#dc2626,color:#fff
    style M5 fill:#0284c7,color:#fff
    style M9 fill:#6b7280,color:#fff
    style COA fill:#6b7280,color:#fff
```

### Urutan Pengembangan (Build Order)
```
Fase 1: M10 (Auth/RBAC) + M1 (Entitas)
Fase 2: M2-A/B/C (Master Data) + M3 (Price Engine)
Fase 3: M4 (Customer) + M6 (Gudang) + M7-A (Absensi)
Fase 4: M5 (POS) ← modul utama penghasil revenue
Fase 5: M7-B (Payroll) + M8 (OPEX) + M6 Stock Opname
Fase 6: M9 (Laporan) + COA (Akuntansi) + M10-6 (Alert)
```

---

## Appendix — Catatan Teknis Penting

### ⚠️ Keamanan API
Endpoint `/api/*` (bukan `/api/warehouse/*` dan `/api/notifications/low-stock`) **belum memiliki auth middleware**. Data sensitif seperti HPP, harga modal, dan laporan keuangan bisa diakses tanpa login jika URL diketahui. Ini diketahui sebagai technical debt.

### ⚠️ PHP 8.5 Quirk
Tidak bisa menggunakan operator `??` di dalam string interpolation dengan `->`:
```php
// ❌ Error di PHP 8.5
echo "{$obj->field ?? 'default'}";

// ✅ Benar
$val = $obj->field ?? 'default';
echo "{$val}";
```

### ✅ Timezone
Semua timestamp menggunakan `Asia/Jakarta` (diset di `AppServiceProvider::boot()`).

### ✅ HTTPS
`AppServiceProvider` memaksa HTTPS di non-local environment atau saat akses lewat ngrok (`URL::forceScheme('https')`).

### ✅ goods_receivings — Tidak ada kolom total_amount
Total pembelian dihitung dari `goods_receiving_items.quantity * purchase_price`, bukan dari kolom tersimpan di `goods_receivings`.
