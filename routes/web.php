<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\EntityController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Inventory\ProductController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Api\NotificationController;

Route::redirect('/', '/choose-role')->name('dashboard');

Route::get('/choose-role', function () {
    return view('choose-role');
})->name('choose-role');

Route::middleware(['auth'])->group(function () {
    // K101c: token CSRF segar untuk pembungkus fetch (public footer-scripts) saat respons 419.
    Route::get('/csrf-token', fn () => response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store'));

    Route::middleware('role:permission:module_dashboard_admin')->group(function () {
        Route::get('/dashboard-admin', function () {
            return view('dashboard-admin');
        })->name('dashboard.admin');
    });

    Route::middleware('role:permission:module_dashboard_kasir')->group(function () {
        Route::get('/dashboard-cashier', function () {
            return view('dashboard-cashier');
        })->name('dashboard.cashier');
    });

    Route::middleware('role:permission:module_dashboard_pegawai')->group(function () {
        Route::get('/dashboard-pegawai', function () {
            return view('dashboard-pegawai');
        })->name('dashboard.pegawai');
    });

    // Modul Pegawai — halaman yang pernah 404 karena rute tidak pernah terdaftar.
    Route::middleware('role:permission:module_antrean')->group(function () {
        Route::get('/pegawai/antrean', function () {
            return view('pegawai.antrean');
        })->name('pegawai.antrean');

        Route::get('/pegawai/riwayat', function () {
            return view('pegawai.riwayat');
        })->name('pegawai.riwayat');
    });

    Route::middleware('role:permission:module_stok_pegawai')->group(function () {
        Route::get('/pegawai/stok', function () {
            return view('pegawai.stok');
        })->name('pegawai.stok');
    });

    // Modul Staf Gudang
    Route::middleware('role:permission:module_dashboard_gudang')->group(function () {
        Route::get('/dashboard-warehouse', function () {
            return view('dashboard-warehouse');
        })->name('dashboard.warehouse');
    });

    Route::middleware('role:permission:module_penerimaan')->group(function () {
        Route::get('/warehouse/receiving', function () {
            return view('warehouse.receiving');
        })->name('warehouse.receiving');
        Route::get('/warehouse/receiving/create', function () {
            return view('warehouse.receiving-create');
        })->name('warehouse.receiving.create');
    });

    Route::middleware('role:permission:module_rak,permission:transfer_stok')->group(function () {
        Route::get('/warehouse/transfer', function () {
            return view('warehouse.transfer');
        })->name('warehouse.transfer');
        Route::redirect('/warehouse/rack', '/warehouse/transfer')->name('warehouse.rack');
    });

    // K109: Item Masuk / Keluar untuk kasir (saklar di Hak Akses); form dokumen stok yang sama dengan gudang.
    Route::middleware('role:permission:item_masuk,permission:item_keluar')->get('/warehouse/item-stok', function () {
        return view('warehouse.item-stok');
    })->name('warehouse.item-stok');

    Route::middleware('role:permission:module_stok_opname')->group(function () {
        Route::get('/warehouse/stock-opname', function () {
            return view('warehouse.stock-opname');
        })->name('warehouse.stock-opname');
    });

    // K132: Barang Rusak (Retur): barang void bertanda Rusak, diretur ke supplier atau dibuang.
    Route::middleware('role:permission:module_barang_rusak')->group(function () {
        Route::get('/warehouse/barang-rusak', function () {
            return view('warehouse.barang-rusak');
        })->name('warehouse.barang-rusak');
        Route::prefix('api/warehouse/damaged-items')->group(function () {
            Route::get('/', [\App\Http\Controllers\DamagedItemController::class, 'index']);
            Route::get('/retur-bon', [\App\Http\Controllers\DamagedItemController::class, 'returBon']); // K225
            Route::post('/retur', [\App\Http\Controllers\DamagedItemController::class, 'retur']);
            Route::post('/buang', [\App\Http\Controllers\DamagedItemController::class, 'buang']);
        });
    });

    Route::middleware('role:permission:module_laporan_stok')->group(function () {
        Route::get('/warehouse/stock-report', function () {
            return view('warehouse.stock-report');
        })->name('warehouse.stock-report');
        // K205: Laporan Mutasi Stok (Item Masuk / Item Keluar / Transfer Item / Stock Opname); izin sama dengan Laporan Stok.
        Route::get('/warehouse/laporan-mutasi', [\App\Http\Controllers\StockMutationReportController::class, 'index'])->name('warehouse.mutation-report');
        Route::get('/warehouse/laporan-mutasi/export', [\App\Http\Controllers\StockMutationReportController::class, 'export'])->name('warehouse.mutation-report.export');
    });

// ═════ M6 Warehouse API ═════
        // K99c: bacaan data gudang terbuka untuk setiap modul yang memakainya (halaman tak lagi 'Gagal memuat data'); tulis tetap module_gudang di bawah.
        // K109: bacaan yang dipakai formulir Item Masuk/Keluar juga terbuka untuk izin item_masuk/item_keluar (jenis dokumen disaring di StockDocumentController).
        Route::middleware(\App\Http\Middleware\EnsureRole::READ_STOK_ITEM)->prefix('api/warehouse')->group(function () {
            Route::get('/products',        [\App\Http\Controllers\WarehouseController::class, 'getProducts']);
            Route::get('/search-products', [\App\Http\Controllers\WarehouseController::class, 'searchProducts']);
            Route::get('/stock-documents',  [\App\Http\Controllers\StockDocumentController::class, 'index']);
            Route::get('/stock-documents/{stockDocument}', [\App\Http\Controllers\StockDocumentController::class, 'show']);
        });
        // K208: popup Harga Modal Faktur juga dibuka dari kasir (module_produk); isinya dikunci di controller seperti Harga Modal.
        Route::middleware(str_replace('role:', 'role:permission:module_produk,', \App\Http\Middleware\EnsureRole::READ_STOK_ITEM))->prefix('api/warehouse')->group(function () {
            Route::get('/products/{product}/harga-modal-faktur', [\App\Http\Controllers\Api\InvoiceCostController::class, 'productHistory']); // K204: terkunci sama seperti Harga Modal
        });
        Route::middleware(\App\Http\Middleware\EnsureRole::READ_GUDANG)->prefix('api/warehouse')->group(function () {
            Route::get('/suppliers',       [\App\Http\Controllers\WarehouseController::class, 'getSuppliers']);
            Route::get('/entities',        [\App\Http\Controllers\WarehouseController::class, 'getEntities']);
            Route::get('/active-entity',   [\App\Http\Controllers\WarehouseController::class, 'getActiveEntity']);
            Route::get('/rack-locations',  [\App\Http\Controllers\WarehouseController::class, 'getRackLocations']);
            Route::get('/rack-history',    [\App\Http\Controllers\WarehouseController::class, 'getRackHistory']);
            Route::get('/receiving-history',[\App\Http\Controllers\WarehouseController::class, 'getReceivingHistory']);
            Route::get('/purchase-summary',[\App\Http\Controllers\WarehouseController::class, 'getPurchaseSummary']);
            Route::get('/stock-report',    [\App\Http\Controllers\WarehouseController::class, 'getStockReport']);
            Route::get('/stock-report-csv', [\App\Http\Controllers\WarehouseController::class, 'exportStockReportCsv']);
            Route::get('/stock-report-xlsx', [\App\Http\Controllers\WarehouseController::class, 'exportStockReportXlsx']);
            Route::get('/dashboard-stats', [\App\Http\Controllers\WarehouseController::class, 'getDashboardStats']);
            Route::get('/stock-card',      [\App\Http\Controllers\WarehouseController::class, 'getStockCard'])->middleware('role:permission:lihat_kartu_stok'); // K100c
            Route::get('/receiving-detail/{receiving}', [\App\Http\Controllers\WarehouseController::class, 'getReceivingDetail']);
            Route::post('/receiving-modal-preview', [\App\Http\Controllers\Api\InvoiceCostController::class, 'receivingPreview']); // K204: hanya hitung, tidak menyimpan
            Route::get('/product-warehouse-stock', [\App\Http\Controllers\WarehouseController::class, 'getProductWarehouseStock']);
            Route::get('/product-filters', [\App\Http\Controllers\WarehouseController::class, 'getProductFilters']);
            Route::get('/transfer-history', [\App\Http\Controllers\WarehouseController::class, 'getTransferHistory']);
            // K103b: riwayat dokumen Item Masuk / Keluar / Pindah Gudang
            Route::get('/stock-opname-history',      [\App\Http\Controllers\WarehouseController::class, 'getStockOpnameHistory']);
            Route::get('/stock-opname-history/{opname}', [\App\Http\Controllers\WarehouseController::class, 'getStockOpnameDetail']);
            Route::get('/product-notes',   [\App\Http\Controllers\WarehouseController::class, 'getProductNotes']);
            Route::get('/product-stock-detail', [\App\Http\Controllers\WarehouseController::class, 'getProductStockDetail']);
            Route::get('/receivings/{receiving}/outstanding', [\App\Http\Controllers\Api\SupplierPaymentController::class, 'outstanding']);
        });

        // simpan/ubah/batal dokumen stok; jenis (in/out/transfer) ditegakkan di StockDocumentController per izin.
        // transfer_stok = saklar kasir untuk Pindah Gudang (per-route OR, bukan AND dengan group).
        Route::middleware('role:permission:module_gudang,permission:item_masuk,permission:item_keluar,permission:transfer_stok')->prefix('api/warehouse')->group(function () {
            Route::post('/stock-documents', [\App\Http\Controllers\StockDocumentController::class, 'store']);
            Route::put('/stock-documents/{stockDocument}', [\App\Http\Controllers\StockDocumentController::class, 'update']);
            Route::post('/stock-documents/{stockDocument}/cancel', [\App\Http\Controllers\StockDocumentController::class, 'cancel']);
        });

        Route::middleware('role:permission:module_gudang')->prefix('api/warehouse')->group(function () {
            Route::post('/active-entity',  [\App\Http\Controllers\WarehouseController::class, 'setActiveEntity']);
            Route::get('/stock-opname/import-template', [\App\Http\Controllers\WarehouseController::class, 'opnameImportTemplate'])->name('warehouse.opname-import-template');
            Route::post('/stock-opname/import-preview', [\App\Http\Controllers\WarehouseController::class, 'importOpnamePreview']);
            Route::post('/receiving',      [\App\Http\Controllers\WarehouseController::class, 'storeReceiving']);
            Route::middleware('role:permission:ubah_bon_masuk')->patch('/receiving-item/{item}', [\App\Http\Controllers\WarehouseController::class, 'updateReceivingItem']); // K92c: gate ubah_bon_masuk
            // K92c: ubah bon masuk + foto bon
            Route::middleware('role:permission:ubah_bon_masuk')->put('/receiving/{receiving}', [\App\Http\Controllers\ReceivingEditController::class, 'update']);
            Route::middleware('role:permission:ubah_bon_masuk')->delete('/receiving/{receiving}', [\App\Http\Controllers\ReceivingEditController::class, 'destroy']);
            Route::post('/receiving/{receiving}/attachments', [\App\Http\Controllers\ReceivingEditController::class, 'uploadAttachments']);
            Route::middleware('role:permission:ubah_bon_masuk')->delete('/receiving-attachment/{attachment}', [\App\Http\Controllers\ReceivingEditController::class, 'deleteAttachment']);
            Route::post('/rack-transfer',  [\App\Http\Controllers\WarehouseController::class, 'storeRackTransfer']);
            Route::post('/stock-opname',   [\App\Http\Controllers\WarehouseController::class, 'storeStockOpname']);
            Route::patch('/stock-opname-item/{item}', [\App\Http\Controllers\WarehouseController::class, 'updateStockOpnameItem'])->middleware('role:permission:batal_opname'); // K92e
            // ═════ M9 Warehouse Enhanced ═════
            Route::post('/product-notes',  [\App\Http\Controllers\WarehouseController::class, 'storeProductNote']);
            Route::post('/stock-move',     [\App\Http\Controllers\WarehouseController::class, 'storeStockMove']);
            // K103b: simpan / ubah / batalkan dokumen stok (banyak barang sekaligus)
            Route::post('/stock-adjust',   [\App\Http\Controllers\WarehouseController::class, 'adjustStock']);
            Route::post('/receiving-batch', [\App\Http\Controllers\WarehouseController::class, 'storeReceivingBatch']);
            // K92d: barang bon CBD datang -> stok masuk
            Route::middleware('role:permission:module_penerimaan')->post('/receiving/{receiving}/arrive', [\App\Http\Controllers\Api\ReceivingArrivalController::class, 'arrive']);
            // Retur mengubah utang usaha (2-1101) dan persediaan (1-2010) —
            // eksplisit role-restricted, sejalin pola rute retur penjualan.
            Route::middleware('role:permission:module_gudang')->post('/retur', [\App\Http\Controllers\WarehouseController::class, 'storeReturn']);
            // E1: Master import UI — guard with module_master_data (same as the master-data page)
            // Roles that pass: super_admin, gudang (both have module_master_data permission)
            // pegawai has module_gudang but NOT module_master_data, so cannot access import routes
            Route::middleware('role:permission:module_master_data')->post('/import-excel', [\App\Http\Controllers\WarehouseController::class, 'importExcel']);
            Route::middleware('role:permission:module_master_data')->get('/import-template', [\App\Http\Controllers\WarehouseController::class, 'importTemplate'])->name('warehouse.import-template');
            Route::middleware('role:permission:module_master_data')->get('/export-saldo-awal', [\App\Http\Controllers\WarehouseController::class, 'exportSaldoAwal'])->name('warehouse.export-saldo-awal');
            Route::middleware('role:permission:module_master_data')->post('/import-excel-preview', [\App\Http\Controllers\WarehouseController::class, 'previewExcel']);
            // D14: Resolve barcode clashes from import
            Route::middleware('role:permission:module_master_data')->post('/import-excel-clashes', [\App\Http\Controllers\WarehouseController::class, 'resolveBarcodeClashes']);
            Route::post('/supplier-payments', [\App\Http\Controllers\Api\SupplierPaymentController::class, 'store']);
        });
    });

    // Modul Kasir - HR & OPEX + Customer Management
    Route::middleware(['auth', 'role:permission:module_pos'])->group(function () {
        Route::get('/pos-transaction', function () {
            return view('pos-transaction');
        })->name('pos.transaction');
    });

    Route::middleware(['auth', 'role:permission:module_expense'])->group(function () {
        Route::get('/cashier/expense', function () {
            return view('cashier.expense');
        })->name('cashier.expense');
    });

    // cashier/attendance.blade.php had NO route registered anywhere -- the page has
    // existed and been worked on (including its kasbon click-to-edit) but was never
    // reachable. All the endpoints it calls (employees, attendances(+bulk), kasbons)
    // were verified to exist before adding this route.
    Route::middleware(['auth', 'role:permission:module_karyawan'])->group(function () {
        Route::get('/cashier/attendance', function () {
            return view('cashier.attendance');
        })->name('cashier.attendance');
    });

// B4: Cashier receivables settlement — restricted to super_admin and kasir,
// matching its data endpoint GET /api/customer-payments (role:super_admin,kasir).
// Previously only 'auth' was required, so warehouse staff and employees could
// open the page but the table failed with 403 on load.
Route::get('/cashier/receivables', function () {
    return view('cashier.receivables');
})->name('cashier.receivables')->middleware('role:super_admin,kasir');

    // K95h: Setoran Tutup Toko — lihat: super_admin + kasir; posting/batal (API) hanya super_admin.
    Route::middleware(['auth', 'role:super_admin,kasir'])->group(function () {
        Route::get('/admin/setoran', fn () => view('admin.setoran'))->name('admin.setoran');
        Route::get('/admin/setoran/{settlement}/slip', [\App\Http\Controllers\Api\OwnerSettlementController::class, 'slip'])->name('admin.setoran.slip');
    });

    // K97a: Tutup Buku akhir tahun (hanya super_admin)
    Route::middleware(['auth', 'role:super_admin'])->get('/admin/tutup-buku', fn () => view('admin.tutup-buku'))->name('admin.tutup-buku');

    // K161: Saldo Kas Awal (hanya super_admin)
    Route::middleware(['auth', 'role:super_admin'])->get('/admin/saldo-kas', fn () => view('admin.saldo-kas'))->name('admin.saldo-kas');

    // B1: Customer management page wrapped in module_pelanggan permission
    Route::middleware(['auth', 'role:permission:module_pelanggan'])->group(function () {
        Route::get('/admin/customer', function () {
            return view('admin.customer');
        })->name('admin.customer');
    });

    // Modul Admin - HR & OPEX (super_admin only)
    Route::middleware(['auth', 'role:super_admin'])->group(function () {
        Route::get('/admin/employee', function () {
            return view('admin.employee');
        })->name('admin.employee');

        Route::get('/admin/expense', function () {
            return view('admin.expense');
        })->name('admin.expense');

        Route::get('/admin/report', function () {
            return view('admin.report');
        })->name('admin.report');

        // K206: Laporan Pembelian (layar, Excel, PDF); izin sama dengan halaman Laporan.
        Route::get('/admin/laporan-pembelian', [\App\Http\Controllers\PurchaseReportController::class, 'index'])->name('admin.purchase-report');
        Route::get('/admin/laporan-pembelian/export', [\App\Http\Controllers\PurchaseReportController::class, 'export'])->name('admin.purchase-report.export');

        Route::get('/admin/entity-report', function () {
            return view('admin.entity-report');
        })->name('admin.entity-report');

        Route::get('/admin/settings', function () {
            return view('admin.settings');
        })->name('admin.settings');

        Route::get('/admin/backup', function () {
            return view('admin.backup');
        })->name('admin.backup');

        Route::get('/admin/catalog', function () {
            return view('admin.catalog');
        })->name('admin.catalog');

        // F4: PSAK 201 Financial Statements page (super_admin only)
        Route::get('/admin/financial-statements', function () {
            return view('admin.financial-statements');
        })->name('admin.financial-statements');

        // B4: Admin receivables settlement + card settlement
        Route::get('/admin/receivables', function () {
            return view('admin.receivables');
        })->name('admin.receivables');

        // Restored -- these were dropped in commit 57ac8be (23 Jul) during a refactor,
        // leaving admin/catalog.blade.php's preview/PDF/Excel entirely dead for ~5 weeks.
        // Kept behind role:super_admin (this group), same as the page route above and
        // the same restriction the old routes had before they were lost -- this page
        // shows per-tier sell prices and (as of a76fc12) can edit them, so it stays out
        // of the unauthenticated api-prefix group on purpose.
        Route::get('/api/catalog/preview', [\App\Http\Controllers\Api\CatalogController::class, 'preview']);
        Route::get('/api/catalog/pdf', [\App\Http\Controllers\Api\CatalogController::class, 'generatePdf']);
        Route::get('/api/catalog/excel', [\App\Http\Controllers\Api\CatalogController::class, 'generateExcel']);

        Route::resource('/admin/users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('/admin/entities', EntityController::class)->only(['index', 'store', 'update', 'destroy']);

        // GET /audit-logs (admin only) - removed PUT route per audit log immutability requirement
        Route::middleware(['auth', 'role:permission:module_audit_log'])->group(function () {
            Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        });
    });

    Route::get('/api/announcements/active', [\App\Http\Controllers\Api\AnnouncementController::class, 'getActive'])->middleware('auth');
    // Write (store/update/destroy) = super_admin saja; read (index/show) tetap untuk semua
    // role login — banner pengumuman dikonsumsi semua dashboard.
    Route::middleware(['auth', 'role:super_admin'])->group(function () {
        Route::apiResource('/api/announcements', \App\Http\Controllers\Api\AnnouncementController::class)->only(['store', 'update', 'destroy']);
    });
    Route::apiResource('/api/announcements', \App\Http\Controllers\Api\AnnouncementController::class)->only(['index', 'show'])->middleware('auth');

    Route::get('/media/{path}', [\App\Http\Controllers\MediaController::class, 'show'])
        ->middleware('auth')->where('path', '.*')->name('media.show');

    // Permission management API (Revisi #5)
    // GET+PUT only super_admin — any authenticated user could previously
    // read/overwrite the entire permission matrix.
    Route::middleware(['auth', 'role:super_admin'])->group(function () {
        Route::get('/admin/data-reset/preview', [\App\Http\Controllers\Admin\DataResetController::class, 'preview']);
        Route::post('/admin/data-reset', [\App\Http\Controllers\Admin\DataResetController::class, 'reset']);
        Route::get('/api/permissions', [\App\Http\Controllers\Api\PermissionController::class, 'index']);
        Route::get('/api/roles/{role}/permissions', [\App\Http\Controllers\Api\PermissionController::class, 'getRolePermissions']);
        Route::put('/api/roles/{role}/permissions', [\App\Http\Controllers\Api\PermissionController::class, 'updateRolePermissions']);
    });

    // Modul Admin & Gudang - Master Data
    Route::middleware(['auth', 'role:permission:module_master_data'])->group(function () {
        Route::get('/admin/master-data', function () {
            return view('admin.master-data');
        })->name('admin.master-data');
    });

    Route::middleware(['auth', 'role:permission:module_master_data'])->group(function () {
        Route::resource('/products', ProductController::class)->only(['index', 'show']);
    });

    Route::middleware(['auth', 'role:permission:module_gudang'])->group(function () {
        Route::post('/stock/move', [StockController::class, 'move'])->name('stock.move');
        Route::post('/stock/opname', [StockController::class, 'opname'])->name('stock.opname');
    });

    // API alerts (accessible to all authenticated roles)
    Route::get('/api/notifications/low-stock', [NotificationController::class, 'lowStock'])->name('notifications.low-stock')->middleware('auth');

    // ===== M2-M3 API Routes: Master Data & Price Engine =====
// Auth required for all /api routes. Unauthenticated JSON requests get 401.
Route::middleware('auth')->prefix('api')->group(function () {
    // K95a: entitas pembukuan (pemilik/ABC/saldo awal) untuk picker; legacy tidak ikut.
    Route::get('entities/bookable', [\App\Http\Controllers\Admin\EntityController::class, 'bookable']);
    // Master Data (admin/master-data = super_admin, gudang)
    // K99c: daftar/detail (GET) terbuka untuk semua modul gudang/master; ubah/hapus tetap module_master_data.
    $lookups = [
        'warehouses' => 'WarehouseCrudController', 'categories' => 'CategoryController', 'brands' => 'BrandController',
        'motorcycle-types' => 'MotorcycleTypeController', 'rack-locations' => 'RackLocationController',
        'suppliers' => 'SupplierController', 'units' => 'UnitController', 'bundles' => 'BundleController',
    ];
    Route::middleware(\App\Http\Middleware\EnsureRole::READ_GUDANG)->group(function () use ($lookups) {
        foreach (array_diff_key($lookups, ['warehouses' => 1]) as $uri => $ctl) {
            Route::apiResource($uri, '\\App\\Http\\Controllers\\Api\\' . $ctl)->only(['index', 'show']);
        }
    });
    // K109: daftar gudang juga dibaca formulir Item Masuk/Keluar kasir.
    Route::middleware(\App\Http\Middleware\EnsureRole::READ_STOK_ITEM)->group(function () use ($lookups) {
        Route::apiResource('warehouses', '\\App\\Http\\Controllers\\Api\\' . $lookups['warehouses'])->only(['index', 'show']);
    });
    Route::middleware('role:permission:module_master_data')->group(function () use ($lookups) {
        // K105c: ringkasan Hapus Semua lokasi rak (ikut filter gudang/cari); URI beda dari rack-locations/{id}.
        Route::get('rack-locations-bulk', [\App\Http\Controllers\Api\RackLocationController::class, 'bulkSummary']);
        foreach ($lookups as $uri => $ctl) {
            Route::apiResource($uri, '\\App\\Http\\Controllers\\Api\\' . $ctl)->except(['index', 'show', 'destroy']);
        }
        // K110: semua hapus data referensi butuh izin hapus_data_referensi (super_admin lolos) selain module_master_data.
        Route::middleware('role:permission:hapus_data_referensi')->group(function () use ($lookups) {
            Route::delete('rack-locations-bulk', [\App\Http\Controllers\Api\RackLocationController::class, 'destroyAll']);
            Route::delete('lookups/{type}', [\App\Http\Controllers\Api\LookupBulkController::class, 'destroyAll'])->whereIn('type', ['categories', 'brands', 'units']);
            foreach ($lookups as $uri => $ctl) {
                Route::apiResource($uri, '\\App\\Http\\Controllers\\Api\\' . $ctl)->only(['destroy']);
            }
        });
    });

    // Products — GET routes for POS/catalog/warehouse read (kasir, gudang, pegawai)
    Route::middleware(str_replace('role:', 'role:permission:module_produk,', \App\Http\Middleware\EnsureRole::READ_GUDANG))->group(function () {
        Route::get('products', [\App\Http\Controllers\Api\ProductController::class, 'index']);
        Route::get('products/categories', [\App\Http\Controllers\Api\ProductController::class, 'categoryNames']);
        Route::get('products/filter-options', [\App\Http\Controllers\Api\ProductController::class, 'filterOptions']); // K149
        Route::get('products/search', [\App\Http\Controllers\Api\ProductController::class, 'search']);
        Route::get('products/{product}', [\App\Http\Controllers\Api\ProductController::class, 'show']);
        Route::get('products/{product}/barcodes', [\App\Http\Controllers\Api\ProductController::class, 'indexBarcodes']);
    });

    // create produk — gudang (module_master_data) ATAU kasir ber-saklar tambah_item_baru.
    // Di luar group: middleware group berjalan AND, bukan OR, dengan middleware per-route.
    Route::post('products', [\App\Http\Controllers\Api\ProductController::class, 'store'])
        ->middleware('role:permission:module_master_data,permission:tambah_item_baru');

    // Products — PUT/PATCH/DELETE + barcode writes = master data (super_admin, gudang)
    Route::middleware('role:permission:module_master_data')->group(function () {
        Route::put('products/{product}', [\App\Http\Controllers\Api\ProductController::class, 'update']);
        Route::patch('products/{product}', [\App\Http\Controllers\Api\ProductController::class, 'update']);
        Route::delete('products/{product}', [\App\Http\Controllers\Api\ProductController::class, 'destroy']);
        Route::post('products/{product}/barcodes', [\App\Http\Controllers\Api\ProductController::class, 'storeBarcode']);
        Route::put('products/{product}/barcodes/{barcode}', [\App\Http\Controllers\Api\ProductController::class, 'updateBarcode']);
        Route::delete('products/{product}/barcodes/{barcode}', [\App\Http\Controllers\Api\ProductController::class, 'destroyBarcode']);
    });

    // ===== M4: Customer Management =====
    Route::middleware('role:permission:module_pelanggan')->group(function () {
        Route::apiResource('customers', \App\Http\Controllers\Api\CustomerController::class);
        Route::get('customers/{customer}/history', [\App\Http\Controllers\Api\CustomerController::class, 'history']);
    });

    // ===== M1 & POS: Transaction & FIFO =====
    // Sales index/show → pos-transaction, dashboard-cashier, pegawai/riwayat, pegawai/antrean
    Route::middleware('role:permission:module_pos,permission:module_antrean,permission:module_dashboard_kasir')->group(function () {
        Route::get('sales', [\App\Http\Controllers\Api\SaleController::class, 'index']);
        Route::get('sales/{sale}', [\App\Http\Controllers\Api\SaleController::class, 'show']);
        Route::get('sales/{sale}/pdf', [\App\Http\Controllers\Api\SaleController::class, 'pdf']); // K133
    });
    // K96b: Kartu Stok / Riwayat produk di modal POS (read-only; kasir tidak punya akses /api/warehouse)
    Route::get('pos/stock-card', [\App\Http\Controllers\Api\SaleController::class, 'stockCard'])->middleware(['role:permission:module_pos', 'role:permission:lihat_kartu_stok']); // K100c
    // K92i: pratinjau bon read-only untuk Kartu Stok (gudang)
    Route::get('sales/{sale}/preview', [\App\Http\Controllers\Api\SaleController::class, 'preview'])->middleware(['role:permission:module_laporan_stok,permission:module_pos', 'role:permission:lihat_kartu_stok']); // K100c: hanya dipakai kartu stok
    // Sales store → pos-transaction only
    Route::post('sales', [\App\Http\Controllers\Api\SaleController::class, 'store'])->middleware('role:permission:module_pos');
    Route::post('sales/pkp-preview', [\App\Http\Controllers\Api\SaleController::class, 'pkpPreview'])->middleware('role:permission:module_pos'); // K97c
    Route::get('sales/return/search', [\App\Http\Controllers\Api\SaleReturnController::class, 'searchSales'])->middleware('role:permission:module_pos');
    Route::get('sales/{sale}/return', [\App\Http\Controllers\Api\SaleReturnController::class, 'showSaleForReturn'])->middleware('role:permission:module_pos');
    Route::post('sales/{sale}/void', [\App\Http\Controllers\Api\SaleController::class, 'void'])->middleware('role:permission:module_pos');
    Route::put('sales/{sale}', [\App\Http\Controllers\Api\SaleController::class, 'update'])->middleware('role:permission:module_pos');
    Route::put('sales/{sale}/items', [\App\Http\Controllers\Api\SaleController::class, 'updateItems'])->middleware('role:permission:ubah_bon_penjualan,permission:bon_pengerjaan'); // K92b; K122: bon_pengerjaan hanya untuk bon pengerjaan yang masih dikerjakan (dijaga di controller)
    // bon langganan — APPEND item ke bon aktif pelanggan (append-only, tidak me-recreate item lama)
    Route::post('sales/{sale}/items', [\App\Http\Controllers\Api\SaleController::class, 'appendItems'])->middleware('role:permission:bon_langganan,permission:bon_pengerjaan'); // K122: pemegang bon_pengerjaan boleh menambah ke bon pengerjaan (izin spesifik dicek di controller)
    Route::put('sales/{sale}/status', [\App\Http\Controllers\Api\SaleController::class, 'updateStatus'])->middleware('role:permission:module_pos,permission:module_antrean');

    // ===== B4: Customer Receivable Settlement =====
    // Kasir: pay receivables, view open bon, card settlement (all roles via kasir group)
    Route::middleware('role:super_admin,kasir')->group(function () {
        Route::get('pos/context', [\App\Http\Controllers\Api\SaleController::class, 'posContext']);
        Route::get('customer-payments', [\App\Http\Controllers\Api\CustomerPaymentController::class, 'index']);
        Route::post('customer-payments', [\App\Http\Controllers\Api\CustomerPaymentController::class, 'store']);
        Route::get('sales/{sale}/outstanding', [\App\Http\Controllers\Api\CustomerPaymentController::class, 'outstanding']);
        Route::post('customer-payments/settle-card', [\App\Http\Controllers\Api\CustomerPaymentController::class, 'settleCard']);
    });

    // Retur penjualan (B2) - returns credit financial records
    Route::post('returns', [\App\Http\Controllers\Api\SaleReturnController::class, 'store'])->middleware('role:permission:module_pos');

    // K162: Riwayat Retur (kasir/admin pemegang module_pos) + hapus lewat hak hapus_retur
    Route::middleware('role:permission:module_pos')->group(function () {
        Route::get('returns', [\App\Http\Controllers\Api\SaleReturnController::class, 'index']);
        Route::get('returns/{return}', [\App\Http\Controllers\Api\SaleReturnController::class, 'show']);
    });
    Route::delete('returns/{return}', [\App\Http\Controllers\Api\SaleReturnController::class, 'destroy'])->middleware('role:permission:hapus_retur');
    Route::get('stock-batches/available', [\App\Http\Controllers\Api\StockBatchController::class, 'available'])->middleware('role:permission:module_pos');

    // ===== M7: Human Resource (HRIS) =====
    // Payroll preview must come before apiResource payrolls (route matching order)
    Route::middleware('role:super_admin')->group(function () {
        Route::get('employees/summary', [\App\Http\Controllers\Api\EmployeeController::class, 'summary']);
        Route::get('employees/{employee}/timeline', [\App\Http\Controllers\Api\EmployeeController::class, 'timeline']);
        Route::get('payrolls/preview', [\App\Http\Controllers\Api\PayrollController::class, 'preview']);
        Route::apiResource('payrolls', \App\Http\Controllers\Api\PayrollController::class)->except(['update']);
    });

    Route::middleware('role:super_admin')->group(function () {
        Route::put('me/void-pin', [\App\Http\Controllers\Api\VoidPinController::class, 'update']);
        Route::get('me/void-pin', [\App\Http\Controllers\Api\VoidPinController::class, 'status']);
    });

    Route::get('hpp/status', [\App\Http\Controllers\Api\HppAccessController::class, 'status']);
    Route::post('hpp/unlock', [\App\Http\Controllers\Api\HppAccessController::class, 'unlock'])->middleware('throttle:10,1');
    Route::post('hpp/lock', [\App\Http\Controllers\Api\HppAccessController::class, 'lock']);

        // Employees — GET routes for attendance lists (kasir), write routes for HR (super_admin only)
    Route::middleware('role:permission:module_karyawan')->group(function () {
        Route::get('employees', [\App\Http\Controllers\Api\EmployeeController::class, 'index']);
        Route::get('employees/{employee}', [\App\Http\Controllers\Api\EmployeeController::class, 'show']);
    });
    Route::middleware('role:super_admin')->group(function () {
        Route::post('employees', [\App\Http\Controllers\Api\EmployeeController::class, 'store']);
        Route::put('employees/{employee}', [\App\Http\Controllers\Api\EmployeeController::class, 'update']);
        Route::patch('employees/{employee}', [\App\Http\Controllers\Api\EmployeeController::class, 'update']);
        Route::delete('employees/{employee}', [\App\Http\Controllers\Api\EmployeeController::class, 'destroy']);
    });

    // My own employee record — reachable by any authenticated user.
    // EmployeeController::me() returns only the caller's own record (id, name, position, is_active).
    // Confirmed: no salary/commission fields exposed.
    Route::get('me/employee', [\App\Http\Controllers\Api\EmployeeController::class, 'me'])->middleware('auth');

    // Attendances: read restricted to super_admin, kasir, pegawai.
    // Previously open to any authenticated user — warehouse staff could read
    // every employee's attendance rows. Write stays super_admin,kasir only.
    // pegawai sees only their own rows (scoped in AttendanceController).
    Route::middleware('role:super_admin,kasir,pegawai')->group(function () {
        Route::get('attendances/employee-count', [\App\Http\Controllers\Api\AttendanceController::class, 'employeeCount']);
        Route::get('attendances', [\App\Http\Controllers\Api\AttendanceController::class, 'index']);
        Route::get('attendances/{attendance}', [\App\Http\Controllers\Api\AttendanceController::class, 'show']);
    });
    Route::middleware('role:super_admin,kasir')->group(function () {
        Route::post('attendances', [\App\Http\Controllers\Api\AttendanceController::class, 'store']);
        Route::post('attendances/bulk', [\App\Http\Controllers\Api\AttendanceController::class, 'storeBulk']);
        Route::put('attendances/{attendance}', [\App\Http\Controllers\Api\AttendanceController::class, 'update']);
        Route::delete('attendances/{attendance}', [\App\Http\Controllers\Api\AttendanceController::class, 'destroy']);
    });

    // Commissions (admin/employee only)
    Route::middleware('role:super_admin')->group(function () {
        Route::apiResource('commissions', \App\Http\Controllers\Api\CommissionController::class)->only(['index', 'store', 'show', 'destroy']);
    });

    // Kasbons index/show — pegawai can see their own (scoped in controller)
    Route::middleware('role:permission:module_karyawan,pegawai')->group(function () {
        Route::get('kasbons/calendar', [\App\Http\Controllers\Api\KasbonController::class, 'calendar']);
        Route::get('kasbons', [\App\Http\Controllers\Api\KasbonController::class, 'index']);
        Route::get('kasbons/{kasbon}', [\App\Http\Controllers\Api\KasbonController::class, 'show']);
    });

    // Kasbons PUT — module_karyawan (kasir edits reason; amount guarded in controller)
    // DELETE/approve/reject — super_admin only
    Route::middleware('role:permission:module_karyawan')->group(function () {
        Route::put('kasbons/{kasbon}', [\App\Http\Controllers\Api\KasbonController::class, 'update']);
        // K96c: pending/ditolak boleh dihapus kasir; kasbon approved hanya Super Admin (dijaga di controller)
        Route::delete('kasbons/{kasbon}', [\App\Http\Controllers\Api\KasbonController::class, 'destroy']);
    });

    Route::middleware('role:super_admin')->group(function () {
        Route::post('kasbons/{kasbon}/approve', [\App\Http\Controllers\Api\KasbonController::class, 'approve']);
        Route::post('kasbons/{kasbon}/reject', [\App\Http\Controllers\Api\KasbonController::class, 'reject']);
        Route::post('kasbons/{kasbon}/lunas', [\App\Http\Controllers\Api\KasbonController::class, 'lunas']);
        Route::put('payroll-payday', [\App\Http\Controllers\Api\PayrollController::class, 'setPayday']);
    });

    // Kasbons create — module_karyawan or pegawai (pegawai forces own employee_id)
    Route::middleware('role:permission:module_karyawan,pegawai')->group(function () {
        Route::post('kasbons', [\App\Http\Controllers\Api\KasbonController::class, 'store']);
    });

    // Debts (admin/employee only)
    Route::middleware('role:super_admin')->group(function () {
        Route::apiResource('debts', \App\Http\Controllers\Api\DebtController::class);
    });

    // ===== F4: PSAK 201 Financial Statements (guarded super_admin) =====
    Route::middleware('role:super_admin')->group(function () {
        Route::get('financial-statements/balance-sheet', [\App\Http\Controllers\Api\FinancialStatementController::class, 'balanceSheet']);
        Route::get('financial-statements/income-statement', [\App\Http\Controllers\Api\FinancialStatementController::class, 'incomeStatement']);
        Route::get('financial-statements/equity-changes', [\App\Http\Controllers\Api\FinancialStatementController::class, 'equityChanges']);
        Route::get('financial-statements/cash-flow', [\App\Http\Controllers\Api\FinancialStatementController::class, 'cashFlow']);
    });

    // ===== K95h: Setoran Tutup Toko =====
    Route::middleware('role:super_admin,kasir')->group(function () {
        Route::get('owner-settlements/overview', [\App\Http\Controllers\Api\OwnerSettlementController::class, 'overview']);
        Route::get('owner-settlements/breakdown', [\App\Http\Controllers\Api\OwnerSettlementController::class, 'breakdown']); // K145
        Route::get('owner-settlements', [\App\Http\Controllers\Api\OwnerSettlementController::class, 'index']);
    });
    Route::middleware('role:super_admin')->group(function () {
        Route::post('owner-settlements', [\App\Http\Controllers\Api\OwnerSettlementController::class, 'store']);
        Route::post('owner-settlements/{settlement}/void', [\App\Http\Controllers\Api\OwnerSettlementController::class, 'void']);
    });

    // ===== K97a: Tutup Buku akhir tahun =====
    Route::middleware('role:super_admin')->group(function () {
        Route::get('tutup-buku', [\App\Http\Controllers\Api\TutupBukuController::class, 'preview']);
        Route::post('tutup-buku', [\App\Http\Controllers\Api\TutupBukuController::class, 'store']);
        Route::post('tutup-buku/reopen', [\App\Http\Controllers\Api\TutupBukuController::class, 'reopen']);
    });

    // ===== K161: Saldo Kas Awal =====
    Route::middleware('role:super_admin')->group(function () {
        Route::get('cash-deposits', [\App\Http\Controllers\Api\CashDepositController::class, 'index']);
        Route::post('cash-deposits', [\App\Http\Controllers\Api\CashDepositController::class, 'store']);
        Route::post('cash-deposits/{deposit}/void', [\App\Http\Controllers\Api\CashDepositController::class, 'void']);
    });

    // ===== M8: OPEX / Expense Management =====
    // Kasir can CRUD and view stats; only super_admin can approve/reject
    Route::middleware('role:permission:module_expense')->group(function () {
        Route::get('expenses/entities', [\App\Http\Controllers\Api\ExpenseController::class, 'entities']);
        Route::get('expenses/recap', [\App\Http\Controllers\Api\ExpenseController::class, 'recap']);
        Route::get('expenses/stats', [\App\Http\Controllers\Api\ExpenseController::class, 'stats']);
        Route::apiResource('expenses', \App\Http\Controllers\Api\ExpenseController::class);
    });
    // C13: approve/reject only for super_admin
    Route::post('expenses/{expense}/approve', [\App\Http\Controllers\Api\ExpenseController::class, 'approve'])->middleware('role:super_admin');
    Route::post('expenses/{expense}/reject', [\App\Http\Controllers\Api\ExpenseController::class, 'reject'])->middleware('role:super_admin');

    // ===== M9: Reports & Analytics =====
    Route::middleware('role:super_admin')->group(function () {
        Route::get('reports/dashboard-stats', [\App\Http\Controllers\Api\ReportController::class, 'dashboardStats']);
        Route::get('reports/profit-loss', [\App\Http\Controllers\Api\ReportController::class, 'profitLoss']);
        Route::get('reports/mechanic-leaderboard', [\App\Http\Controllers\Api\ReportController::class, 'mechanicLeaderboard']);
        Route::get('reports/sales-recap', [\App\Http\Controllers\Api\ReportController::class, 'salesRecap']);
        Route::get('reports/void-transactions', [\App\Http\Controllers\Api\ReportController::class, 'voidTransactions']);
        Route::get('reports/entity-mutation', [\App\Http\Controllers\Api\EntityReportController::class, 'index']);
        Route::get('reports/entity-mutation/export', [\App\Http\Controllers\Api\EntityReportController::class, 'export']);
    });
    Route::get('reports/stock-actual', [\App\Http\Controllers\Api\ReportController::class, 'stockActual'])->middleware('role:permission:module_gudang,permission:module_stok_pegawai');

    // ===== Server Health Monitoring =====
    Route::middleware('role:super_admin')->group(function () {
        Route::get('server/health', [\App\Http\Controllers\Api\ServerHealthController::class, 'health']);
        Route::get('server/online-users', [\App\Http\Controllers\Api\ServerHealthController::class, 'onlineUsers']);
        Route::post('server/heartbeat', [\App\Http\Controllers\Api\ServerHealthController::class, 'heartbeat']);
    });

    // ===== Backup Management =====
    // ===== Sistem Backup & Restore (Protected) =====
    Route::middleware('role:super_admin')->group(function () {
        Route::get('backups', [\App\Http\Controllers\Api\BackupController::class, 'index']);
        Route::get('backups/status', [\App\Http\Controllers\Api\BackupController::class, 'status']);
        Route::post('backups/create', [\App\Http\Controllers\Api\BackupController::class, 'create']);
        Route::post('backups/create-full', [\App\Http\Controllers\Api\BackupController::class, 'createFullBackup']);
        Route::post('backups/create-media', [\App\Http\Controllers\Api\BackupController::class, 'createMediaBackup']);
        Route::get('backups/download/{filename}', [\App\Http\Controllers\Api\BackupController::class, 'download'])->where('filename', '.*');
        Route::get('backups/{filename}/download', [\App\Http\Controllers\Api\BackupController::class, 'download'])->where('filename', '.*');
        Route::delete('backups/{filename}', [\App\Http\Controllers\Api\BackupController::class, 'destroy'])->where('filename', '.*');
        Route::post('backups/restore-upload', [\App\Http\Controllers\Api\BackupController::class, 'restoreUpload']);
        Route::post('backups/restore/{filename}', [\App\Http\Controllers\Api\BackupController::class, 'restore'])->where('filename', '.*');
        Route::post('backups/{filename}/restore', [\App\Http\Controllers\Api\BackupController::class, 'restore'])->where('filename', '.*');

        // ===== Backup schedule settings (Revisi #5) =====
        Route::get('settings/schedule', [\App\Http\Controllers\Api\ScheduleSettingController::class, 'index']);
        Route::put('settings/schedule', [\App\Http\Controllers\Api\ScheduleSettingController::class, 'update']);

        // ===== Export file management (listed/downloaded/deleted from backup page) =====
        Route::get('exports', [\App\Http\Controllers\Api\ExportController::class, 'index']);
        Route::get('exports/{filename}/download', [\App\Http\Controllers\Api\ExportController::class, 'download'])->where('filename', '.*');
        Route::delete('exports/{filename}', [\App\Http\Controllers\Api\ExportController::class, 'destroy'])->where('filename', '.*');
    });

    // ===== Export (Excel) - super_admin only (admin/backup only)
    Route::middleware('role:super_admin')->group(function () {
        Route::get('export/all', [\App\Http\Controllers\Api\ExportController::class, 'exportAll']);
        Route::get('export/products', [\App\Http\Controllers\Api\ExportController::class, 'exportProducts']);
        Route::get('export/sales', [\App\Http\Controllers\Api\ExportController::class, 'exportSales']);
        Route::get('export/customers', [\App\Http\Controllers\Api\ExportController::class, 'exportCustomers']);
        Route::get('export/inventory', [\App\Http\Controllers\Api\ExportController::class, 'exportInventory']);
        Route::get('export/expenses', [\App\Http\Controllers\Api\ExportController::class, 'exportExpenses']);
        Route::get('export/payroll', [\App\Http\Controllers\Api\ExportController::class, 'exportPayroll']);
    });

    // ===== M10: Accounting & Tax Reports =====
    Route::middleware('role:super_admin')->group(function () {
        Route::get('accounting/chart-of-accounts', [\App\Http\Controllers\Api\AccountingController::class, 'chartOfAccounts']);
        Route::get('accounting/trial-balance', [\App\Http\Controllers\Api\AccountingController::class, 'trialBalance']);
        Route::get('accounting/general-ledger', [\App\Http\Controllers\Api\AccountingController::class, 'generalLedger']);
        Route::get('accounting/tax-report', [\App\Http\Controllers\Api\AccountingController::class, 'taxReport']);
        Route::get('accounting/initial-balance', [\App\Http\Controllers\Api\AccountingController::class, 'initialBalance']);
        Route::get('accounting/accounts/all', [\App\Http\Controllers\Api\AccountingController::class, 'allAccounts']);
        Route::post('accounting/accounts', [\App\Http\Controllers\Api\AccountingController::class, 'storeAccount']);
    });
    Route::middleware('role:super_admin')->group(function () {
        Route::put('accounting/accounts/{id}', [\App\Http\Controllers\Api\AccountingController::class, 'updateAccount']);
        Route::delete('accounting/accounts/{id}', [\App\Http\Controllers\Api\AccountingController::class, 'destroyAccount']);
    });

    // ===== Tier harga (K39): baca semua peran login, tulis admin =====
    Route::get('price-tiers', [\App\Http\Controllers\Api\PriceTierController::class, 'index']);
    Route::put('price-tiers', [\App\Http\Controllers\Api\PriceTierController::class, 'update'])->middleware('role:super_admin');

    // ===== Pengaturan struk (K57): baca semua peran login, tulis admin =====
    Route::get('receipt-settings', [\App\Http\Controllers\Api\ReceiptSettingController::class, 'index']);
    Route::put('receipt-settings', [\App\Http\Controllers\Api\ReceiptSettingController::class, 'update'])->middleware('role:super_admin');

    // ===== Tax Settings (global PPN rate) =====
    // READ is permission-protected; WRITE is super_admin-only.
    // module_pajak_baca granted to kasir, gudang, pegawai via migration.
    Route::get('tax-settings', [\App\Http\Controllers\Api\TaxSettingController::class, 'index'])->middleware('role:permission:module_pajak_baca');
    Route::put('tax-settings', [\App\Http\Controllers\Api\TaxSettingController::class, 'update'])->middleware('role:super_admin');
});

require __DIR__.'/auth.php';