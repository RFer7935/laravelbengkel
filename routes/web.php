<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Inventory\ProductController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\AuditLogController;

Route::get('/', function () {
    return view('pilih-peran');
});

Route::get('/pilih-peran', function () {
    return view('pilih-peran');
})->name('pilih-peran');

Route::get('/masuk', function () {
    return view('masuk');
})->name('masuk');

Route::redirect('/login', '/masuk');

Route::middleware(['auth'])->group(function () {
    Route::get('/dasbor', function () {
        return view('dasbor');
    })->name('dasbor');

    Route::get('/dasbor-kasir', function () {
        return view('dasbor-kasir');
    })->name('dasbor-kasir');

    Route::get('/transaksi-pos', function () {
        return view('transaksi-pos');
    })->name('transaksi-pos');

    // Modul Staf Gudang
    Route::middleware('role:super_admin,gudang')->group(function () {
        Route::get('/dasbor-gudang', function () {
            return view('dasbor-gudang');
        })->name('dasbor-gudang');

        Route::get('/gudang/penerimaan', function () {
            return view('gudang.penerimaan');
        })->name('gudang.penerimaan');

        Route::get('/gudang/rak', function () {
            return view('gudang.rak');
        })->name('gudang.rak');

        Route::get('/gudang/stock-opname', function () {
            return view('gudang.stock-opname');
        })->name('gudang.stock-opname');
    });

    // Modul Kasir - HR & OPEX
    Route::middleware('role:super_admin,kasir')->group(function () {
        Route::get('/kasir/absensi', function () {
            return view('kasir.absensi');
        })->name('kasir.absensi');

        Route::get('/kasir/pengeluaran', function () {
            return view('kasir.pengeluaran');
        })->name('kasir.pengeluaran');
    });

    // Modul Admin - HR & OPEX
    Route::middleware('role:super_admin')->group(function () {
        Route::get('/admin/pegawai', function () {
            return view('admin.pegawai');
        })->name('admin.pegawai');

        Route::get('/admin/pengeluaran', function () {
            return view('admin.pengeluaran');
        })->name('admin.pengeluaran');

        // Modul Admin - Master Data & Pelanggan
        Route::get('/admin/master-data', function () {
            return view('admin.master-data');
        })->name('admin.master-data');

        Route::get('/admin/pelanggan', function () {
            return view('admin.pelanggan');
        })->name('admin.pelanggan');

        Route::get('/admin/laporan', function () {
            return view('admin.laporan');
        })->name('admin.laporan');

        Route::get('/admin/pengaturan', function () {
            return view('admin.pengaturan');
        })->name('admin.pengaturan');

        Route::resource('/admin/users', UserController::class);
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });

    Route::middleware('role:super_admin,kasir')->group(function () {
        Route::resource('/products', ProductController::class)->only(['index', 'show']);
    });

    Route::middleware('role:super_admin,gudang')->group(function () {
        Route::post('/stock/move', [StockController::class, 'move'])->name('stock.move');
        Route::post('/stock/opname', [StockController::class, 'opname'])->name('stock.opname');
    });
});