# 🔧 BengkelPro v2.0 — Project Analysis

## Overview

**BengkelPro** is a **motorcycle workshop management system** (Sistem Manajemen Bengkel Motor) built as a **Laravel 13 front-end prototype**. It provides multi-role dashboards for managing workshop operations including POS transactions, inventory, employee payroll, expenses (OPEX), and reporting.

> [!IMPORTANT]
> This is currently a **UI prototype / front-end demo** — all business data (users, products, sales, attendance, etc.) is stored in **`localStorage`** with no server-side persistence or API endpoints. Laravel is used solely as a view renderer and route handler.

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| **Backend Framework** | Laravel 13.8 (PHP 8.5) |
| **Database** | SQLite (exists but mostly unused — only default Laravel tables) |
| **Frontend CSS** | TailwindCSS v4 via Vite |
| **Frontend JS** | Vanilla JavaScript (no framework) |
| **Build Tool** | Vite 8 + `laravel-vite-plugin` |
| **Fonts** | Plus Jakarta Sans + Inter (Google Fonts) |
| **Data Storage** | Browser `localStorage` (client-side only) |
| **Design System** | Glassmorphism, emerald/indigo color palette, rounded cards |

---

## Architecture Diagram

```mermaid
graph TB
    subgraph "Browser (Client)"
        LS["localStorage<br/>(All Business Data)"]
        JS["Vanilla JS Engine<br/>(CRUD, Cart, POS)"]
        UI["Blade Views<br/>(TailwindCSS UI)"]
    end

    subgraph "Laravel Server"
        Routes["web.php Routes<br/>(Closure-based)"]
        Views["Blade Templates<br/>(16 views + 8 partials)"]
        Vite["Vite Dev Server<br/>(TailwindCSS + JS)"]
    end

    User -->|HTTP Request| Routes
    Routes -->|Renders| Views
    Views -->|Hydrates| UI
    UI -->|Read/Write| LS
    JS -->|Manipulates| LS
    JS -->|Updates| UI
```

---

## User Roles & Access Flow

The app supports **4 roles**, each with a separate dashboard and permissions:

```mermaid
flowchart LR
    A["/ (Home)"] --> B["Pilih Peran<br/>(Role Selection)"]
    B --> C["Masuk<br/>(Login Page)"]
    C -->|Admin| D["Dasbor Admin"]
    C -->|Kasir| E["Dasbor Kasir"]
    C -->|Gudang| F["Dasbor Gudang"]
    C -->|Montir| G["(Not yet built)"]
```

| Role | Dashboard | Access |
|------|-----------|--------|
| **Admin / Super Admin** | `/dasbor` | Full access: Reports, OPEX, Payroll, Master Data, Customers, Settings, POS |
| **Kasir / Frontdesk** | `/dasbor-kasir` | POS transactions, Attendance, Expense submissions |
| **Staf Gudang** | `/dasbor-gudang` | Goods receiving, Rack management, Stock opname |
| **Montir** | *(Login page exists but no dashboard built)* | Service queue viewer (planned) |

### Default Login Credentials

| Username | Password | Role |
|----------|----------|------|
| `admin_bengkel` | `password123` | Admin |
| `kasir_bengkel` | `password123` | Kasir |
| `gudang_bengkel` | `password123` | Gudang |

