# Audit Report — BengkelPro v2.0

**Date:** 2026-07-09  
**Scope:** Correctness bugs + over-engineering + view completeness  
**Dimensions:** API controllers, models, views, routes, middleware, services, config, dependencies

---

## Summary

- **22 correctness bugs** (3 critical data-loss, 6 crash-on-use, 13 data-integrity/performance)
- **34 over-engineering cuts** (~850 lines removable + 2 deps)
- **8 view bugs** (broken JS, dead buttons, hardcoded data)

---

## Module-by-Module Findings

### M1: POS / Sales

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | **HIGH** | `Auth::id() ?? 1` fallback in `store()` and `void()` — silently attributes sales to user 1 when unauthenticated. Masks the auth gap. [SaleController:177,226] |
| shrink | LOW | `index()` eager-loads `items.itemBatches` but never uses them in the mapping [SaleController:29] |

### M2-M3: Master Data

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | **CRITICAL** | 7 controllers missing `show()` method but `apiResource()` registers it — `GET /api/{resource}/{id}` throws 500. Affected: CategoryController, BrandController, MotorcycleTypeController, RackLocationController, SupplierController, UnitController, BundleController |
| bug | **HIGH** | ProductController `store()`/`update()` have no `DB::transaction()` — partial writes leave orphaned products if barcode/alias sync fails [ProductController:96,169] |
| bug | LOW | MotorcycleTypeController: no uniqueness validation on `name` |
| bug | LOW | BundleController::store() hardcodes `base_unit_id = 1` — FK violation if unit 1 deleted [BundleController:42] |
| delete | MEDIUM | 7 unused model relationships in Product, MotorcycleType, RackLocation (~35 lines) |
| delete | MEDIUM | 4 never-called methods: `Unit::convertTo()` (25 lines), `Product::getHppForRole()`, `Setting::allSettings()`, `Product::substitutes()` |
| delete | LOW | Product mutator `setHppAttribute()` bypassed — controller writes `hpp_encrypted` directly |

### M4: Customers

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | MEDIUM | `history()` catches broad `\RuntimeException` and returns empty — hides genuine bugs [CustomerController:96] |

### M5: Montir

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | **HIGH** | All 3 montir views (`stok`, `riwayat`, `antrean`) are **static mockups** with zero API calls. `$moduleName`/`$eta` variables passed from routes are unused — module names hardcoded inline. Dead "Ambil"/"Selesai" buttons. |
| bug | MEDIUM | Dashboard montir: entirely hardcoded stats + table — no database integration |
| delete | LOW | Stale `'eta' => 'Juli 2026'` strings in route closures [routes/web.php:39,43,47] |

### M6: Warehouse

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | **HIGH** | `getRackHistory`: `Product::find()` inside `map()` — N+1 query [WarehouseController:214-216] |
| bug | **HIGH** | `getDashboardStats`: low-stock filters loads ALL products into memory via `->get()->filter()` instead of DB-level filter [WarehouseController:367-369] |
| bug | MEDIUM | `warehouse/receiving.blade.php`: unit conversion calc is a no-op — both ternary branches return same `qty` [receiving.blade.php:310] |
| bug | LOW | `warehouse/rack.blade.php`: `alasan_pindah` textarea value never read or sent — dead UI field [rack.blade.php:247-250] |
| delete | MEDIUM | `GoodsReceiving::receivedBy()`, `GoodsReceiving::stockBatches()`, `StockBatch::supplier()`, `StockBatch::receiving()`, `StockBatch::unit()` — 5 never-accessed relationships |

### M7: HRIS

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | **CRITICAL** | `auth()->id()` called without auth middleware — **9 methods crash**: AttendanceController::store/storeBulk, PayrollController::store, KasbonController::store/approve/reject, DebtController::store, ExpenseController::store/approve |
| bug | **CRITICAL** | PayrollController: kasbon deduction sums **all approved kasbons across all time** — same kasbon deducted every month [PayrollController:59-61,119-121] |
| bug | **CRITICAL** | PayrollController: `store()` marks **ALL approved kasbons as 'paid'**, not just this month's [PayrollController:168-170] |
| bug | **HIGH** | PayrollController: no `DB::transaction()` around `store()` |
| bug | **HIGH** | PayrollController: N+1 in `preview()` and `store()` — per-debt installment queries in foreach loop |
| bug | MEDIUM | PayrollController: duplicate calculation logic between `preview()` and `store()` — 90 lines of near-identical code |
| bug | MEDIUM | `Employee::$appends = ['total_kasbon', 'total_debt']` causes 2 extra queries **per row** — 50 employees = 100 extra queries |
| bug | MEDIUM | KasbonController: `apiResource('kasbons')` registers PUT/PATCH but no `update()` method — hits 500 |
| bug | MEDIUM | DebtController: no `DB::transaction()` in `store()` |
| bug | MEDIUM | DebtController: `update` with status='paid' marks ALL installments paid [DebtController:77-80] |
| bug | MEDIUM | DebtController: `destroy()` orphans installments — no cascade delete [DebtController:87-92] |
| bug | LOW | AttendanceController: `store()` always returns 201 even for updateOrCreate matches [AttendanceController:40-58] |
| delete | MEDIUM | 9 never-accessed inverse relationships |
| delete | LOW | `User::isGudang()`, `User::scopeOnline()` — never called |

