# 🔧 BengkelPro v2.0 — Complete Feature Reference

> Consolidated from [feature-mapping-bengkel-v2.pdf](file:///media/neverphile/Local%20Disk/Clone/laravelbengkel/feature-mapping-bengkel-v2.pdf) and [POS Bengkel.pdf](file:///media/neverphile/Local%20Disk/Clone/laravelbengkel/POS%20Bengkel.pdf)

**Total: 76 features across 10 modules**

---

## Module Summary

| # | Module | Features | Description |
|---|--------|----------|-------------|
| M1 | Multi-Entitas & FIFO | 4 | 3 business entities with FIFO stock deduction |
| M2 | Master Data (Referensi + Produk + BOM) | 19 | Products, categories, suppliers, bundling |
| M3 | Dynamic Price Engine | 3 | 4-tier pricing, anti-fraud, auto-refresh |
| M4 | Manajemen Customer | 3 | Customer CRUD, tier assignment, history |
| M5 | Point of Sales | 14 | Full POS with search, discounts, thermal print |
| M6 | Penerimaan & Manajemen Stok | 6 | Goods receiving, rack mgmt, stock opname |
| M7 | Human Resource | 8 | Attendance, payroll, commission, debt ledger |
| M8 | OPEX Management | 4 | Operational expenses with receipt uploads |
| M9 | Pelaporan & Analitik | 8 | P/L reports, mechanic leaderboard, audit |
| M10 | Keamanan & RBAC | 7 | User management, 3 roles, audit log |

---

## M1 · Multi-Entity Architecture & FIFO

| Code | Feature | Notes |
|------|---------|-------|
| M1-1 | Master Entity Owner | CRUD 3 entities: Andi, Budi, Ceci |
| M1-2 | Batch Penerimaan Barang | Each goods receipt = 1 batch, FK to entity owner |
| M1-3 | Algoritma FIFO absolut (DB level) | Deduct stock from oldest batch, auto cross-entity |
| M1-4 | Agregasi stok di UI kasir | Cashier sees total stock only, not per entity |

---

## M2 · Master Data Management

### M2-A · Reference/Lookup Tables

| Code | Feature | Notes |
|------|---------|-------|
| M2-A1 | Master Kategori / Jenis Barang | CRUD product categories |
| M2-A2 | Master Merk / Brand | CRUD product brands |
| M2-A3 | Master Tipe Motor | CRUD motorcycle types for compatibility tagging |
| M2-A4 | Master Lokasi Gudang / Rak | CRUD warehouse/rack storage locations |
| M2-A5 | Master Supplier | CRUD supplier data + contact info |
| M2-A6 | Master Satuan Barang | CRUD units (Pcs, Dus, Liter) + conversion table |

### M2-B · Products

| Code | Feature | Notes |
|------|---------|-------|
| M2-B1 | CRUD Master Produk | Name, brand, category, base unit, rack location |
| M2-B2 | Multi-barcode per produk | 1 product can have many barcodes (relation table) |
| M2-B3 | Auto-generate SKU/PLU internal | For items without physical barcode (bolts, nuts, etc.) |
| M2-B4 | Konversi unit otomatis | E.g.: 1 Dus = 100 Pcs, auto-convert to base unit |
| M2-B5 | Multi-supplier + purchase price history | Track HPP per supplier per time |
| M2-B6 | Metode HPP: WAC / FIFO aktual | Configurable HPP calculation method |
| M2-B7 | Tagging kompatibilitas motor | Tag items to multiple motorcycle types |
| M2-B8 | Tagging alias / search key | Admin registers alternative search keywords per item |
| M2-B9 | Flag alert stok minimum | Toggle is_flagged_for_alert + set threshold qty |
| M2-B10 | Info substitusi barang | Link between interchangeable products |

### M2-C · Bundling & BOM

| Code | Feature | Notes |
|------|---------|-------|
| M2-C1 | CRUD Paket Bundling (SKU Virtual) | 1 package SKU = component definition + qty |
| M2-C2 | Auto-potong stok komponen | DB trigger when package sold at POS |
| M2-C3 | BOM Jasa (fractional deduction) | Link service to consumables, decimal qty (e.g. 0.25 bottle) |

---

## M3 · Dynamic Price Engine

| Code | Feature | Notes |
|------|---------|-------|
| M3-1 | CRUD matriks harga 4-tier per produk | Tier 1 (Retail) → Tier 4 (Dealer) |
| M3-2 | Harga manual kasir = DISABLED | Anti-fraud, prices 100% system-controlled |
| M3-3 | Auto-refresh harga saat pilih customer | All cart items recalculate automatically |

### Pricing Tiers
1. **Tier 1** — Konsumen Biasa (Retail / HET)
2. **Tier 2** — Sesama Bengkel (Wholesale, standard margin)
3. **Tier 3** — Langganan Sesama Bengkel (Loyalty discount)
4. **Tier 4** — Bengkel Dealer Resmi (B2B / contract rate, thinnest margin)

---

## M4 · Customer Management

| Code | Feature | Notes |
|------|---------|-------|
| M4-1 | CRUD Data Pelanggan | Name, contact, address, business type |
| M4-2 | Assignment Tier Harga ke Customer | Map customer to one of 4 price tiers |
| M4-3 | Riwayat transaksi per customer | Purchase history per customer |

---

## M5 · Point of Sales (POS)

| Code | Feature | Notes |
|------|---------|-------|
| M5-1 | Full-Text Search lintas kolom | Search by name, brand, alias, motorcycle type |
| M5-2 | Result grid overlay full-viewport | 12 fixed columns: code, barcode, brand, category, name, rack, stock, HET, tier price, motorcycle, alias, notes |
| M5-3 | Optimasi keyboard shortcut | Mouse-free navigation, minimal clicks |
| M5-4 | Pilih customer di awal/tengah transaksi | Triggers auto-refresh of all cart prices |
| M5-5 | Custom print name per baris transaksi | Override name on receipt only, DB unchanged |
| M5-6 | Input diskon per item (Rp / %) | Per-item discount |
| M5-7 | Input diskon global per transaksi (Rp/%) | Transaction-level discount |
| M5-8 | Kalkulasi PPN | Tax value stored in transaction metadata |
| M5-9 | Field metadata transaksi lengkap | Cashier ID, Mechanic ID, plate number, motorcycle type |
| M5-10 | Filter montir real-time dari daftar hadir | Only show mechanics with "present" status today |
| M5-11 | Cetak struk thermal | Thermal printer format |
| M5-12 | Cetak ulang struk | Reprint previous transactions |
| M5-13 | Void / cancel transaksi | Log reason + cashier ID who voided |
| M5-14 | Riwayat transaksi harian (kasir) | Today's transaction list |

---

## M6 · Goods Receiving & Stock Management (Warehouse)

| Code | Feature | Notes |
|------|---------|-------|
| M6-1 | Form Bon Pembelian / Penerimaan Barang | Input incoming goods, auto-create batch + entity FK |
| M6-2 | Konversi unit otomatis saat input bon | Dus to Pcs per conversion table |
| M6-3 | Perpindahan antar rak | Update item location in DB |
| M6-4 | Stock Opname | Input physical qty, system calculates difference, DB adjustment |
| M6-5 | Riwayat penerimaan barang | Purchase receipt history per supplier |
| M6-6 | Rekap pembelian per supplier/periode | Stock purchase expenditure report |

---

## M7 · Human Resource (Mini HRIS)

| Code | Feature | Notes |
|------|---------|-------|
| M7-1 | CRUD Master Pegawai | Employee data: name, position, base salary |
| M7-2 | Modul absensi harian | Present/permit/sick input, integrated with POS filter |
| M7-3 | Riwayat absensi per pegawai | Monthly attendance history |
| M7-4 | Kalkulasi komisi montir | Accumulate service units per mechanic → % incentive |
| M7-5 | Generate payroll bulanan | Base salary + commission - debt deductions |
| M7-6 | Riwayat payroll per pegawai | Monthly pay slips |
| M7-7 | Ledger kasbon (pinjaman one-time) | Input + repayment tracking |
| M7-8 | Ledger hutang jangka panjang | Input + installment scheme + auto-deduct payroll |

---

## M8 · OPEX Management

| Code | Feature | Notes |
|------|---------|-------|
| M8-1 | Form input pengeluaran operasional | Categories: utilities, maintenance, internet, etc. |
| M8-2 | Upload foto struk / kwitansi | Store as file, PT standard audit trail |
| M8-3 | Alokasi beban per entitas | Charge to 1 entity or shared |
| M8-4 | Rekap OPEX per kategori / periode | Operational expenditure report |

---

## M9 · Reporting & Analytics

| Code | Feature | Notes |
|------|---------|-------|
| M9-1 | Laporan Laba/Rugi per entitas | Auto-segmentation based on FIFO batch |
| M9-2 | Pemisahan pendapatan produk vs jasa | Separate product & service lines in income statement |
| M9-3 | Laporan stok aktual (stock on hand) | Available qty per item, filterable per entity |
| M9-4 | Rekap penjualan per periode | Daily / weekly / monthly |
| M9-5 | Rekap pembelian per supplier/periode | From receiving module data |
| M9-6 | Rekap OPEX per periode | From OPEX module data |
| M9-7 | Leaderboard performa montir | Vehicles handled, service types, total revenue per individual |
| M9-8 | Laporan transaksi void | Audit trail of all voided transactions |

---

## M10 · Security & RBAC

| Code | Feature | Notes |
|------|---------|-------|
| M10-1 | Manajemen user & role | CRUD user accounts, assign roles |
| M10-2 | Role: Super Admin | Full access all modules + HPP + P/L per entity + kasbon |
| M10-3 | Role: Kasir / Frontdesk | POS, stock check, attendance, daily OPEX. HPP hidden/encrypted |
| M10-4 | Role: Staf Gudang | Goods receiving, rack transfer, stock opname |
| M10-5 | Enkripsi / hide HPP dari kasir | HPP not visible in cashier layer |
| M10-6 | Selective low-stock notification | Alert only for items with active flag |
| M10-7 | Audit log aktivitas user | Who, what, when — for PT audit purposes |

### Role Access Matrix

| Module / Access | Super Admin | Kasir | Staf Gudang |
|-----------------|:-----------:|:-----:|:-----------:|
| POS | ✅ | ✅ | ❌ |
| HPP & Harga Modal | ✅ | ❌ | ❌ |
| Laporan L/R per Entitas | ✅ | ❌ | ❌ |
| Persetujuan Kasbon | ✅ | ❌ | ❌ |
| Penerimaan Barang / Bon Beli | ✅ | ❌ | ✅ |
| Perpindahan Rak | ✅ | ❌ | ✅ |
| Stock Opname | ✅ | ❌ | ✅ |
| Input OPEX Harian | ✅ | ✅ | ❌ |
| Absensi | ✅ | ✅ | ❌ |
| Laporan & Analitik | ✅ | ❌ | ❌ |
| Manajemen User & Role | ✅ | ❌ | ❌ |

---

## Open Questions for Client

1. **Metode HPP** — WAC or actual FIFO? Significant effort difference in reporting query layer.
2. **Hutang jangka panjang** — Flat or effective interest? Need amortization scheme or installment table?
3. **Stock Opname** — Partial (per category/rack) or must be full opname at once?
4. **Void transaksi** — Does stock automatically return to original batch (FIFO reversal)?
5. **Hardware** — Thermal printer & barcode scanner specs already available?
6. **Multi-terminal** — How many concurrent cashier terminals?
