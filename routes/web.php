<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\EntityController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Inventory\ProductController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ServerHealthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ScheduleSettingController;

Route::redirect('/', '/choose-role')->name('dashboard');

Route::get('/choose-role', function () {
    return view('choose-role');
})->name('choose-role');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard-admin', function () {
        return view('dashboard-admin');
    })->name('dashboard.admin');

    Route::get('/dashboard-cashier', function () {
        return view('dashboard-cashier');
    })->name('dashboard.cashier');

    Route::get('/dashboard-montir', function () {
        return view('dashboard-montir');
    })->name('dashboard.montir');

    // Modul Montir
    Route::middleware('role:super_admin,montir')->group(function () {
        Route::get('/montir/antrean', function () {
            return view('montir.antrean', ['moduleName' => 'Antrean Servis', 'eta' => 'Juli 2026']);
        })->name('montir.antrean');

        Route::get('/montir/riwayat', function () {
            return view('montir.riwayat', ['moduleName' => 'Riwayat Pengerjaan', 'eta' => 'Juli 2026']);
        })->name('montir.riwayat');

        Route::get('/montir/stok', function () {
            return view('montir.stok', ['moduleName' => 'Cek Stok', 'eta' => 'Juli 2026']);
        })->name('montir.stok');
    });

    // Modul Staf Gudang
    Route::middleware('role:super_admin,gudang')->group(function () {
        Route::get('/dashboard-warehouse', function () {
            return view('dashboard-warehouse');
        })->name('dashboard.warehouse');

        Route::get('/warehouse/receiving', function () {
            return view('warehouse.receiving');
        })->name('warehouse.receiving');

        Route::get('/warehouse/rack', function () {
            return view('warehouse.rack');
        })->name('warehouse.rack');

        Route::get('/warehouse/stock-opname', function () {
            return view('warehouse.stock-opname');
        })->name('warehouse.stock-opname');

        Route::get('/warehouse/stock-report', function () {
            return view('warehouse.stock-report');
        })->name('warehouse.stock-report');

        // ═════ M6 Warehouse API ═════
        Route::prefix('api/warehouse')->group(function () {
            Route::get('/products',        [\App\Http\Controllers\WarehouseController::class, 'getProducts']);
            Route::get('/suppliers',       [\App\Http\Controllers\WarehouseController::class, 'getSuppliers']);
            Route::get('/entities',        [\App\Http\Controllers\WarehouseController::class, 'getEntities']);
            Route::get('/rack-locations',  [\App\Http\Controllers\WarehouseController::class, 'getRackLocations']);
            Route::get('/rack-history',    [\App\Http\Controllers\WarehouseController::class, 'getRackHistory']);
            Route::get('/receiving-history',[\App\Http\Controllers\WarehouseController::class, 'getReceivingHistory']);
            Route::get('/purchase-summary',[\App\Http\Controllers\WarehouseController::class, 'getPurchaseSummary']);
            Route::get('/stock-report',    [\App\Http\Controllers\WarehouseController::class, 'getStockReport']);
            Route::get('/dashboard-stats', [\App\Http\Controllers\WarehouseController::class, 'getDashboardStats']);
            Route::post('/receiving',      [\App\Http\Controllers\WarehouseController::class, 'storeReceiving']);
            Route::post('/rack-transfer',  [\App\Http\Controllers\WarehouseController::class, 'storeRackTransfer']);
            Route::post('/stock-opname',   [\App\Http\Controllers\WarehouseController::class, 'storeStockOpname']);
        });
    });

    // Modul Kasir - HR & OPEX
    Route::middleware('role:super_admin,kasir')->group(function () {
        Route::get('/pos-transaction', function () {
            return view('pos-transaction');
        })->name('pos.transaction');

        Route::get('/cashier/attendance', function () {
            return view('cashier.attendance');
        })->name('cashier.attendance');

        Route::get('/cashier/expense', function () {
            return view('cashier.expense');
        })->name('cashier.expense');
    });

    // Modul Admin - HR & OPEX
    Route::middleware('role:super_admin')->group(function () {
        Route::get('/admin/employee', function () {
            return view('admin.employee');
        })->name('admin.employee');

        Route::get('/admin/expense', function () {
            return view('admin.expense');
        })->name('admin.expense');

        // Modul Admin - Master Data & Pelanggan
        Route::get('/admin/master-data', function () {
            return view('admin.master-data');
        })->name('admin.master-data');
        // Modul Admin - Master Data & Pelanggan
        Route::get('/admin/master-data', function () {
            return view('admin.master-data');
        })->name('admin.master-data');

        Route::get('/admin/customer', function () {
            return view('admin.customer');
        })->name('admin.customer');

        Route::get('/admin/report', function () {
            return view('admin.report');
        })->name('admin.report');

        Route::get('/admin/settings', function () {
            return view('admin.settings');
        })->name('admin.settings');

        // M11: Backup & Export page
        Route::get('/admin/backup', function () {
            return view('admin.backup');
        })->name('admin.backup');

        // M11: Catalog page
        Route::get('/admin/catalog', function () {
            return view('admin.catalog');
        })->name('admin.catalog');

        Route::resource('/admin/users', UserController::class);
        Route::resource('/admin/entities', EntityController::class);
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });

    Route::middleware('role:super_admin,kasir')->group(function () {
        Route::resource('/products', ProductController::class)->only(['index', 'show']);
    });

    Route::middleware('role:super_admin,gudang')->group(function () {
        Route::post('/stock/move', [StockController::class, 'move'])->name('stock.move');
        Route::post('/stock/opname', [StockController::class, 'opname'])->name('stock.opname');
    });

    // API alerts (accessible to all authenticated roles)
    Route::get('/api/notifications/low-stock', [NotificationController::class, 'lowStock'])->name('notifications.low-stock');

    // ═══════════ M11: Server Health & Online Users ═══════════
    Route::get('/api/server/health', [ServerHealthController::class, 'health']);
    Route::get('/api/server/online-users', [ServerHealthController::class, 'onlineUsers']);
    Route::post('/api/server/heartbeat', [ServerHealthController::class, 'heartbeat']);

    // ═══════════ M11: Backup Management (admin only via middleware on page) ═══════════
    Route::get('/api/backups', [BackupController::class, 'index']);
    Route::post('/api/backups/create', [BackupController::class, 'create']);
    Route::get('/api/backups/status', [BackupController::class, 'status']);
    Route::get('/api/backups/{filename}/download', [BackupController::class, 'download']);
    Route::post('/api/backups/{filename}/restore', [BackupController::class, 'restore']);
    Route::delete('/api/backups/{filename}', [BackupController::class, 'destroy']);

    // ═══════════ M11: Export Management ═══════════
    Route::get('/api/export/all', [ExportController::class, 'exportAll']);
    Route::get('/api/export/products', [ExportController::class, 'exportProducts']);
    Route::get('/api/export/sales', [ExportController::class, 'exportSales']);
    Route::get('/api/export/customers', [ExportController::class, 'exportCustomers']);
    Route::get('/api/export/inventory', [ExportController::class, 'exportInventory']);
    Route::get('/api/export/expenses', [ExportController::class, 'exportExpenses']);
    Route::get('/api/export/payroll', [ExportController::class, 'exportPayroll']);
    Route::get('/api/exports', [ExportController::class, 'index']);
    Route::get('/api/exports/{filename}/download', [ExportController::class, 'download']);
        Route::delete('/api/exports/{filename}', [ExportController::class, 'destroy']);

        // ═══════════ M11: Schedule Settings ═══════════
        Route::get('/api/settings/schedule', [ScheduleSettingController::class, 'index']);
        Route::put('/api/settings/schedule', [ScheduleSettingController::class, 'update']);

    // ═══════════ M11: Catalog ═══════════
    Route::get('/api/catalog/preview', [CatalogController::class, 'preview']);
    Route::get('/api/catalog/pdf', [CatalogController::class, 'generatePdf']);
    Route::get('/api/catalog/excel', [CatalogController::class, 'generateExcel']);
});