### M8: OPEX (Expenses)

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | MEDIUM | `update()` allows editing already-approved/rejected expenses — no status guard [ExpenseController:75-91] |
| bug | MEDIUM | `stats()` hardcodes entity names `['Andi','Budi','Ceci']` — breaks if entities renamed [ExpenseController:135-145] |
| bug | MEDIUM | `stats()` loads ALL approved expenses into memory — unbounded growth [ExpenseController:132] |
| bug | LOW | `reject()` doesn't record who rejected or when [ExpenseController:117-125] |

### M9: Reports

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | LOW | `voidTransactions` uses `orWhereNotNull('void_reason')` — picks up non-voided sales [ReportController:179-182] |
| shrink | MEDIUM | `stockActual` and `ExportController::addInventorySheet` duplicate stock-by-entity logic |

### M10: Security

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | **CRITICAL** | Entire `/api/*` route group has **no auth middleware** — 30+ API endpoints unprotected [routes/web.php:198-244] |
| delete | HIGH | `TrackAudit` middleware registered but never applied — `Auditable` trait already handles audit |
| delete | HIGH | `HideHpp` middleware registered but never applied to any route |
| delete | LOW | Dead middleware aliases `audit` and `hide.hpp` in `bootstrap/app.php:17-18` |

### M11: Backup/Export/Settings

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | MEDIUM | `CatalogController::getFilteredProducts()`: N+1 on `StockBatch` sum per product [CatalogController:173-191] |
| bug | LOW | `CatalogController::generateExcel()` temp files never cleaned up |
| shrink | HIGH | `AutoExportCommand` duplicates 6 sheet methods from `ExportController` (~320 lines) |
| delete | LOW | `BackupDatabaseCommand`: `--compress` option defined but never evaluated |
| delete | LOW | `BackupDatabaseCommand::storeLastBackupTimestamp()` writes `.last_backup` file — scheduler reads from DB |

---

## View Bugs

| Tag | Severity | Finding |
|-----|----------|---------|
| bug | **HIGH** | `admin/settings.blade.php`: `deleteUserAccount()` and `deactivateEntity()` have **mismatched `{}` braces** — syntax error [settings.blade.php:418,578] |
| bug | **HIGH** | All sidebar partials: `auth()->user()->role->label` crashes if role is null — missing `?->` [sidebar-*.blade.php] |
| bug | **HIGH** | `admin/settings.blade.php`: missing `montir` role in user role selector [settings.blade.php:169] |
| bug | **HIGH** | `dashboard-cashier.blade.php`: 3 "Aksi Cepat" buttons non-functional — `<button>` with no onclick |
| bug | MEDIUM | `dashboard-cashier.blade.php`: all data from `localStorage` only — zero API calls |
| bug | MEDIUM | `admin/report.blade.php`: hardcoded entity name matching by substring — breaks if entities renamed [report.blade.php:306-310] |
| bug | MEDIUM | `dashboard-admin.blade.php`: activity feed entries are fake placeholder data |
| bug | LOW | `warehouse/rack.blade.php`: `alasan_pindah` textarea never read — dead UI field |
| bug | LOW | `warehouse/receiving.blade.php`: unit conversion calc is a no-op |

---

## Dead Code Inventory