### Authentication Method
- **Client-side only** — login validation happens in JavaScript against `localStorage` data
- Role guard in [head.blade.php](file:///d:/Clone/laravelbengkel/resources/views/partials/head.blade.php) checks `localStorage.bengkel_role` on page load
- No server-side auth, sessions, or middleware

---

## Module Breakdown

### 1. 🏠 Role Selection & Login
| File | Purpose |
|------|---------|
| [pilih-peran.blade.php](file:///d:/Clone/laravelbengkel/resources/views/pilih-peran.blade.php) | Role selection screen with 4 role cards |
| [masuk.blade.php](file:///d:/Clone/laravelbengkel/resources/views/masuk.blade.php) | Login form, validates credentials via JS/localStorage |

### 2. 📊 Admin Dashboard & Management
| File | Purpose |
|------|---------|
| [dasbor.blade.php](file:///d:/Clone/laravelbengkel/resources/views/dasbor.blade.php) | Admin overview: revenue, OPEX, salary stats, financial chart, approval feed |
| [admin/pegawai.blade.php](file:///d:/Clone/laravelbengkel/resources/views/admin/pegawai.blade.php) | Employee management & payroll (34KB) |
| [admin/pengeluaran.blade.php](file:///d:/Clone/laravelbengkel/resources/views/admin/pengeluaran.blade.php) | OPEX expense management with approval workflow (22KB) |
| [admin/master-data.blade.php](file:///d:/Clone/laravelbengkel/resources/views/admin/master-data.blade.php) | Master product/spare parts CRUD with 4-tier pricing (37KB) |
| [admin/pelanggan.blade.php](file:///d:/Clone/laravelbengkel/resources/views/admin/pelanggan.blade.php) | Customer management (14KB) |
| [admin/laporan.blade.php](file:///d:/Clone/laravelbengkel/resources/views/admin/laporan.blade.php) | Financial reports & P/L statements (37KB) |
| [admin/pengaturan.blade.php](file:///d:/Clone/laravelbengkel/resources/views/admin/pengaturan.blade.php) | System settings (20KB) |

### 3. 💰 Kasir (Cashier) Module
| File | Purpose |
|------|---------|
| [dasbor-kasir.blade.php](file:///d:/Clone/laravelbengkel/resources/views/dasbor-kasir.blade.php) | Cashier dashboard overview |
| [transaksi-pos.blade.php](file:///d:/Clone/laravelbengkel/resources/views/transaksi-pos.blade.php) | **Full POS system** (72KB) — the largest and most complex view |
| [kasir/absensi.blade.php](file:///d:/Clone/laravelbengkel/resources/views/kasir/absensi.blade.php) | Employee attendance management (30KB) |
| [kasir/pengeluaran.blade.php](file:///d:/Clone/laravelbengkel/resources/views/kasir/pengeluaran.blade.php) | Cashier expense submission (27KB) |

### 4. 📦 Gudang (Warehouse) Module
| File | Purpose |
|------|---------|
| [dasbor-gudang.blade.php](file:///d:/Clone/laravelbengkel/resources/views/dasbor-gudang.blade.php) | Warehouse dashboard |
| [gudang/penerimaan.blade.php](file:///d:/Clone/laravelbengkel/resources/views/gudang/penerimaan.blade.php) | Goods receiving / purchase order intake (26KB) |
| [gudang/rak.blade.php](file:///d:/Clone/laravelbengkel/resources/views/gudang/rak.blade.php) | Rack/shelf location management (12KB) |
| [gudang/stock-opname.blade.php](file:///d:/Clone/laravelbengkel/resources/views/gudang/stock-opname.blade.php) | Stock opname / inventory audit (14KB) |

---

## POS System (Point of Sale) — Key Feature

The POS at [transaksi-pos.blade.php](file:///d:/Clone/laravelbengkel/resources/views/transaksi-pos.blade.php) is the core module (~72KB, 1200+ lines):

### Features:
- **Customer selection** with 4-tier pricing (Eceran → Grosir → Agen → Dealer)
- **Mechanic assignment** from attendance roster
- **Product catalog** with search, category filtering, stock tracking
- **Shopping cart** with per-item quantity, discount, and real-time totals
- **11% tax** calculation
- **Payment methods**: Tunai (Cash) & QRIS
- **Receipt modal** — thermal receipt simulation with cash/change calculation
- **Void transactions** with PIN authorization (default PIN: `1234`)
- **Audit logging** to localStorage

### Pricing Tiers:
| Tier | Type | Example |
|------|------|---------|
| Tier 1 | Eceran (Retail) | Rp 165,000 |
| Tier 2 | Grosir (Wholesale) | Rp 155,000 |
| Tier 3 | Agen (Agent) | Rp 145,000 |
| Tier 4 | Dealer | Rp 135,000 |

---

## Data Flow & Storage

All business data lives in **browser `localStorage`** under these keys:

| Key | Contents |
|-----|----------|
| `bengkel_users` | User accounts (username, password, role) |
| `bengkel_current_user` | Currently logged-in user object |
| `bengkel_role` | Active role string (`admin`, `kasir`, `gudang`) |
| `bengkel_products` | Product/spare parts catalog |
| `bengkel_customers` | Customer database |
| `bengkel_sales` | Sales transaction history |
| `bengkel_attendance` | Employee attendance records |
| `bengkel_opex` | Operational expenses (with approval status) |
| `bengkel_audit_logs` | Audit trail of user actions |

> [!WARNING]
> Since everything is in `localStorage`:
> - **Data is not shared** between browsers/devices
> - **Clearing browser data = losing all data**
> - **No concurrent multi-user support** — this is a single-user prototype
> - **No security** — credentials stored in plaintext in localStorage

---

## Route Structure

All routes in [web.php](file:///d:/Clone/laravelbengkel/routes/web.php) are **closure-based** (no controllers):

```
/                     → pilih-peran (Role Selection)
/pilih-peran          → pilih-peran
/masuk                → masuk (Login)
/dasbor               → dasbor (Admin Dashboard)
/dasbor-kasir         → dasbor-kasir
/dasbor-gudang        → dasbor-gudang
/transaksi-pos        → transaksi-pos (POS)
/gudang/penerimaan    → gudang.penerimaan
/gudang/rak           → gudang.rak
/gudang/stock-opname  → gudang.stock-opname
/kasir/absensi        → kasir.absensi
/kasir/pengeluaran    → kasir.pengeluaran
/admin/pegawai        → admin.pegawai
/admin/pengeluaran    → admin.pengeluaran
/admin/master-data    → admin.master-data
/admin/pelanggan      → admin.pelanggan
/admin/laporan        → admin.laporan
/admin/pengaturan     → admin.pengaturan
```

---

## File Structure Summary

```
laravelbengkel/
├── app/
│   ├── Http/Controllers/     # Empty — no controllers used
│   ├── Models/User.php       # Default Laravel User model (unused)
│   └── Providers/
├── database/
│   ├── database.sqlite       # Exists but barely used
│   └── migrations/           # Only default Laravel migrations
├── resources/views/
│   ├── pilih-peran.blade.php     # Role selection
│   ├── masuk.blade.php           # Login
│   ├── dasbor.blade.php          # Admin dashboard
│   ├── dasbor-kasir.blade.php    # Cashier dashboard
│   ├── dasbor-gudang.blade.php   # Warehouse dashboard
│   ├── transaksi-pos.blade.php   # POS system (72KB!)
│   ├── admin/                    # 6 admin sub-pages
│   ├── kasir/                    # 2 cashier sub-pages
│   ├── gudang/                   # 3 warehouse sub-pages
│   └── partials/                 # 8 shared partials
│       ├── head.blade.php            # <head> + role guard
│       ├── sidebar-admin.blade.php   # Admin sidebar nav
│       ├── sidebar-kasir.blade.php   # Cashier sidebar nav
│       ├── sidebar-gudang.blade.php  # Warehouse sidebar nav
│       ├── header-*.blade.php        # Top bar per role
│       └── footer-scripts.blade.php  # Shared scripts
├── routes/web.php            # All routes (closure-based)
├── .env                      # SQLite DB, local config
└── vite.config.js            # Vite + TailwindCSS v4
```

---

## Key Observations

1. **Pure Frontend Prototype** — Laravel serves as a template engine; all logic is client-side JavaScript
2. **No Controllers or Models** — Routes return views directly with closures
3. **No Database Usage** — SQLite file exists but the app doesn't read/write to it for business data
4. **Large Blade Files** — Some views (POS: 72KB, Master Data: 37KB) contain hundreds of lines of inline JS, making them hard to maintain
5. **Beautiful UI** — Premium glassmorphism design with TailwindCSS, smooth transitions, and professional layout
6. **Indonesian Language** — All UI text is in Bahasa Indonesia
7. **Multi-Entity Design** — Built around 3 personas: Andi (mechanic), Budi (admin), Ceci (operator), matching an "Andi-Budi-Ceci" workflow pattern
