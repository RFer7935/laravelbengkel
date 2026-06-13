# BengkelPro v2.0

Integrated ERP & POS for motorcycle repair shops with multi-entity support, FIFO inventory, and multi-role dashboards.

## Tech Stack

| Layer | Technology |
|-------|------------|
| **Backend** | Laravel 13 (PHP 8.5) |
| **Database** | MySQL 8.4 |
| **Frontend** | TailwindCSS v4 + Vanilla JavaScript |
| **Build Tool** | Vite 8 |
| **Container** | Docker via Laravel Sail |
| **Fonts** | Plus Jakarta Sans + Inter |

## Modules (76 Features)

| # | Module | Features |
|---|--------|----------|
| M1 | Multi-Entitas & FIFO | 4 |
| M2 | Master Data (Referensi + Produk + BOM) | 19 |
| M3 | Dynamic Price Engine (4-tier) | 3 |
| M4 | Manajemen Customer | 3 |
| M5 | Point of Sales (POS) | 14 |
| M6 | Penerimaan & Manajemen Stok | 6 |
| M7 | Human Resource (Absensi & Payroll) | 8 |
| M8 | OPEX Management | 4 |
| M9 | Pelaporan & Analitik | 8 |
| M10 | Keamanan & RBAC | 7 |

## User Roles

| Role | Access |
|------|--------|
| **Super Admin** | Full access: Reports, OPEX, Payroll, Master Data, Customers, Settings, POS |
| **Kasir / Frontdesk** | POS transactions, Attendance, Expense submissions |
| **Staf Gudang** | Goods receiving, Rack management, Stock opname |

## Quick Start

> **Prerequisites:** [Docker Desktop](https://www.docker.com/products/docker-desktop/) installed and running.

```bash
# Clone the repository
git clone <repository-url>
cd laravelbengkel

# Copy environment file
cp .env.example .env

# Start containers
./vendor/bin/sail up -d

# Generate app key
./vendor/bin/sail artisan key:generate

# Run database migrations
./vendor/bin/sail artisan migrate

# Install & build frontend
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

App will be available at **http://localhost**

> For detailed setup instructions: [Linux](SETUP-LINUX.md) (Ubuntu, Debian, Fedora, openSUSE, Arch) | [Windows](SETUP-WINDOWS.md)

## Project Structure

```
laravelbengkel/
├── app/                    # Laravel application
├── database/               # Migrations & seeders
├── resources/views/        # Blade templates
│   ├── admin/              # Admin sub-pages (6 views)
│   ├── kasir/              # Cashier sub-pages (2 views)
│   ├── gudang/             # Warehouse sub-pages (3 views)
│   └── partials/           # Shared components (8 partials)
├── routes/web.php          # All routes
├── compose.yaml            # Docker Compose (Sail + MySQL)
├── vite.config.js          # Vite + TailwindCSS v4
└── SETUP.md                # Detailed setup guide
```

## Documentation

| Document | Description |
|----------|-------------|
| [Quick Overview Setup](SETUP.md) | Setup overview & quick reference |
| [Setup Linux](SETUP-LINUX.md) | Full setup guide for Linux (Ubuntu, Debian, Fedora, openSUSE, Arch) |
| [Setup Windows](SETUP-WINDOWS.md) | Full setup guide for Windows (WSL 2) |
| [Project Technical Analysis](docs/project_analysis.md) | Technical analysis of codebase and initial state |
| [Architecture & Design Details](docs/architecture_analysis.md) | MySQL schema decisions, FIFO deduction algorithm details |
| [Feature Reference Guide](docs/feature_reference.md) | Comprehensive 76-feature functional specification |

## License

Private project — all rights reserved.