### Dead files (delete entire file)
| File | Reason |
|------|--------|
| `database/seeders/AuditLogSeeder.php` | Empty `run()`, never called |
| `tests/Unit/ExampleTest.php` | `assertTrue(true)` placeholder |
| `tests/Feature/ExampleTest.php` | `get('/')->assertStatus(200)` placeholder |
| `app/Http/Requests/ProfileUpdateRequest.php` | Never imported |
| `app/Http/Controllers/Auth/ConfirmablePasswordController.php` | No routes, no view |
| `app/Http/Controllers/Auth/PasswordController.php` | No routes |
| `app/View/Components/GuestLayout.php` | Zero `<x-guest-layout>` usages |
| `app/View/Components/AppLayout.php` | Only used by dead `dashboard.blade.php` |
| `app/Http/Middleware/TrackAudit.php` | Registered, never applied. Auditable trait handles audit |
| `app/Http/Middleware/HideHpp.php` | Registered, never applied to any route |
| `resources/views/dashboard.blade.php` | No route renders it |
| `resources/views/layouts/app.blade.php` | Only used by dead dashboard |
| `resources/views/layouts/guest.blade.php` | Only used by dead GuestLayout |
| `resources/views/layouts/navigation.blade.php` | Only used by dead app layout, references non-existent `profile.edit` route |
| `resources/views/auth/login.blade.php` | Dead redirect stub |
| `resources/js/app.js` | Empty file, still in Vite build |
| `postcss.config.js.bak` | Tailwind v3→v4 migration artifact |
| `tailwind.config.js` | Tailwind v4 ignores it |
| 8 unused Breeze components | `auth-session-status`, `danger-button`, `input-error`, `input-label`, `modal`, `primary-button`, `secondary-button`, `text-input` |

### Dead code within active files
| File | What | Lines |
|------|------|-------|
| `routes/web.php` | Duplicate `admin.master-data` route block | 119-121 |
| `routes/web.php` | Stale `'eta' => 'Juli 2026'` in montir routes | 39,43,47 |
| `routes/console.php` | `inspire` command + `Inspiring` import | 7-9 |
| `bootstrap/app.php` | Dead middleware aliases `audit`, `hide.hpp` | 17-18 |
| `config/auth.php` | Commented-out provider config | 70-73 |
| `app/Models/Unit.php` | `convertTo()` method — never called | 33-57 (~25 lines) |
| `app/Models/Product.php` | `getHppForRole()`, `substitutes()` | ~15 lines |
| `app/Models/Setting.php` | `allSettings()` | 32-37 |
| `app/Models/User.php` | `isGudang()`, `scopeOnline()` | ~10 lines |
| `app/Models/Employee.php` | `attendances()`, `payrolls()` relationships | ~6 lines |
| `app/Models/Attendance.php` | `recorder()` | ~4 lines |
| `app/Models/Commission.php` | `sale()` | ~4 lines |
| `app/Models/Payroll.php` | `payer()`, `debtInstallments()` | ~8 lines |
| `app/Models/Kasbon.php` | `requester()`, `approver()` | ~8 lines |
| `app/Models/Debt.php` | `creator()` | ~4 lines |
| `app/Models/DebtInstallment.php` | `payroll()` | ~4 lines |
| `app/Models/GoodsReceiving.php` | `receivedBy()`, `stockBatches()` | ~8 lines |
| `app/Models/StockBatch.php` | `supplier()`, `receiving()`, `unit()` | ~9 lines |
| `app/Models/Unit.php` | `conversionsFrom()`, `conversionsTo()` | ~6 lines |
| `app/Models/UnitConversion.php` | `fromUnit()`, `toUnit()` | ~8 lines |
| `app/Models/MotorcycleType.php` | `products()` | ~4 lines |
| `app/Models/RackLocation.php` | `products()` | ~4 lines |
| `app/Models/Role.php` | `users()` | ~4 lines |
| `database/factories/UserFactory.php` | `unverified()` state | 40-45 |
| `app/Console/Commands/BackupDatabaseCommand.php` | `--compress` option (defined, never evaluated) | 13 |
| `app/Console/Commands/BackupDatabaseCommand.php` | `storeLastBackupTimestamp()` writes unused file | 118 |
| `app/Http/Controllers/Api/BackupController.php` | Unused `Request` import | 7 |
| `app/Http/Requests/Auth/LoginRequest.php` | Unused `ValidationRule` import | 6 |
| `database/seeders/RoleSeeder.php` | Unused `WithoutModelEvents` import | 5 |

### Unused dependencies
| Package | Reason |
|---------|--------|
| `autoprefixer` (package.json) | Tailwind v4 has built-in autoprefixer |
| `laravel/pao` (composer.json) | Obscure, zero project references — verify before removing |

---

## Shrink Opportunities

| What | Savings | Description |
|------|---------|-------------|
| `AutoExportCommand` + `ExportController` duplication | ~320 lines | 6 sheet methods + header style duplicated. Extract to `ExportSheetService` |
| `PayrollController::preview()` + `store()` duplication | ~90 lines | Calculation logic near-identical. Extract to private `calculateComponents()` |

---

## Estimated Impact

| Category | Count |
|----------|-------|
| Critical crash/data-loss bugs | 3 |
| High-severity bugs | 6 |
| Medium-severity bugs | 13 |
| Low-severity bugs | 8 |
| Dead files removable | 28 |
| Dead code lines in active files | ~220 |
| Total lines removable | ~850 |
| Dependencies removable | 2 |
