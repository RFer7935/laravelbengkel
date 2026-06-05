<?php

use Illuminate\Support\Facades\Route;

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

// Modul Kasir - HR & OPEX
Route::get('/kasir/absensi', function () {
    return view('kasir.absensi');
})->name('kasir.absensi');

Route::get('/kasir/pengeluaran', function () {
    return view('kasir.pengeluaran');
})->name('kasir.pengeluaran');

// Modul Admin - HR & OPEX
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