// ===== M2-M3 API Routes: Master Data & Price Engine =====
// Note: No auth middleware — your partner adds that later (Phase 2 plan).
Route::prefix('api')->group(function () {
    Route::apiResource('categories', \App\Http\Controllers\Api\CategoryController::class);
    Route::apiResource('brands', \App\Http\Controllers\Api\BrandController::class);
    Route::apiResource('motorcycle-types', \App\Http\Controllers\Api\MotorcycleTypeController::class);
    Route::apiResource('rack-locations', \App\Http\Controllers\Api\RackLocationController::class);
    Route::apiResource('suppliers', \App\Http\Controllers\Api\SupplierController::class);
    Route::apiResource('units', \App\Http\Controllers\Api\UnitController::class);
    Route::get('products/search', [\App\Http\Controllers\Api\ProductController::class, 'search']);
    Route::apiResource('products', \App\Http\Controllers\Api\ProductController::class);
    Route::apiResource('bundles', \App\Http\Controllers\Api\BundleController::class);

    // ===== M4: Customer Management =====
    Route::apiResource('customers', \App\Http\Controllers\Api\CustomerController::class);
    Route::get('customers/{customer}/history', [\App\Http\Controllers\Api\CustomerController::class, 'history']);

    // ===== M1 & POS: Transaction & FIFO =====
    Route::get('sales', [\App\Http\Controllers\Api\SaleController::class, 'index']);
    Route::get('sales/{sale}', [\App\Http\Controllers\Api\SaleController::class, 'show']);
    Route::post('sales', [\App\Http\Controllers\Api\SaleController::class, 'store']);
    Route::post('sales/{sale}/void', [\App\Http\Controllers\Api\SaleController::class, 'void']);
    Route::get('stock-batches/available', [\App\Http\Controllers\Api\StockBatchController::class, 'available']);

    // ===== M7: Human Resource (HRIS) =====
    Route::apiResource('employees', \App\Http\Controllers\Api\EmployeeController::class);
    Route::apiResource('attendances', \App\Http\Controllers\Api\AttendanceController::class);
    Route::post('attendances/bulk', [\App\Http\Controllers\Api\AttendanceController::class, 'storeBulk']);
    Route::apiResource('commissions', \App\Http\Controllers\Api\CommissionController::class)->only(['index', 'store', 'show', 'destroy']);
    Route::get('payrolls/preview', [\App\Http\Controllers\Api\PayrollController::class, 'preview']);
    Route::apiResource('payrolls', \App\Http\Controllers\Api\PayrollController::class)->except(['update']);
    Route::apiResource('kasbons', \App\Http\Controllers\Api\KasbonController::class);
    Route::post('kasbons/{kasbon}/approve', [\App\Http\Controllers\Api\KasbonController::class, 'approve']);
    Route::post('kasbons/{kasbon}/reject', [\App\Http\Controllers\Api\KasbonController::class, 'reject']);
    Route::apiResource('debts', \App\Http\Controllers\Api\DebtController::class);

    // ===== M8: OPEX / Expense Management =====
    Route::get('expenses/stats', [\App\Http\Controllers\Api\ExpenseController::class, 'stats']);
    Route::post('expenses/{expense}/approve', [\App\Http\Controllers\Api\ExpenseController::class, 'approve']);
    Route::post('expenses/{expense}/reject', [\App\Http\Controllers\Api\ExpenseController::class, 'reject']);
    Route::apiResource('expenses', \App\Http\Controllers\Api\ExpenseController::class);

    // ===== M9: Reports & Analytics =====
    Route::get('reports/dashboard-stats', [\App\Http\Controllers\Api\ReportController::class, 'dashboardStats']);
    Route::get('reports/profit-loss', [\App\Http\Controllers\Api\ReportController::class, 'profitLoss']);
    Route::get('reports/stock-actual', [\App\Http\Controllers\Api\ReportController::class, 'stockActual']);
    Route::get('reports/void-transactions', [\App\Http\Controllers\Api\ReportController::class, 'voidTransactions']);
});

require __DIR__.'/auth.php';