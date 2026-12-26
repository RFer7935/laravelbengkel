@include('partials.head', ['title' => 'Point of Sale - Bengkel Pro'])
@php $PT = \App\Support\PriceTiers::all(); @endphp
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- SIDEBAR (K99a: mengikuti peran pengguna yang login) -->
    @include('partials.sidebar-universal', ['active' => 'pos'])

    <!-- MAIN CONTENT AREA -->
    <div class="flex-1 flex flex-col min-w-0 min-h-0">
    <main class="flex-1 min-h-0 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-cashier', ['is_pos' => true])

        <!-- ═══════════ VIEW 1: Riwayat Penjualan (landing) ═══════════ -->
        <div id="view-history" class="p-4 sm:p-8">
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]" id="sales-history-section">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                    <div class="flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                        </svg>
                        <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Riwayat Penjualan</h2>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" onclick="openReturnModal()" class="text-[11px] font-bold text-amber-600 hover:text-amber-800 flex items-center gap-1 max-lg:min-h-8 max-lg:min-w-8 max-lg:px-1">
                            Retur
                        </button>
                        <button type="button" onclick="openReturnHistory()" class="text-[11px] font-bold text-amber-600 hover:text-amber-800 flex items-center gap-1 max-lg:min-h-8 max-lg:min-w-8 max-lg:px-1">
                            Riwayat Retur
                        </button>
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('sales-today-body').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="text-[11px] font-bold text-slate-500 hover:text-slate-700 flex items-center gap-1 max-lg:min-h-8 max-lg:min-w-8 max-lg:px-1">
                            Salin Tabel
                        </button>
                        <button type="button" onclick="showView('transaksi')" id="btn-new-transaction" class="bg-[#005D3F] hover:bg-[#004A32] text-white text-xs font-bold px-4 py-2 rounded-xl transition-all cursor-pointer">
                            Transaksi Baru
                        </button>
                    </div>
                </div>

                <div class="flex items-center gap-2 mb-4">
                    <button type="button" id="hist-tab-all" onclick="setHistTab('all')" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer bg-emerald-700 text-white">Semua Transaksi</button>
                    <button type="button" id="hist-tab-pending" onclick="setHistTab('pending')" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer bg-slate-100 text-slate-600">Bon Pending</button>
                    <button type="button" id="hist-tab-kerja" onclick="setHistTab('kerja')" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer bg-slate-100 text-slate-600">Pengerjaan</button>
                </div>

                <!-- Filter: Periode + Kata kunci -->
                <div id="hist-filter-bar" class="flex flex-wrap items-end gap-3 mb-5">
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Periode</label>
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="date" id="hist-date-from" onchange="loadTodaySales()" class="min-w-0 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                            <span class="text-xs text-slate-400 font-semibold">s/d</span>
                            <input type="date" id="hist-date-to" onchange="loadTodaySales()" class="min-w-0 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                        </div>
                    </div>
                    <div class="flex-1 min-w-[12rem]">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Kata Kunci</label>
                        <input type="text" id="hist-q" onkeydown="if(event.key==='Enter'){loadTodaySales();}" placeholder="No transaksi, pelanggan, plat nomor..." class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 placeholder-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Kasir</label>
                        <select id="hist-cashier" onchange="loadTodaySales()" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                            @php $isKasirUser = auth()->user()?->hasRole('kasir') ?? false; @endphp
                            <option value="me" @selected($isKasirUser)>Transaksi saya</option>
                            <option value="all" @selected(! $isKasirUser)>Semua kasir</option>
                        </select>
                    </div>
                    <button type="button" onclick="loadTodaySales()" class="text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 px-4 py-2 rounded-xl cursor-pointer">Cari</button>
                    <button type="button" onclick="resetHistoryFilter()" class="text-xs font-bold text-slate-500 bg-slate-100 hover:bg-slate-200 px-4 py-2 rounded-xl cursor-pointer">Reset</button>
                </div>

                <div id="pending-bon-section" class="hidden overflow-x-auto">
                    <!-- filter daftar tagihan per tanggal jatuh tempo -->
                    <div class="flex flex-wrap items-center gap-2 mb-4">
                        <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Kasir</label>
                        <select id="open-bon-cashier" onchange="reloadOpenBonTab()" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                            <option value="me" @selected($isKasirUser)>Transaksi saya</option>
                            <option value="all" @selected(! $isKasirUser)>Semua kasir</option>
                        </select>
                        <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Jatuh tempo</label>
                        <input type="date" id="pending-due-filter" onchange="loadPendingBons()" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                        <button type="button" onclick="document.getElementById('pending-due-filter').value=''; loadPendingBons()" class="text-xs font-bold text-slate-500 bg-slate-100 hover:bg-slate-200 px-3 py-2 rounded-xl cursor-pointer">Reset</button>
                    </div>
                    <table class="w-full text-xs whitespace-nowrap">
                        <thead>
                            <tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                <th class="text-left pb-3 pr-3">No Bon</th>
                                <th class="text-left pb-3 pr-3">Tanggal</th>
                                <th class="text-left pb-3 pr-3">Pelanggan</th>
                                <th class="text-left pb-3 pr-3">Jatuh Tempo</th>
                                <th class="text-right pb-3 pr-3">Total</th>
                                <th class="text-right pb-3 pr-3">Dibayar</th>
                                <th class="text-right pb-3 pr-3">Sisa</th>
                                <th class="text-right pb-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="pending-bon-body"></tbody>
                    </table>
                </div>

                <div id="pengerjaan-section" class="hidden overflow-x-auto">
                    <div class="flex flex-wrap items-center gap-2 mb-4">
                        <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Kasir</label>
                        <select id="kerja-cashier" onchange="reloadOpenBonTab()" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                            <option value="me" @selected($isKasirUser)>Transaksi saya</option>
                            <option value="all" @selected(! $isKasirUser)>Semua kasir</option>
                        </select>
                    </div>
                    <table class="w-full text-xs whitespace-nowrap">
                        <thead>
                            <tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                <th class="text-left pb-3 pr-3">No Bon</th>
                                <th class="text-left pb-3 pr-3">Masuk</th>
                                <th class="text-left pb-3 pr-3">Motor</th>
                                <th class="text-left pb-3 pr-3">Montir</th>
                                <th class="text-right pb-3 pr-3">Estimasi Total</th>
                                <th class="text-right pb-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="pengerjaan-body"></tbody>
                    </table>
                </div>

                <div id="sales-history-table" class="overflow-x-auto">
                    <table class="w-full text-xs whitespace-nowrap" data-editable data-resource="/api/sales">
                        <thead>
                            <tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                <th class="text-left pb-3 pr-3" data-readonly>No Transaksi</th>
                                <th class="text-left pb-3 pr-3" data-readonly>Tanggal</th>
                                <th class="text-left pb-3 pr-3" data-field="customer_name" data-type="text">Pelanggan</th>
                                <th class="text-left pb-3 pr-3" data-readonly>Montir</th>
                                <th class="text-left pb-3 pr-3" data-readonly>Keterangan</th>
                                <th class="text-right pb-3 pr-3" data-readonly>Total</th>
                                <th class="text-left pb-3 pr-3" data-readonly>Kasir</th>
                                <th class="text-left pb-3 pr-3" data-readonly>Dibuat oleh</th>
                                <th class="text-left pb-3 pr-3" data-readonly>PPN</th>
                                <th class="text-center pb-3 pr-3" data-readonly>Status</th>
                                <th class="text-right pb-3" data-readonly>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="sales-today-body">
                            <tr data-tp-ignore><td colspan="11" class="text-center py-8 text-slate-400">Memuat data...</td></tr>
                        </tbody>
                    </table>
                    <div id="sales-history-pager" class="hidden flex flex-wrap items-center justify-between gap-2 pt-4 text-xs text-slate-500"></div>
                </div>
            </div>
        </div>

        <!-- ═══════════ VIEW 2: Transaksi Baru ═══════════ -->
        <div id="view-transaksi" class="hidden">
        <!-- K92b: banner Mode Ubah Bon -->
        <div id="edit-sale-banner" class="hidden px-4 sm:px-8 pt-4 sm:pt-6">
            <div class="bg-amber-50 border border-amber-300 rounded-2xl px-4 py-3 flex flex-wrap items-center gap-3">
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-extrabold text-amber-800 break-words">Mode Ubah Bon <span id="edit-sale-invoice"></span></p>
                    <p class="text-[11px] text-amber-700">Ubah isi keranjang, lalu tekan Bayar / F9 untuk menyimpan. Isi bon lama akan diganti; pembayaran yang sudah masuk tetap.</p>
                </div>
                <button type="button" onclick="cancelEditSale()" class="shrink-0 text-xs font-bold text-amber-800 bg-white border border-amber-300 hover:bg-amber-100 px-4 py-2 rounded-xl cursor-pointer max-lg:min-h-8">Batal</button>
            </div>
        </div>
        <!-- banner Mode Tambah ke Bon Langganan Aktif -->
        <div id="append-bon-banner" class="hidden px-4 sm:px-8 pt-4 sm:pt-6">
            <div class="bg-sky-50 border border-sky-300 rounded-2xl px-4 py-3 flex flex-wrap items-center gap-3">
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-extrabold text-sky-800 break-words">Mode Tambah Bon <span id="append-bon-type">Langganan</span> <span id="append-bon-invoice"></span></p>
                    <p class="text-[11px] text-sky-700">Item keranjang akan ditambahkan ke bon aktif pelanggan ini saat Bayar/F9. Tanggal pengambilan &amp; jatuh tempo ditanya saat simpan.</p>
                </div>
                <button type="button" onclick="cancelAppendBon()" class="shrink-0 text-xs font-bold text-sky-800 bg-white border border-sky-300 hover:bg-sky-100 px-4 py-2 rounded-xl cursor-pointer max-lg:min-h-8">Batal</button>
            </div>
        </div>
        <!-- TOP BAR: order tab, kasir, montir, grand total -->
        <div id="pos-topbar" class="px-4 sm:px-8 pt-4 sm:pt-6">
            <div class="bg-white border border-slate-100 rounded-3xl p-4 shadow-[0_4px_20px_rgba(15,23,42,0.02)] flex flex-wrap items-center gap-4">
                <div class="flex-1 min-w-0 max-sm:basis-full space-y-3">
                    <div class="flex items-center gap-2 min-w-0">
                        <button type="button" id="btn-back-history" onclick="showView('riwayat')" title="Kembali ke riwayat (Alt+H)" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-600 bg-white border border-slate-200 hover:bg-slate-50 px-4 py-2 rounded-xl cursor-pointer shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" /></svg>
                            Riwayat
                        </button>
                        <div id="tab-headers" class="flex items-center gap-1 overflow-x-auto min-w-0"></div>
                    </div>
                    <div class="flex flex-wrap items-end gap-4">
                        <div>
                            <label for="pos-cashier-select" class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Kasir</label>
                            <select id="pos-cashier-select" onchange="onCashierChange()" class="max-w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                                <option value="">Memuat...</option>
                            </select>
                        </div>
                        <div>
                            <label for="pos-mechanic-select" class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Montir <span class="text-slate-300 font-normal normal-case">(F4)</span></label>
                            <select id="pos-mechanic-select" onchange="onMechanicChange()" class="max-w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                                <option value="">— Tanpa montir —</option>
                            </select>
                        </div>
                        <div>
                            <span class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Lokasi</span>
                            <span id="pos-location-name" class="inline-block text-xs font-bold text-emerald-700 bg-emerald-50 px-3 py-2 rounded-xl">Semua lokasi</span>
                        </div>
                    </div>
                </div>
                <div class="text-right shrink-0 ml-auto max-sm:w-full max-sm:text-left">
                    <span class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Grand Total</span>
                    <span id="pos-topbar-total" class="block text-3xl sm:text-5xl font-black text-emerald-800 font-sans break-all">Rp0</span>
                </div>
            </div>
        </div>

        <!-- Content Body (2-Column Layout) -->
        <div class="p-4 sm:p-8 grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_300px] xl:grid-cols-12 gap-6 items-start">
            
            <!-- LEFT COLUMN: Product Catalog (8/12 width) -->
            <div class="xl:col-span-8 min-w-0 space-y-6 max-lg:order-2">
                

                <!-- BOTTOM ROW: Product Catalog -->
                <!-- Product Catalog Main Card -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    
                    <!-- Search Input + toggle Grid/List -->
                    <div class="flex items-center gap-2 mb-4">
                    <div class="relative flex items-center flex-1 min-w-0">
                        <span class="absolute left-4 text-slate-400">
                            <!-- Search Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.637 10.637Z" />
                            </svg>
                        </span>
                        
                        <input type="text" id="catalog-search" oninput="onSearchCatalog()" onkeydown="handleCatalogKeyDown(event)" placeholder="Cari nama, merek, SKU, barcode..." data-ph-long="Cari nama, merek, SKU, barcode..." data-ph-short="Cari produk..."
                            class="w-full pl-11 pr-12 py-3.5 bg-slate-50/50 border border-slate-100 rounded-2xl placeholder-slate-400 text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                        
                        <button type="button" id="scan-toggle-btn" onclick="toggleScanMode()" title="Mode scan AKTIF — klik untuk nonaktifkan" aria-pressed="true" class="absolute right-2 sm:right-4 max-lg:min-h-8 max-lg:min-w-8 max-lg:flex max-lg:items-center max-lg:justify-center text-emerald-700 hover:text-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-1 rounded-md transition-all">
                            <!-- Barcode/Scanner Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5Z" />
                            </svg>
                        </button>
                    </div>
                    <div class="flex items-center gap-1 shrink-0" role="group" aria-label="Tampilan katalog">
                        <button type="button" id="catalog-view-grid" onclick="setCatalogView('grid')" title="Tampilan kartu (F6)" aria-label="Tampilan kartu" class="p-2.5 rounded-xl border border-slate-200 bg-white text-slate-500 cursor-pointer focus:outline-none focus:ring-1 focus:ring-emerald-600">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25a2.25 2.25 0 0 1-2.25-2.25v-2.25Z" /></svg>
                        </button>
                        <button type="button" id="catalog-view-list" onclick="setCatalogView('list')" title="Tampilan daftar (F6)" aria-label="Tampilan daftar" class="p-2.5 rounded-xl border border-slate-200 bg-white text-slate-500 cursor-pointer focus:outline-none focus:ring-1 focus:ring-emerald-600">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 12h.007v.008H3.75V12Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm-.375 5.25h.007v.008H3.75v-.008Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
                        </button>
                    </div>
                    </div>

                    <!-- K100a: jenis katalog (Ko: produk / jasa / non inventaris tidak dicampur); memfilter product_type di server -->
                    <div id="catalog-type-tabs" class="flex flex-wrap gap-2 mb-3 select-none" role="tablist" aria-label="Jenis katalog">
                        <button type="button" role="tab" data-catalog-type="product" onclick="setCatalogType('product')" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer max-lg:min-h-8">Produk</button>
                        <button type="button" role="tab" data-catalog-type="service" onclick="setCatalogType('service')" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer max-lg:min-h-8">Jasa</button>
                        <button type="button" role="tab" data-catalog-type="non_inventory" onclick="setCatalogType('non_inventory')" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer max-lg:min-h-8">Non-Inventaris</button>
                        <button type="button" role="tab" data-catalog-type="bundle" onclick="setCatalogType('bundle')" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer max-lg:min-h-8">Bundling</button>
                        <select id="catalog-sort" data-searchable data-placeholder="Urut berdasar" onchange="setCatalogSort(this.value)" aria-label="Urut berdasar" class="ml-auto w-40 px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-600 cursor-pointer max-lg:min-h-8 focus:outline-none focus:border-emerald-600">
                            <option value="sku">Urut: Kode Item</option>
                            <option value="name">Urut: Nama Item</option>
                            <option value="category">Urut: Jenis</option>
                            <option value="brand">Urut: Merek</option>
                            <option value="description">Urut: Keterangan</option>
                            <option value="supplier">Urut: Supplier</option>
                            <option value="het">Urut: Harga HET</option>
                        </select>
                        <button type="button" id="catalog-dir" onclick="toggleCatalogDir()" aria-label="Arah urutan" class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-600 cursor-pointer max-lg:min-h-8 focus:outline-none focus:border-emerald-600">Naik</button>
                    </div>

                    <!-- K149: filter Rak / Jenis / Merek (server); membungkus di layar sempit -->
                    <div id="catalog-filters" class="flex flex-wrap items-center gap-2 mb-3">
                        <select id="catalog-f-rack" data-searchable data-placeholder="Semua Rak" onchange="setCatalogFilters()" aria-label="Filter Rak" class="w-full sm:w-40 px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-600 focus:outline-none focus:border-emerald-600"><option value="">Semua Rak</option></select>
                        <select id="catalog-f-category" data-searchable data-placeholder="Semua Jenis" onchange="setCatalogFilters()" aria-label="Filter Jenis" class="w-full sm:w-40 px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-600 focus:outline-none focus:border-emerald-600"><option value="">Semua Jenis</option></select>
                        <select id="catalog-f-brand" data-searchable data-placeholder="Semua Merek" onchange="setCatalogFilters()" aria-label="Filter Merek" class="w-full sm:w-40 px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-600 focus:outline-none focus:border-emerald-600"><option value="">Semua Merek</option></select>
                        <button type="button" onclick="resetCatalogFilters()" class="px-3 py-2 rounded-xl text-xs font-bold text-slate-500 hover:text-slate-700 bg-slate-100 hover:bg-slate-200 cursor-pointer max-lg:min-h-8">Reset filter</button>
                    </div>

                    <!-- Category Pills -->
                    <div id="category-pills" class="flex gap-2 overflow-x-auto pb-2 mb-5 select-none">
                        <!-- Loaded dynamically -->
                    </div>

                    <!-- Product Grid (2 columns matching layout) -->
                    <div id="catalog-grid" class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                        <!-- Loaded dynamically -->
                    </div>

                    <!-- Product List (mode daftar, tanpa HPP) -->
                    <div id="catalog-list" class="hidden overflow-x-auto"></div>

                    <!-- Catalog Pager (24 produk per halaman) -->
                    <div id="catalog-pager" class="hidden mt-5 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500"></div>
                </div>

            </div> <!-- End of LEFT COLUMN -->

            <!-- RIGHT COLUMN: Shopping Cart & Totals (4/12 width) -->
            <div class="xl:col-span-4 min-w-0 space-y-6 max-lg:contents">
                
                <!-- Shopping Cart Card -->
                {{-- K98b/K133: di bawah lg kartu keranjang "melebur" (contents); HP: keranjang paling atas (K133), lalu pelanggan + pembayaran (K98b), katalog terakhir --}}
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] max-lg:contents">
                    <div id="pos-cart-part" class="max-lg:order-first max-lg:bg-white max-lg:border max-lg:border-slate-100 max-lg:rounded-3xl max-lg:p-6 max-lg:pb-0 max-lg:shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <div class="flex items-center justify-between mb-6 max-lg:mb-3">
                        <div class="flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.116 60.116 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
                            </svg>
                            <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Keranjang Belanja</h2>
                        </div>
                        <div class="flex gap-2">
                            <button onclick="triggerVoid()" class="inline-flex items-center gap-1 text-[11px] font-bold text-red-600 hover:text-red-700 transition-colors focus:outline-none max-lg:min-h-8 max-lg:min-w-8 max-lg:px-1">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" />
                                </svg>
                                <span>Void</span>
                            </button>
                            <button onclick="clearCart()" class="inline-flex items-center gap-1 text-[11px] font-bold text-slate-500 hover:text-slate-600 transition-colors focus:outline-none max-lg:min-h-8 max-lg:min-w-8 max-lg:px-1">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                </svg>
                                <span>Bersihkan</span>
                            </button>
                        </div>
                    </div>

                    <!-- Cart Item List -->
                    <div id="cart-items-container" class="space-y-4 mb-6 max-lg:mb-3">
                        <!-- Populated dynamically -->
                    </div>

                    </div> <!-- End of #pos-cart-part -->

                    <div id="pos-pay-part" class="max-lg:order-1 max-lg:bg-white max-lg:border max-lg:border-slate-100 max-lg:rounded-3xl max-lg:p-6 max-lg:shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <!-- Informasi Pelanggan (di dalam keranjang, di bawah daftar item) -->
                    <div id="pos-customer-card" class="border-t border-slate-100 pt-5 mb-6 max-lg:border-t-0 max-lg:pt-0">
                    <div class="flex items-center gap-2 mb-6">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                        </svg>
                        <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Informasi Pelanggan</h2>
                    </div>

                    <!-- Tabs -->
                    <div class="flex border-b border-slate-100 mb-5 text-xs font-bold text-slate-400 whitespace-nowrap -mx-6 px-6 overflow-x-auto">
                        @if($PT[1]['active'])<button id="tab-umum" onclick="switchPriceTier('umum')" class="flex-1 shrink-0 pb-2.5 pl-4 pr-4 border-b-2 border-transparent text-slate-500 focus:outline-none transition-colors">{{ $PT[1]['label'] }}</button>@endif
                        @if($PT[2]['active'])<button id="tab-bengkel" onclick="switchPriceTier('bengkel')" class="flex-1 shrink-0 pb-2.5 pl-4 pr-4 border-b-2 border-transparent text-slate-500 focus:outline-none hover:text-slate-600 transition-colors">{{ $PT[2]['label'] }}</button>@endif
                        @if($PT[3]['active'])<button id="tab-langganan" onclick="switchPriceTier('langganan')" class="flex-1 shrink-0 pb-2.5 pl-4 pr-4 border-b-2 border-transparent text-slate-500 focus:outline-none hover:text-slate-600 transition-colors">{{ $PT[3]['label'] }}</button>@endif
                        @if($PT[4]['active'])<button id="tab-dealer" onclick="switchPriceTier('dealer')" class="flex-1 shrink-0 pb-2.5 pl-4 pr-4 border-b-2 border-transparent text-slate-500 focus:outline-none hover:text-slate-600 transition-colors">{{ $PT[4]['label'] }}</button>@endif
                    </div>

                    <!-- Inputs -->
                    <div class="space-y-4">
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Nama Pelanggan</label>
                            <input type="text" id="pos-customer-name" placeholder="Contoh: Budi Santoso" 
                                class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 transition-all">
                        </div>
                        <!-- Customer Picker (search + dropdown) -->
                        <div id="pos-customer-picker" class="relative">
                            <input type="text" id="pos-customer-search" placeholder="Cari pelanggan..."
                                oninput="onCustomerSearch()"
                                class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 transition-all">
                            <button type="button" id="pos-customer-clear" onclick="clearCustomer()"
                                class="absolute right-3 max-lg:right-0 top-1/2 -translate-y-1/2 hidden text-slate-400 hover:text-slate-600 focus:outline-none max-lg:p-2.5">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                            <div id="customer-dropdown" class="hidden absolute z-20 mt-1 w-full bg-white border border-slate-200 rounded-xl shadow-lg max-h-48 overflow-y-auto">
                                <!-- matching customers rendered here -->
                            </div>
                        </div>
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Plat Nomor</label>
                            <input type="text" id="pos-plate-number" placeholder="Contoh: B 1234 ABC" required
                                class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-emerald-600 tracking-wider">
                        </div>
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">No. Telepon <span class="text-slate-300 font-normal normal-case">(opsional)</span></label>
                            <input type="tel" id="pos-phone" placeholder="Contoh: 0812-3456-7890"
                                class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 transition-all">
                        </div>
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Jenis Motor <span class="text-rose-500">*</span></label>
                            <input type="text" id="pos-motor-type" placeholder="Contoh: Honda Vario 150" required
                                class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-700 placeholder-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 transition-all">
                        </div>
                    </div>
                    </div>

                    <!-- Totals and discount section -->
                    <div class="border-t border-slate-100 pt-5 space-y-3.5 text-xs font-semibold text-slate-500 font-sans">
                        <div class="flex justify-between">
                            <span>Subtotal</span>
                            <span id="cart-subtotal" class="text-slate-800 font-bold">Rp0</span>
                        </div>
                         <div class="flex justify-between items-center">
                             <span>Diskon Global</span>
                             <div class="flex items-center gap-1.5">
                                 <span class="text-slate-400 font-medium">-</span>
                                 <input type="number" id="cart-global-discount" autocomplete="off" oninput="clampGlobalDiscount(this); updateTotals()" value="0" min="0" class="w-24 max-lg:min-h-8 bg-slate-100 text-slate-700 text-center rounded py-1 px-1 border-0 focus:outline-none focus:ring-1 focus:ring-emerald-600 font-bold">
                                 <select id="cart-global-discount-type" autocomplete="off" oninput="document.getElementById('cart-global-discount').value = 0; updateTotals()" class="w-12 max-lg:w-14 max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded text-slate-700 text-[10px] font-bold focus:outline-none focus:border-emerald-600 focus:bg-white">
                                     <option value="percentage">%</option>
                                     <option value="fixed">Rp</option>
                                 </select>
                             </div>
                         </div>
                        <div class="flex justify-between items-center">
                            <span>Pajak</span>
                            <select id="cart-tax-mode" onchange="setTaxMode(this.value)" class="max-lg:min-h-8 bg-white border border-slate-200 rounded-lg px-2 py-1 text-[11px] font-bold text-slate-700 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                                <option value="none" selected>Tanpa Pajak</option>
                                <option value="exclude">Exclude (tambah)</option>
                                <option value="include">Include (sudah termasuk)</option>
                            </select>
                        </div>
                        <div class="flex justify-between">
                            <span id="cart-tax-label">Pajak (11%)</span>
                            <span id="cart-tax" class="text-slate-800 font-bold">Rp0</span>
                        </div>
                        <!-- K203b: PPN nol padahal mode Include/Exclude dipilih: jelaskan, bukan diam -->
                        <div id="cart-tax-hint" class="hidden text-[10px] font-semibold text-amber-600 leading-snug"></div>

                        <!-- K100a: saklar PPN jasa per transaksi; tampil hanya bila keranjang berisi item Jasa (atau bon lama ber-Biaya Jasa) -->
                        <div id="pos-service-taxable-row" class="flex items-center gap-2" style="display:none;">
                            <input type="checkbox" id="pos-service-taxable" checked class="w-4 h-4 text-emerald-600 border-slate-300 rounded focus:ring-emerald-600">
                            <label class="text-[11px] font-semibold text-slate-600" for="pos-service-taxable">Kenakan PPN pada jasa</label>
                        </div>

                        <!-- Biaya Jasa lama (hanya bon lama saat Ubah Bon; bon baru memakai item Jasa) -->
                        <div id="cart-service-row" class="hidden flex justify-between">
                            <span id="cart-service-label" class="text-slate-600">Biaya Jasa:</span>
                            <span id="cart-service" class="text-slate-800 font-bold">Rp0</span>
                        </div>
                        
                        <div class="border-t border-slate-100 pt-4 flex justify-between items-baseline">
                            <span class="text-sm font-bold text-slate-800">Total</span>
                            <span id="cart-total" class="text-2xl font-black text-emerald-800 font-sans">Rp0</span>
                        </div>
                    </div>

                    <!-- Payment Methods (4 items + split) -->
                    <div class="grid grid-cols-2 gap-2 mt-6 font-sans">
                        <div id="pay-tunai" onclick="setPaymentMethod('Tunai')" class="border-2 border-emerald-600 bg-emerald-50/20 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700 mb-1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5h16.5M5.25 7.5h13.5m-12 9h10.5M5.25 10.5h13.5m-13.5 3h13.5m-6 3h.008v.008H12v-.008Z" />
                            </svg>
                            <span class="text-xs font-bold text-slate-800">Tunai</span>
                        </div>
                        <div id="pay-qris" onclick="setPaymentMethod('QRIS')" class="border border-slate-200 bg-white hover:border-slate-300 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all" title="Dibayar lewat mesin EDC toko, aplikasi hanya mencatat">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-slate-500 mb-1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5Z" />
                            </svg>
                            <span class="text-xs font-bold text-slate-600">QRIS</span>
                        </div>
                        <div id="pay-debit" onclick="setPaymentMethod('Debit')" class="border border-slate-200 bg-white hover:border-slate-300 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-slate-500 mb-1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 0 0 3-3V8a3 3 0 0 0-3-3H6a3 3 0 0 0-3 3v8a3 3 0 0 0 3 3Z" />
                            </svg>
                            <span class="text-xs font-bold text-slate-600">Debit</span>
                        </div>
                        <div id="pay-kredit" onclick="setPaymentMethod('Kredit')" class="border border-slate-200 bg-white hover:border-slate-300 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-slate-500 mb-1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-5.625-12h14.25c.621 0 1.125.504 1.125 1.125v17.25c0 .621-.504 1.125-1.125 1.125H4.125c-.621 0-1.125-.504-1.125-1.125V3.375c0-.621.504-1.125 1.125-1.125Z" />
                            </svg>
                            <span class="text-xs font-bold text-slate-600">Kredit</span>
                        </div>
                    </div>

                    <!-- Split Payment Button -->
                    <button type="button" onclick="openSplitPayment()" class="w-full mt-2 text-[11px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 py-2 rounded-xl transition-all cursor-pointer flex items-center justify-center gap-1">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                        <span>Split Pembayaran</span>
                    </button>
                    <div id="split-summary" class="hidden mt-2 text-[10px] font-semibold text-slate-500 p-2 bg-slate-50 rounded-xl"></div>

                    <!-- Mode Beli / Pasang Sekalian -->
                    <div class="mt-4">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Mode Transaksi</label>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" onclick="setMode('purchase')" id="btn-mode-purchase" class="mode-btn bg-white border-2 border-slate-200 hover:border-emerald-600 text-slate-700 py-3 rounded-xl text-xs font-bold focus:outline-none focus:ring-1 focus:ring-emerald-600 transition-all">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 inline mb-1 mr-1"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v9a2 2 0 002 2z"/></svg>
                                Beli Langsung
                            </button>
                            <button type="button" onclick="setMode('install')" id="btn-mode-install" class="mode-btn bg-white border-2 border-slate-200 hover:border-emerald-600 text-slate-700 py-3 rounded-xl text-xs font-bold focus:outline-none focus:ring-1 focus:ring-emerald-600 transition-all">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 inline mb-1 mr-1"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877m0 0A1.56 1.56 0 0113.5 10.12L9.3 5.92a2.25 2.25 0 00-.624 1.1L7.5 14.25a3 3 0 003.14 3.14l.78-1.02z"/><path stroke-linecap="round" stroke-linejoin="round" d="M9.17 15.17L13.5 11.25a1.5 1.5 0 112.12 2.12l-4.35 4.35"/></svg>
                                Pasang Sekalian
                            </button>
                        </div>
                    </div>

                    <!-- Bon Status & Catatan -->
                    <div class="mt-4 space-y-3 border-t border-slate-100 pt-4">
                        {{-- K56: Lunas/Pending dipilih di jendela Proses Pembayaran --}}
                        <input type="hidden" id="pos-bon-status" value="lunas">
                        <input type="hidden" id="pos-down-payment" value="0">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Catatan Bon</label>
                            <textarea id="pos-notes" rows="2" placeholder="Catatan tambahan..." class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-700 placeholder-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"></textarea>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="mt-6 font-sans">
                        <button type="button" onclick="processCheckout()" class="w-full bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3.5 px-4 rounded-xl flex items-center justify-center gap-2 shadow-lg shadow-emerald-950/15 hover:shadow-xl hover:shadow-emerald-950/20 hover:-translate-y-0.5 active:translate-y-0 transition-all duration-200 cursor-pointer">
                            <!-- Process payment / checkout icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-5.625-12h14.25c.621 0 1.125.504 1.125 1.125v17.25c0 .621-.504 1.125-1.125 1.125H4.125c-.621 0-1.125-.504-1.125-1.125V3.375c0-.621.504-1.125 1.125-1.125Z" />
                            </svg>
                            <span>Proses Pembayaran</span>
                        </button>
                    </div>
                    </div> <!-- End of #pos-pay-part -->

                </div>

            </div>

        </div>

        </div> <!-- End of #view-transaksi -->
    </main>

        <!-- Bilah petunjuk pintasan (seperti footer iPos) -->
        <div id="pos-hint-wrap" class="hidden shrink-0">
        <div id="pos-hint-bar" class="max-lg:hidden land:hidden shrink-0 bg-white border-t border-slate-100 px-4 xl:px-8 py-2 text-[11px] font-semibold text-slate-500 flex flex-nowrap overflow-hidden whitespace-nowrap gap-3 xl:gap-4">
            <span><b class="text-slate-700">F2</b> Cari barang</span>
            <span><b class="text-slate-700">F3</b> Pelanggan</span>
            <span><b class="text-slate-700">F4</b> Montir</span>
            <span class="max-xl:hidden"><b class="text-slate-700">F6</b> Grid/Daftar</span>
            <span><b class="text-slate-700">F7</b> Ganti nama order</span>
            <span><b class="text-slate-700">F8</b> Order baru</span>
            <span><b class="text-slate-700">F9</b> / <b class="text-slate-700">End</b> Bayar</span>
            <span class="max-xl:hidden"><b class="text-slate-700">Esc</b> Tutup</span>
            <span class="max-xl:hidden"><b class="text-slate-700">Alt+H</b> Riwayat</span>
        </div>
        </div>
    </div>

    <!-- SPLIT PAYMENT MODAL -->
    <div id="split-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-sm rounded-[2rem] shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto border border-slate-100 scale-95 transition-all duration-300">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center">
                <h3 class="text-sm font-extrabold text-slate-800">Split Pembayaran</h3>
                <button onclick="closeSplitPayment()" class="text-slate-400 hover:text-slate-600 max-lg:min-h-8 max-lg:min-w-8">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="p-6 space-y-4">
                <div class="text-xs text-slate-500 font-semibold">Total: <span id="split-total-display" class="font-black text-slate-800">Rp0</span></div>
                <div class="space-y-2" id="split-entries">
                    <div class="split-entry flex items-center gap-2 bg-slate-50 p-3 rounded-xl">
                        <select class="split-method bg-white border border-slate-200 rounded-lg px-2 py-2 text-xs font-semibold focus:outline-none focus:border-emerald-600">
                            <option value="cash">Tunai</option>
                            <option value="qris">QRIS</option>
                            <option value="debit">Debit</option>
                            <option value="kredit">Kredit</option>
                        </select>
                        <input type="text" inputmode="numeric" data-rupiah class="split-amount w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-xs font-semibold text-right focus:outline-none focus:border-emerald-600" placeholder="0">
                        <button onclick="removeSplitEntry(this)" class="text-rose-500 hover:text-rose-700 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>
                <button onclick="addSplitEntry()" class="text-[11px] font-bold text-emerald-700 hover:text-emerald-800 flex items-center gap-1">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                    Tambah metode bayar
                </button>
                <div id="split-remaining" class="text-xs font-bold text-center"></div>
            </div>
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                <button onclick="closeSplitPayment()" class="px-4 py-2 max-lg:min-h-9 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-xl transition-colors cursor-pointer">Batal</button>
                <button onclick="applySplitPayment()" class="bg-[#005D3F] hover:bg-[#004A32] text-white px-5 py-2 text-xs font-bold rounded-xl transition-all shadow-md cursor-pointer">Terapkan Split</button>
            </div>
        </div>
    </div>

    <!-- RETUR PRODUK DARI KONSUMEN (B2) MODAL -->
    <div id="return-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-3xl rounded-[2rem] shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto border border-slate-100 scale-95 transition-all duration-300">
            <!-- Modal Header -->
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-amber-50/30">
                <div class="flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5 text-amber-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3M16 7V4a4 4 0 0 0-8 0v3m4 0h.01M7 20h10a2 2 0 0 0 2-2v-5H5v5a2 2 0 0 0 2 2z"/>
                    </svg>
                    <h3 class="text-sm font-extrabold text-amber-900 uppercase tracking-wide">Retur dari Konsumen</h3>
                </div>
                <button onclick="closeReturnModal()" class="text-slate-400 hover:text-slate-600 transition-colors max-lg:p-2.5 max-lg:-m-2.5">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="p-6 space-y-4">
                <!-- Pencarian Invoice -->
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Cari Invoice / Struk</label>
                    <div class="flex gap-2">
                        <input type="text" id="return-invoice-search" placeholder="Masukkan nomor invoice..." class="flex-1 bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-700 placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600 transition-all">
                        <button onclick="searchSaleForReturn()" class="bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center justify-center cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5 mr-1"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 1116.65 16.65 7.5 7.5 0 0112 19.5a7.5 7.5 0 017.5-7.5 7.5 7.5 0 01-1.85 5.15z"/></svg>
                            Cari
                        </button>
                    </div>
                </div>

                <!-- Hasil Pencarian -->
                <div id="return-search-results" class="space-y-2 max-h-40 overflow-y-auto">
                    <div class="text-[11px] text-slate-400">Masukkan nomor invoice untuk mencari transaksi.</div>
                </div>

                <!-- Item yang dapat diretur -->
                <div id="return-items-section" class="hidden">
                    <div class="border-t border-slate-100 pt-4">
                        <div class="flex justify-between items-center mb-3">
                            <h4 class="text-xs font-bold text-slate-800">Baris yang Dapat Diretur</h4>
                            <div id="return-sale-info" class="text-[10px] text-slate-500"></div>
                        </div>
                        <div id="return-items-container" class="space-y-2 max-h-64 overflow-y-auto">
                        </div>
                    </div>
                </div>

                <!-- Alasan retur -->
                <div id="return-reason-section" class="hidden">
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Alasan Retur</label>
                    <textarea id="return-reason" rows="2" placeholder="Barang tidak sesuai..." class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600"></textarea>
                </div>
            </div>

            <!-- Modal Actions -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                <button onclick="closeReturnModal()" class="px-4 py-2 max-lg:min-h-9 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Batal
                </button>
                <button onclick="submitReturn()" class="bg-amber-600 hover:bg-amber-700 text-white px-5 py-2 max-lg:min-h-9 text-xs font-bold rounded-xl flex items-center gap-1 transition-all shadow-md cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3M16 7V4a4 4 0 0 0-8 0v3m4 0h.01M7 20h10a2 2 0 0 0 2-2v-5H5v5a2 2 0 0 0 2 2z"/></svg>
                    Proses Retur
                </button>
            </div>
        </div>
    </div>

    <!-- K162: RIWAYAT RETUR DARI KONSUMEN -->
    <div id="return-history-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-5xl rounded-[2rem] shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-amber-50/30">
                <h3 class="text-sm font-extrabold text-amber-900 uppercase tracking-wide">Riwayat Retur dari Konsumen</h3>
                <button type="button" onclick="closeReturnHistory()" class="text-slate-400 hover:text-slate-600 transition-colors max-lg:p-2.5 max-lg:-m-2.5" aria-label="Tutup">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="p-6 space-y-4">
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Periode</label>
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="date" id="rh-date-from" onchange="loadReturnHistory()" class="min-w-0 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700">
                            <span class="text-xs text-slate-400 font-semibold">s/d</span>
                            <input type="date" id="rh-date-to" onchange="loadReturnHistory()" class="min-w-0 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700">
                        </div>
                    </div>
                    <div class="flex-1 min-w-[12rem]">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Cari No. Bon / Pelanggan / No. Retur</label>
                        <input type="text" id="rh-q" onkeydown="if(event.key==='Enter'){loadReturnHistory();}" placeholder="INV-..., nama pelanggan, atau #12" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 placeholder-slate-400">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Kasir</label>
                        <select id="rh-cashier" onchange="loadReturnHistory()" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700">
                            <option value="all">Semua kasir</option>
                            <option value="me">Retur saya</option>
                        </select>
                    </div>
                    <button type="button" onclick="loadReturnHistory()" class="text-xs font-bold text-amber-700 bg-amber-50 border border-amber-200 hover:bg-amber-100 px-4 py-2 rounded-xl cursor-pointer">Cari</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                <th class="text-left pb-3 pr-3">Tanggal</th>
                                <th class="text-left pb-3 pr-3">No. Retur</th>
                                <th class="text-left pb-3 pr-3">No. Bon Asal</th>
                                <th class="text-left pb-3 pr-3">Pelanggan</th>
                                <th class="text-left pb-3 pr-3">Barang</th>
                                <th class="text-right pb-3 pr-3">Nilai Retur</th>
                                <th class="text-left pb-3 pr-3">Alasan</th>
                                <th class="text-left pb-3 pr-3">Kasir</th>
                                <th class="text-right pb-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="rh-body"><tr data-tp-ignore><td colspan="9" class="text-center py-8 text-slate-400">Memuat...</td></tr></tbody>
                    </table>
                </div>
                <div id="rh-pager" class="hidden flex flex-wrap items-center justify-between gap-2 pt-2 text-xs text-slate-500"></div>
            </div>
        </div>
    </div>

    <!-- PREMIUM THERMAL RECEIPT MODAL -->
    <div id="receipt-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 max-sm:p-2">
        <div class="bg-white w-full max-w-4xl rounded-[2rem] shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto border border-slate-100 flex flex-col scale-95 transition-all duration-300">
            <!-- Modal Header -->
            <div class="px-6 pt-6 pb-3 flex justify-between items-center border-b border-slate-100">
                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Bon Penjualan (pratinjau)</span>
                <button onclick="closeReceiptModal()" class="text-slate-400 hover:text-slate-600 transition-colors max-lg:p-2.5 max-lg:-m-2.5">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <!-- Thermal Ticket content -->
            <div class="p-6 max-sm:p-2 overflow-y-auto max-h-[450px]" id="receipt-print-area">
                <div id="receipt-sim-ticket" class="mx-auto max-w-full border border-slate-200 bg-amber-50/10 p-5 max-sm:p-2 rounded-2xl font-mono text-[11px] text-slate-700 space-y-4 shadow-inner">
                    <div class="text-center border-b border-dashed border-slate-300 pb-3">
                        <div id="receipt-sim-head"></div>
                    </div>
                    
                    <div class="space-y-1 text-[10px]">
                        <div class="flex justify-between"><span>No. Invoice:</span><span id="rec-invoice" class="font-bold">Belum tersimpan</span></div>
                        <div class="flex justify-between"><span>Tanggal:</span><span id="rec-date" class="font-bold">-</span></div>
                        <div class="flex justify-between"><span>Kasir:</span><span id="rec-cashier" class="font-bold">-</span></div>
                        <div class="flex justify-between"><span>Pelanggan:</span><span id="rec-customer" class="font-bold">Umum (Eceran)</span></div>
                        <div class="flex justify-between"><span>No. Telp:</span><span id="rec-phone" class="font-bold">-</span></div>
                        <div class="flex justify-between"><span>Plat Nomor:</span><span id="rec-plate" class="font-bold uppercase">B 1234 ABC</span></div>
                        <div class="flex justify-between"><span>Jenis Motor:</span><span id="rec-motor">Honda Vario 150</span></div>
                        <div class="flex justify-between"><span>Pegawai:</span><span id="rec-mechanic" class="font-bold">-</span></div>
                    </div>
                    
                    <div class="border-t border-b border-dashed border-slate-300 py-3 overflow-x-auto" id="rec-items-screen"></div>
                    <!-- struk thermal 58mm: baris ringkas ini dibaca reprintReceipt(), tidak tampil di layar -->
                    <div class="hidden" id="rec-items-list"></div>
                    
                    <div class="space-y-1 text-right">
                        <div class="flex justify-between"><span>Subtotal:</span><span id="rec-subtotal">Rp0</span></div>
                        <div class="flex justify-between text-rose-600"><span id="rec-discount-label">Diskon:</span><span id="rec-discount">Rp0</span></div>
                        <div id="rec-tax-row" class="flex justify-between"><span id="rec-tax-label">Pajak (11%):</span><span id="rec-tax">Rp0</span></div>
                        <div id="rec-service-row" class="hidden flex justify-between"><span id="rec-service-label">Biaya Jasa:</span><span id="rec-service" class="text-emerald-600">Rp0</span></div>
                        <div class="flex justify-between text-xs font-black text-slate-800 pt-1 border-t border-slate-200">
                            <span>TOTAL:</span><span id="rec-total" class="text-emerald-800">Rp0</span>
                        </div>
                    </div>

                    <div class="border-t border-dashed border-slate-300 pt-3 space-y-2">
                        <div class="flex justify-between items-center">
                            <span>Metode:</span>
                            <span class="font-bold animate-pulse text-emerald-800" id="rec-payment-method">Tunai</span>
                        </div>
                        <div id="rec-split-detail" class="hidden text-[10px] text-slate-500 space-y-0.5"></div>
                        <div class="flex justify-between items-center">
                            <span>Status Bon:</span>
                            <span class="flex items-center gap-1">
                                <button type="button" id="rec-btn-lunas" onclick="setReceiptBon('lunas')" class="px-3 py-1 rounded-lg text-[10px] font-extrabold bg-emerald-700 text-white cursor-pointer">Lunas</button>
                                <button type="button" id="rec-btn-pending" onclick="setReceiptBon('pending')" class="px-3 py-1 rounded-lg text-[10px] font-extrabold bg-slate-100 text-slate-600 cursor-pointer">Pending</button>
                                <span id="rec-bon-status" class="hidden">Lunas</span>
                            </span>
                        </div>
                        <div class="flex justify-between items-center" id="rec-due-row" style="display:none">
                            <span>Jatuh Tempo:</span>
                            <input type="date" id="rec-due-date" class="w-32 text-right bg-white border border-slate-300 rounded px-1.5 py-0.5 text-[11px] font-bold focus:outline-none focus:ring-1 focus:ring-emerald-600">
                        </div>
                        <div class="flex justify-between items-center" id="rec-dp-row">
                            <span>Uang Muka:</span>
                            <span id="rec-down-payment" class="font-bold text-slate-800">Rp0</span>
                        </div>
                        <div class="flex justify-between items-center" id="rec-balance-row">
                            <span>Kurang:</span>
                            <span id="rec-balance-due" class="font-bold text-rose-600">Rp0</span>
                        </div>
                        <div class="flex justify-between items-center" id="rec-cash-paid-row">
                            <span>Bayar (Rp):</span>
                            <input type="text" inputmode="numeric" data-rupiah id="receipt-cash-paid" oninput="calculateReceiptChange()" placeholder="Contoh: 150000" class="w-24 text-right bg-white border border-slate-300 rounded px-1.5 py-0.5 text-[11px] font-bold focus:outline-none focus:ring-1 focus:ring-emerald-600">
                        </div>
                        <div class="flex justify-between items-center text-xs font-bold text-slate-800" id="rec-change-row">
                            <span>Kembalian:</span>
                            <span id="receipt-change" class="text-emerald-700">Rp0</span>
                        </div>
                        <div id="rec-notes-row" class="hidden border-t border-dashed border-slate-200 pt-2">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Catatan</span>
                            <p id="rec-notes" class="text-[10px] text-slate-600 mt-1 italic"></p>
                        </div>
                    </div>

                    <div id="receipt-sim-foot" class="text-center text-[10px] text-slate-400 pt-2 border-t border-dashed border-slate-200"></div>
                </div>
            </div>
            <!-- Modal Actions -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex flex-wrap justify-between gap-2">
                <div class="flex flex-wrap gap-2">
                    <button onclick="closeReceiptModal()" class="px-4 py-2 max-lg:min-h-9 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                        Batal
                    </button>
                    <button onclick="reprintReceipt()" title="Cetak pratinjau sebelum transaksi disimpan (tanpa nomor invoice)" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold rounded-xl transition-colors flex items-center gap-1 cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.02 48.02 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z"/></svg>
                        Pratinjau (belum tersimpan)
                    </button>
                </div>
                <button onclick="submitReceiptCheckout()" class="bg-[#005D3F] hover:bg-[#004A32] text-white px-5 py-2 text-xs font-bold rounded-xl flex items-center gap-1 transition-all shadow-md cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                    </svg>
                    <span>Simpan Transaksi</span>
                </button>
            </div>
        </div>
    </div>

    <!-- SALE PREVIEW MODAL (read-only nota) -->
    <div id="sale-preview-modal" class="hidden fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeSalePreview()">
        <div class="bg-white w-full max-w-4xl rounded-[2rem] shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto border border-slate-100 flex flex-col">
            <div class="px-6 pt-5 pb-3 flex justify-between items-center border-b border-slate-100">
                <span id="sale-preview-title" class="text-xs font-bold text-slate-800 uppercase tracking-wider">Preview Nota</span>
                <button onclick="closeSalePreview()" class="text-slate-400 hover:text-slate-600 max-lg:min-h-8 max-lg:min-w-8">✕</button>
            </div>
            <div class="p-6 overflow-y-auto max-h-[60vh]" id="sale-preview-body"></div>
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                <button onclick="closeSalePreview()" class="px-4 py-2 max-lg:min-h-9 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-xl">Tutup</button>
                <button id="sale-preview-pdf" onclick="savePreviewSalePdf()" class="px-4 py-2 max-lg:min-h-9 bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold rounded-xl">Simpan PDF</button>
                <button onclick="printPreviewSale()" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl">Cetak</button>
            </div>
        </div>
    </div>

    <!-- VOID TRANSACTION MODAL -->
    <div id="pending-pay-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-sm rounded-3xl p-6 space-y-4 max-h-[calc(100dvh-2rem)] overflow-y-auto">
            <h3 class="text-sm font-extrabold text-slate-800" id="pending-pay-title">Lunasi Bon</h3>
            <div>
                <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Jumlah Bayar (Rp)</label>
                <input type="text" inputmode="numeric" data-rupiah id="pending-pay-amount" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
            </div>
            <div>
                <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5">Diterima di</label>
                <select id="pending-pay-account" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    <option value="1-1110">Kas Kecil (tunai)</option>
                    <option value="1-1120">Bank BCA (debit/QRIS/transfer)</option>
                </select>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('pending-pay-modal').classList.add('hidden')" class="px-4 py-2 max-lg:min-h-9 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-xl cursor-pointer">Batal</button>
                <button type="button" onclick="submitPendingPayment()" class="px-4 py-2 bg-[#005D3F] hover:bg-[#004A32] text-white text-xs font-bold rounded-xl cursor-pointer">Bayar</button>
            </div>
        </div>
    </div>

    <div id="void-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-sm rounded-[2rem] shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto border border-slate-100 scale-95 transition-all duration-300">
            <!-- Modal Header -->
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-rose-50/30">
                <div class="flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5 text-rose-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0-10.03V12m0 0v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                    <h3 class="text-sm font-extrabold text-rose-900 uppercase tracking-wide">Otorisasi Void POS</h3>
                </div>
                <button onclick="closeVoidModal()" class="text-slate-400 hover:text-slate-600 transition-colors max-lg:p-2.5 max-lg:-m-2.5">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <!-- Modal Body -->
            <div class="p-6 space-y-4">
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">PIN Otorisasi Kasir / Owner</label>
                    <input type="password" id="void-pin" placeholder="PIN otorisasi admin"
                        class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-rose-600 text-center tracking-widest">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Item & Status Kerusakan</label>
                    <div id="void-items-container" class="space-y-2"></div>
                    <p class="text-[10px] text-slate-400 mt-1.5">Barang yang dicentang Rusak tidak kembali ke stok; masuk daftar Barang Rusak (Retur) untuk diretur ke supplier atau dibuang.</p>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Alasan Pembatalan (Void Reason)</label>
                    <textarea id="void-reason" rows="3" placeholder="Tulis alasan pembatalan..." required
                        class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-rose-600"></textarea>
                </div>
            </div>
            <!-- Modal Actions -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                <button onclick="closeVoidModal()" class="px-4 py-2 max-lg:min-h-9 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Batal
                </button>
                <button onclick="submitVoidTransaction()" class="bg-rose-600 hover:bg-rose-700 text-white px-5 py-2 text-xs font-bold rounded-xl flex items-center gap-1 transition-all shadow-md cursor-pointer">
                    <span>Konfirmasi Void</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Toast Alert -->
    <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
        <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
        <span id="toast-message" class="text-sm font-semibold">Tindakan berhasil!</span>
    </div>

    <script>
    // P4: placeholder pencarian pendek di HP supaya tidak terpotong
    (function () {
        var el = document.getElementById('catalog-search'), mq = window.matchMedia('(max-width: 639px)');
        function fit() { if (el) el.placeholder = mq.matches ? el.dataset.phShort : el.dataset.phLong; }
        fit(); mq.addEventListener('change', fit);
    })();
    </script>

    <!-- SweetAlert duplikasi item harus di atas modal Detail Produk (z-9990) -->
    <style>.swal-pos-top { z-index: 10000 !important; }</style>
    @include('partials.modal-faktur') {{-- K208: popup Harga Modal Faktur --}}
    <!-- K96b: modal Detail / Riwayat / Kartu Stok produk (kasir tidak punya akses halaman gudang) -->
    <div id="pos-product-modal" class="fixed inset-0 z-[9990] hidden bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4" onclick="if(event.target===this)closePosProductModal()">
        <div class="bg-white rounded-2xl max-w-3xl w-full max-h-[calc(100dvh-2rem)] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
            <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between z-10">
                <div class="min-w-0">
                    <h3 id="ppm-title" class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Produk</h3>
                    <p id="ppm-sub" class="text-xs text-slate-500 font-medium mt-0.5 truncate"></p>
                </div>
                <button type="button" id="ppm-close" onclick="closePosProductModal()" class="p-1.5 hover:bg-slate-100 rounded-lg text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
            </div>
            <div id="ppm-body" class="p-6"></div>
        </div>
    </div>

    <!-- JS POS Dynamic engine -->
    <script src="{{ asset('js/product-card.js') }}?v={{ filemtime(public_path('js/product-card.js')) }}"></script>
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script src="{{ asset('js/server-pager.js') }}?v={{ filemtime(public_path('js/server-pager.js')) }}"></script>
    <script>
        let products = [];
        let customers = [];
        let cart = [];
        let todaySalesData = {};
        let selectedCustomer = null;
        let selectedMechanic = null;
        let selectedCategory = "Semua";
        try { const sc = localStorage.getItem('pos_catalog_category'); if (sc) selectedCategory = sc; } catch (e) { /* abaikan */ } // K149
        let catalogType = "product";         // K100a: tab katalog product | service | non_inventory | bundle (K102b)
        let searchQuery = "";
        let catalogPage = 1;                 // halaman katalog aktif (P1)
        // K140/K149: urutan katalog (server) + arah + filter Rak/Merek; diingat per halaman di localStorage.
        const CATALOG_SORTS = ['sku', 'name', 'category', 'brand', 'description', 'supplier', 'het'];
        let catalogSort = 'name';
        let catalogDir = 'asc';
        let catalogBrand = '';
        let catalogRack = '';
        try {
            const sv = localStorage.getItem('pos_catalog_sort'); if (CATALOG_SORTS.includes(sv)) catalogSort = sv;
            if (localStorage.getItem('pos_catalog_dir') === 'desc') catalogDir = 'desc';
            catalogBrand = localStorage.getItem('pos_catalog_brand') || '';
            catalogRack = localStorage.getItem('pos_catalog_rack') || '';
        } catch (e) { /* abaikan */ }
        const CATALOG_PAGE_SIZE = 24;        // produk per halaman katalog
        let paymentMethod = "Tunai";
        let taxRate = 11;
        const normalizeTaxMode = m => ['none', 'include', 'exclude'].includes(m) ? m : 'none';
        let defaultTaxMode = "none";
        let taxMode = "none"; // include | exclude | none
        // K97c: bagian kena PPN per baris keranjang (entitas non-PKP tidak dipungut PPN). pkpAll = semua PKP -> tanpa pratinjau.
        let pkpAll = true;
        let pkpPrev = { sig: '', shares: [], service: 1 };
        let pkpTimer = null;
        let posMode = "purchase"; // purchase | install
        window.posServiceFee = 0;
        window.posServiceName = "";
        window.posServiceTaxable = true;

        // Logged-in cashier name (real user), rendered server-side.
        const CURRENT_USER_NAME = "{{ auth()->user()->name ?? '' }}";
        const CURRENT_USER_ID = {{ (int) (auth()->id() ?? 0) }} || null;
        // K92b: hak ubah bon penjualan (Pengaturan > Hak Akses); tanpa hak, tombol Ubah tidak muncul
        const IS_KASIR = @json(auth()->user()?->hasRole('kasir') ?? false); // K103a: default filter Riwayat = transaksi sendiri
        const CAN_EDIT_SALE = @json(auth()->user()?->hasPermission('ubah_bon_penjualan') ?? false);
        // hak tambah item baru (duplikasi item) dari Detail Produk POS
        const CAN_TAMBAH_ITEM = @json(auth()->user()?->hasPermission('tambah_item_baru') ?? false);
        // hak tambah/ubah item bon pengerjaan (motor masih dikerjakan)
        const CAN_BON_PENGERJAAN = @json(auth()->user()?->hasPermission('bon_pengerjaan') ?? false);
        const CAN_DELETE_RETUR = @json(auth()->user()?->hasPermission('hapus_retur') ?? false); // K162: hapus Riwayat Retur
        const CAN_STOCK_CARD = @json(auth()->user()?->canViewStockCard() ?? false); // K100c: saklar Lihat Kartu Stok (Riwayat membaca data yang sama)

        // ── Price Tier Tabs (Umum/Bengkel/Langganan) ──
        // ASUMSI orchestrator — bukan keputusan final pemilik.
        // Satu baris di bawah ini bisa diubah untuk memetakan tab ke tier lain.
        const TAB_TIER = { umum: 1, bengkel: 2, langganan: 3, dealer: 4 };
        const PRICE_TIERS = @json(\App\Support\PriceTiers::all());
        const TIER_LABEL = Object.fromEntries(Object.values(PRICE_TIERS).map(t => [t.tier, t.label]));
        // K39: tier nonaktif dipakai sebagai tier 1 (server juga memaksa begitu)
        const effTier = (n) => (PRICE_TIERS[n] && PRICE_TIERS[n].active) ? n : 1;
        let activeTier = TAB_TIER.umum; // default: Umum = Tier 1 Eceran

        // ── Barcode Scanner Support ──
        let scanMode = true;                 // Mode Scan aktif secara default
        let barcodeIndex = new Map();        // barcode (lc) → product lookup
        let scanBuffer = "";                 // karakter buffer untuk global capture
        let scanBufferTimer = null;          // idle timeout
        let lastScanTime = 0;                // timestamp karakter terakhir (untuk heuristik kecepatan)
        let scanFieldSnapshot = null;        // { el, value, caretPos } — simpan field saat burst scanner dimulai

        // ── API Data Loader ──
        async function loadPosData(silent) {
            try {
                // K31: katalog = satu halaman dari server (bukan seluruh produk); kategori ikut dimuat sekali.
                if (catalogAbort) catalogAbort.abort();
                const [prodRes, custRes, taxRes, catRes] = await Promise.all([
                    fetch(catalogUrl(catalogPage)),
                    fetch('/api/customers'),
                    fetch('/api/tax-settings'),
                    fetch('/api/products/categories')
                ]);
                const prodJson = await prodRes.json();
                const rawCustomers = await custRes.json();
                const taxData = await taxRes.json();
                posCategoryNames = catRes.ok ? await catRes.json() : [];

                // Global tax rate from settings (default 11%) + default PPN mode untuk bon kasir
                taxRate = parseFloat(taxData.tax_rate) || 11;
                pkpAll = taxData.all_pkp !== false;
                defaultTaxMode = normalizeTaxMode(taxData.pos_default_tax_mode);
                if (typeof window.applyDefaultTaxModeToFreshTabs === 'function') {
                    window.applyDefaultTaxModeToFreshTabs(defaultTaxMode);
                }

                // Transform API customers → POS format (price_tier → tier)
                customers = (rawCustomers || []).map(c => ({
                    id: c.id,
                    name: c.name,
                    phone: c.phone || '',
                    address: c.address || '',
                    business_type: c.business_type || 'retail',
                    tier: effTier(parseInt(c.price_tier) || 1),
                    created_at: c.created_at,
                }));

                productById.clear();
                barcodeIndex.clear();
                applyCatalogPage(prodJson);
                initUI();
            } catch (e) {
                console.error('Gagal muat data POS:', e);
                if (silent !== true) showToast('Gagal memuat data dari server');
            }
        }

        // K31: produk dari server -> format POS
        function mapPosProduct(p) {
            return {
                    id: p.id,
                    name: p.name,
                    sku: p.sku || '',
                    barcode: (p.barcodes && p.barcodes.length > 0) ? p.barcodes[0].barcode : '',
                    barcodesList: (p.barcodes || []).map(b => b.barcode),
                    category: p.category ? p.category.name : 'Umum',
                    brand: p.brand ? (p.brand.name || '') : '',
                    brandImage: p.brand ? (p.brand.image_url || '') : '',
                    // P5: rack_location punya `code` (bukan `name`); gudang/entitas bila ikut dimuat
                    rak: p.rack_location ? (p.rack_location.code || '') : '',
                    rakGudang: p.rack_location
                        ? ((p.rack_location.warehouse && p.rack_location.warehouse.name)
                            || (p.rack_location.entity && p.rack_location.entity.name) || '')
                        : '',
                    // K26/K129: saleable_stock = stok di gudang user (admin tanpa gudang = gabungan); kasir hanya bisa menjual stok gudangnya
                    // K102b: paket tak punya batch sendiri; "tersedia N paket" = p.stock (hitungan komponen dari API)
                    stock: p.is_bundle
                        ? ((p.stock !== undefined && p.stock !== null) ? (parseFloat(p.stock) || 0) : 1e9)
                        : ((p.saleable_stock !== undefined && p.saleable_stock !== null)
                            ? (parseFloat(p.saleable_stock) || 0)
                            : (p.stock || p.total_stock || 0)),
                    bundleComponents: (p.bundle && Array.isArray(p.bundle.components) ? p.bundle.components : [])
                        .filter(c => c.component_product)
                        .map(c => {
                            const cp = mapPosProduct(c.component_product);
                            // K129: batas stok komponen = stok gudang pengguna (own_stock dari bundle_detail), bukan gabungan semua gudang
                            const bd = (p.bundle_detail || []).find(d => String(d.product_id) === String(c.component_product.id));
                            if (bd && bd.own_stock !== null && bd.own_stock !== undefined) cp.stock = parseFloat(bd.own_stock) || 0;
                            return { per: parseFloat(c.quantity) || 1, product: cp };
                        }),
                    hetPrice: (p.het_price !== undefined && p.het_price !== null) ? (parseFloat(p.het_price) || 0) : null,
                    stockByWh: Array.isArray(p.stock_by_warehouse) ? p.stock_by_warehouse : [],
                    unit: (p.base_unit && (p.base_unit.name || p.base_unit.abbreviation)) || (typeof p.base_unit === 'string' ? p.base_unit : '') || 'pcs',
                    // K96b: satuan jual keranjang (satuan dasar + DUS/SET); kosong = produk tanpa konversi
                    saleUnits: Array.isArray(p.sale_units) ? p.sale_units : [],
                    notes: p.notes || '',
                    specification: p.specification || '',
                    min: p.min_stock_threshold || 0,
                    motor: (p.motorcycle_types || []).map(m => m.name).join(', '),
                    alias: (p.aliases || []).map(a => a.alias).join(', '),
                    price_code: p.price_code || '',
                    is_tax_exempt: !!p.is_tax_exempt,
                    isBundle: !!p.is_bundle,
                    bundleDetail: Array.isArray(p.bundle_detail) ? p.bundle_detail : [], // K102a: komponen paket (Detail Produk)
                    isService: p.product_type === 'service',
                    isNonInv: p.product_type === 'non_inventory', // K98a: baut/mur/skrup, tanpa cek stok
                    noStock: p.product_type === 'service' || p.product_type === 'non_inventory',
                    // R6: accessor Product::image_url (ikut $appends) -> gambar katalog & keranjang
                    image_url: p.image_url || '',
                    image_path: p.image_path || '',
                    buyPrice: 0, // dipakai hitungan lain; modal tampilan ada di `modal`
                    modal: (p.hpp !== undefined && p.hpp !== null && p.hpp !== '') ? (parseFloat(p.hpp) || 0) : null, // K74: Harga Modal asli (kasir berhak)
                    modalLocked: !!p.hpp_locked,
                    modalFaktur: p.harga_modal_faktur, // K208: hanya dikirim server bila Harga Modal terbuka
                    t1: parseFloat(p.price_tier_1) || 0,
                    linkUrl: /^https?:\/\//i.test(p.link_url || '') ? p.link_url : '', // K137: link produk (sebelah Kartu Stok)
                    t2: parseFloat(p.price_tier_2) || 0,
                    t3: parseFloat(p.price_tier_3) || 0,
                    t4: parseFloat(p.price_tier_4) || 0,
            };
        }

        // K31: katalog dipaginasi + dicari di server; setiap produk yang pernah diterima disimpan di productById
        const productById = new Map();
        let catalogMeta = { total: 0, last: 1, from: 0, to: 0 };
        let catalogAbort = null;
        let catalogTimer = null;
        let posCategoryNames = [];

        function catalogUrl(page) {
            // K102a: product_type = product|service|non_inventory|bundle; 'product' sudah tanpa paket, 'bundle' hanya paket.
            const u = new URLSearchParams({ per_page: CATALOG_PAGE_SIZE, page: page || 1, product_type: catalogType });
            if (searchQuery) u.set('q', searchQuery);
            if (selectedCategory !== 'Semua') u.set('category', selectedCategory);
            if (catalogBrand) u.set('brand_id', catalogBrand);
            if (catalogRack) u.set('rack_id', catalogRack);
            if (catalogSort !== 'name' || catalogDir === 'desc') { u.set('sort', catalogSort); u.set('dir', catalogDir); u.set('catalog', 1); }
            return '/api/products?' + u;
        }
        function updateCatalogTypeTabs() {
            document.querySelectorAll('#catalog-type-tabs [data-catalog-type]').forEach(b => {
                const on = b.dataset.catalogType === catalogType;
                b.className = (on ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200') + ' px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer max-lg:min-h-8';
                b.setAttribute('aria-selected', on);
            });
        }
        function setCatalogSort(v) {
            catalogSort = CATALOG_SORTS.includes(v) ? v : 'name';
            try { localStorage.setItem('pos_catalog_sort', catalogSort); } catch (e) { /* abaikan */ }
            catalogPage = 1;
            reloadCatalog();
        }
        function paintCatalogDir() {
            const b = document.getElementById('catalog-dir'); if (b) b.textContent = catalogDir === 'desc' ? 'Turun' : 'Naik';
        }
        function toggleCatalogDir() {
            catalogDir = catalogDir === 'desc' ? 'asc' : 'desc';
            try { localStorage.setItem('pos_catalog_dir', catalogDir); } catch (e) { /* abaikan */ }
            paintCatalogDir();
            catalogPage = 1;
            reloadCatalog();
        }
        // K149: filter Rak/Jenis/Merek dari dropdown (Jenis memakai state yang sama dengan pil kategori).
        function setCatalogFilters() {
            catalogRack = document.getElementById('catalog-f-rack').value;
            catalogBrand = document.getElementById('catalog-f-brand').value;
            selectedCategory = document.getElementById('catalog-f-category').value || 'Semua';
            try {
                localStorage.setItem('pos_catalog_rack', catalogRack);
                localStorage.setItem('pos_catalog_brand', catalogBrand);
                localStorage.setItem('pos_catalog_category', selectedCategory);
            } catch (e) { /* abaikan */ }
            catalogPage = 1;
            renderCategoryPills();
            reloadCatalog();
        }
        function resetCatalogFilters() {
            ['catalog-f-rack', 'catalog-f-brand', 'catalog-f-category'].forEach(id => { const el = document.getElementById(id); if (el) el.value = ''; });
            setCatalogFilters();
        }
        function fillFilterSelect(id, rows, val, label) {
            const el = document.getElementById(id); if (!el) return;
            el.innerHTML = '<option value="">' + label + '</option>' + rows.map(r => '<option value="' + escHtml(r.v) + '">' + escHtml(r.t) + '</option>').join('');
            el.value = val;
            if (el.value !== String(val)) el.value = '';
        }
        let catalogFiltersLoaded = false;
        async function loadCatalogFilterOptions() {
            if (catalogFiltersLoaded) return;
            try {
                const r = await fetch('/api/products/filter-options', { headers: { 'Accept': 'application/json' } });
                if (!r.ok) return;
                const o = await r.json();
                catalogFiltersLoaded = true;
                fillFilterSelect('catalog-f-rack', o.racks.map(x => ({ v: x.id, t: x.code })), catalogRack, 'Semua Rak');
                fillFilterSelect('catalog-f-brand', o.brands.map(x => ({ v: x.id, t: x.name })), catalogBrand, 'Semua Merek');
                // simpanan rak/merek yang sudah tidak ada: lepas dan muat ulang agar katalog tidak kosong tanpa sebab
                const nr = document.getElementById('catalog-f-rack').value, nb = document.getElementById('catalog-f-brand').value;
                if (nr !== catalogRack || nb !== catalogBrand) { catalogRack = nr; catalogBrand = nb; reloadCatalog(); }
            } catch (e) { /* filter tetap kosong; katalog jalan tanpa filter rak/merek */ }
        }
        function setCatalogType(t) {
            if (t === catalogType) return;
            catalogType = t;
            catalogPage = 1;
            updateCatalogTypeTabs();
            reloadCatalog();
        }
        function registerProduct(p) {
            productById.set(p.id, p);
            (p.barcodesList || []).forEach(code => barcodeIndex.set(normScanCode(code), p));
        }
        function applyCatalogPage(json) {
            products = ((json && json.data) || []).map(mapPosProduct);
            products.forEach(registerProduct);
            catalogPage = (json && json.current_page) || 1;
            catalogMeta = { total: (json && json.total) || 0, last: (json && json.last_page) || 1, from: (json && json.from) || 0, to: (json && json.to) || 0 };
        }
        // Ambil halaman katalog aktif (catalogPage) sesuai pencarian/kategori; permintaan lama dibatalkan.
        async function reloadCatalog() {
            if (catalogAbort) catalogAbort.abort();
            const ctl = catalogAbort = new AbortController();
            try {
                const res = await fetch(catalogUrl(catalogPage), { signal: ctl.signal });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                applyCatalogPage(await res.json());
                renderCatalog();
            } catch (e) {
                if (e.name === 'AbortError') return;
                console.error('Gagal muat katalog:', e);
                showToast('Gagal memuat katalog dari server', 'error');
            }
        }

        function initUI() {
            renderMechanics();
            if (selectedCategory !== 'Semua' && posCategoryNames.length && !posCategoryNames.includes(selectedCategory)) { selectedCategory = 'Semua'; reloadCatalog(); } // K149: jenis simpanan sudah hilang
            renderCategoryPills();
            updateCatalogTypeTabs();
            const cs = document.getElementById('catalog-sort'); if (cs) cs.value = catalogSort;
            paintCatalogDir();
            loadCatalogFilterOptions();
            renderCatalog();
            renderCart();
            loadTodaySales();
            // Inisialisasi visual tab harga, required plat, dan label struk
            updateScanToggleVisual();
            updateTabVisuals();
            togglePlateRequired();
            updateReceiptCustomerDisplay();
        }
        
        // ── Local date helper (avoids UTC day-rollover before 07:00 WIB) ──
        function localToday(){const d=new Date();return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');}

        // ── Tampilan: Riwayat (landing) <-> Transaksi Baru, hash #transaksi ──
        let currentView = 'riwayat';
        function showView(v) {
            currentView = (v === 'transaksi') ? 'transaksi' : 'riwayat';
            const tx = currentView === 'transaksi';
            document.getElementById('view-history').classList.toggle('hidden', tx);
            document.getElementById('view-transaksi').classList.toggle('hidden', !tx);
            document.getElementById('pos-hint-wrap').classList.toggle('hidden', !tx);
            try {
                history.replaceState(null, '', tx ? '#transaksi' : location.pathname + location.search);
            } catch (e) { /* abaikan */ }
            if (tx) {
                const s = document.getElementById('catalog-search');
                if (s) s.focus();
            } else {
                loadTodaySales();
            }
        }
        window.addEventListener('hashchange', () => {
            const want = location.hash === '#transaksi' ? 'transaksi' : 'riwayat';
            if (want !== currentView) showView(want);
        });

        function resetHistoryFilter() {
            document.getElementById('hist-date-from').value = localToday();
            document.getElementById('hist-date-to').value = localToday();
            document.getElementById('hist-q').value = '';
            document.getElementById('hist-cashier').value = IS_KASIR ? 'me' : 'all';
            loadTodaySales();
        }
        // K103a: isi pilihan kasir (daftar dari /api/pos/context), pertahankan pilihan yang sedang aktif.
        function renderHistCashierSelect() {
            ['hist-cashier', 'open-bon-cashier', 'kerja-cashier'].forEach(id => {
                const sel = document.getElementById(id);
                const cur = sel.value;
                sel.innerHTML = '<option value="me">Transaksi saya</option><option value="all">Semua kasir</option>'
                    + cashierOptions.filter(c => String(c.id) !== String(CURRENT_USER_ID))
                        .map(c => `<option value="${c.id}">${rcpEsc(c.name)}</option>`).join('');
                sel.value = [...sel.options].some(o => o.value === cur) ? cur : (IS_KASIR ? 'me' : 'all');
            });
        }

        // ── K56: tab Bon Pending (bon belum lunas; data dari API piutang yang sama dengan halaman Piutang) ──
        let pendingPaySaleId = null;
        function setHistTab(t) {
            const pending = t === 'pending';
            const kerja = t === 'kerja';
            const on = "px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer bg-emerald-700 text-white";
            const off = "px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer bg-slate-100 text-slate-600";
            document.getElementById('hist-tab-all').className = (pending || kerja) ? off : on;
            document.getElementById('hist-tab-pending').className = pending ? on : off;
            document.getElementById('hist-tab-kerja').className = kerja ? on : off;
            document.getElementById('hist-filter-bar').classList.toggle('hidden', pending || kerja);
            document.getElementById('sales-history-table').classList.toggle('hidden', pending || kerja);
            document.getElementById('pending-bon-section').classList.toggle('hidden', !pending);
            document.getElementById('pengerjaan-section').classList.toggle('hidden', !kerja);
            if (pending) loadPendingBons();
            if (kerja) loadPengerjaanBons();
        }
        function reloadOpenBonTab() {
            if (!document.getElementById('pending-bon-section').classList.contains('hidden')) loadPendingBons();
            else loadPengerjaanBons();
        }
        // tab Pengerjaan: motor yang masih dikerjakan (mode install, in_progress) — tambah item atau tutup.
        function loadPengerjaanBons() {
            const tbody = document.getElementById('pengerjaan-body');
            tbody.innerHTML = '<tr><td colspan="6" class="text-center py-8 text-slate-400">Memuat...</td></tr>';
            fetch('/api/sales?mode=install&status=in_progress&cashier_id=' + encodeURIComponent(document.getElementById('kerja-cashier').value) + '&_=' + Date.now(), { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(rows => {
                    if (!Array.isArray(rows) || !rows.length) {
                        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-8 text-slate-400">Tidak ada motor yang sedang dikerjakan</td></tr>';
                        return;
                    }
                    const rp = v => 'Rp' + Math.round(v || 0).toLocaleString('id-ID');
                    const esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
                    tbody.innerHTML = rows.map(s => `
                        <tr class="border-b border-slate-50 hover:bg-slate-50/50">
                            <td class="py-3 pr-3 font-bold text-slate-800">${esc(s.invoice_number)}</td>
                            <td class="py-3 pr-3 text-slate-600">${esc(fmtTanggalJam(s.created_at))}</td>
                            <td class="py-3 pr-3 text-slate-600">${esc((s.plate_number || '-') + (s.motorcycle_type ? ' · ' + s.motorcycle_type : ''))}</td>
                            <td class="py-3 pr-3 text-slate-600">${esc(s.mechanic_name || '-')}</td>
                            <td class="py-3 pr-3 text-right font-bold text-slate-800">${rp(s.grand_total)}</td>
                            <td class="py-3 text-right whitespace-nowrap">
                                ${(CAN_BON_PENGERJAAN || CAN_EDIT_SALE) ? `<button type="button" onclick="startEditSale(${s.id})" class="text-[10px] font-bold text-sky-700 bg-sky-50 border border-sky-200 hover:bg-sky-100 px-3 py-1 rounded-lg cursor-pointer mr-1 max-lg:min-h-8" title="Lihat, ubah, atau tambah item bon ini">Ubah / Tambah Item</button>` : ''}
                                ${CAN_EDIT_SALE ? `<button type="button" onclick="closePengerjaan(${s.id}, '${esc(s.invoice_number)}')" class="text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 px-3 py-1 rounded-lg cursor-pointer max-lg:min-h-8">Tutup</button>` : ''}
                            </td>
                        </tr>`).join('');
                })
                .catch(() => { tbody.innerHTML = '<tr><td colspan="6" class="text-center py-8 text-rose-400">Gagal memuat data</td></tr>'; });
        }
        async function closePengerjaan(id, invoice) {
            if (!window.Swal) { showToast('Konfirmasi tidak tersedia.'); return; }
            const res = await Swal.fire({
                icon: 'question',
                title: 'Tutup bon ' + invoice + '?',
                html: '<div class="text-sm">Pengerjaan selesai. Bon menjadi tagihan yang bisa dilunasi (stok sudah tercatat keluar saat item diinput).</div>',
                showCancelButton: true,
                confirmButtonText: 'Tutup Pengerjaan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#005D3F',
            });
            if (!res.isConfirmed) return;
            fetch(`/api/sales/${id}/status`, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                body: JSON.stringify({ status: 'completed' }),
            })
            .then(r => r.json().then(json => { if (!r.ok) throw json; return json; }))
            .then(json => {
                showToast(json.message || 'Pengerjaan ditutup.');
                loadPengerjaanBons();
                loadTodaySales();
            })
            .catch(err => showToast(err?.message || 'Gagal menutup pengerjaan'));
        }
        function loadPendingBons() {
            const tbody = document.getElementById('pending-bon-body');
            tbody.innerHTML = '<tr><td colspan="8" class="text-center py-8 text-slate-400">Memuat...</td></tr>';
            const dueEl = document.getElementById('pending-due-filter');
            const dueParam = dueEl && dueEl.value ? `&due_date=${dueEl.value}` : ''; // saring per jatuh tempo
            fetch('/api/customer-payments?cashier_id=' + encodeURIComponent(document.getElementById('open-bon-cashier').value) + '&_=' + Date.now() + dueParam)
                .then(r => r.json())
                .then(res => {
                    const rows = ((res && res.data) || []).filter(r => ['pending', 'dp', 'hutang'].includes(r.bon_status) && r.ar_outstanding > 0.01);
                    if (!rows.length) {
                        tbody.innerHTML = '<tr><td colspan="8" class="text-center py-8 text-slate-400">Tidak ada bon pending</td></tr>';
                        return;
                    }
                    const rp = v => 'Rp' + Math.round(v).toLocaleString('id-ID');
                    const esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
                    tbody.innerHTML = rows.map(r => `
                        <tr class="border-b border-slate-50 hover:bg-slate-50/50">
                            <td class="py-3 pr-3 font-bold text-slate-800">${esc(r.invoice_number)}</td>
                            <td class="py-3 pr-3 text-slate-600">${esc(fmtTanggalJam(r.created_at))}</td>
                            <td class="py-3 pr-3 text-slate-600">${esc(r.customer_name)}</td>
                            <td class="py-3 pr-3 ${r.due_date ? 'text-amber-700 font-bold' : 'text-slate-300'}">${esc(fmtTanggal(r.due_date))}</td>
                            <td class="py-3 pr-3 text-right font-bold text-slate-800">${rp(r.grand_total)}</td>
                            <td class="py-3 pr-3 text-right text-slate-600">${rp(r.grand_total - r.ar_outstanding)}</td>
                            <td class="py-3 pr-3 text-right font-bold text-rose-600">${rp(r.ar_outstanding)}</td>
                            <td class="py-3 text-right whitespace-nowrap">${editSaleButton(Object.assign({ status: 'completed', id: r.sale_id }, r), 'text-[10px] font-bold text-amber-700 bg-amber-50 border border-amber-200 hover:bg-amber-100 px-3 py-1 rounded-lg cursor-pointer mr-1 max-lg:min-h-8')}<button type="button" onclick="openPendingPay(${r.sale_id}, '${esc(r.invoice_number)}', ${r.ar_outstanding})" class="text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 px-3 py-1 rounded-lg cursor-pointer">Lunasi</button></td>
                        </tr>`).join('');
                })
                .catch(() => { tbody.innerHTML = '<tr><td colspan="8" class="text-center py-8 text-rose-400">Gagal memuat data</td></tr>'; });
        }
        function openPendingPay(saleId, invoice, outstanding) {
            pendingPaySaleId = saleId;
            document.getElementById('pending-pay-title').innerText = 'Lunasi Bon ' + invoice;
            const el = document.getElementById('pending-pay-amount');
            el.value = Math.round(outstanding);
            el.max = Math.round(outstanding);
            document.getElementById('pending-pay-modal').classList.remove('hidden');
        }
        function submitPendingPayment() {
            const amount = parseFloat(document.getElementById('pending-pay-amount').value);
            if (!amount || amount <= 0) { showToast('Masukkan jumlah pembayaran'); return; }
            fetch('/api/customer-payments', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                body: JSON.stringify({
                    sale_id: pendingPaySaleId,
                    amount: amount,
                    paid_at: localToday(),
                    account_code: document.getElementById('pending-pay-account').value,
                }),
            })
                .then(r => r.json())
                .then(data => {
                    if (!data.success) { showToast(data.message || 'Gagal menyimpan pembayaran'); return; }
                    showToast(data.message || 'Pembayaran berhasil');
                    document.getElementById('pending-pay-modal').classList.add('hidden');
                    loadPendingBons();
                    loadTodaySales();
                })
                .catch(() => showToast('Gagal menyimpan pembayaran'));
        }


        // ── K92b: Ubah bon penjualan (lunas & pending), butuh hak ubah_bon_penjualan ──
        // Bon dimuat ke tab order baru "Ubah INV-..."; Bayar/F9 di tab itu memanggil PUT /api/sales/{id}/items.
        const EDIT_SALE_KEY = 'pos_edit_sale_u' + (CURRENT_USER_ID || 0);
        let editSale = null; // { id, invoice, tabId }
        try { editSale = JSON.parse(sessionStorage.getItem(EDIT_SALE_KEY) || 'null'); } catch (e) { editSale = null; }
        function isEditingSale() {
            return !!editSale && typeof window.getActiveTabId === 'function' && window.getActiveTabId() === editSale.tabId;
        }
        function setEditSale(v) {
            editSale = v;
            try { if (v) sessionStorage.setItem(EDIT_SALE_KEY, JSON.stringify(v)); else sessionStorage.removeItem(EDIT_SALE_KEY); } catch (e) { /* abaikan */ }
            refreshEditBanner();
        }
        function refreshEditBanner() {
            const b = document.getElementById('edit-sale-banner');
            if (!b) return;
            b.classList.toggle('hidden', !isEditingSale());
            if (editSale) document.getElementById('edit-sale-invoice').textContent = editSale.invoice || '';
            // K122b: montir & mode bon tidak diubah lewat Ubah Bon (server mengabaikannya), jadi dikunci agar layar jujur.
            const lock = isEditingSale();
            ['pos-mechanic-select', 'btn-mode-purchase', 'btn-mode-install'].forEach(id => {
                const el = document.getElementById(id);
                if (el) { el.disabled = lock; el.classList.toggle('opacity-60', lock); el.classList.toggle('cursor-not-allowed', lock); }
            });
        }

        // K122: alasan bon tidak boleh diubah ('' = boleh); kembaran Sale::editBlock() di server. Tombol Ubah hanya aktif bila ''.
        function saleEditBlock(s) {
            if (['voided', 'void', 'cancelled'].includes(s.status)) return 'Bon sudah dibatalkan.';
            const open = s.mode === 'install' && s.status === 'in_progress';
            if (s.status !== 'completed' && !open) return 'Hanya bon selesai atau pengerjaan yang masih berjalan yang bisa diubah.';
            if (s.has_returns || parseFloat(s.total_returned_qty) > 0) return 'Bon sudah diretur. Gunakan Retur untuk barang yang dikembalikan.';
            if (s.payment_method === 'kredit' || (Array.isArray(s.split_payments) && s.split_payments.some(p => p && p.method === 'kredit'))) return 'Bon kartu kredit tidak bisa diubah.';
            return '';
        }
        // Tombol Ubah: tersembunyi tanpa hak atau bon void; nonaktif + tooltip alasan bila bon tidak boleh diubah.
        function editSaleButton(s, cls) {
            const open = s.mode === 'install' && s.status === 'in_progress';
            if (!(open ? (CAN_EDIT_SALE || CAN_BON_PENGERJAAN) : CAN_EDIT_SALE) || ['voided', 'void', 'cancelled'].includes(s.status)) return '';
            const why = saleEditBlock(s);
            return why
                ? `<button type="button" disabled title="${why}" class="${cls} opacity-40 cursor-not-allowed">Ubah</button>`
                : `<button type="button" onclick="startEditSale(${s.id})" class="${cls}">Ubah</button>`;
        }

        async function startEditSale(id) {
            if (isEditingSale()) { showView('transaksi'); showToast('Selesaikan atau batalkan Mode Ubah Bon yang sedang berjalan.'); return; }
            let sale;
            try {
                const r = await fetch('/api/sales/' + id, { headers: { 'Accept': 'application/json' } });
                if (!r.ok) throw new Error('http ' + r.status);
                sale = await r.json();
            } catch (e) { showToast('Gagal memuat bon'); return; }
            const blockWhy = saleEditBlock(sale);
            if (blockWhy) { showToast(blockWhy); return; }
            if (!(sale.mode === 'install' && sale.status === 'in_progress' ? (CAN_EDIT_SALE || CAN_BON_PENGERJAAN) : CAN_EDIT_SALE)) { showToast('Anda tidak punya hak untuk mengubah bon. Minta admin di Pengaturan > Hak Akses.'); return; }
            if (typeof window.openTab !== 'function') return;
            const tabId = window.openTab('Ubah ' + sale.invoice_number);
            if (!tabId) return; // batas tab order tercapai (toast sudah tampil)
            showView('transaksi');

            // Pelanggan, tier harga, pajak, diskon, catatan dari bon
            const c = sale.customer && sale.customer.id ? sale.customer : null;
            selectedCustomer = c ? { id: c.id, name: c.name, phone: c.phone || '', address: c.address || '', business_type: c.business_type || 'retail', tier: effTier(parseInt(c.price_tier) || 1) } : null;
            document.getElementById('pos-customer-name').value = sale.customer_name || (c ? c.name : '');
            document.getElementById('pos-phone').value = sale.customer_phone || '';
            document.getElementById('pos-plate-number').value = sale.plate_number || '';
            document.getElementById('pos-motor-type').value = sale.motorcycle_type || '';
            // K122b: tampilkan mode & montir asli bon (bukan bawaan tab baru)
            selectedMechanic = sale.mechanic_id ? { id: sale.mechanic_id, name: (sale.mechanic && sale.mechanic.name) || 'Montir' } : null;
            renderMechanicSelect();
            setMode(sale.mode === 'install' ? 'install' : 'purchase');
            document.getElementById('pos-notes').value = sale.notes || '';
            document.getElementById('pos-customer-clear').classList.toggle('hidden', !selectedCustomer);
            if (selectedCustomer) { window.activeTier = activeTier = selectedCustomer.tier; }
            taxMode = normalizeTaxMode(sale.tax_mode || 'none');
            document.getElementById('cart-tax-mode').value = taxMode;
            if (window.POS) window.POS.taxMode = taxMode;
            if (typeof window.markActiveTabTaxTouched === 'function') window.markActiveTabTaxTouched();
            document.getElementById('cart-global-discount').value = parseFloat(sale.discount_amount) || 0;
            document.getElementById('cart-global-discount-type').value = sale.discount_type === 'fixed' ? 'fixed' : 'percentage';

            // Baris bon -> keranjang (harga bon lama dipertahankan; stok sebenarnya diperiksa server)
            // K96b: bon dijual per DUS/SET -> keranjang kembali ke satuan jual (qty & harga per satuan itu)
            const loadedGroups = {}; // K102b: baris komponen paket kembali ke kelompoknya (header muncul lagi)
            cart = (sale.items || []).map(it => {
                const f = parseFloat(it.unit_factor) > 1 ? parseFloat(it.unit_factor) : 1;
                const gk = it.bundle_group ? String(it.bundle_group).replace(/[^a-zA-Z0-9_-]/g, '') : '';
                const bq = parseFloat(it.bundle_qty) || 1;
                const grp = gk ? (loadedGroups[gk] = loadedGroups[gk] || { key: gk, name: it.bundle_name || 'Paket Bundling', productId: it.bundle_product_id, qty: bq, product: null }) : null;
                return {
                    ...(grp ? { bundle: grp, bundlePer: (parseFloat(it.quantity) || 1) / bq, priceEdited: true } : {}),
                    product: Object.assign(mapPosProduct(Object.assign({ sale_units: it.sale_units }, it.product || { id: it.product_id, name: 'Produk' })), { stock: 1e9 }),
                    price: f > 1 ? (parseFloat(it.display_unit_price) || 0) : (parseFloat(it.unit_price) || 0),
                    fixedPrice: true,
                    qty: f > 1 ? (parseFloat(it.display_quantity) || 1) : (parseFloat(it.quantity) || 1),
                    unitId: f > 1 ? it.unit_id : null,
                    unitName: f > 1 ? (it.unit_name || '') : '',
                    unitFactor: f,
                    discount: parseFloat(it.discount_amount) || 0,
                    discountType: 'fixed',
                    customPrintName: it.custom_print_name || '',
                    note: it.note || '',
                    pickupDate: it.pickup_date || '', // bawa tanggal pengambilan lama ke keranjang Ubah Bon
                };
            });
            if (window.POS) window.POS.cart = cart;
            // K100a: bon lama dengan Biaya Jasa manual tetap dihitung di total pratinjau (server mempertahankannya saat PUT)
            window.posServiceFee = parseFloat(sale.service_fee) || 0;
            window.posServiceName = sale.service_name || '';
            window.posServiceTaxable = sale.service_taxable !== false && sale.service_taxable !== 0;
            const stCb = document.getElementById('pos-service-taxable');
            if (stCb) stCb.checked = window.posServiceTaxable;
            renderCart();
            setEditSale({ id: sale.id, invoice: sale.invoice_number, tabId: tabId });
            if (typeof window.saveTab === 'function') window.saveTab();
            if (typeof updateReceiptCustomerDisplay === 'function') updateReceiptCustomerDisplay();
        }

        function cancelEditSale() {
            if (!editSale) return;
            const tabId = editSale.tabId;
            setEditSale(null);
            if (typeof window.closeTab === 'function') window.closeTab(tabId);
            showView('riwayat');
            showToast('Ubah bon dibatalkan.');
        }

        // ── bon langganan — lanjut ke bon aktif pelanggan (append-only) ──
        // Keranjang tab aktif akan ditambahkan ke bon itu lewat POST /api/sales/{id}/items.
        let appendBon = null; // { id, invoice, tabId }
        function isAppendActive() {
            return !!appendBon && typeof window.getActiveTabId === 'function' && window.getActiveTabId() === appendBon.tabId;
        }
        function refreshAppendBanner() {
            const b = document.getElementById('append-bon-banner');
            if (!b) return;
            b.classList.toggle('hidden', !isAppendActive());
            if (appendBon) {
                document.getElementById('append-bon-invoice').textContent = appendBon.invoice || '';
                const t = document.getElementById('append-bon-type');
                if (t) t.textContent = appendBon.type === 'pengerjaan' ? 'Pengerjaan' : 'Langganan';
            }
        }
        function cancelAppendBon() {
            appendBon = null;
            refreshAppendBanner();
            showToast('Mode tambah bon dibatalkan.');
        }
        async function offerOpenBon(c) {
            if (isAppendActive() || isEditingSale() || cart.length > 0) return; // jangan ganggu keranjang berisi / mode ubah
            if (!window.Swal) return;
            let rows = [];
            try {
                const r = await fetch(`/api/sales?open_bon=1&customer_id=${c.id}`, { headers: { 'Accept': 'application/json' } });
                if (r.ok) rows = await r.json() || [];
            } catch (e) { return; }
            if (!Array.isArray(rows) || !rows.length) return;
            let bon = rows[0];
            try { // K60: sisa tagihan terkini dari detail bon (sudah termasuk pelunasan)
                const r2 = await fetch(`/api/sales/${bon.id}`, { headers: { 'Accept': 'application/json' } });
                if (r2.ok) { const d = await r2.json(); if (d && d.outstanding != null) bon = d; }
            } catch (e) { /* pakai data ringkas */ }
            const sisa = bon.outstanding != null ? bon.outstanding : (bon.grand_total - (bon.down_payment || 0));
            const rp = v => 'Rp' + Math.round(v || 0).toLocaleString('id-ID');
            const res = await Swal.fire({
                icon: 'question',
                title: 'Bon langganan aktif',
                html: `<div class="text-sm">${bon.invoice_number}<br>Pelanggan masih punya bon belum lunas (sisa <b>${rp(sisa)}</b>${bon.due_date ? ', jatuh tempo ' + fmtTanggal(bon.due_date) : ''}).<br>Lanjutkan ke bon itu?</div>`,
                showCancelButton: true,
                confirmButtonText: 'Lanjut ke Bon Ini',
                cancelButtonText: 'Bon Baru',
                confirmButtonColor: '#005D3F',
            });
            if (!res.isConfirmed) return;
            appendBon = { id: bon.id, invoice: bon.invoice_number, tabId: window.getActiveTabId(), type: 'tempo' };
            refreshAppendBanner();
        }

        async function submitAppendItems() {
            if (!isAppendActive() || cart.length === 0) return;
            const res = await Swal.fire({
                title: 'Tambah ke bon ' + appendBon.invoice + '?',
                html: `<div class="text-sm space-y-2">
                    <div>Keranjang: <b>${cart.length} baris</b>. Item akan menambah total tagihan bon aktif.</div>
                    <label class="block text-left">Tanggal pengambilan<br><input type="date" id="append-pickup-date" value="${localToday()}" max="${localToday()}" class="mt-1 border rounded px-2 py-1 text-xs"></label>
                    <label class="block text-left">Tanggal jatuh tempo <span class="text-slate-400">(opsional)</span><br><input type="date" id="append-due-date" class="mt-1 border rounded px-2 py-1 text-xs"></label>
                </div>`,
                showCancelButton: true,
                confirmButtonText: 'Tambah ke Bon',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#005D3F',
                preConfirm: () => {
                    const pickup = document.getElementById('append-pickup-date').value;
                    if (pickup > localToday()) { // server menolak tanggal pengambilan di masa depan
                        Swal.showValidationMessage('Tanggal pengambilan tidak boleh melewati hari ini.');
                        return false;
                    }
                    return { pickup, due: document.getElementById('append-due-date').value };
                },
            });
            if (!res.isConfirmed) return;
            const pickup = res.value.pickup || localToday();
            const payload = {
                due_date: res.value.due || null,
                items: cart.map(item => ({
                    product_id: item.product.id,
                    quantity: item.qty,
                    ...(cartFactor(item) > 1 ? { unit_id: item.unitId } : {}),
                    price_tier_used: activeTier,
                    discount_amount: item.discount,
                    discount_type: item.discountType || 'fixed',
                    custom_print_name: item.customPrintName || item.product.name,
                    note: item.note || null,
                    pickup_date: pickup, // satu kunjungan = satu tanggal pengambilan
                    ...(item.priceEdited ? { unit_price: item.price } : {}),
                    ...bundlePayload(item),
                })),
            };
            fetch(`/api/sales/${appendBon.id}/items`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                body: JSON.stringify(payload),
            })
            .then(r => r.json().then(json => { if (!r.ok) throw { status: r.status, json }; return json; }))
            .then(json => {
                appendBon = null;
                refreshAppendBanner();
                cart = [];
                setGlobalDiscount();
                renderCart();
                closeReceiptModal();
                resetHistoryFilter();
                loadPosData(true);
                showSavedSaleDialog(json.data ? json.data.id : null, json.data ? json.data.invoice_number : '');
            })
            .catch(err => {
                console.error('Tambah ke bon gagal:', err);
                const json = err?.json;
                const msg = json?.message || (json?.errors ? Object.values(json.errors)[0]?.[0] : '') || 'Gagal menambah item ke bon langganan!';
                showToast(msg);
            });
        }

        async function saveEditedSale() {
            if (!isEditingSale()) return;
            if (cart.length === 0) { showToast('Bon harus berisi minimal satu barang. Untuk membatalkan bon pakai Void.'); return; }
            await ensurePkpFresh(); // K211: total & PPN di dialog = yang disimpan; pratinjau gagal tidak menghalangi simpan
            const total = hitungTotal().recTotal;
            const rp = 'Rp' + Math.round(total).toLocaleString('id-ID');
            const ok = await Swal.fire({
                title: 'Simpan perubahan bon?', icon: 'question', showCancelButton: true, confirmButtonText: 'Simpan', cancelButtonText: 'Kembali',
                html: '<div class="text-sm">' + editSale.invoice + '<br>Total baru: <b>' + rp + '</b></div>',
            });
            if (!ok.isConfirmed) return;

            const discVal = parseFloat(document.getElementById('cart-global-discount').value) || 0;
            const payload = {
                customer_id: selectedCustomer ? selectedCustomer.id : null,
                // K122b/K203a: nama/telepon ketikan layar ikut dikirim; customer_id null = pelanggan dikosongkan di layar
                customer_name: document.getElementById('pos-customer-name').value.trim() || null,
                customer_phone: document.getElementById('pos-phone').value.trim() || null,
                // K203a: plat & jenis motor ketikan layar ikut dikirim (dulu dibuang sehingga motor lama tetap)
                plate_number: document.getElementById('pos-plate-number').value.trim() || null,
                motorcycle_type: document.getElementById('pos-motor-type').value.trim() || null,
                items: cart.map(item => ({
                    product_id: item.product.id,
                    quantity: item.qty,
                    ...(cartFactor(item) > 1 ? { unit_id: item.unitId } : {}), // K96b: satuan jual (DUS/SET)
                    unit_price: item.price,
                    price_tier_used: activeTier,
                    discount_amount: item.discount,
                    discount_type: item.discountType || 'fixed',
                    custom_print_name: item.customPrintName || item.product.name,
                    note: item.note || null,
                    pickup_date: item.pickupDate || null, // tanggal pengambilan lama dikirim balik (tidak boleh hilang)
                    ...bundlePayload(item),
                })),
                tax_mode: taxMode,
                service_taxable: window.posServiceTaxable !== false, // K100a: saklar PPN jasa (item Jasa)
                discount_amount: discVal,
                discount_type: document.getElementById('cart-global-discount-type').value || 'percentage',
                notes: document.getElementById('pos-notes').value.trim(),
            };
            try {
                const r = await fetch('/api/sales/' + editSale.id + '/items', {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                    body: JSON.stringify(payload),
                });
                const json = await r.json().catch(() => ({}));
                if (!r.ok) {
                    showToast(json.message || (json.errors ? Object.values(json.errors)[0]?.[0] : '') || 'Gagal menyimpan perubahan bon');
                    return;
                }
                const tabId = editSale.tabId;
                setEditSale(null);
                if (typeof window.closeTab === 'function') window.closeTab(tabId);
                resetHistoryFilter();
                showView('riwayat');
                if (!document.getElementById('pending-bon-section').classList.contains('hidden')) loadPendingBons();
                if (!document.getElementById('pengerjaan-section').classList.contains('hidden')) loadPengerjaanBons();
                loadPosData(true);
                showToast(json.message || 'Bon berhasil diubah.');
            } catch (e) {
                showToast('Gagal menyimpan perubahan bon');
            }
        }

        // ── Load Riwayat Penjualan (periode + kata kunci; default hari ini) ──
        // K99b: riwayat dimuat per halaman dari server (X-Total/X-Last-Page), bukan semua bon periode sekaligus.
        const salesHistoryPager = ServerPager.mount(document.getElementById('sales-history-pager'), n => loadTodaySales(n));
        function loadTodaySales(page) {
            page = (typeof page === 'number' && page > 0) ? page : 1;
            const fromEl = document.getElementById('hist-date-from');
            const toEl = document.getElementById('hist-date-to');
            if (!fromEl.value) fromEl.value = localToday();
            if (!toEl.value) toEl.value = fromEl.value;
            const params = new URLSearchParams({ date_from: fromEl.value, date_to: toEl.value, per_page: 50, page: page });
            const q = document.getElementById('hist-q').value.trim();
            if (q) params.set('q', q);
            params.set('cashier_id', document.getElementById('hist-cashier').value);
            const tbody = document.getElementById('sales-today-body');
            tbody.innerHTML = '<tr data-tp-ignore><td colspan="11" class="text-center py-8 text-slate-400">Memuat...</td></tr>';

            let histMeta = null;
            fetch(`/api/sales?${params.toString()}`)
                .then(r => {
                    const total = parseInt(r.headers.get('X-Total') || '0', 10);
                    const last = parseInt(r.headers.get('X-Last-Page') || '1', 10);
                    histMeta = { current_page: page, last_page: last, from: total ? (page - 1) * 50 + 1 : 0, to: Math.min(page * 50, total), total: total };
                    return r.json();
                })
                .then(sales => {
                    if (!Array.isArray(sales)) sales = (sales && sales.data) || [];
                    salesHistoryPager.update(histMeta, 'transaksi');
                    if (sales.length === 0) {
                        tbody.innerHTML = '<tr data-tp-ignore><td colspan="11" class="text-center py-8 text-slate-400">Tidak ada transaksi pada periode ini</td></tr>';
                        return;
                    }

                    const formatRp = val => new Intl.NumberFormat('id-ID', {
                        style: 'currency', currency: 'IDR', minimumFractionDigits: 0
                    }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
                    const esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
                    const fmtDate = v => fmtTanggalJam(v);

                    todaySalesData = {};
                    sales.forEach(s => { todaySalesData[s.id] = s; });

                    tbody.innerHTML = sales.map(s => {
                        const keterangan = [s.order_label, s.plate_number].filter(Boolean).join(' · ') || s.notes || '-';
                        const ppn = (s.tax_mode && s.tax_mode !== 'none' && parseFloat(s.tax_amount || 0) > 0) ? formatRp(s.tax_amount) : (s.ppn_included ? 'Include' : 'Non'); // K211
                        return `
                        <tr class="border-b border-slate-50 hover:bg-slate-50/50" data-sale-id="${s.id}" data-id="${s.id}">
                            <td class="py-3 pr-3 font-bold text-slate-800 min-w-[14rem] max-w-md">${esc(s.invoice_number || s.id)}${s.has_returns ? ' <span class="inline-block px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700">Ada retur</span>' : ''}${(s.return_notes || []).map(n => `<span class="block text-[10px] font-semibold text-amber-700 whitespace-normal break-words leading-snug mt-0.5">${esc(n.text)}</span>`).join('')}</td>
                            <td class="py-3 pr-3 text-slate-600">${fmtDate(s.created_at)}</td>
                            <td class="py-3 pr-3 text-slate-600" data-field="customer_name" data-value="${esc(s.customer_name)}">${esc(s.customer_name || 'Umum')}</td>
                            <td class="py-3 pr-3 text-slate-600">${esc(s.mechanic_name || (s.mechanic && s.mechanic.name) || '-')}</td>
                            <td class="py-3 pr-3 text-slate-600 truncate" style="max-width:14rem" title="${esc(keterangan)}">${esc(keterangan)}</td>
                            <td class="py-3 pr-3 text-right font-bold text-slate-800">${formatRp(s.grand_total || 0)}</td>
                            <td class="py-3 pr-3 text-slate-600">${esc(s.cashier_name || (s.cashier && s.cashier.name) || '-')}</td>
                            <td class="py-3 pr-3 text-slate-600">${esc(s.created_by_name || '-')}</td>
                            <td class="py-3 pr-3 text-slate-600">${ppn}</td>
                            <td class="py-3 pr-3 text-center">
                                 <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold ${s.status === 'in_progress' ? 'bg-amber-100 text-amber-700' : s.status === 'completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-600'}">
                                      ${s.status === 'in_progress' ? 'Dikerjakan' : s.status === 'completed' ? 'Selesai' : 'Void'}
                                  </span>
                                  ${['pending', 'dp', 'hutang'].includes(s.bon_status) ? '<span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700">Belum lunas</span>' : ''}
                             </td>
                             <td class="py-3 text-right flex gap-1 justify-end">
                                 <button onclick="previewSaleHistory(${s.id})" class="text-[10px] font-bold text-sky-600 hover:text-sky-800" title="Preview Nota">
                                     <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5 inline"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                 </button>
                                 <button onclick="printExistingSale(${s.id})" class="text-[10px] font-bold text-emerald-600 hover:text-emerald-800" title="Cetak Ulang">
                                     <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5 inline"><path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015-1.837-2.175a48.02 48.02 0 0 1-1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z"/></svg>
                                 </button>
                                   ${editSaleButton(s, 'text-[10px] font-bold text-amber-700 hover:text-amber-900 max-lg:min-h-8')}
                                   ${(s.status !== 'void' && s.status !== 'voided') ? `<button onclick="voidPastSale(${s.id})" class="text-[10px] font-bold text-rose-500 hover:text-rose-700">Void</button>` : ''}
                                  ${s.status === 'in_progress' ? `<button onclick="markSaleCompleted(${s.id})" class="text-[10px] font-bold text-emerald-600 hover:text-emerald-800">Selesai</button>` : ''}
                            </td>
                        </tr>`;
                    }).join('');
                })
                .catch(() => {
                    tbody.innerHTML = '<tr data-tp-ignore><td colspan="11" class="text-center py-8 text-rose-400">Gagal memuat data</td></tr>';
                });
        }

        // ===== Click-to-edit: sale header fields, wired via the global data-editable
        // mechanism. Only 'customer_name' is a visible column in this summary table
        // today -- notes/customer_phone/plate_number/motorcycle_type are also safe (see
        // SaleController::update) but aren't shown as columns here, so they're not
        // wired; adding columns for them is a UI-scope decision, not done here.
        // items[]/payment_method/totals are not editable from this table at all -- see
        // the note on SaleController::update(). =====

        document.getElementById('sales-today-body').closest('table').addEventListener('trt:saved', (e) => {
            const { td, field, value, record, recordId } = e.detail;
            const saved = (record && record.data) ? record.data : record;
            if (todaySalesData[recordId] && saved) Object.assign(todaySalesData[recordId], saved);

            if (field === 'customer_name') {
                td.dataset.value = value || '';
                td.textContent = value || 'Umum';
            }
        });

        // ── Void Past Sale with Damaged Flag ──
        let voidTargetSaleId = null;

        function voidPastSale(saleId) {
            voidTargetSaleId = saleId;
            document.getElementById("void-pin").value = "";
            document.getElementById("void-reason").value = "";
            
            // Fetch sale items to show checklist
            fetch(`/api/sales/${saleId}`)
                .then(r => r.json())
                .then(sale => {
                    const container = document.getElementById("void-items-container");
                    container.innerHTML = '';
                    if (sale.items && sale.items.length > 0) {
                        sale.items.forEach(item => {
                            const div = document.createElement("div");
                            div.className = "flex items-center justify-between bg-white border border-slate-100 rounded-xl px-4 py-2.5";
                            div.innerHTML = `
                                <div class="flex items-center gap-3">
                                    <span class="text-xs font-semibold text-slate-700">${item.product_name || item.product?.name || 'Produk'}</span>
                                    <span class="text-[10px] text-slate-400">x${saleItemQtyLabel(item)}</span>
                                </div>
                                ${item.product?.product_type === 'service' ? '' : `<label class="flex items-center gap-1.5 text-[10px] text-slate-500 cursor-pointer select-none">
                                    <input type="checkbox" class="damaged-checkbox rounded border-slate-300 text-rose-600 focus:ring-rose-600" data-item-id="${item.id}">
                                    <span>Rusak</span>
                                </label>`}
                            `;
                            container.appendChild(div);
                        });
                    } else {
                        container.innerHTML = '<div class="text-xs text-slate-400 text-center py-2">Tidak ada item ditemukan</div>';
                    }
                    document.getElementById("void-modal").classList.remove("hidden");
                })
                .catch(() => {
                    document.getElementById("void-items-container").innerHTML = '<div class="text-xs text-rose-400 text-center py-2">Gagal memuat item</div>';
                    document.getElementById("void-modal").classList.remove("hidden");
                });
        }

        function submitVoidTransaction() {
            const reason = document.getElementById("void-reason").value.trim();
            const pin = document.getElementById("void-pin").value.trim();

            if (!reason) {
                showToast("Harap isi alasan void!");
                return;
            }
            if (!pin) {
                showToast("Harap masukkan PIN otorisasi!");
                return;
            }

            // Collect damaged items
            const damagedItems = [];
            document.querySelectorAll(".damaged-checkbox").forEach(cb => {
                if (cb.checked) {
                    damagedItems.push(parseInt(cb.dataset.itemId));
                }
            });

            fetch(`/api/sales/${voidTargetSaleId}/void`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ reason, pin, damaged_items: damagedItems })
            })
            .then(r => r.json().then(json => {
                if (!r.ok) throw { status: r.status, json };
                return json;
            }))
            .then(result => {
                if (result.message) {
                    showToast(result.message);
                } else if (result.error) {
                    showToast(result.error);
                } else {
                    showToast('Transaksi berhasil di-void');
                }
                closeVoidModal();
                loadTodaySales();
            })
            .catch(err => {
                console.error('Void gagal:', err);
                const json = err?.json;
                const msg = json?.message || (json?.errors ? Object.values(json.errors)[0]?.[0] : '') || 'Gagal memproses void transaksi!';
                showToast(msg);
            });
        }

        // ── Mark Sale as Completed (in_progress → completed) ──
        async function markSaleCompleted(saleId) {
            if (!confirm('Yakin tandai transaksi ini selesai?')) return;

            try {
                const res = await fetch(`/api/sales/${saleId}/status`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({ status: 'completed' })
                });

                const result = await res.json();

                if (res.ok && result.message) {
                    showToast(result.message);
                    loadTodaySales();
                } else {
                    const errorMsg = result.message || result.errors?.[Object.keys(result.errors || {})[0]]?.[0] || 'Gagal memproses.';
                    showToast(errorMsg);
                }
            } catch (e) {
                showToast('Gagal memproses.');
            }
        }

        // ── Split Payment ──
        let splitPaymentAmounts = [];

        function openSplitPayment() {
            // E-02: read CURRENT grand total from hitungTotal() (same source as the main total)
            const { grandTotal } = hitungTotal();
            document.getElementById("split-total-display").innerText = new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(grandTotal).replace(/,00$/, '').replace('IDR', 'Rp');

            // Reset entries
            const container = document.getElementById("split-entries");
            container.innerHTML = '';

            // K129: pembagian yang sudah diterapkan tidak dihapus saat jendela dibuka/ditutup tanpa Terapkan
            if (splitPaymentAmounts.length > 0) {
                splitPaymentAmounts.forEach(s => addSplitEntry(s.method, s.amount));
            } else {
                addSplitEntry('cash', grandTotal);
            }
            updateSplitRemaining();
            document.getElementById("split-modal").classList.remove("hidden");
        }

        function closeSplitPayment() {
            document.getElementById("split-modal").classList.add("hidden");
        }

        function addSplitEntry(method, amount) {
            const container = document.getElementById("split-entries");
            const div = document.createElement("div");
            div.className = "split-entry flex items-center gap-2 bg-slate-50 p-3 rounded-xl";
            div.innerHTML = `
                <select class="split-method bg-white border border-slate-200 rounded-lg px-2 py-2 text-xs font-semibold focus:outline-none focus:border-emerald-600" onchange="updateSplitRemaining()">
                    <option value="cash" ${method === 'cash' ? 'selected' : ''}>Tunai</option>
                    <option value="qris" ${method === 'qris' ? 'selected' : ''}>QRIS</option>
                    <option value="debit" ${method === 'debit' ? 'selected' : ''}>Debit</option>
                    <option value="kredit" ${method === 'kredit' ? 'selected' : ''}>Kredit</option>
                </select>
                <input type="text" inputmode="numeric" data-rupiah class="split-amount w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-xs font-semibold text-right focus:outline-none focus:border-emerald-600" placeholder="0" value="${amount || 0}" oninput="updateSplitRemaining()">
                <button onclick="removeSplitEntry(this)" class="text-rose-500 hover:text-rose-700 shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            `;
            container.appendChild(div);
            updateSplitRemaining();
        }

        function removeSplitEntry(btn) {
            const entry = btn.closest('.split-entry');
            entry.remove();
            updateSplitRemaining();
        }

        function updateSplitRemaining() {
            // E-02: stay in sync with current cart total via hitungTotal()
            const { grandTotal } = hitungTotal();
            const total = parseInt(grandTotal) || 0;
            let sum = 0;
            document.querySelectorAll("#split-entries .split-amount").forEach(inp => {
                sum += parseInt(inp.value) || 0;
            });
            const remaining = total - sum;
            const el = document.getElementById("split-remaining");
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            if (remaining === 0) {
                el.className = "text-xs font-bold text-emerald-700 text-center";
                el.innerText = "Pas!";
            } else if (remaining > 0) {
                el.className = "text-xs font-bold text-rose-600 text-center";
                el.innerText = `Kurang: ${formatRp(remaining)}`;
            } else {
                el.className = "text-xs font-bold text-amber-600 text-center";
                el.innerText = `Lebih: ${formatRp(Math.abs(remaining))}`;
            }
        }

        function applySplitPayment() {
            const next = [];
            document.querySelectorAll("#split-entries .split-entry").forEach(entry => {
                const method = entry.querySelector(".split-method").value;
                const amount = parseInt(entry.querySelector(".split-amount").value) || 0;
                if (amount > 0) {
                    next.push({ method, amount });
                }
            });

            const { grandTotal } = hitungTotal();
            const total = grandTotal;
            const sum = next.reduce((a, s) => a + s.amount, 0);
            if (sum < total) {
                showToast("Total split pembayaran kurang dari total!");
                return; // K129: state lama tetap utuh bila Terapkan gagal
            }
            splitPaymentAmounts = next;

            // Update payment method display
            const methods = splitPaymentAmounts.map(s => {
                const labels = { cash: 'Tunai', qris: 'QRIS', debit: 'Debit', kredit: 'Kredit' };
                return labels[s.method] || s.method;
            });
            document.getElementById("rec-payment-method").innerText = methods.join(' + ');
            
            // Show split summary below split button
            const summary = document.getElementById("split-summary");
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
            summary.classList.remove("hidden");
            summary.innerHTML = splitPaymentAmounts
                .filter(s => s.amount > 0)
                .map(s => {
                    const labels = { cash: 'Tunai', qris: 'QRIS', debit: 'Debit', kredit: 'Kredit' };
                    return `<span>${labels[s.method]}: ${formatRp(s.amount)}</span>`;
                }).join(' <span class="text-slate-300">|</span> ');

            closeSplitPayment();
        }

        // ── Bon Status Change ──
        // K56: pilihan Lunas / Pending di jendela pembayaran.
        function setReceiptBon(v) {
            v = v === 'pending' ? 'pending' : 'lunas';
            document.getElementById("pos-bon-status").value = v;
            const on = "px-3 py-1 rounded-lg text-[10px] font-extrabold bg-emerald-700 text-white cursor-pointer";
            const off = "px-3 py-1 rounded-lg text-[10px] font-extrabold bg-slate-100 text-slate-600 cursor-pointer";
            document.getElementById("rec-btn-lunas").className = v === 'lunas' ? on : off;
            document.getElementById("rec-btn-pending").className = v === 'pending' ? on : off;
            document.getElementById("rec-bon-status").innerText = v === 'pending' ? 'Pending' : 'Lunas';
            const total = parseInt(document.getElementById("rec-total").innerText.replace(/[^0-9]/g, '')) || 0;
            const isTunai = paymentMethod === "Tunai" && splitPaymentAmounts.length === 0;
            const showPaid = splitPaymentAmounts.length === 0 && (isTunai || v === 'pending');
            document.getElementById("rec-cash-paid-row").classList.toggle("hidden", !showPaid);
            document.getElementById("rec-change-row").classList.toggle("hidden", !(isTunai && v === 'lunas'));
            document.getElementById("rec-dp-row").classList.add("hidden");
            document.getElementById("rec-due-row").style.display = v === 'pending' ? 'flex' : 'none'; // jatuh tempo bon langganan
            document.getElementById("rec-balance-row").classList.toggle("hidden", v !== 'pending');
            document.getElementById("receipt-cash-paid").value = v === 'pending' ? 0 : total;
            calculateReceiptChange();
        }

        // K57: pengaturan struk global (Pengaturan > Struk); lebar isi = area cetak printer, bukan lebar kertas.
        const RECEIPT_CFG = @json(\App\Support\ReceiptSettings::all());
        function rcpEsc(t) { return String(t ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch]); }
        function receiptHeadHtml() {
            const c = RECEIPT_CFG;
            return [c.shop_name, c.address, c.phone ? 'Telp: ' + c.phone : '', c.line1, c.line2].filter(Boolean)
                .map((t, i) => i === 0 ? `<h2 style="margin:0">${rcpEsc(t)}</h2>` : `<p style="margin:2px 0">${rcpEsc(t)}</p>`).join('');
        }
        function receiptFooterHtml() { return RECEIPT_CFG.footer ? `<div style="text-align:center;margin-top:12px;font-size:10px">${rcpEsc(RECEIPT_CFG.footer)}</div>` : ''; }
        function applyReceiptSim() {
            const sim = document.getElementById('receipt-sim-ticket');
            if (!sim) return;
            // K92a: bon di layar memakai lebar modal (7 kolom); lebar kertas thermal hanya dipakai saat cetak (receiptPrintCss)
            sim.style.fontSize = RECEIPT_CFG.font_size + 'px';
            document.getElementById('receipt-sim-head').innerHTML = receiptHeadHtml();
            document.getElementById('receipt-sim-foot').innerHTML = receiptFooterHtml();
        }
        // tanggal bon dari API berformat ISO-UTC (T17:00Z = tengah malam WIB); konversi ke Y-m-d zona lokal.
        function fmtPickupDate(v) {
            if (!v) return null;
            const d = new Date(v);
            return isNaN(d) ? String(v).slice(0, 10)
                : d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }
        // K92a+Rev5: bon di layar (kasir): Gambar | No | Barcode | Nama barang | Rak | QTY | HET | Harga Satuan | Total.
        function screenBonTable(rows) {
            const rp = v => 'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(v || 0);
            const ph = "{{ asset('images/placeholder-item.svg') }}";
            const th = (t, r) => `<th style="padding:4px 6px;border-bottom:1px solid #cbd5e1;text-align:${r ? 'right' : 'left'};white-space:nowrap">${t}</th>`;
            const td = (h, r, cls) => `<td class="${cls || ''}" style="padding:4px 6px;border-bottom:1px dashed #e2e8f0;vertical-align:middle;text-align:${r ? 'right' : 'left'}">${h}</td>`;
            // K92i D2: di bawah sm (640px) kolom Gambar/Barcode/Rak/HET disembunyikan dari kolom terpisah, tampil sebagai teks kecil di bawah nama.
            return `<style>.bon-sm{display:none}@media (min-width:640px){.bon-tbl{min-width:660px}.bon-lg{display:table-cell}}@media (max-width:639px){.bon-lg{display:none}.bon-sm{display:block}.bon-tbl th,.bon-tbl td{padding:4px 3px !important;font-size:10.5px}}</style><table class="bon-tbl" style="width:100%;border-collapse:collapse;font-size:11px" data-readonly-table="Bon di layar: baris dibangun dari keranjang/riwayat, tidak ada aksi per baris.">
                <thead><tr>${th('Gambar').replace('<th ', '<th class="bon-lg" ')}${th('No')}${th('Barcode').replace('<th ', '<th class="bon-lg" ')}${th('Nama barang')}${th('Rak').replace('<th ', '<th class="bon-lg" ')}${th('QTY', 1)}${th('HET', 1).replace('<th ', '<th class="bon-lg" ')}${th('Harga Satuan', 1)}${th('Total', 1)}</tr></thead>
                <tbody>${(() => { let n = 0; let lastPickup = null; return rows.map(r => {
                    // header tanggal pengambilan (bon langganan) sebelum baris tanggal yang berubah
                    const sep = (!r.head && r.pickupDate && r.pickupDate !== lastPickup)
                        ? `<tr style="background:#f0f9ff"><td colspan="9" style="padding:3px 6px;font-weight:bold;font-size:10px;color:#0369a1">Ambil: ${rcpEsc(fmtTanggal(r.pickupDate))}</td></tr>`
                        : '';
                    if (r.pickupDate) lastPickup = r.pickupDate;
                    const rackTxt = r.rack && r.rack !== '-' ? rcpEsc(r.rack) : '-';
                    const hetTxt = (r.het !== null && r.het !== undefined && Number(r.het) > 0) ? rp(r.het) : '-';
                    const smMeta = [r.rack && r.rack !== '-' ? 'Rak: ' + r.rack : '', (r.het !== null && r.het !== undefined && Number(r.het) > 0) ? 'HET: ' + rp(r.het) : ''].filter(Boolean).join(' · ');
                    return sep + (r.head
                    // K102b: kepala paket bundling (Nama Paket | QTY | Harga | Total); komponen di bawahnya menjorok tanpa nomor
                    ? `<tr style="background:#ecfdf5">${td('', 0, 'bon-lg')}${td(++n)}${td('', 0, 'bon-lg')}${td(`<span style="font-weight:bold;word-break:break-word">${rcpEsc(r.name)}</span><div style="font-size:9px;color:#047857">PAKET BUNDLING</div>`)}${td('-', 0, 'bon-lg')}${td(fmtQty(r.qty) + ' paket', 1)}${td('-', 1, 'bon-lg')}${td(rp(r.price), 1)}${td(`<b>${rp(r.total)}</b>`, 1)}</tr>`
                    : `<tr>
                    ${td(`<img src="${rcpEsc(r.img || ph)}" alt="" onerror="this.onerror=null;this.src='${ph}'" style="width:36px;height:36px;object-fit:contain;border:1px solid #e2e8f0;border-radius:6px;background:#f8fafc">`, 0, 'bon-lg')}
                    ${td(r.indent ? '' : ++n)}
                    ${td(`<span style="font-family:monospace;font-weight:bold;color:#1e293b;word-break:break-all">${rcpEsc(r.barcode || '-')}</span>`, 0, 'bon-lg')}
                    ${td(`<span style="font-weight:bold;word-break:break-word;${r.indent ? 'padding-left:14px;display:inline-block;font-weight:normal' : ''}">${r.indent ? '- ' : ''}${rcpEsc(r.name)}</span>${r.barcode ? `<span class="bon-sm" style="font-family:monospace;font-size:11px;font-weight:bold;color:#1e293b;word-break:break-all">${rcpEsc(r.barcode)}</span>` : ''}${smMeta ? `<span class="bon-sm" style="font-size:10px;color:#475569">${rcpEsc(smMeta)}</span>` : ''}`)}
                    ${td(`<span style="font-family:monospace;font-weight:600;color:#334155">${rackTxt}</span>`, 0, 'bon-lg')}
                    ${td(fmtQty(r.qty) + (r.unit ? ' ' + rcpEsc(r.unit) : ''), 1)}
                    ${td(`<span style="color:#475569">${hetTxt}</span>`, 1, 'bon-lg')}
                    ${td(rp(r.price), 1)}
                    ${td(`<b${r.indent ? ' style="font-weight:normal;color:#475569"' : ''}>${rp(r.total)}</b>${r.discount > 0 ? `<div style="font-size:10px;color:#e11d48">Disc: -${rp(r.discount)}</div>` : ''}`, 1)}
                </tr>`); }).join(''); })()}</tbody></table>`;
        }
        // D6: qty tanpa desimal tak berguna (1.0000 -> 1, 1.5 -> 1,5)
        // K96f: kode rak yang sudah berawalan "Rak" tidak diberi awalan lagi ("Rak B-1", bukan "Rak Rak B-1")
        function rackLabel(c) { c = String(c || '-'); return escHtml(/^rak\b/i.test(c) ? c : 'Rak ' + c); }
        function fmtQty(q) { return Number(q).toLocaleString('id-ID', { maximumFractionDigits: 4 }); }
        // K96b: "2 DUS" di bon (tanpa keterangan "1 DUS = 12 PCS"; itu hanya di keranjang). Tanpa satuan jual = angka saja.
        function saleItemQtyLabel(item) {
            return item.unit_name && Number(item.unit_factor) > 1 ? `${fmtQty(item.display_quantity)} ${String(item.unit_name).toUpperCase()}` : fmtQty(item.quantity);
        }
        function cartQtyLabel(item) { return cartFactor(item) > 1 ? `${fmtQty(item.qty)} ${String(item.unitName || '').toUpperCase()}` : fmtQty(item.qty); }
        // K103a: catatan bon di struk 58mm: hitam (bukan abu), dibungkus per baris, hanya bila ada isi.
        // K162: catatan "Diretur: ..." di nota (preview, cetak ulang).
        function receiptReturHtml(notes) {
            return (notes || []).map(n => `<div style="margin-top:6px;word-break:break-word;overflow-wrap:anywhere">${rcpEsc(n.text)}</div>`).join('');
        }
        function receiptNoteHtml(note) {
            note = String(note ?? '').trim();
            return note ? `<div style="margin-top:8px;white-space:pre-wrap;word-break:break-word;overflow-wrap:anywhere"><b>Catatan:</b> ${rcpEsc(note)}</div>` : '';
        }
        function receiptPrintCss() {
            const c = RECEIPT_CFG;
            return `@page { size: ${c.paper_width}mm auto; margin: 0 }
                    * { box-sizing: border-box; max-width: 100%; }
                    body { font-family: 'Courier New', monospace; font-size: ${c.font_size}px; width: ${c.content_width}mm; margin: 0; padding: 0 ${c.margin_right}mm 0 ${c.margin_left}mm; }
                    td { word-break: break-word; overflow-wrap: anywhere; vertical-align: top; }
                    td + td, .rec-nw { white-space: nowrap; word-break: normal; overflow-wrap: normal; }`;
        }
        document.addEventListener('DOMContentLoaded', applyReceiptSim);

        // ── Reprint Receipt ──
        function reprintReceipt() {
            // Trigger browser print
            const receiptContent = document.getElementById("receipt-modal").firstElementChild;
            const originalDisplay = receiptContent.style.display;
            receiptContent.style.display = 'block';

            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            const bonStatus = document.getElementById("pos-bon-status").value;
            const recTotalStr = document.getElementById('rec-total').innerText.replace(/[^0-9]/g, '');
            const recTotal = parseInt(recTotalStr) || 0;

            const printWin = window.open('', '_blank', 'width=400,height=600');
            printWin.document.write(`
                <html><head><title>Pratinjau Struk (belum tersimpan)</title>
                <style>
                    ${receiptPrintCss()}
                    table { width: 100%; border-collapse: collapse; }
                    td { padding: 2px 0; }
                    .text-right { text-align: right; }
                    .font-bold { font-weight: bold; }
                    .border-t { border-top: 1px dashed #000; }
                    .mt-2 { margin-top: 8px; }
                    .pt-2 { padding-top: 8px; }
                </style></head><body>
                <div style="text-align:center;margin-bottom:10px">
                    ${receiptHeadHtml()}
                    <p style="margin:4px 0;font-weight:bold;border:1px dashed #000;padding:2px">PRATINJAU (BELUM TERSIMPAN)</p>
                    <p style="margin:2px 0">No. Invoice: ${document.getElementById('rec-invoice').innerText}</p>
                    <p style="margin:2px 0">${document.getElementById('rec-date').innerText}</p>
                    <p style="margin:2px 0">${document.getElementById('rec-cashier').innerText}</p>
                </div>
                <table data-readonly-table="Tabel di dalam struk cetak (window popup terpisah via window.open/document.write), bukan bagian DOM halaman utama -- tidak pernah diklik user.">
                    <tr><td colspan="2"><b>Pelanggan:</b> ${document.getElementById('rec-customer').innerText}</td></tr>
                    <tr><td colspan="2"><b>No. Telp:</b> ${document.getElementById('rec-phone').innerText}</td></tr>
                    <tr><td colspan="2"><b>Plat:</b> ${document.getElementById('rec-plate').innerText}</td></tr>
                    <tr><td colspan="2"><b>Motor:</b> ${document.getElementById('rec-motor').innerText}</td></tr>
                    <tr><td colspan="2"><b>Pegawai:</b> ${document.getElementById('rec-mechanic').innerText}</td></tr>
                </table>
                <hr style="border-top:1px dashed #000;margin:8px 0">
                <table data-readonly-table="Tabel di dalam struk cetak (window popup terpisah via window.open/document.write), bukan bagian DOM halaman utama -- tidak pernah diklik user.">
                    ${Array.from(document.getElementById('rec-items-list').children).map(row => {
                        const top = row.children[0].children, sub = row.children[1].children;
                        return `<tr><td colspan="2">${top[0].innerText}</td></tr><tr><td class="rec-nw" style="font-size:10px;color:#666">${sub[0].innerText}</td><td class="text-right">${top[1].innerText}</td></tr>` + (sub[1] ? `<tr><td colspan="2" style="font-size:10px;color:#666">${sub[1].innerText}</td></tr>` : '');
                    }).join('')}
                </table>
                <hr style="border-top:1px dashed #000;margin:8px 0">
                <table data-readonly-table="Tabel di dalam struk cetak (window popup terpisah via window.open/document.write), bukan bagian DOM halaman utama -- tidak pernah diklik user.">
                    <tr><td>Subtotal</td><td class="text-right">${document.getElementById('rec-subtotal').innerText}</td></tr>
                    <tr><td>${document.getElementById('rec-discount-label').innerText}</td><td class="text-right">${document.getElementById('rec-discount').innerText}</td></tr>
                    ${document.getElementById('rec-tax-row').classList.contains('hidden') ? '' : (document.getElementById('rec-tax').innerText ? `<tr><td>${document.getElementById('rec-tax-label').innerText}</td><td class="text-right">${document.getElementById('rec-tax').innerText}</td></tr>` : `<tr><td colspan="2">${document.getElementById('rec-tax-label').innerText}</td></tr>`)}
                    ${window.posServiceFee > 0 ? `<tr><td>Biaya Jasa (${window.posServiceName || 'Pasang'})</td><td class="text-right">${document.getElementById('rec-service').innerText}</td></tr>` : ''}
                    <tr class="font-bold"><td>TOTAL</td><td class="text-right">${document.getElementById('rec-total').innerText}</td></tr>
                    ${payMethodRowsHtml(splitPaymentAmounts, document.getElementById('rec-payment-method').innerText)}
                    <tr><td>Status Bon</td><td class="text-right">${document.getElementById('rec-bon-status').innerText}</td></tr>
                    ${bonStatus !== 'lunas' ? (() => { const pd = parseInt(document.getElementById('receipt-cash-paid').value) || parseInt(document.getElementById('pos-down-payment').value) || 0; return `<tr><td>Dibayar</td><td class="text-right">${formatRp(pd)}</td></tr><tr><td>Kurang</td><td class="text-right"><b>${formatRp(Math.max(0, recTotal - pd))}</b></td></tr>`; })() : ''}
                </table>
                ${document.getElementById('rec-notes-row').classList.contains('hidden') ? '' : receiptNoteHtml(document.getElementById('rec-notes').innerText)}
                ${receiptFooterHtml()}
            </body></html>`);
            printWin.document.close();
            escClosesWindow(printWin);
            printWin.focus();
            printWin.print();
            
            receiptContent.style.display = originalDisplay;
        }

        // ── Cetak Ulang Existing Sale ──
        // preOpenedWin (R4): jendela cetak yang sudah dibuka langsung di event klik,
        // supaya pemblokir popup tidak menahannya setelah fetch async.
        // screen=true (preview di layar) -> tabel 7 kolom; tanpa flag = struk thermal ringkas (dipakai cetak, jangan diubah).
        // K129: baris metode pembayaran struk/pratinjau. Split (>= 2 metode) = satu baris per metode lengkap dengan nominal
        // ("Tunai Rp 100.000", "QRIS Rp 90.000"); selain itu satu baris "Metode". Dibaca dari data tersimpan/keranjang, bukan dari tampilan.
        const PAY_LABELS = { cash: 'Tunai', qris: 'QRIS', debit: 'Debit', kredit: 'Kredit' };
        function payMethodRowsHtml(splits, singleLabel) {
            const rp = v => 'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(v) || 0);
            const parts = (Array.isArray(splits) ? splits : []).filter(s => s && Number(s.amount) > 0);
            if (parts.length < 2) return `<tr><td>Metode</td><td style="text-align:right">${rcpEsc(parts.length === 1 ? (PAY_LABELS[parts[0].method] || parts[0].method) : singleLabel)}</td></tr>`;
            return parts.map(s => `<tr><td>${rcpEsc(PAY_LABELS[s.method] || s.method)}</td><td style="text-align:right">${rp(s.amount)}</td></tr>`).join('');
        }
        // K174: baris pratinjau bon di layar kasir (memuat Rak & HET khusus layar kasir; cetak thermal tetap tanpa HET/Rak).
        function buildScreenBonRows(sale) {
            return saleBonLines(sale.items).map(l => l.head ? l : (it => ({
                indent: l.indent,
                img: it.product?.image_url, barcode: it.product?.barcodes?.[0]?.barcode, name: it.custom_print_name || it.product_name || it.product?.name || 'Produk',
                rack: it.rack_code || it.product?.rack_location?.code || '-',
                qty: it.unit_name ? it.display_quantity : it.quantity, unit: it.unit_name ? String(it.unit_name).toUpperCase() : '',
                het: it.het_price ?? it.product?.het_price ?? null,
                price: Number(it.unit_name ? it.display_unit_price : it.unit_price), discount: Number(it.discount_amount) || 0, total: Number(it.subtotal) || (it.unit_price * it.quantity),
                pickupDate: fmtPickupDate(it.pickup_date),
            }))(l.item));
        }
        function buildSaleReceiptHtml(sale, screen = false) {
            const formatRp = val => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
            // item dikelompokkan per tanggal pengambilan (bon langganan 1-3 halaman tetap terbaca per kunjungan).
            let lastPickup = null;
            const itemsHtml = saleBonLines(sale.items).map(l => {
                const d = l.head ? null : fmtPickupDate(l.item.pickup_date);
                const sep = (d && d !== lastPickup) ? `<tr><td colspan="2" style="font-weight:bold;font-size:10px;padding-top:4px">Ambil: ${rcpEsc(fmtTanggal(d))}</td></tr>` : '';
                if (d) lastPickup = d;
                return sep + (l.head ? `
                <tr><td colspan="2"><b>PAKET: ${rcpEsc(l.name)}</b></td></tr>
                <tr><td class="rec-nw" style="font-size:10px;color:#666">${fmtQty(l.qty)} paket</td><td class="text-right"><b>${formatRp(l.total)}</b></td></tr>
            ` : (item => `
                <tr><td colspan="2">${l.indent ? '&nbsp;&nbsp;- ' : ''}${item.custom_print_name || item.product_name || item.product?.name || 'Produk'}</td></tr>
                <tr><td class="rec-nw" style="font-size:10px;color:#666">${saleItemQtyLabel(item)} x ${formatRp(item.unit_name ? item.display_unit_price : item.unit_price)}</td><td class="text-right">${formatRp(item.unit_name ? item.display_unit_price * item.display_quantity : item.unit_price * item.quantity)}</td></tr>
            `)(l.item));
            }).join('');
            const bonLabels = { lunas: 'Lunas', dp: 'DP / Kurang Bayar', hutang: 'Hutang', pending: 'Pending' };
            return `
                <div style="text-align:center;margin-bottom:10px">
                    ${receiptHeadHtml()}
                    <p style="margin:2px 0">${sale.invoice_number || sale.id}</p>
                    <p style="margin:2px 0">${fmtTanggalJam(sale.created_at)}</p>
                    <p style="margin:2px 0">${sale.cashier?.name || '-'}</p>
                </div>
                <table style="width:100%;border-collapse:collapse"><tbody>
                    <tr><td colspan="2"><b>Pelanggan:</b> ${sale.customer_name || 'Umum'}</td></tr>
                    ${sale.customer_phone ? `<tr><td colspan="2"><b>Telp:</b> ${sale.customer_phone}</td></tr>` : ''}
                    <tr><td colspan="2"><b>Plat:</b> ${sale.plate_number || '-'}</td></tr>
                    ${sale.motorcycle_type ? `<tr><td colspan="2"><b>Motor:</b> ${sale.motorcycle_type}</td></tr>` : ''}
                </tbody></table>
                <hr style="border-top:1px dashed #000;margin:8px 0">
                ${screen ? `<div style="overflow-x:auto">${screenBonTable(buildScreenBonRows(sale))}</div>` : `<table style="width:100%;border-collapse:collapse"><tbody>${itemsHtml}</tbody></table>`}
                <hr style="border-top:1px dashed #000;margin:8px 0">
                <table style="width:100%;border-collapse:collapse"><tbody>
                    <tr><td>Subtotal</td><td style="text-align:right">${formatRp(sale.subtotal || 0)}</td></tr>
                    ${sale.discount_amount > 0 ? `<tr><td>Diskon</td><td style="text-align:right">-${formatRp(sale.discount_amount)}</td></tr>` : ''}
                    ${Number(sale.tax_amount) > 0 ? `<tr><td>${ppnLabel(sale.tax_mode, sale.tax_rate)}</td><td style="text-align:right">${formatRp(sale.tax_amount)}</td></tr>` : ''}
                    ${sale.ppn_included ? '<tr><td colspan="2">Harga sudah termasuk PPN</td></tr>' : ''}
                    <tr style="font-weight:bold"><td>TOTAL</td><td style="text-align:right">${formatRp(sale.grand_total || 0)}</td></tr>
                    ${sale.service_fee > 0 ? `<tr><td>Biaya Jasa (${sale.service_name || 'Pasang'})</td><td style="text-align:right">${formatRp(sale.service_fee)}</td></tr>` : ''}
                    ${payMethodRowsHtml(sale.split_payments, PAY_LABELS[sale.payment_method] || sale.payment_method || '-')}
                    <tr><td>Status Bon</td><td style="text-align:right">${bonLabels[sale.bon_status] || 'Lunas'}</td></tr>
                    ${sale.bon_status && sale.bon_status !== 'lunas' && sale.due_date ? `<tr><td>Jatuh Tempo</td><td style="text-align:right">${rcpEsc(fmtTanggal(sale.due_date))}</td></tr>` : ''}
                    ${sale.bon_status && sale.bon_status !== 'lunas' ? (() => { const gt = sale.grand_total || 0, kurang = sale.outstanding != null ? sale.outstanding : gt - (sale.down_payment || 0); return `<tr><td>Dibayar</td><td style="text-align:right">${formatRp(gt - kurang)}</td></tr><tr><td>Kurang</td><td style="text-align:right"><b>${formatRp(kurang)}</b></td></tr>`; })() : ''}
                </tbody></table>
                ${receiptNoteHtml(sale.notes)}
                ${receiptReturHtml(sale.return_notes)}
                ${receiptFooterHtml()}`;
        }

        let previewSaleId = null;
        function previewSaleHistory(saleId) {
            previewSaleId = saleId;
            fetch(`/api/sales/${saleId}`)
                .then(r => r.json())
                .then(sale => {
                    const body = document.getElementById('sale-preview-body');
                    if (!body) return;
                    body.innerHTML = `<div style="font-family:'Courier New',monospace;font-size:12px;width:100%;margin:0 auto">${buildSaleReceiptHtml(sale, true)}</div>`;
                    document.getElementById('sale-preview-title').textContent = `Preview Nota - ${sale.invoice_number || sale.id}`;
                    document.getElementById('sale-preview-modal').classList.remove('hidden');
                })
                .catch(() => showToast('Gagal memuat data transaksi'));
        }
        function closeSalePreview() {
            const m = document.getElementById('sale-preview-modal');
            if (m) m.classList.add('hidden');
            previewSaleId = null;
        }
        function printPreviewSale() {
            if (previewSaleId) printExistingSale(previewSaleId);
        }
        // K133: unduh nota sebagai PDF (server: dompdf, nama berkas = nomor invoice) untuk dikirim ke konsumen.
        function savePreviewSalePdf(id = previewSaleId) {
            if (!id) return;
            const a = document.createElement('a');
            a.href = `/api/sales/${id}/pdf`;
            a.download = '';
            document.body.appendChild(a);
            a.click();
            a.remove();
        }

        function printExistingSale(saleId, preOpenedWin) {
            fetch(`/api/sales/${saleId}`)
                .then(r => r.json())
                .then(sale => {
                    const printWin = preOpenedWin || window.open('', '_blank', 'width=400,height=600');
                    if (!printWin) {
                        showToast('Jendela cetak diblokir browser. Izinkan pop-up untuk halaman ini.');
                        return;
                    }
                    printWin.document.write(`
                        <html><head><title>Cetak Ulang - ${sale.invoice_number || sale.id}</title>
                        <style>
                            ${receiptPrintCss()}
                            table { width: 100%; border-collapse: collapse; }
                            td { padding: 2px 0; }
                            .text-right { text-align: right; }
                            hr { border-top: 1px dashed #000; margin: 8px 0; }
                        </style></head><body>${buildSaleReceiptHtml(sale)}</body></html>`);
                    printWin.document.close();
                    escClosesWindow(printWin);
                    printWin.focus();
                    printWin.print();
                })
                .catch(() => {
                    if (preOpenedWin) preOpenedWin.close();
                    showToast('Gagal memuat data transaksi');
                });
        }

        // R4: setelah transaksi tersimpan -> dialog dengan nomor invoice asli + "Cetak Struk" / "Tutup".
        // Jendela cetak dibuka sinkron di listener klik tombol (bukan setelah promise) agar lolos pemblokir popup.
        function showSavedSaleDialog(saleId, invoiceNumber) {
            if (!window.Swal || !saleId) {
                showToast("Transaksi tersimpan" + (invoiceNumber ? " (" + invoiceNumber + ")" : "") + ".");
                return;
            }
            let printWin = null;
            Swal.fire({
                icon: 'success',
                title: 'Transaksi tersimpan',
                html: invoiceNumber ? `No. Invoice: <b>${invoiceNumber}</b>` : '',
                showCancelButton: true,
                showDenyButton: true, // K133: Simpan PDF nota (nama berkas = nomor invoice)
                denyButtonText: 'Simpan PDF',
                denyButtonColor: '#0284c7',
                allowOutsideClick: false, // R4b: hanya tertutup lewat "Cetak Struk"/"Tutup" (atau Esc)
                confirmButtonText: 'Cetak Struk',
                cancelButtonText: 'Tutup',
                confirmButtonColor: '#005D3F',
                cancelButtonColor: '#6b7280',
                customClass: {
                    popup: 'rounded-3xl p-6 shadow-2xl font-sans',
                    confirmButton: 'px-5 py-2.5 rounded-xl font-bold text-xs cursor-pointer',
                    cancelButton: 'px-5 py-2.5 rounded-xl font-bold text-xs cursor-pointer',
                    denyButton: 'px-5 py-2.5 rounded-xl font-bold text-xs cursor-pointer'
                },
                didOpen: () => {
                    const btn = Swal.getConfirmButton();
                    if (btn) btn.addEventListener('click', () => {
                        printWin = window.open('', '_blank', 'width=400,height=600');
                    }, { capture: true, once: true });
                }
            }).then(res => {
                if (res.isConfirmed) printExistingSale(saleId, printWin);
                else if (res.isDenied) savePreviewSalePdf(saleId);
            });
        }

        document.addEventListener("DOMContentLoaded", () => {
            // Check active session & role
            const role = localStorage.getItem("bengkel_role") || "kasir";
            if (role === "gudang") {
                window.location.href = "{{ route('dashboard.warehouse') }}";
                return;
            }

            // Load data from API
            loadPosData();
        });

        function renderSidebar() {
            // No-op (handled by layout wrappers and partials)
        }


        // Customer picker: search input + dropdown. Picking a customer sets selectedCustomer,
        // fills name+phone, and switches activeTier to the customer's price_tier (re-pricing cart).
        // Typing a free name without picking keeps selectedCustomer = null and uses tab tier.

        function getProductPriceForActiveTier(p) {
            const tier = parseInt(activeTier) || 1;
            if (tier === 4) return p.t4;
            if (tier === 3) return p.t3;
            if (tier === 2) return p.t2;
            return p.t1;
        }

        // ── Tab Handler: switch price tier and update UI ──
        function switchPriceTier(key) {
            const newTier = TAB_TIER[key];
            if (newTier === undefined) return;
            // P4: server memaksa tier pelanggan terpilih -> tab lain tidak boleh dipakai
            if (selectedCustomer && Object.values(TAB_TIER).includes(selectedCustomer.tier) && newTier !== selectedCustomer.tier) {
                showToast("Harga mengikuti tier pelanggan");
                return;
            }
            activeTier = newTier;
            updateTabVisuals();
            recalculateCartPrices(true);
            // Harga kartu katalog ikut tier aktif -> render ulang halaman yang sama (semua tier sudah ada di data)
            renderCatalog();
            togglePlateRequired();
            updateReceiptCustomerDisplay();
        }

        function updateTabVisuals() {
            // Reset semua tombol
            ['umum', 'bengkel', 'langganan', 'dealer'].forEach(t => {
                const btn = document.getElementById('tab-' + t);
                if (btn) {
                    btn.classList.remove('border-emerald-600', 'text-emerald-800', 'bg-emerald-50');
                    btn.classList.add('border-transparent', 'text-slate-500');
                }
            });
            // Tunujuk tab aktif
            const activeKey = Object.keys(TAB_TIER).find(k => TAB_TIER[k] === activeTier);
            if (activeKey) {
                const btn = document.getElementById('tab-' + activeKey);
                if (btn) {
                    btn.classList.remove('border-transparent', 'text-slate-500'); // E8-06: kelas bawaan menimpa gaya aktif
                    btn.classList.add('border-emerald-600', 'text-emerald-800', 'bg-emerald-50');
                }
            }
            updateTierLock();
        }

        // P4: selama pelanggan terpilih, hanya tab tier pelanggan yang aktif
        function updateTierLock() {
            const lockedTier = (selectedCustomer && Object.values(TAB_TIER).includes(selectedCustomer.tier)) ? selectedCustomer.tier : null;
            Object.keys(TAB_TIER).forEach(k => {
                const btn = document.getElementById('tab-' + k);
                if (!btn) return;
                const locked = lockedTier !== null && TAB_TIER[k] !== lockedTier;
                btn.disabled = locked;
                btn.classList.toggle('opacity-40', locked);
                btn.classList.toggle('cursor-not-allowed', locked);
                if (locked) {
                    btn.title = 'Harga mengikuti tier pelanggan';
                } else {
                    btn.removeAttribute('title');
                }
            });
        }

        function togglePlateRequired() {
            const plateInput = document.getElementById('pos-plate-number');
            if (!plateInput) return;
            // Untuk Umum (Tier 1), plat tidak wajib. Untuk Bengkel/Langganan/Dealer (Tier 2/3/4), wajib.
            if (activeTier === TAB_TIER.umum) {
                plateInput.removeAttribute('required');
            } else {
                plateInput.setAttribute('required', '');
            }
        }

        function updateReceiptCustomerDisplay() {
            const el = document.getElementById('rec-customer');
            if (el) {
                const customerNameInput = document.getElementById('pos-customer-name')?.value?.trim();
                el.innerText = customerNameInput || TIER_LABEL[activeTier] || TIER_LABEL[TAB_TIER.umum];
            }
        }

        // force=true (ganti tier/pelanggan) = harga hasil ubahan kasir kembali ke harga tier; pindah tab order tidak menghapusnya.
        function recalculateCartPrices(force = false) {
            repriceBundles(force); // K102b: harga paket dibagi ulang ke komponen menurut tier aktif
            cart.forEach(item => {
                if (item.bundle) return;
                if (item.fixedPrice) return; // K92b: baris bon yang diubah memakai harga bon lama (juga saat force)
                if (item.priceEdited && !force) return; // K92a: harga satuan hasil ubahan kasir
                item.price = Math.round(getProductPriceForActiveTier(item.product) * cartFactor(item));
                item.priceEdited = false;
            });
            renderCart();
        }

        // ── Customer Picker Functions ──
        function onCustomerSearch() {
            const query = document.getElementById('pos-customer-search').value.toLowerCase().trim();
            const dropdown = document.getElementById('customer-dropdown');
            
            if (!query) {
                dropdown.classList.add('hidden');
                return;
            }
            
            const matches = customers.filter(c => 
                (c.name && c.name.toLowerCase().includes(query)) ||
                (c.phone && c.phone.toLowerCase().includes(query))
            ).slice(0, 10);
            
            if (matches.length === 0) {
                dropdown.innerHTML = '<div class="p-3 text-xs text-slate-400 text-center">Tidak ditemukan pelanggan</div>';
            } else {
                dropdown.innerHTML = matches.map(c => `
                    <div class="p-3 cursor-pointer hover:bg-slate-50 transition-colors border-b border-slate-100 last:border-b-0" onclick="selectCustomer(${c.id})">
                        <div class="text-sm font-semibold text-slate-800">${c.name}</div>
                        <div class="text-xs text-slate-500">${c.phone || '-'}</div>
                        <div class="text-[10px] text-emerald-600">${TIER_LABEL[c.tier] || ''}</div>
                    </div>
                `).join('');
            }
            dropdown.classList.remove('hidden');
        }

        function selectCustomer(id) {
            const c = customers.find(c => c.id === id);
            if (!c) return;
            
            selectedCustomer = c;
            document.getElementById('pos-customer-name').value = c.name;
            
            // Switch to customer's tier and re-price cart
            const key = Object.keys(TAB_TIER).find(k => TAB_TIER[k] === c.tier);
            if (key) switchPriceTier(key);
            
            // Show clear button
            document.getElementById('pos-customer-clear').classList.remove('hidden');
            
            // Close dropdown
            document.getElementById('customer-dropdown').classList.add('hidden');
            document.getElementById('pos-customer-search').value = '';

            showToast(`Pelanggan: ${c.name} (${TIER_LABEL[c.tier] || ''})`);

            // pelanggan punya bon aktif? Tawarkan lanjut ke bon itu (bon langganan).
            offerOpenBon(c);
        }

        function clearCustomer() {
            selectedCustomer = null;
            document.getElementById('pos-customer-name').value = '';
            document.getElementById('pos-customer-search').value = '';
            document.getElementById('customer-dropdown').classList.add('hidden');
            document.getElementById('pos-customer-clear').classList.remove('hidden');
            
            // Hide clear button
            document.getElementById('pos-customer-clear').classList.add('hidden');
            
            // Switch back to Umum (tier 1)
            switchPriceTier('umum');
        }

        // Close customer dropdown when clicking outside
        document.addEventListener('click', function(e) {
            const picker = document.getElementById('pos-customer-picker');
            if (picker && !picker.contains(e.target)) {
                document.getElementById('customer-dropdown').classList.add('hidden');
            }
        });

        // Montir: select (menggantikan kartu "Mekanik Bertugas"); sumber data sama (absensi hari ini).
        let mechanicOptions = [];
        function renderMechanicSelect() {
            const sel = document.getElementById("pos-mechanic-select");
            if (!sel) return;
            const list = mechanicOptions.slice();
            if (selectedMechanic && selectedMechanic.id && !list.some(m => String(m.id) === String(selectedMechanic.id))) {
                list.push({ id: selectedMechanic.id, name: selectedMechanic.name || 'Montir' });
            }
            sel.innerHTML = '';
            const none = document.createElement('option');
            none.value = ''; none.textContent = list.length ? '— Tanpa montir —' : '— Belum ada montir terdaftar (Karyawan) —';
            sel.appendChild(none);
            list.forEach(m => {
                const o = document.createElement('option');
                o.value = m.id; o.textContent = m.name;
                sel.appendChild(o);
            });
            sel.value = selectedMechanic ? String(selectedMechanic.id) : '';
        }

        function renderMechanics() { renderMechanicSelect(); } // data montir datang dari loadPosContext

        function onMechanicChange() {
            const sel = document.getElementById("pos-mechanic-select");
            const opt = sel.options[sel.selectedIndex];
            selectedMechanic = sel.value ? { id: isNaN(sel.value) ? sel.value : Number(sel.value), name: opt ? opt.textContent : '' } : null;
            if (typeof window.saveTab === "function") window.saveTab();
        }

        // Kasir: dari /api/pos/context; cadangan = user yang login saja.
        let selectedCashierId = CURRENT_USER_ID;
        let cashierOptions = [];
        function renderCashierSelect() {
            const sel = document.getElementById("pos-cashier-select");
            if (!sel) return;
            sel.innerHTML = '';
            cashierOptions.forEach(c => {
                const o = document.createElement('option');
                o.value = c.id; o.textContent = c.name + (c.username ? ' (' + c.username + ')' : '');
                sel.appendChild(o);
            });
            if (!(selectedCashierId && cashierOptions.some(c => String(c.id) === String(selectedCashierId)))) {
                // E8-03: pilihan tersimpan yang tak ada di daftar -> pengguna login, lalu entri pertama
                const fb = cashierOptions.find(c => String(c.id) === String(CURRENT_USER_ID)) || cashierOptions[0];
                selectedCashierId = fb ? fb.id : null;
            }
            if (selectedCashierId) sel.value = String(selectedCashierId);
        }
        function onCashierChange() {
            selectedCashierId = document.getElementById("pos-cashier-select").value || null;
            if (typeof window.saveTab === "function") window.saveTab();
        }
        function loadPosContext() {
            const me = { id: CURRENT_USER_ID, name: CURRENT_USER_NAME, username: '' };
            cashierOptions = me.id ? [me] : [];
            renderCashierSelect();
            fetch('/api/pos/context')
                .then(r => r.ok ? r.json() : Promise.reject())
                .then(ctx => {
                    const list = Array.isArray(ctx.cashiers) ? ctx.cashiers : [];
                    if (list.length) cashierOptions = list;
                    mechanicOptions = Array.isArray(ctx.mechanics) ? ctx.mechanics : [];
                    renderMechanicSelect();
                    if (ctx.user && ctx.user.id && !selectedCashierId) selectedCashierId = ctx.user.id;
                    renderCashierSelect();
                    renderHistCashierSelect();
                    const loc = document.getElementById("pos-location-name");
                    if (loc) loc.textContent = (ctx.user && ctx.user.warehouse_name) || 'Semua lokasi';
                    window.POS_USER_WAREHOUSE_ID = (ctx.user && ctx.user.warehouse_id) || null;
                    if (typeof renderCatalog === 'function' && products.length) renderCatalog();
                })
                .catch(() => { /* API belum ada: tetap pakai user login */ });
        }

        function renderCategoryPills() {
            const container = document.getElementById("category-pills");
            container.innerHTML = "";
            
            // K31: daftar kategori dari server (bukan dari produk yang termuat)
            const categories = ["Semua", ...posCategoryNames.filter(c => c !== "Paket Bundling")]; // K102b: paket pindah ke tab Bundling

            // K149: dropdown Jenis berisi daftar yang sama dengan pil
            fillFilterSelect('catalog-f-category', categories.slice(1).map(c => ({ v: c, t: c })), selectedCategory === 'Semua' ? '' : selectedCategory, 'Semua Jenis');

            categories.forEach(c => {
                const btn = document.createElement("button");
                const isActive = selectedCategory === c;
                btn.className = isActive 
                    ? "bg-[#005D3F] text-white text-xs font-bold px-4 py-2 rounded-full cursor-pointer shrink-0 transition-colors"
                    : "bg-white border border-slate-200 hover:border-slate-300 text-slate-600 text-xs font-bold px-4 py-2 rounded-full cursor-pointer shrink-0 transition-colors";
                
                btn.innerText = c;
                btn.onclick = () => {
                    selectedCategory = c;
                    try { localStorage.setItem('pos_catalog_category', c); } catch (e) { /* abaikan */ }
                    catalogPage = 1;
                    renderCategoryPills();
                    reloadCatalog();
                };
                container.appendChild(btn);
            });
        }

        function onSearchCatalog() {
            searchQuery = document.getElementById("catalog-search").value.trim();
            catalogPage = 1;
            // K31: cari di server, ditunda 250 ms; permintaan lama dibatalkan di reloadCatalog
            clearTimeout(catalogTimer);
            catalogTimer = setTimeout(reloadCatalog, 250);
        }

        // ── Barcode Scanner Support (Gun Scanner) ──
        function updateScanToggleVisual() {
            const btn = document.getElementById("scan-toggle-btn");
            if (!btn) return;
            btn.setAttribute('aria-pressed', scanMode);
            if (scanMode) {
                btn.setAttribute('title', 'Mode scan AKTIF — klik untuk nonaktifkan');
                btn.classList.remove("text-emerald-700", "hover:text-emerald-800", "text-slate-400", "bg-slate-100", "border", "border-slate-300", "hover:text-slate-600");
                btn.classList.add("text-white", "bg-emerald-600", "hover:bg-emerald-700", "shadow-md", "shadow-emerald-900/25");
            } else {
                btn.setAttribute('title', 'Mode scan MATI — klik untuk mengaktifkan');
                btn.classList.remove("text-white", "bg-emerald-600", "hover:bg-emerald-700", "shadow-md", "shadow-emerald-900/25");
                btn.classList.add("text-emerald-700", "hover:text-emerald-800");
            }
        }

        function toggleScanMode() {
            scanMode = !scanMode;
            updateScanToggleVisual();
            showToast(scanMode ? 'Mode scan diaktifkan' : 'Mode scan dimatikan', 'info');
            // Fokuskan ke input pencarian
            const search = document.getElementById("catalog-search");
            if (search) search.focus();
        }

        // Cari produk by exact barcode match (case-insensitive, trimmed)
        // K35: kode pemasok boleh berisi spasi/strip/titik -> bandingkan utuh, spasi ganda dilipat
        function normScanCode(code) {
            return String(code || '').trim().replace(/\s+/g, ' ').toLowerCase();
        }
        function findProductByBarcode(code) {
            if (!code) return null;
            return barcodeIndex.get(normScanCode(code)) || null;
        }

        // Proses hasil scan: tambah ke keranjang via addToCart yang sudah ada
        async function processScanResult(code, quietMiss = false) {
            let product = findProductByBarcode(code);
            if (!product) {
                // K31: tidak ada di halaman termuat -> cari persis (barcode/SKU) di server
                try {
                    const res = await fetch('/api/products?per_page=20&q=' + encodeURIComponent(code.trim()));
                    const found = res.ok ? ((await res.json()).data || []).map(mapPosProduct) : [];
                    const lc = normScanCode(code);
                    product = found.find(p => (p.barcodesList || []).some(b => normScanCode(b) === lc) || normScanCode(p.sku) === lc) || null;
                    if (product) registerProduct(product);
                } catch (e) { console.error('Cari barcode gagal:', e); }
            }
            if (!product) {
                // Input tidak dikosongkan supaya bisa dikoreksi manual
                if (!quietMiss) showToast('Barcode tidak dikenali: ' + code, 'error');
                return false;
            }
            // addToCart sudah menangani: stok habis, stok tidak cukup,
            // dan qty bertambah bila produk sama (bukan duplikat baris)
            addToCart(product);
            return true;
        }

        // Handler Enter pada #catalog-search (mode scan aktif)
        async function handleCatalogKeyDown(e) {
        if (e.key === 'ArrowDown' && catalogView === 'list') {
            const first = document.querySelector('#catalog-list tbody tr');
            if (first) { e.preventDefault(); first.focus(); }
            return;
        }
        if (e.key === 'Enter' && scanMode) {
            e.preventDefault();
            const val = document.getElementById("catalog-search").value.trim();
            if (!val) return;

            // K35: selalu coba cocok persis (barcode/SKU apa adanya). Gagal -> cari biasa;
            // toast "tidak dikenali" hanya untuk satu token alfanumerik >= 6 (maksud E2-15), selain itu mungkin nama.
            const looksLikeBarcode = /^[A-Za-z0-9]+$/.test(val) && val.length >= 6;
            if (await processScanResult(val, !looksLikeBarcode)) {
                document.getElementById("catalog-search").value = "";
                onSearchCatalog();
                document.getElementById("catalog-search").focus();
                return;
            }
            onSearchCatalog();
        }
    }

        // Global scanner capture via document keydown (speed heuristic)
        // Barcode scanner mengetik cepat lalu Enter, fokus tidak harus di search box.
        function isModalOpen() {
            return (!document.getElementById("split-modal").classList.contains("hidden"))
                || (!document.getElementById("receipt-modal").classList.contains("hidden"))
                || (!document.getElementById("void-modal").classList.contains("hidden"))
                || (!document.getElementById("pos-product-modal").classList.contains("hidden"))
                || (!document.getElementById("mf-modal").classList.contains("hidden"))
                || (!document.getElementById("sale-preview-modal").classList.contains("hidden"))
                || (!document.getElementById("pending-pay-modal").classList.contains("hidden"))
                || (window.Swal && Swal.isVisible() && !Swal.getPopup().classList.contains("swal2-toast")); // R4: dialog SweetAlert terbuka (toast tidak dihitung)
        }

        // Apakah fokus sedang di elemen teks/form yang harus dilindungi dari scan?
        function isProtectedInput(el) {
            if (!el) return false;
            const tag = el.tagName.toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select') return true;
            return el.isContentEditable === true;
        }

        function flushScanBuffer() {
            clearTimeout(scanBufferTimer);
            scanBufferTimer = null;
            const code = scanBuffer.trim();
            scanBuffer = "";
            lastScanTime = 0;
            // Jika ini burst scanner yang terkonfirmasi, kembalikan field ke nilai semula
            // (karakter scanner sudah masuk ke field, padahal tidak seharusnya)
            if (scanFieldSnapshot) {
                const { el, value } = scanFieldSnapshot;
                if (el && typeof el.value === 'string') {
                    el.value = value;
                }
                scanFieldSnapshot = null;
            }
            if (!code) return;
            processScanResult(code);
        }

        (function initScanner() {
            // Reset buffer saat idle > 100ms
            function resetScanBuffer() {
                scanBuffer = "";
                lastScanTime = 0;
                scanFieldSnapshot = null;
            }

            document.addEventListener('keydown', function (e) {
                // Cek modal terbuka → jangan ganggu input di dalam modal
                if (isModalOpen()) return;
                if (currentView !== 'transaksi') return; // scanner hanya di tampilan Transaksi Baru
                // Hanya aktif saat mode scan ON
                if (!scanMode) return;

                const activeEl = document.activeElement;
                // Jika fokus di #catalog-search, biarkan handler input yang tangani (point 2)
                if (activeEl && activeEl.id === 'catalog-search') return;

                // Enter / Tab → akhiri scan (scanner kirim Enter setelah barcode)
                if (e.key === 'Enter' || e.key === 'Tab') {
                    e.preventDefault();
                    if (scanBuffer.length >= 4) {
                        flushScanBuffer();
                    } else {
                        resetScanBuffer();
                    }
                    return;
                }

                // Karakter input biasa (bukan modifier / navigation)
                if (e.ctrlKey || e.altKey || e.metaKey) return;
                if (e.key.length !== 1) return; // hanya karakter tunggal

                // Cek kecepatan: scanner mengetik < 50ms per karakter
                const now = performance.now();
                if (scanBuffer.length > 0 && (now - lastScanTime) > 50) {
                    // Jeda terlalu besar → tidak pola scanner, reset buffer
                    resetScanBuffer();
                }

                // Simpan snapshot field saat burst scanner dimulai (karakter pertama)
                if (scanBuffer.length === 0 && isProtectedInput(activeEl) && activeEl) {
                    scanFieldSnapshot = {
                        el: activeEl,
                        value: activeEl.value !== undefined ? activeEl.value : '',
                        selectionStart: activeEl.selectionStart,
                        selectionEnd: activeEl.selectionEnd
                    };
                }

                lastScanTime = now;
                scanBuffer += e.key;

                // Reset idle timeout (buffer di-reset bila idle > 100ms)
                clearTimeout(scanBufferTimer);
                scanBufferTimer = setTimeout(resetScanBuffer, 100);

                if (scanBuffer.length >= 40) {
                    flushScanBuffer();
                }
            });
        })();

        // ── Catalog pager (P1) ──
        function goCatalogPage(page) {
            catalogPage = page;
            reloadCatalog();
            const search = document.getElementById("catalog-search");
            if (search) search.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }

        function renderCatalogPager(total, totalPages, start, end) {
            const pager = document.getElementById("catalog-pager");
            if (!pager) return;
            if (total === 0) {
                pager.classList.add("hidden");
                pager.innerHTML = "";
                return;
            }
            pager.classList.remove("hidden");
            const btnBase = "min-w-[2rem] h-8 px-2.5 rounded-lg border text-xs font-bold transition-colors";
            const btnIdle = "border-slate-200 bg-white text-slate-600 hover:bg-slate-50";
            const btnActive = "border-emerald-600 bg-emerald-600 text-white";
            const btnDisabled = "border-slate-200 bg-white text-slate-300 cursor-not-allowed";

            // Nomor halaman: 1, terakhir, dan aktif±1; sisanya diringkas jadi "…"
            const pages = [];
            for (let i = 1; i <= totalPages; i++) {
                if (i === 1 || i === totalPages || Math.abs(i - catalogPage) <= 1) {
                    pages.push(i);
                } else if (pages[pages.length - 1] !== '…') {
                    pages.push('…');
                }
            }
            const numHtml = pages.map(n => n === '…'
                ? `<span class="px-1 text-slate-400">…</span>`
                : `<button type="button" onclick="goCatalogPage(${n})" class="${btnBase} ${n === catalogPage ? btnActive : btnIdle}">${n}</button>`
            ).join('');
            const prevDisabled = catalogPage <= 1;
            const nextDisabled = catalogPage >= totalPages;

            pager.innerHTML = `
                <span>Menampilkan <b class="text-slate-700">${start}–${end}</b> dari <b class="text-slate-700">${total}</b> produk</span>
                <div class="flex flex-wrap items-center gap-1.5">
                    <button type="button" ${prevDisabled ? 'disabled' : `onclick="goCatalogPage(${catalogPage - 1})"`} class="${btnBase} ${prevDisabled ? btnDisabled : btnIdle}">Sebelumnya</button>
                    ${numHtml}
                    <button type="button" ${nextDisabled ? 'disabled' : `onclick="goCatalogPage(${catalogPage + 1})"`} class="${btnBase} ${nextDisabled ? btnDisabled : btnIdle}">Berikutnya</button>
                </div>
            `;
        }

        // ── Mode tampilan katalog: grid (kartu) / list (tabel); pilihan diingat di localStorage ──
        let catalogView = 'grid';
        try { if (localStorage.getItem('pos_catalog_view') === 'list') catalogView = 'list'; } catch (e) { /* abaikan */ }
        function setCatalogView(v) {
            catalogView = (v === 'list') ? 'list' : 'grid';
            try { localStorage.setItem('pos_catalog_view', catalogView); } catch (e) { /* abaikan */ }
            renderCatalog();
        }
        function toggleCatalogView() { setCatalogView(catalogView === 'grid' ? 'list' : 'grid'); }
        function updateCatalogViewButtons() {
            const on = "p-2.5 rounded-xl border border-emerald-600 bg-emerald-50 text-emerald-700 cursor-pointer focus:outline-none focus:ring-1 focus:ring-emerald-600";
            const off = "p-2.5 rounded-xl border border-slate-200 bg-white text-slate-500 cursor-pointer focus:outline-none focus:ring-1 focus:ring-emerald-600";
            const g = document.getElementById('catalog-view-grid'), l = document.getElementById('catalog-view-list');
            if (g) { g.className = catalogView === 'grid' ? on : off; g.setAttribute('aria-pressed', catalogView === 'grid'); }
            if (l) { l.className = catalogView === 'list' ? on : off; l.setAttribute('aria-pressed', catalogView === 'list'); }
        }

        let catalogListItems = [];
        // Satu aksi tambah untuk baris daftar (klik / Enter): jasa -> Biaya Jasa, habis -> toast, selain itu -> keranjang
        function activateCatalogRow(idx) {
            const p = catalogListItems[idx];
            if (!p) return;
            if (!p.noStock && p.stock <= 0) { showToast("Stok di lokasi ini habis!"); return; }
            addToCart(p);
        }
        function onCatalogRowKey(e, idx) {
            const row = e.currentTarget;
            if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); activateCatalogRow(idx); }
            else if (e.key === 'ArrowDown' && row.nextElementSibling) { e.preventDefault(); row.nextElementSibling.focus(); }
            else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (row.previousElementSibling) row.previousElementSibling.focus();
                else document.getElementById('catalog-search').focus();
            }
        }

        const SEES_COST = @json(\App\Models\Product::hppVisibleTo(auth()->user())); // K214: saklar Lihat Harga Modal
        function catalogFakturLine(p) { // K208
            if (!SEES_COST) return '';
            return window.HppAccess ? `<div class="whitespace-nowrap"><span class="text-[9px] uppercase tracking-wider text-slate-400">Modal Faktur</span> ${window.HppAccess.renderFaktur(p.modalFaktur, { locked: Boolean(p.modalLocked), productId: p.id })}</div>` : '';
        }
        function catalogModalLine(p, numFn) {
            if (!SEES_COST) return '';
            if (window.HppAccess && window.HppAccess.isProtected()) {
                return `<div class="whitespace-nowrap"><span class="text-[9px] uppercase tracking-wider text-slate-400">Modal</span> ${window.HppAccess.renderCell(p.modal, { compact: true, locked: Boolean(p.modalLocked) })}</div>`;
            }
            return `<div class="whitespace-nowrap"><span class="text-[9px] uppercase tracking-wider text-slate-400">Modal</span> <span>${p.modal !== null && p.modal !== undefined ? numFn(p.modal) : '-'}</span></div>`;
        }
        // Tabel daftar (K133: tata letak seperti daftar gudang, muat di panel tanpa geser datar): Nama + kode/barcode/kategori
        // bertumpuk, Stok (satuan, status), chip stok per gudang (satu per baris), tiga harga bertumpuk, aksi bertumpuk.
        // TIDAK menampilkan harga pokok / nilai stok (Harga Modal = nilai tampil K74).
        function renderCatalogList(items) {
            const box = document.getElementById("catalog-list");
            const myWh = window.POS_USER_WAREHOUSE_ID;
            const num = v => new Intl.NumberFormat('id-ID').format(Math.round(v || 0));
            const th = (t, right) => `<th class="${right ? 'text-right' : 'text-left'} px-2 py-2.5 align-bottom">${t}</th>`;
            const price = (label, v, cls) => `<div class="whitespace-nowrap"><span class="text-[9px] uppercase tracking-wider text-slate-400">${label}</span> <span class="${cls}">${v !== null && v !== undefined ? num(v) : '-'}</span></div>`;
            catalogListItems = items;
            const rows = items.map((p, i) => {
                const out = !p.noStock && p.stock <= 0;
                const low = !out && !p.noStock && p.stock <= (p.min || 0);
                const status = p.isNonInv ? ['Non-inventaris', 'bg-slate-100 text-slate-600'] : p.isService ? ['Jasa', 'bg-indigo-50 text-indigo-700'] : out ? ['Habis', 'bg-rose-50 text-rose-600'] : low ? ['Menipis', 'bg-amber-50 text-amber-700'] : ['Tersedia', 'bg-emerald-50 text-emerald-700'];
                const chips = p.noStock ? '' : (p.stockByWh || []).map(w => {
                    const act = myWh && String(w.warehouse_id) === String(myWh);
                    return `<div class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded ${act ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-slate-50 text-slate-600'}"><span class="text-emerald-700">${escHtml(w.name)}:</span> ${escHtml(w.qty)} <span class="font-mono text-slate-500">&middot; ${rackLabel(w.rack_code)}</span></div>`;
                }).join('');
                const tags = [
                    p.category ? `<span class="inline-flex items-center px-2 py-0.5 bg-slate-200/80 border border-slate-300 rounded-md text-xs font-bold text-slate-950">${escHtml(p.category)}</span>` : '',
                    p.brand && p.brand !== '-' ? `<span class="inline-flex items-center gap-1.5 px-2 py-0.5 bg-slate-200/80 border border-slate-300 rounded-md text-xs font-extrabold text-black">${p.brandImage ? `<img src="${escHtml(p.brandImage)}" alt="" width="14" height="14" class="w-3.5 h-3.5 object-contain rounded-sm shrink-0" onerror="this.remove()">` : ''}${escHtml(p.brand)}</span>` : '',
                ].filter(Boolean).join(' ');
                return `<tr tabindex="0" onclick="activateCatalogRow(${i})" onkeydown="onCatalogRowKey(event, ${i})"
                        class="border-b border-slate-50 hover:bg-emerald-50 focus:bg-emerald-50 focus:outline-none select-none ${out ? 'cursor-not-allowed text-slate-400' : 'cursor-pointer text-slate-700'}">
                    <td class="px-2 py-2" style="min-width:9rem">
                        <div class="font-bold text-slate-800 break-words">${escHtml(p.name)}</div>
                        <div class="font-mono text-[10px] text-slate-500 break-all mt-0.5"><b>${escHtml(p.sku || '-')}</b>${p.barcode ? ' &middot; <span class="barcode-text barcode-dense">' + escHtml(p.barcode) + '</span>' : ''}</div>
                        ${tags ? `<div class="flex flex-wrap gap-1 mt-0.5">${tags}</div>` : ''}
                        <div class="mt-1 space-y-0.5 text-[10px] text-slate-500 break-words">
                            <div><span class="font-bold uppercase tracking-wider text-slate-400">Spesifikasi:</span> <span class="${(p.specification || '').trim() ? 'text-slate-700 font-medium' : 'text-slate-400'}">${escHtml((p.specification || '').trim() || '-')}</span></div>
                            <div><span class="font-bold uppercase tracking-wider text-slate-400">Persamaan:</span> <span class="${(p.alias || '').trim() ? 'text-slate-700 font-medium' : 'text-slate-400'}">${escHtml((p.alias || '').trim() || '-')}</span></div>
                        </div>
                        ${p.notes ? `<div class="text-[10px] text-slate-400 mt-0.5 break-words">${escHtml(p.notes)}</div>` : ''}
                    </td>
                    <td class="px-2 py-2 text-right align-top">
                        <div class="font-bold">${p.noStock ? '-' : escHtml(p.stock)} <span class="font-normal text-slate-500">${escHtml(p.unit || 'pcs')}</span></div>
                        <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded-full text-[9px] font-bold ${status[1]}">${status[0]}</span>
                        ${p.noStock ? '' : `<div class="text-[9px] text-slate-400 mt-0.5">Stok Min. ${escHtml(p.min || 0)}</div>`}
                    </td>
                    <td class="px-2 py-2 align-top"><div class="flex flex-col items-start gap-1">${chips}</div></td>
                    <td class="px-2 py-2 text-right align-top">
                        ${catalogModalLine(p, num)}${catalogFakturLine(p)}${price('HET', p.hetPrice, '')}${price('Jual', p.t1, 'font-bold text-emerald-700')}
                    </td>
                    <td class="px-1 py-1 align-top">${catalogActionsHtml(p, 'flex flex-col items-start')}</td>
                </tr>`;
            }).join('');
            box.innerHTML = `<table id="catalog-list-table" class="w-full text-[11px]">
                <thead><tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                    ${th('Nama / Kode / Barcode')}${th('Stok', true)}${th('Stok per Gudang')}${th('Harga', true)}${th('Aksi')}
                </tr></thead>
                <tbody>${rows}</tbody></table>`;
        }

        function renderCatalog() {
            const grid = document.getElementById("catalog-grid");
            grid.innerHTML = "";
            updateCatalogViewButtons();
            const listBox = document.getElementById("catalog-list");
            const showList = catalogView === 'list';
            grid.classList.toggle('hidden', showList);
            listBox.classList.toggle('hidden', !showList);
            
            // K31: server sudah menyaring + memaginasi; `products` = halaman aktif
            const filtered = products;

            if (filtered.length === 0) {
                let emptyMsg = searchQuery 
                    ? "Produk tidak ditemukan"
                    : (selectedCategory !== "Semua" ? "Belum ada produk di kategori ini" : "Produk tidak ditemukan");
                grid.innerHTML = `
                    <div class="col-span-full py-10 text-center text-slate-400 font-medium">
                        ${emptyMsg}
                    </div>
                `;
                renderCatalogPager(0, 0, 0, 0);
                // daftar kosong: tampilkan pesan di area grid walau mode list
                grid.classList.remove('hidden');
                listBox.classList.add('hidden');
                return;
            }

            const pageItems = products;
            renderCatalogPager(catalogMeta.total, catalogMeta.last, catalogMeta.from, catalogMeta.to);

            if (showList) {
                renderCatalogList(pageItems);
                return;
            }

            pageItems.forEach(p => {
                const div = document.createElement("div");
                // P2: jasa tidak punya stok -> tidak pernah "HABIS"; klik = baris keranjang tanpa batas stok
                const isOutOfStock = !p.noStock && p.stock <= 0;
                div.className = `bg-white border border-slate-100 rounded-2xl p-4 shadow-sm select-none ${isOutOfStock ? 'cursor-not-allowed opacity-70' : 'hover:shadow-md transition-shadow cursor-pointer'}`;
                if (isOutOfStock) {
                    div.title = "Stok di lokasi ini habis";
                } else {
                    div.onclick = () => addToCart(p);
                }
                div.innerHTML = catalogCardHtml(p, isOutOfStock);
                grid.appendChild(div);
            });
        }

        const escHtml = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        const rpPlain = v => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v || 0));

        // Kartu produk (seperti kartu "Cari Barang" dasbor gudang). Harga Jual = SELALU tier 1 (t1);
        // keranjang tetap memakai harga sesuai tab tier. Tanpa HPP.
        // ── K96b: Detail / Riwayat / Kartu Stok produk di dalam POS ──
        function openPosProductModal(title, p) {
            document.getElementById('ppm-title').textContent = title;
            document.getElementById('ppm-sub').textContent = p.name + (p.sku ? ' · ' + p.sku : '');
            document.getElementById('ppm-body').innerHTML = '<div class="text-center text-sm text-slate-400 py-8">Memuat...</div>';
            const m = document.getElementById('pos-product-modal');
            if (m.classList.contains('hidden')) ppmReturnFocus = document.activeElement;
            m.classList.remove('hidden');
            document.body.classList.add('modal-open');
            document.getElementById('ppm-close').focus(); // a11y: fokus pindah ke modal
        }
        let ppmReturnFocus = null;
        let currentPosDetailId = null;
        function closePosProductModal() {
            currentPosDetailId = null;
            document.getElementById('pos-product-modal').classList.add('hidden');
            document.body.classList.remove('modal-open');
            if (ppmReturnFocus && ppmReturnFocus.isConnected) ppmReturnFocus.focus();
            ppmReturnFocus = null;
        }
        function ppmRow(label, valueHtml) {
            return `<div><span class="text-slate-400 block text-[10px] font-bold uppercase">${label}</span><p class="font-bold text-slate-800 break-words">${valueHtml}</p></div>`;
        }
        // K154/K214: foto rak & gambar produk di Detail Produk kasir, klik untuk memperbesar (judul = teks, bukan HTML)
        function showPosImage(url, heading, text) {
            Swal.fire({ imageUrl: url, imageAlt: heading, titleText: heading, text: text || '', showConfirmButton: false, showCloseButton: true, imageWidth: 520, customClass: { container: 'swal-pos-top' } });
        }
        function openPosDetail(id) {
            const p = productById.get(id);
            if (!p) return;
            currentPosDetailId = id;
            openPosProductModal('Detail Produk', p);
            const placeholderImg = "{{ asset('images/placeholder-item.svg') }}";
            const img = p.image_url || (p.image_path && p.image_path.startsWith('http') ? p.image_path : placeholderImg);
            const units = (p.saleUnits || []).filter(u => u.factor > 1).map(u => `1 ${String(u.name).toUpperCase()} = ${fmtQty(u.factor)} ${escHtml(String(p.unit).toUpperCase())}`).join(' · ');
            const tiers = [1, 2, 3, 4].map(t => ({ t, v: p['t' + t] })).filter(x => x.t === 1 || x.v > 0)
                .map(x => ppmRow('Harga Jual ' + escHtml((TIER_LABEL && TIER_LABEL[x.t]) || ('Tier ' + x.t)), rpPlain(x.v))).join('');
            const wh = (p.stockByWh || []).map(w => `<div class="flex justify-between gap-3 py-1.5 border-b border-slate-100 text-xs"><span class="font-bold text-slate-700">${escHtml(w.name)}</span><span class="text-slate-600"><b class="text-slate-800">${escHtml(w.qty)}</b> ${escHtml(p.unit)} &middot; ${rackLabel(w.rack_code)}${w.rack_image_url ? ` <img src="${escHtml(w.rack_image_url)}" alt="Foto rak" title="Foto rak - klik untuk perbesar" onclick="showPosImage(this.src, 'Foto Rak', this.dataset.t)" data-t="${escHtml(w.name)}" onerror="this.remove()" class="inline-block align-middle w-8 h-8 ml-1 object-cover rounded border border-slate-200 cursor-pointer hover:opacity-80">` : ''}</span></div>`).join('');
            const specText = (p.specification || '').trim();
            const aliasText = (p.alias || '').trim();
            const brandValueHtml = p.brandImage
                ? `<span class="inline-flex items-center gap-1.5 font-extrabold text-black"><img src="${escHtml(p.brandImage)}" alt="" width="18" height="18" class="w-4.5 h-4.5 object-contain rounded-sm shrink-0" onerror="this.remove()">${escHtml(p.brand || '-')}</span>`
                : `<span class="font-extrabold text-black">${escHtml(p.brand || '-')}</span>`;
            document.getElementById('ppm-body').innerHTML = `
                <div class="flex gap-5 items-start flex-wrap">
                    ${img !== placeholderImg
                        ? `<button type="button" onclick="showPosImage(this.firstElementChild.src, this.dataset.t)" data-t="${escHtml(p.name)}" aria-label="Perbesar gambar ${escHtml(p.name)}" class="shrink-0 rounded-xl cursor-pointer hover:opacity-80 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600"><img src="${escHtml(img)}" onerror="this.onerror=null;this.parentElement.disabled=true;this.parentElement.classList.remove('cursor-pointer','hover:opacity-80');this.src='${placeholderImg}'" alt="" class="w-28 h-28 object-cover rounded-xl border border-slate-100 bg-slate-100"></button>`
                        : `<img src="${placeholderImg}" alt="" class="w-28 h-28 object-cover rounded-xl border border-slate-100 bg-slate-100">`}
                    <div class="flex-1 min-w-[220px] grid grid-cols-2 gap-3 text-xs">
                        ${ppmRow('Kode Item (SKU)', escHtml(p.sku || '-'))}
                        ${ppmRow('Barcode', '<span class="barcode-text">' + escHtml((p.barcodesList || []).join(', ') || '-') + '</span>')}
                        ${ppmRow('Merk', brandValueHtml)}
                        ${ppmRow('Jenis', '<span class="font-bold text-slate-950">' + escHtml(p.category || '-') + '</span>')}
                        ${ppmRow('Spesifikasi', specText ? '<span class="whitespace-pre-line font-semibold">' + escHtml(specText) + '</span>' : '<span class="text-slate-400 font-normal">-</span>')}
                        ${ppmRow('Persamaan', aliasText ? '<span class="font-semibold">' + escHtml(aliasText) + '</span>' : '<span class="text-slate-400 font-normal">-</span>')}
                        ${ppmRow('Satuan', escHtml(p.unit || 'pcs') + (units ? '<br><span class="text-[10px] text-slate-500 font-semibold">' + units + '</span>' : ''))}
                        ${ppmRow('Stok Minimum', p.noStock ? '-' : escHtml(p.min || 0))}
                        ${!SEES_COST ? '' : (window.HppAccess && window.HppAccess.isProtected()) ? ppmRow('Harga Modal', window.HppAccess.renderCell(p.modal, { locked: Boolean(p.modalLocked) })) : (p.modal !== null && p.modal !== undefined ? ppmRow('Harga Modal', rpPlain(p.modal)) : '')}
                        ${SEES_COST && window.HppAccess && (window.HppAccess.isProtected() || p.modalFaktur !== undefined) ? ppmRow('Harga Modal Faktur', window.HppAccess.renderFaktur(p.modalFaktur, { locked: Boolean(p.modalLocked), productId: p.id })) : ''}
                        ${p.hetPrice !== null && p.hetPrice !== undefined ? ppmRow('HET', rpPlain(p.hetPrice)) : ''}
                        ${tiers}
                    </div>
                </div>
                ${p.noStock ? `<div class="mt-4 text-xs font-bold text-indigo-600">${p.isNonInv ? 'Non-inventaris (tanpa stok)' : 'Jasa (tanpa stok)'}</div>` : `
                <div class="mt-5 bg-slate-50 border border-slate-200 rounded-2xl p-4">
                    <div class="font-extrabold text-sm text-slate-800 pb-2 mb-1 border-b border-slate-200">${p.isBundle ? 'TERSEDIA: ' + escHtml(p.stock) + ' paket' : 'TOTAL: ' + escHtml(p.stock) + ' ' + escHtml(p.unit)}</div>
                    ${wh || '<div class="text-xs text-slate-400 py-2">Belum ada stok di gudang.</div>'}
                </div>`}
                ${p.motor ? ppmRow('Cocok untuk motor', escHtml(p.motor)).replace('<div>', '<div class="mt-4">') : ''}
                ${p.isBundle ? bundleComponentsTable(p.bundleDetail) : (p.notes ? ppmRow('Keterangan', escHtml(p.notes)).replace('<div>', '<div class="mt-3">') : '')}
                ${CAN_TAMBAH_ITEM && !p.isBundle ? `<button type="button" onclick="duplicateProductPos(${id})" class="mt-5 w-full bg-sky-50 border border-sky-300 hover:bg-sky-100 text-sky-800 text-xs font-bold py-2.5 rounded-xl cursor-pointer">Duplikasi Item Baru</button>` : ''}`;
        }
        // duplikasi item dari Detail Produk POS (kasir ber-saklar tambah_item_baru).
        // Semua data item A disalin; yang wajib diganti: nama + barcode baru.
        async function duplicateProductPos(id) {
            if (!CAN_TAMBAH_ITEM) { showToast('Anda tidak punya hak tambah item baru.'); return; }
            let full;
            try {
                const r = await fetch(`/api/products/${id}`, { headers: { 'Accept': 'application/json' } });
                if (!r.ok) throw new Error('http ' + r.status);
                full = await r.json();
            } catch (e) { showToast('Gagal memuat data produk'); return; }

            const res = await Swal.fire({
                title: 'Duplikasi Item',
                html: `<div class="text-sm text-left space-y-2">
                    <div class="text-[11px] text-slate-500">Data item asal disalin (kategori, satuan, harga, konversi, alias), tanpa gambar dan link. Barcode wajib diganti.</div>
                    <label class="block">Nama item<br><input id="dup-name" value="${escHtml(full.name || '')}" class="mt-1 w-full border rounded px-2 py-1.5 text-xs"></label>
                    <label class="block">SKU <span class="text-slate-400">(kosong = otomatis)</span><br><input id="dup-sku" class="mt-1 w-full border rounded px-2 py-1.5 text-xs"></label>
                    <label class="block">Barcode <b class="text-rose-500">*</b><br><input id="dup-barcode" value="${escHtml(full.barcodes?.[0]?.barcode || '')}" class="mt-1 w-full border rounded px-2 py-1.5 text-xs"></label>
                </div>`,
                showCancelButton: true,
                confirmButtonText: 'Simpan Item Baru',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#005D3F',
                customClass: { container: 'swal-pos-top' }, // di atas modal Detail Produk (z-9990)
                preConfirm: () => {
                    const v = {
                        name: document.getElementById('dup-name').value.trim(),
                        sku: document.getElementById('dup-sku').value.trim(),
                        barcode: document.getElementById('dup-barcode').value.trim(),
                    };
                    // K212: pesan tampil di dialog, isian tidak hilang.
                    const asal = (full.barcodes || []).map(b => String(b.barcode || '').trim().toLowerCase());
                    const error = !v.name ? 'Nama item wajib diisi.'
                        : !v.barcode ? 'Barcode baru wajib diisi.'
                        : asal.includes(v.barcode.toLowerCase()) ? 'Barcode masih sama dengan item asal. Ganti dengan barcode baru.'
                        : null;
                    if (error) { Swal.showValidationMessage(error); return false; }
                    return v;
                },
            });
            if (!res.isConfirmed) return;
            const v = res.value;

            const body = {
                name: v.name,
                sku: v.sku || undefined,
                barcodes: [v.barcode],
                category_id: full.category_id,
                brand_id: full.brand_id,
                base_unit_id: full.base_unit_id,
                rack_location_id: full.rack_location_id || null,
                racks: (full.racks || []).map(r => ({ warehouse_id: r.warehouse_id, rack_location_id: r.rack_location_id })),
                product_type: full.product_type || 'product',
                owner_entity_id: full.owner_entity_id || null,
                owner_split: !!full.owner_split,
                price_tier_1: full.price_tier_1 || 0,
                price_tier_2: full.price_tier_2 || 0,
                price_tier_3: full.price_tier_3 || 0,
                price_tier_4: full.price_tier_4 || 0,
                het_price: full.het_price || null,
                min_stock_threshold: full.min_stock_threshold || 0,
                is_flagged_for_alert: full.is_flagged_for_alert ? 1 : 0,
                is_original: full.is_original || false,
                is_sellable: full.is_sellable !== false,
                specification: full.specification || null,
                keywords: full.keywords || null,
                notes: full.notes || null,
                aliases: (full.aliases || []).map(a => a.alias),
                unit_conversions: (full.unit_conversions || []).map(uc => ({ from_unit_id: uc.from_unit_id, to_unit_id: uc.to_unit_id, conversion_factor: uc.conversion_factor })),
                motorcycle_type_ids: (full.motorcycle_types || []).map(m => m.id),
            };
            if (full.hpp) body.hpp = parseFloat(full.hpp);

            fetch('/api/products', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                body: JSON.stringify(body),
            })
            .then(r => r.json().then(json => { if (!r.ok) throw { status: r.status, json }; return json; }))
            .then(json => {
                closePosProductModal();
                loadPosData(true);
                showToast('Item baru "' + json.data.name + '" (sku ' + (json.data.sku || '-') + ') tersimpan.');
            })
            .catch(err => {
                console.error('Duplikasi item gagal:', err);
                const json = err?.json;
                const msg = json?.message || (json?.errors ? Object.values(json.errors)[0]?.[0] : '') || 'Gagal menyimpan item baru!';
                showToast(msg);
            });
        }
        function bundleComponentRackHtml(c) {
            if (Array.isArray(c.racks) && c.racks.length) {
                return `<div class="space-y-0.5 leading-tight text-[10px] whitespace-nowrap">${c.racks.map(r => `<div><span class="text-slate-400 font-medium">${escHtml(r.warehouse_name)}:</span> <span class="font-mono font-semibold text-slate-700">${escHtml(r.rack_code || '-')}</span></div>`).join('')}</div>`;
            }
            return escHtml(c.rack || '-');
        }
        // K102a: Keterangan paket bundling = daftar komponen penyusun (barcode, nama, merk, rak, stok, HET, harga jual, qty).
        function bundleComponentsTable(rows) {
            if (!rows || !rows.length) return ppmRow('Keterangan', 'Paket bundling belum punya komponen.').replace('<div>', '<div class="mt-3">');
            const th = (t, r) => `<th class="px-2 py-1.5 ${r ? 'text-right' : 'text-left'}">${t}</th>`;
            const num = v => (v === null || v === undefined) ? '-' : escHtml(fmtQty(v));
            const rp = v => (v === null || v === undefined) ? '-' : rpPlain(v);
            return `<div class="mt-4"><span class="text-slate-400 block text-[10px] font-bold uppercase mb-1">Komponen penyusun</span>
                <div class="overflow-x-auto"><table class="w-full text-[11px]" data-readonly-table="Daftar komponen paket: baris hanya baca.">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-200"><tr>${th('Barcode')}${th('Nama')}${th('Merk')}${th('Rak')}${th('Stok', true)}${th('HET', true)}${th('Harga Jual', true)}${th('Qty/Paket', true)}</tr></thead>
                    <tbody class="divide-y divide-slate-100">${rows.map(c => `<tr class="align-top">
                        <td class="px-2 py-1.5 font-mono barcode-text barcode-dense">${escHtml(c.barcode || '-')}</td>
                        <td class="px-2 py-1.5 font-bold text-slate-800">${escHtml(c.name || '-')}</td>
                        <td class="px-2 py-1.5">${escHtml(c.brand || '-')}</td>
                        <td class="px-2 py-1.5">${bundleComponentRackHtml(c)}</td>
                        <td class="px-2 py-1.5 text-right">${num(c.stock)}</td>
                        <td class="px-2 py-1.5 text-right">${rp(c.het_price)}</td>
                        <td class="px-2 py-1.5 text-right">${rp(c.price)}</td>
                        <td class="px-2 py-1.5 text-right font-bold">${num(c.quantity)}</td></tr>`).join('')}</tbody>
                </table></div></div>`;
        }

        async function fetchPosStockCard(id, whId, from, to) {
            const u = new URLSearchParams({ product_id: id });
            if (whId) u.set('warehouse_id', whId);
            if (from) u.set('date_from', from);
            if (to) u.set('date_to', to);
            const res = await fetch('/api/pos/stock-card?' + u, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return (await res.json()).data || {};
        }
        function ppmLedgerTable(ledger, unit) {
            if (!ledger.length) return '<div class="text-center text-sm text-slate-400 py-8">Belum ada mutasi stok.</div>';
            const th = (t, r) => `<th class="px-2 py-2 ${r ? 'text-right' : 'text-left'}">${t}</th>`;
            return `<div class="overflow-x-auto"><table class="w-full text-[11px] whitespace-nowrap" data-readonly-table="Modal kartu stok POS: baris hanya baca.">
                <thead><tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">${th('Tanggal')}${th('Jenis')}${th('No. Dokumen')}${th('Gudang')}${th('Pengguna')}${th('Masuk', 1)}${th('Keluar', 1)}${th('Saldo', 1)}</tr></thead>
                <tbody>${ledger.map(r => `<tr class="border-b border-slate-50 text-slate-700"${r.is_pending ? ' style="background:#fef9c3" title="Bon belum selesai: stok sudah terpotong"' : ''}>
                    <td class="px-2 py-1.5">${escHtml(fmtTanggalJam(r.date))}</td>
                    <td class="px-2 py-1.5 font-bold">${escHtml(r.type || '-')}</td>
                    <td class="px-2 py-1.5 font-mono" style="white-space:normal">${escHtml(r.document_no || '-')}</td>
                    <td class="px-2 py-1.5">${escHtml(r.entity_name || '-')}</td>
                    <td class="px-2 py-1.5 font-semibold">${escHtml(r.user_name || '-')}</td>
                    <td class="px-2 py-1.5 text-right text-emerald-700 font-bold">${r.qty_in > 0 ? escHtml(fmtQty(r.qty_in)) : '-'}</td>
                    <td class="px-2 py-1.5 text-right text-rose-600 font-bold">${r.qty_out > 0 ? escHtml(fmtQty(r.qty_out)) : '-'}</td>
                    <td class="px-2 py-1.5 text-right font-extrabold text-slate-800">${escHtml(fmtQty(r.balance))} ${escHtml(unit || '')}</td>
                </tr>`).join('')}</tbody></table></div>`;
        }
        // Riwayat = 30 mutasi stok terakhir (semua gudang), terbaru di atas.
        async function openPosRiwayat(id) {
            const p = productById.get(id);
            if (!p) return;
            currentPosDetailId = null;
            openPosProductModal('Riwayat Produk', p);
            try {
                const d = await fetchPosStockCard(id);
                const ledger = (d.ledger || []).slice(-30).reverse();
                document.getElementById('ppm-body').innerHTML = ppmLedgerTable(ledger, p.unit);
            } catch (e) {
                document.getElementById('ppm-body').innerHTML = '<div class="text-center text-sm text-rose-500 py-8">Gagal memuat riwayat stok</div>';
            }
        }
        // Kartu Stok = data yang sama dengan Laporan Stok -> Kartu Stok, dengan filter gudang + tanggal.
        function openPosKartuStok(id) {
            const p = productById.get(id);
            if (!p) return;
            currentPosDetailId = null;
            openPosProductModal('Kartu Stok', p);
            const whOpts = '<option value="">Semua gudang</option>' + (p.stockByWh || []).map(w => `<option value="${escHtml(w.warehouse_id)}">${escHtml(w.name)}</option>`).join('');
            const inp = 'bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600';
            document.getElementById('ppm-body').innerHTML = `
                <div class="flex flex-wrap items-end gap-2 mb-4">
                    <label class="text-[10px] font-bold text-slate-400 uppercase">Gudang<select id="ppm-wh" class="${inp} block mt-0.5">${whOpts}</select></label>
                    <label class="text-[10px] font-bold text-slate-400 uppercase">Dari<input type="date" id="ppm-from" class="${inp} block mt-0.5"></label>
                    <label class="text-[10px] font-bold text-slate-400 uppercase">Sampai<input type="date" id="ppm-to" class="${inp} block mt-0.5"></label>
                    <button type="button" onclick="loadPosKartuStok(${id})" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-lg text-xs cursor-pointer">Tampilkan</button>
                </div>
                <div id="ppm-kartu"></div>`;
            loadPosKartuStok(id);
        }
        window.addEventListener('hpp:changed', async () => {
            await reloadCatalog();
            const m = document.getElementById('pos-product-modal');
            const id = currentPosDetailId;
            if (id && m && !m.classList.contains('hidden')) {
                try {
                    const r = await fetch(`/api/products/${id}`, { headers: { 'Accept': 'application/json' } });
                    if (r.ok) {
                        // K216: endpoint detail tak membawa stok gudang kasir, stok per gudang, dan satuan jual -> ambil modalnya saja
                        const { modal, modalLocked, modalFaktur } = mapPosProduct(await r.json());
                        Object.assign(productById.get(id), { modal, modalLocked, modalFaktur });
                        if (currentPosDetailId === id) openPosDetail(id);
                    }
                } catch (e) { /* biarkan modal apa adanya */ }
            }
        });
        async function loadPosKartuStok(id) {
            const p = productById.get(id);
            const box = document.getElementById('ppm-kartu');
            box.innerHTML = '<div class="text-center text-sm text-slate-400 py-8">Memuat...</div>';
            try {
                const d = await fetchPosStockCard(id, document.getElementById('ppm-wh').value, document.getElementById('ppm-from').value, document.getElementById('ppm-to').value);
                const card = (t, v, c) => `<div class="bg-slate-50 border border-slate-100 rounded-xl px-3 py-2"><span class="block text-[10px] font-bold text-slate-400 uppercase">${t}</span><b class="${c || 'text-slate-800'} text-sm">${escHtml(fmtQty(v || 0))}</b></div>`;
                box.innerHTML = `<div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-3">${card('Saldo Awal', d.beginning_stock)}${card('Total Masuk', d.total_in, 'text-emerald-700')}${card('Total Keluar', d.total_out, 'text-rose-600')}${card('Saldo Akhir', d.ending_stock)}</div>` + ppmLedgerTable(d.ledger || [], p.unit);
            } catch (e) {
                box.innerHTML = '<div class="text-center text-sm text-rose-500 py-8">Gagal memuat kartu stok</div>';
            }
        }

        // K96b: tombol Detail / Riwayat / Kartu Stok di kartu & baris daftar; tidak boleh menambah ke keranjang.
        function catalogActionsHtml(p, cls) {
            const b = (fn, label, color) => `<button type="button" onclick="event.stopPropagation();${fn}(${p.id})" onkeydown="if(event.key!=='Escape')event.stopPropagation()" class="text-[10px] font-bold ${color} px-3 py-1.5 rounded-lg transition-all cursor-pointer">${label}</button>`;
            return `<span class="${cls}">${b('openPosDetail', 'Detail', 'text-emerald-700 hover:bg-emerald-50')}${CAN_STOCK_CARD ? b('openPosRiwayat', 'Riwayat', 'text-violet-700 hover:bg-violet-50') + b('openPosKartuStok', 'Kartu Stok', 'text-sky-700 hover:bg-sky-50') : ''}${p.linkUrl ? `<a href="${escHtml(p.linkUrl)}" target="_blank" rel="noopener noreferrer" onclick="event.stopPropagation()" onkeydown="if(event.key!=='Escape')event.stopPropagation()" class="text-[10px] font-bold text-amber-700 hover:bg-amber-50 px-3 py-1.5 rounded-lg transition-all cursor-pointer">Link</a>` : ''}</span>`;
        }
        function catalogCardHtml(p, isOutOfStock) {
            const placeholderImg = "{{ asset('images/placeholder-item.svg') }}";
            const hasImg = !!(p.image_url || (p.image_path && p.image_path.startsWith('http')));
            const imgUrl = p.image_url || (hasImg ? p.image_path : placeholderImg);
            const myWh = window.POS_USER_WAREHOUSE_ID;
            const chips = (p.stockByWh || []).map(w => ({ name: w.name, qty: w.qty, rack: w.rack_code, active: myWh && String(w.warehouse_id) === String(myWh) }));
            const stockLine = p.isBundle
                ? (isOutOfStock ? `<span class="font-bold text-rose-600">Komponen habis</span>` : `<span class="font-bold text-emerald-700">${p.stock >= 1e9 ? 'Paket' : 'Tersedia ' + escHtml(p.stock) + ' paket'}</span>`)
                : p.isService
                ? `<span class="font-bold text-indigo-600">Jasa</span>`
                : (isOutOfStock
                    ? `<span class="font-bold text-rose-600">Habis di lokasi ini</span>`
                    : `<span class="font-bold text-slate-800">Stok: ${escHtml(p.stock)} pcs</span>`);
            return renderProductSummary({
                imgHtml: `<img src="${escHtml(imgUrl)}" onerror="this.onerror=null;this.src='${placeholderImg}'" alt="${escHtml(p.name)}" class="w-16 h-16 object-cover rounded-xl border border-slate-100 bg-slate-100 shrink-0">`,
                name: p.name, sku: p.sku, category: p.category, brand: p.brand, brandImage: p.brandImage, barcode: p.barcode,
                barcodeExtra: (p.barcodesList || []).length - 1, het: p.hetPrice, modal: p.modal, modalLocked: Boolean(p.modalLocked), showModalFaktur: true, modalFaktur: p.modalFaktur, productId: p.id, price: p.t1, stockLine, chips, isService: p.isService, isNonInventory: p.isNonInv,
                specification: p.specification, aliases: p.alias ? p.alias.split(',').map(s => s.trim()).filter(Boolean) : [], showSpecMeta: true,
            }) + catalogActionsHtml(p, 'flex gap-2 mt-3 pt-3 border-t border-slate-50');
        }

        // K102b: paket bundling masuk keranjang sebagai baris KOMPONEN (tiap komponen = baris biasa) yang dikelompokkan
        // lewat item.bundle (objek grup bersama: key, name, productId, qty, product). Total paket = jumlah baris komponen.
        function allocBundlePrices(bundleProduct, comps) {
            // Harga paket (1 paket) dibagi ke komponen sebanding Harga Jual x qty-per-paket; harga satuan bulat rupiah,
            // sisa pembulatan ditaruh di komponen terakhir ber-qty 1 (bila ada) agar jumlah = harga paket.
            const total = Math.max(0, Math.round(getProductPriceForActiveTier(bundleProduct)));
            let w = comps.map(c => getProductPriceForActiveTier(c.product) * c.per);
            let sw = w.reduce((a, b) => a + b, 0);
            if (!(sw > 0)) { w = comps.map(c => c.per); sw = w.reduce((a, b) => a + b, 0); }
            let absorb = comps.length - 1;
            for (let i = comps.length - 1; i >= 0; i--) { if (comps[i].per === 1) { absorb = i; break; } }
            const out = comps.map((c, i) => Math.round(total * w[i] / sw / c.per));
            const others = comps.reduce((a, c, i) => a + (i === absorb ? 0 : out[i] * c.per), 0);
            out[absorb] = Math.max(0, Math.round((total - others) / comps[absorb].per));
            return out;
        }
        function bundlePayload(item) {
            return item.bundle ? { bundle_group: item.bundle.key, bundle_product_id: item.bundle.productId, bundle_name: item.bundle.name, bundle_qty: item.bundle.qty } : {};
        }
        function bundleLines(key) { return cart.filter(i => i.bundle && i.bundle.key === key); }
        function addBundleToCart(product) {
            const comps = product.bundleComponents || [];
            if (!comps.length) { showToast('Paket belum punya komponen.'); return; }
            const existing = cart.find(i => i.bundle && i.bundle.productId === product.id);
            if (existing) { changeBundleQty(existing.bundle.key, 1); return; }
            const bad = comps.find(c => !c.product.noStock && c.per > c.product.stock);
            if (bad) { showToast(`Stok komponen "${bad.product.name}" tidak mencukupi!`); return; }
            const grp = { key: 'b' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6), name: product.name, productId: product.id, qty: 1, product: product };
            const prices = allocBundlePrices(product, comps);
            comps.forEach((c, i) => cart.push({ product: c.product, price: prices[i], qty: c.per, bundlePer: c.per, bundle: grp, priceEdited: true, discount: 0, discountType: 'fixed' }));
            renderCart();
        }
        function changeBundleQty(key, d) {
            const lines = bundleLines(key);
            if (!lines.length) return;
            const grp = lines[0].bundle;
            if (grp.qty + d <= 0) { removeBundle(key); return; }
            const bad = d > 0 && lines.find(l => !l.product.noStock && (l.qty + d * l.bundlePer) * cartFactor(l) > l.product.stock);
            if (bad) { showToast(`Stok komponen "${bad.product.name}" tidak mencukupi!`); return; }
            lines.forEach(l => {
                l.qty = Math.max(l.bundlePer, l.qty + d * l.bundlePer);
                if ((l.discountType || 'fixed') !== 'percentage') l.discount = Math.min(l.discount, l.price * l.qty);
            });
            grp.qty += d;
            renderCart();
        }
        function removeBundle(key) {
            const lines = bundleLines(key);
            for (let i = cart.length - 1; i >= 0; i--) { if (cart[i].bundle && cart[i].bundle.key === key) cart.splice(i, 1); }
            if (!cart.length) setGlobalDiscount(); // K221
            renderCart();
            if (lines.length) showToast(`Paket "${lines[0].bundle.name}" dihapus dari keranjang.`);
        }
        function bundleTotal(key) { return bundleLines(key).reduce((a, l) => a + itemSubtotalRp(l), 0); }
        function refreshBundleTotals() {
            document.querySelectorAll('[data-bundle-total]').forEach(el => {
                el.textContent = 'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(bundleTotal(el.dataset.bundleTotal));
            });
        }
        function bundleHeaderHtml(grp) {
            const k = escHtml(grp.key);
            return `<div data-bundle-head="${k}" class="mt-2 py-2 px-2 bg-emerald-50 border border-emerald-100 rounded-xl flex items-center justify-between gap-2 flex-wrap">
                <div class="min-w-0"><span class="block text-[9px] font-extrabold uppercase tracking-wide text-emerald-700">Paket Bundling</span>
                    <span class="block text-xs font-extrabold text-slate-800 leading-tight break-words">${escHtml(grp.name)}</span></div>
                <div class="flex items-center gap-2 shrink-0 ml-auto">
                    <div class="flex items-center border border-emerald-200 rounded-full p-0.5 bg-white select-none">
                        <button type="button" onclick="changeBundleQty('${k}', -1)" aria-label="Kurangi paket" class="w-5 h-5 max-lg:w-8 max-lg:h-8 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 text-[10px] font-bold">-</button>
                        <span data-bundle-qty="${k}" class="w-8 text-center text-[10px] font-bold text-slate-800">${fmtQty(grp.qty)}</span>
                        <button type="button" onclick="changeBundleQty('${k}', 1)" aria-label="Tambah paket" class="w-5 h-5 max-lg:w-8 max-lg:h-8 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 text-[10px] font-bold">+</button>
                    </div>
                    <span data-bundle-total="${k}" class="text-xs font-extrabold text-emerald-800 tracking-tight">Rp${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(bundleTotal(grp.key))}</span>
                    <button type="button" onclick="removeBundle('${k}')" class="text-rose-600 hover:text-rose-800 font-semibold text-[10px] max-lg:min-h-8 max-lg:px-2">Hapus paket</button>
                </div></div>`;
        }
        function repriceBundles(force) {
            const done = new Set();
            cart.forEach(i => {
                if (!i.bundle || done.has(i.bundle.key) || !i.bundle.product) return;
                done.add(i.bundle.key);
                const lines = bundleLines(i.bundle.key);
                if (!force && lines.some(l => l.manualPrice)) return;
                const prices = allocBundlePrices(i.bundle.product, lines.map(l => ({ product: l.product, per: l.bundlePer })));
                lines.forEach((l, n) => { l.price = prices[n]; l.manualPrice = false; });
            });
        }
        function posItemRackCode(p) {
            if (!p) return '-';
            const myWh = window.POS_USER_WAREHOUSE_ID;
            const list = Array.isArray(p.stockByWh) ? p.stockByWh : [];
            if (myWh) {
                const match = list.find(w => String(w.warehouse_id) === String(myWh) && w.rack_code && w.rack_code !== '-');
                if (match) return match.rack_code;
            }
            if (p.rak && p.rak !== '-') return p.rak;
            const any = list.map(w => w.rack_code).filter(c => c && c !== '-');
            return any.length ? Array.from(new Set(any)).join(', ') : '-';
        }
        // Bon (layar) per baris: kepala paket + komponen menjorok; baris biasa apa adanya.
        function cartBonRows() {
            const out = [], seen = new Set();
            cart.forEach(item => {
                if (item.bundle && !seen.has(item.bundle.key)) {
                    seen.add(item.bundle.key);
                    const t = bundleTotal(item.bundle.key);
                    out.push({ head: true, name: item.bundle.name, qty: item.bundle.qty, price: item.bundle.qty > 0 ? t / item.bundle.qty : t, total: t, het: null, rack: '-' });
                }
                out.push({
                    indent: !!item.bundle,
                    img: item.product.image_url || (item.product.image_path && item.product.image_path.startsWith('http') ? item.product.image_path : ''),
                    barcode: item.product.barcode, name: item.customPrintName || item.product.name,
                    rack: posItemRackCode(item.product),
                    qty: item.qty, unit: cartFactor(item) > 1 ? String(item.unitName || '').toUpperCase() : '',
                    het: item.product.hetPrice,
                    price: item.price, discount: itemDiscountRp(item), total: itemSubtotalRp(item),
                });
            });
            return out;
        }
        // Sama untuk baris bon tersimpan (sale.items): kepala di baris pertama tiap bundle_group.
        function saleBonLines(items) {
            const tot = {}, seen = new Set(), out = [];
            (items || []).forEach(it => { if (it.bundle_group) tot[it.bundle_group] = (tot[it.bundle_group] || 0) + (Number(it.subtotal) || 0); });
            (items || []).forEach(it => {
                if (it.bundle_group && !seen.has(it.bundle_group)) {
                    seen.add(it.bundle_group);
                    const q = Number(it.bundle_qty) || 1;
                    out.push({ head: true, name: it.bundle_name || 'Paket Bundling', qty: q, price: tot[it.bundle_group] / q, total: tot[it.bundle_group] });
                }
                out.push({ item: it, indent: !!it.bundle_group });
            });
            return out;
        }

        function addToCart(product) {
            if (product.isBundle) { addBundleToCart(product); return; } // K102b
            // K51: jasa = baris keranjang biasa tanpa batas stok
            if (!product.noStock && product.stock <= 0) {
                showToast("Stok produk habis!");
                return;
            }
            
            const existing = cart.find(item => !item.bundle && item.product.id === product.id);
            if (existing) {
                if (!product.noStock && (existing.qty + 1) * cartFactor(existing) > product.stock) {
                    showToast("Stok tidak mencukupi!");
                    return;
                }
                existing.qty++;
            } else {
                const price = getProductPriceForActiveTier(product);
                cart.push({
                    product: product,
                    price: price,
                    qty: 1,
                    discount: 0,
                    discountType: 'fixed'
                });
            }
            renderCart();
            // K88: >=1024 px keranjang terlihat di samping katalog -> cukup kedip hijau pada barisnya (toast menutup kartu keranjang).
            // <1024 px keranjang di bawah layar -> toast singkat di bawah (tidak menutup tab order di HP landscape).
            if (window.innerWidth >= 1024) {
                const row = document.getElementById('cart-items-container').children[cart.indexOf(existing || cart[cart.length - 1])];
                if (row) {
                    row.style.transition = 'none'; row.style.backgroundColor = '#d1fae5';
                    requestAnimationFrame(() => requestAnimationFrame(() => { row.style.transition = 'background-color .8s ease-out'; row.style.backgroundColor = ''; }));
                }
            } else {
                Swal.fire({ toast: true, position: 'bottom', icon: 'success', title: `"${product.name}" masuk keranjang.`, showConfirmButton: false, timer: 1200, customClass: { popup: 'rounded-2xl shadow-xl font-sans text-xs' } });
            }
        }

        function renderCart() {
            const container = document.getElementById("cart-items-container");
            container.innerHTML = "";
            
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
            
            if (cart.length === 0) {
                container.innerHTML = `
                    <div class="py-12 max-lg:py-3 text-center text-slate-400 font-medium text-xs">
                        Keranjang kosong. Klik produk di katalog.
                    </div>
                `;
                updateTotals();
                return;
            }
            
            cart.forEach((item, index) => {
                const placeholderImg = "{{ asset('images/placeholder-item.svg') }}";
                let imgUrl = item.product.image_url || (item.product.image_path && item.product.image_path.startsWith('http') ? item.product.image_path : '') || placeholderImg;
                if (!item.product.image_url && !(item.product.image_path && item.product.image_path.startsWith('http'))) {
                    imgUrl = placeholderImg;
                }
                
                const customName = item.customPrintName || item.product.name;
                const itemSubtotal = (item.price * item.qty) - itemDiscountRp(item);
                const div = document.createElement("div");
                div.className = "flex flex-col py-3 border-b border-slate-50 space-y-2" + (item.bundle ? " ml-3 pl-2 border-l-2 border-l-emerald-200" : "");
                if (item.bundle && !cart.slice(0, index).some(x => x.bundle === item.bundle)) container.insertAdjacentHTML('beforeend', bundleHeaderHtml(item.bundle)); // K102b
                
                div.innerHTML = `
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 bg-slate-50 rounded-xl overflow-hidden border border-slate-100 flex items-center justify-center p-1.5 shrink-0">
                                <img src="${imgUrl}" alt="${item.product.name}" class="h-full object-contain rounded">
                            </div>
                            <div class="text-left min-w-0">
                                <!-- K74: nama penuh terlihat (membungkus ke bawah), bukan input satu baris yang terpotong -->
                                <textarea data-cart-name rows="${Math.max(1, Math.ceil(String(customName).length / 20))}" oninput="updateCustomPrintName(${index}, this.value); this.style.height='auto'; this.style.height=this.scrollHeight+'px'" onkeydown="if(event.key==='Enter')event.preventDefault()"
                                    style="width:130px;resize:none;overflow:hidden"
                                    class="block text-xs font-bold text-slate-800 leading-tight bg-transparent border-b border-dashed border-slate-200 focus:border-emerald-600 focus:outline-none focus:bg-emerald-50/20 px-1 py-0.5 rounded">${String(customName).replace(/&/g, '&amp;').replace(/</g, '&lt;')}</textarea>
                            </div>
                        </div>
                        
                        <div class="flex flex-col items-end gap-1 shrink-0 ml-auto">
                            <div class="flex items-center border border-slate-200 rounded-full p-0.5 bg-white select-none shadow-sm">
                                <button onclick="changeQty(${index}, -1)" class="w-5 h-5 max-lg:w-8 max-lg:h-8 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 text-[10px] font-bold">-</button>
                                <input type="text" inputmode="numeric" data-cart-qty="${index}" value="${item.qty}" aria-label="Jumlah" title="Klik lalu ketik jumlah, Enter untuk menyimpan"
                                    onfocus="this.select()" onkeydown="onCartQtyKey(event, ${index})" onchange="setCartQty(${index}, this)"
                                    class="w-10 max-lg:w-12 max-lg:min-h-8 text-center text-[10px] font-bold text-slate-800 bg-transparent border-0 rounded focus:outline-none focus:bg-emerald-50 focus:ring-1 focus:ring-emerald-600 p-0">
                                <button onclick="changeQty(${index}, 1)" class="w-5 h-5 max-lg:w-8 max-lg:h-8 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 text-[10px] font-bold">+</button>
                            </div>
                            ${(item.product.saleUnits || []).length > 1 ? `
                            <select data-cart-unit="${index}" onchange="changeCartUnit(${index}, this.value)" title="Satuan jual"
                                class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded text-slate-700 text-[10px] font-bold px-1 py-0.5 focus:outline-none focus:border-emerald-600">
                                ${item.product.saleUnits.map(u => `<option value="${escHtml(u.unit_id)}" ${(cartFactor(item) > 1 ? String(item.unitId) === String(u.unit_id) : u.factor <= 1) ? 'selected' : ''}>${escHtml(String(u.name).toUpperCase())}</option>`).join('')}
                            </select>
                            <span data-cart-unit-hint="${index}" class="text-[10px] text-slate-400 font-semibold text-right">${escHtml(cartUnitHint(item))}</span>` : ''}
                        </div>
                    </div>

                    <!-- K92a: dua kolom bersebelahan: Harga Satuan (bisa diubah) | Total (qty x harga satuan - diskon item) -->
                    <div class="flex items-end gap-2 flex-wrap">
                        <label class="flex-1 min-w-[110px]">
                            <span class="block text-[10px] text-slate-400 font-semibold mb-0.5">Harga Satuan</span>
                            <input type="text" data-rupiah data-cart-price="${index}" inputmode="numeric" value="${item.price}" oninput="updateItemPrice(${index}, this)" onblur="fitGlobalDiscount(); updateTotals()"
                                class="w-full max-lg:min-h-8 px-2 py-1 bg-slate-50 border border-slate-200 rounded text-slate-800 text-xs font-bold focus:outline-none focus:border-emerald-600 focus:bg-white text-right">
                        </label>
                        <div class="flex-1 min-w-[110px] text-right">
                            <span class="block text-[10px] text-slate-400 font-semibold mb-0.5">Total</span>
                            <span data-cart-line-total="${index}" class="block text-xs font-extrabold text-slate-800 tracking-tight py-1 break-all">${formatRp(itemSubtotal)}</span>
                        </div>
                    </div>

                    ${item.product.hetPrice ? `<div class="flex justify-end pl-13 text-[10px] text-slate-400 font-semibold">HET: ${escHtml(rpPlain(item.product.hetPrice))}</div>` : ''}

                    <div class="flex items-center justify-between pl-13 text-[10px] gap-2 flex-wrap">
                         <div class="flex items-center gap-1">
                             <span class="text-slate-400 font-semibold">Diskon:</span>
                             <input type="${(item.discountType || 'fixed') === 'percentage' ? 'number' : 'text'}" ${(item.discountType || 'fixed') === 'percentage' ? '' : 'data-rupiah inputmode="numeric"'} data-cart-discount="${index}" value="${item.discount}" oninput="updateItemDiscount(${index}, this)" onblur="fitGlobalDiscount(); updateTotals()" min="0" max="${(item.discountType || 'fixed') === 'percentage' ? 100 : item.price * item.qty}"
                                 class="w-20 max-lg:min-h-8 px-2 py-0.5 bg-slate-50 border border-slate-200 rounded text-slate-800 text-[10px] font-bold focus:outline-none focus:border-emerald-600 focus:bg-white text-right">
                             <select onchange="updateItemDiscountType(${index}, this.value)"
                                 class="w-12 max-lg:w-14 max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded text-slate-700 text-[10px] font-bold focus:outline-none focus:border-emerald-600 focus:bg-white">
                                 <option value="fixed" ${item.discountType === 'fixed' ? 'selected' : ''}>Rp</option>
                                 <option value="percentage" ${item.discountType === 'percentage' ? 'selected' : ''}>%</option>
                             </select>
                         </div>
                        <div class="flex items-center gap-1 flex-1">
                            <input type="text" value="${item.note || ''}" oninput="updateItemNote(${index}, this.value)" placeholder="Catatan item..."
                                class="w-full max-w-[150px] max-lg:min-h-8 px-2 py-0.5 bg-slate-50 border border-slate-200 rounded text-slate-800 text-[10px] focus:outline-none focus:border-emerald-600 focus:bg-white">
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            ${item.bundle ? '' : `<button onclick="moveCartItemUp(${index})" title="Pindah Atas" class="text-slate-400 hover:text-slate-700 font-bold text-[10px] px-1 max-lg:min-h-8 max-lg:min-w-8">▲</button>
                            <button onclick="moveCartItemDown(${index})" title="Pindah Bawah" class="text-slate-400 hover:text-slate-700 font-bold text-[10px] px-1 max-lg:min-h-8 max-lg:min-w-8">▼</button>`}
                            <button onclick="removeFromCart(${index})" class="text-rose-600 hover:text-rose-800 font-semibold text-[10px] max-lg:min-h-8 max-lg:px-2">
                                Hapus
                            </button>
                        </div>
                    </div>
                `;
                
                container.appendChild(div);
            });
            
            // K77: nama penuh selalu terlihat, tinggi mengikuti isi
            container.querySelectorAll('textarea[data-cart-name]').forEach(t => { t.style.height = 'auto'; t.style.height = t.scrollHeight + 'px'; });
            fitGlobalDiscount();
            updateTotals();
        }

        function moveCartItemUp(index) {
            if (index > 0) {
                const temp = cart[index];
                cart[index] = cart[index - 1];
                cart[index - 1] = temp;
                renderCart();
            }
        }

        function moveCartItemDown(index) {
            if (index < cart.length - 1) {
                const temp = cart[index];
                cart[index] = cart[index + 1];
                cart[index + 1] = temp;
                renderCart();
            }
        }

        function updateCustomPrintName(index, val) {
            cart[index].customPrintName = val;
        }

        function updateItemNote(index, val) {
            cart[index].note = val;
        }

        function updateItemDiscountType(index, val) {
            // When switching type, reset discount to 0 to avoid stale values
            // (e.g., 5000 Rp is not meaningfully convertible to %)
            cart[index].discountType = val;
            cart[index].discount = 0;
            renderCart();
        }

        // K92a: harga satuan diubah kasir -> baris & total keranjang dihitung ulang tanpa render ulang (fokus input tetap)
        function updateItemPrice(index, input) {
            const item = cart[index];
            item.price = Math.max(0, parseFloat(input.value) || 0);
            item.priceEdited = true;
            if (item.bundle) item.manualPrice = true; // K102b: harga komponen diubah kasir -> ganti tier tak menimpa
            if ((item.discountType || 'fixed') !== 'percentage' && item.discount > item.price * item.qty) {
                item.discount = item.price * item.qty;
                const d = document.querySelector(`[data-cart-discount="${index}"]`);
                if (d) d.value = item.discount;
            }
            const el = document.querySelector(`[data-cart-line-total="${index}"]`);
            if (el) el.textContent = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(itemSubtotalRp(item)).replace(/,00$/, '').replace('IDR', 'Rp');
            updateTotals();
        }

        function updateItemDiscount(index, input) {
            let discount = parseFloat(input.value) || 0;
            const item = cart[index];
            const maxVal = (item.discountType || 'fixed') === 'percentage' ? 100 : item.price * item.qty;
            if (discount > maxVal) {
                discount = maxVal;
                showToast('Diskon melebihi nilai barang', 'warning');
            }
            if (discount < 0) discount = 0;
            item.discount = discount;
            input.value = discount;
            updateTotals();
        }

        // K96b: faktor satuan jual baris (1 = satuan dasar). Stok & HPP selalu qty x faktor di server.
        function cartFactor(item) { return Number(item.unitFactor) > 1 ? Number(item.unitFactor) : 1; }
        function cartUnitHint(item) {
            const u = item.product.saleUnits || [];
            if (u.length < 2) return '';
            const base = String(item.product.unit || u[0].name).toUpperCase();
            const f = cartFactor(item);
            const rows = f > 1
                ? [`1 ${String(item.unitName || '').toUpperCase()} = ${fmtQty(f)} ${base}`]
                : u.filter(x => x.factor > 1).map(x => `1 ${String(x.name).toUpperCase()} = ${fmtQty(x.factor)} ${base}`);
            return rows.join(' · ');
        }
        // Ganti satuan jual baris: harga ikut satuan (harga dasar x faktor; harga ubahan kasir diskalakan), stok diperiksa dalam satuan dasar.
        function changeCartUnit(index, unitId) {
            const item = cart[index];
            const u = (item.product.saleUnits || []).find(x => String(x.unit_id) === String(unitId));
            if (!u) return;
            const oldF = cartFactor(item), newF = u.factor > 1 ? u.factor : 1;
            if (!item.product.noStock && item.qty * newF > item.product.stock) {
                showToast("Stok tidak mencukupi untuk satuan ini!");
                renderCart();
                return;
            }
            item.unitId = newF > 1 ? u.unit_id : null;
            item.unitName = newF > 1 ? u.name : '';
            item.unitFactor = newF;
            // Kolom harga (data-rupiah) bulat rupiah: bulatkan agar tampilan = nilai yang dihitung.
            item.price = Math.round((item.priceEdited || item.fixedPrice) ? item.price / oldF * newF : getProductPriceForActiveTier(item.product) * newF);
            if ((item.discountType || 'fixed') !== 'percentage') item.discount = Math.min(item.discount, item.price * item.qty);
            renderCart();
        }

        // K100a: jumlah baris bisa diketik. Aturan sama dengan tombol -/+ (changeQty): stok dicek dalam satuan dasar (qty x faktor), non-inventaris/jasa bebas.
        // Qty bilangan bulat > 0; isian tidak valid dikembalikan ke nilai sebelumnya dengan toast kecil.
        function setCartQty(index, input) {
            const item = cart[index];
            if (!item) return;
            const raw = String(input.value).trim();
            const n = /^\d+$/.test(raw) ? Number(raw) : 0;
            if (!(n > 0)) {
                input.value = item.qty;
                showToast("Jumlah harus angka lebih dari 0.", 'warning');
                return;
            }
            changeQty(index, n - item.qty);
            const again = document.querySelector(`[data-cart-qty="${index}"]`); // renderCart membangun ulang baris; isi ulang bila stok menolak
            if (again) again.value = cart[index] ? cart[index].qty : again.value;
        }
        // Enter = simpan lalu kembali ke kotak cari; Esc = batalkan ketikan (jangan ikut menutup apa pun).
        function onCartQtyKey(e, index) {
            if (e.key === 'Enter') {
                e.preventDefault(); e.stopPropagation();
                setCartQty(index, e.target);
                const s = document.getElementById('catalog-search');
                if (s) s.focus();
            } else if (e.key === 'Escape') {
                e.stopPropagation();
                e.target.value = cart[index] ? cart[index].qty : e.target.value;
                e.target.blur();
            }
        }

        function changeQty(index, amount) {
            const item = cart[index];
            if (amount === 0) return;
            if (item.qty + amount <= 0) {
                removeFromCart(index);
                return;
            }
            if (!item.product.noStock && (item.qty + amount) * cartFactor(item) > item.product.stock) {
                showToast("Stok tidak mencukupi!");
                return;
            }
            item.qty += amount;
            // Clamp discount based on type
            if ((item.discountType || 'fixed') === 'percentage') {
                if (item.discount > 100) item.discount = 100;
            } else {
                const maxDisc = item.price * item.qty;
                if (item.discount > maxDisc) item.discount = maxDisc;
            }
            renderCart();
        }

        function removeFromCart(index) {
            const itemName = cart[index].product.name;
            cart.splice(index, 1);
            if (!cart.length) setGlobalDiscount(); // K221
            renderCart();
            showToast(`"${itemName}" dihapus dari keranjang.`);
        }

        function setTaxMode(mode) {
            taxMode = normalizeTaxMode(mode);
            if (window.POS) window.POS.taxMode = taxMode;
            if (typeof window.markActiveTabTaxTouched === 'function') window.markActiveTabTaxTouched();
            updateTotals();
        }

        window.setMode = function(mode) {
            posMode = mode;
            const purchaseBtn = document.getElementById("btn-mode-purchase");
            const installBtn  = document.getElementById("btn-mode-install");
            if (mode === 'purchase') {
                purchaseBtn.className = "mode-btn border-2 border-emerald-600 bg-emerald-50/20 text-emerald-700 py-3 rounded-xl text-xs font-bold focus:outline-none focus:ring-1 focus:ring-emerald-600 transition-all";
                installBtn.className  = "mode-btn bg-white border-2 border-slate-200 hover:border-emerald-600 text-slate-700 py-3 rounded-xl text-xs font-bold focus:outline-none focus:ring-1 focus:ring-emerald-600 transition-all";
            } else {
                purchaseBtn.className = "mode-btn bg-white border-2 border-slate-200 hover:border-emerald-600 text-slate-700 py-3 rounded-xl text-xs font-bold focus:outline-none focus:ring-1 focus:ring-emerald-600 transition-all";
                installBtn.className  = "mode-btn border-2 border-emerald-600 bg-emerald-50/20 text-emerald-700 py-3 rounded-xl text-xs font-bold focus:outline-none focus:ring-1 focus:ring-emerald-600 transition-all";
            }
            // D15: D8 - Mark JENIS MOTOR as required only in install mode
            const motorInput = document.getElementById("pos-motor-type");
            if (motorInput) motorInput.required = (mode === 'install');
            updateTotals();
        };

        // K100a: jasa kini hanya lewat item Jasa di keranjang. Biaya Jasa manual tersisa hanya sebagai nilai bon lama (Ubah Bon).
        // Mengosongkan nilai itu + mengembalikan saklar PPN jasa ke default (aktif); dipanggil saat keranjang/tab direset.
        function resetServiceState() {
            window.posServiceFee = 0;
            window.posServiceName = '';
            window.posServiceTaxable = true;
            const cb = document.getElementById("pos-service-taxable");
            if (cb) cb.checked = true;
        }

        const taxableCb = document.getElementById("pos-service-taxable");
        if (taxableCb) {
            taxableCb.addEventListener("change", function() {
                window.posServiceTaxable = this.checked;
                updateTotals();
            });
        }

        // Helper: item discount in Rupiah.
        // fixed  → item.discount is Rupiah.
        // percentage → item.discount is a percent; = price*qty*pct/100, capped at price*qty.
        function itemDiscountRp(item) {
            const lineTotal = item.price * item.qty;
            let disc;
            if ((item.discountType || 'fixed') === 'percentage') {
                disc = lineTotal * (item.discount / 100);
            } else {
                disc = item.discount;
            }
            return Math.max(0, Math.min(disc, lineTotal));
        }

        function itemSubtotalRp(item) { return (item.price * item.qty) - itemDiscountRp(item); }

        // Tax calc for a single item's taxable amount
        function itemTaxable(item) {
            return (item.price * item.qty) - itemDiscountRp(item);
        }

        // Per-item tax: exempt products or "none" mode = 0
        // K51: baris jasa mengikuti saklar PPN jasa (sama seperti Biaya Jasa)
        function lineTaxable(item) {
            if (taxMode === 'none' || item.product.is_tax_exempt) return false;
            return !item.product.isService || window.posServiceTaxable !== false;
        }
        function itemTaxAmount(item) {
            if (!lineTaxable(item)) return 0;
            return Math.round(itemTaxable(item) * (taxRate / 100));
        }

        // Transaction-level tax based on mode.
        // P7: cermin SaleController::store — dasar pajak = subtotal item NON-bebas-pajak
        // dikurangi diskon global (min 0); mode "none" -> dasar 0.
        function calcTax(taxableAmount) {
            if (taxMode === 'none') return 0;
            if (taxMode === 'include') {
                return Math.round(taxableAmount * (taxRate / (100 + taxRate)));
            }
            return Math.round(taxableAmount * (taxRate / 100));
        }

        // K203b: label baris PPN memuat mode ("PPN Include (11%):"); dipakai keranjang, struk pratinjau, nota riwayat/cetak.
        function ppnLabel(mode, rate) {
            const r = Number(rate) || 11;
            return mode === 'include' ? `PPN Include (${r}%):` : mode === 'exclude' ? `PPN Exclude (${r}%):` : `PPN (${r}%):`;
        }
        function taxLabelText() {
            if (taxMode === 'none') return 'Pajak:';
            return ppnLabel(taxMode, taxRate);
        }

        // Helper function to calculate all totals from cart
        // Returns object with subtotal, discountAmt, taxAmt, grandTotal, recTotal
        function pkpSig() {
            return JSON.stringify([isEditingSale() ? editSale.id : 0, cart.map(i => [i.product.id, i.qty, cartFactor(i) > 1 ? i.unitId : 0])]);
        }
        // K211: bon Include tanpa PPN padahal ada baris kena pajak = entitas non-PKP (cermin Sale::priceIncludesPpn).
        function ppnIncludedCart(tax) {
            return taxMode === 'include' && tax === 0 && (cart.some(lineTaxable) || (window.posServiceTaxable !== false && window.posServiceFee > 0));
        }
        function pkpFresh() { return !pkpAll && cart.length > 0 && pkpPrev.sig === pkpSig(); }
        async function fetchPkpPreview() {
            const sig = pkpSig();
            try {
                const r = await fetch('/api/sales/pkp-preview', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                    body: JSON.stringify({ ...(isEditingSale() ? { sale_id: editSale.id } : {}), items: cart.map(i => ({ product_id: i.product.id, quantity: i.qty, ...(cartFactor(i) > 1 ? { unit_id: i.unitId } : {}) })) }),
                });
                if (!r.ok) return;
                const j = await r.json();
                if (pkpSig() !== sig) return; // keranjang berubah lagi; jadwal berikutnya yang menang
                pkpPrev = { sig, shares: j.shares || [], service: j.service_share ?? 1 };
                updateTotals();
            } catch (e) { /* tanpa pratinjau: PPN penuh, server yang menghitung ulang (409 bila beda) */ }
        }
        // Dipanggil dari updateTotals: debounce 350 ms; tak ada permintaan bila semua entitas PKP.
        function schedulePkpPreview() {
            if (pkpAll || !cart.length || cart.some(i => !(i.qty > 0)) || pkpPrev.sig === pkpSig()) return;
            clearTimeout(pkpTimer);
            pkpTimer = setTimeout(fetchPkpPreview, 350);
        }
        async function ensurePkpFresh() {
            if (pkpAll || !cart.length || cart.some(i => !(i.qty > 0)) || pkpPrev.sig === pkpSig()) return;
            clearTimeout(pkpTimer);
            await fetchPkpPreview();
        }

        function hitungTotal() {
            let subtotal = 0;
            let taxableBase = 0; // P7: hanya item yang tidak bebas pajak
            const pkpOk = pkpFresh();
            cart.forEach((item, idx) => {
                const line = itemTaxable(item);
                subtotal += line;
                if (lineTaxable(item)) taxableBase += Math.round(line * (pkpOk ? (pkpPrev.shares[idx] ?? 1) : 1) * 100) / 100;
            });
            const svcShare = pkpOk ? pkpPrev.service : 1;

            const discInput = parseFloat(document.getElementById("cart-global-discount").value) || 0;
            const discType = document.getElementById("cart-global-discount-type").value || 'percentage';
            let discountAmt = 0;
            let globalDiscountPct = 0;

            if (discType === 'percentage') {
                globalDiscountPct = Math.max(0, Math.min(100, discInput));
                discountAmt = Math.round(subtotal * (globalDiscountPct / 100));
            } else {
                discountAmt = Math.min(Math.max(0, discInput), subtotal); // K221: total tidak pernah minus
                globalDiscountPct = 0;
            }
            const afterDiscount = subtotal - discountAmt;
            const taxAmt = calcTax(Math.max(0, taxableBase - discountAmt));
            // K9: VAT on service fee (per-transaction switch)
            const serviceFee = parseFloat(window.posServiceFee) || 0;
            const serviceTaxable = window.posServiceTaxable !== false;
            let serviceTax = 0;
            if (serviceTaxable && serviceFee > 0 && taxMode !== 'none') {
                if (taxMode === 'exclude') {
                    serviceTax = Math.round(serviceFee * svcShare * (taxRate / 100));
                } else {
                    serviceTax = Math.round(serviceFee * svcShare * (taxRate / (100 + taxRate)));
                }
            }
            // include: price already contains tax -> total = afterDiscount; else tax added on top
            let grandTotal = (taxMode === 'include') ? afterDiscount : afterDiscount + taxAmt;
            // Service fee added on top; service tax also added in exclude mode
            grandTotal += serviceFee + (taxMode === 'exclude' ? serviceTax : 0);
            const recTotal = grandTotal;

            return { subtotal, discountAmt, taxAmt, grandTotal, recTotal, serviceFee, serviceTax, globalDiscountPct, discount_type: discType };
        }

        // K219: diskon global milik tab order; tanpa argumen = bon baru (0 %)
        function setGlobalDiscount(value, type) {
            document.getElementById("cart-global-discount").value = value || 0;
            document.getElementById("cart-global-discount-type").value = type || 'percentage';
        }

        // K221: subtotal turun di bawah diskon Rp -> kolom ikut diturunkan (yang tampil = dihitung = dikirim).
        // Keranjang kosong dilewati: ganti tab / muat bon tidak boleh menghapus diskon.
        function fitGlobalDiscount() {
            if (!cart.length || document.getElementById("cart-global-discount-type").value !== 'fixed') return;
            const field = document.getElementById("cart-global-discount");
            const { subtotal } = hitungTotal();
            if ((parseFloat(field.value) || 0) > subtotal) field.value = Math.floor(subtotal);
        }

        // U5: Clamp global discount input to valid range (0-100 for %, 0-subtotal for fixed)
        function clampGlobalDiscount(input) {
            const type = document.getElementById("cart-global-discount-type")?.value || 'percentage';
            let val = parseFloat(input.value) || 0;
            if (type === 'percentage') {
                val = Math.max(0, Math.min(100, val));
            } else {
                // For fixed discount, clamp to 0-subtotal range
                val = Math.max(0, Math.min(Math.floor(hitungTotal().subtotal), val));
            }
            input.value = val;
        }

        function updateTotals() {
            refreshBundleTotals(); // K102b
            schedulePkpPreview();
            const { subtotal, discountAmt, taxAmt, grandTotal, recTotal, serviceTax } = hitungTotal();
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            // K100a: saklar PPN jasa tampil bila keranjang berisi item Jasa (atau bon lama yang punya Biaya Jasa)
            const txRow = document.getElementById("pos-service-taxable-row");
            if (txRow) txRow.style.display = (cart.some(i => i.product.isService) || window.posServiceFee > 0) ? 'flex' : 'none';
            document.getElementById("cart-subtotal").innerText = formatRp(subtotal);
            const included = ppnIncludedCart(taxAmt + serviceTax);
            document.getElementById("cart-tax").innerText = included ? '' : formatRp(taxAmt + serviceTax);
            const taxHint = document.getElementById("cart-tax-hint");
            if (taxHint) {
                const zeroTax = !included && taxMode !== 'none' && cart.length > 0 && taxAmt + serviceTax === 0 && subtotal > 0;
                taxHint.innerText = zeroTax ? 'PPN Rp0: barang di keranjang bebas PPN atau milik entitas non-PKP (tidak dipungut PPN).' : '';
                taxHint.classList.toggle('hidden', !zeroTax);
            }
            if (window.posServiceFee && window.posServiceFee > 0) {
                document.getElementById("cart-service-row").classList.remove("hidden");
                document.getElementById("cart-service-label").innerText = "Biaya Jasa (" + (window.posServiceName || "Pasang") + "):";
                document.getElementById("cart-service").innerText = formatRp(parseFloat(window.posServiceFee));
            } else {
                document.getElementById("cart-service-row").classList.add("hidden");
            }
            const taxLabel = document.getElementById("cart-tax-label");
            if (taxLabel) taxLabel.innerText = included ? 'Harga sudah termasuk PPN' : taxLabelText();
            document.getElementById("cart-total").innerText = formatRp(recTotal);
            const topTotal = document.getElementById("pos-topbar-total");
            if (topTotal) topTotal.innerText = formatRp(recTotal);
        }

        function setPaymentMethod(method) {
            paymentMethod = method;
            if (splitPaymentAmounts.length) { // K129: memilih satu metode = membatalkan split (agar tampilan = yang disimpan)
                splitPaymentAmounts = [];
                document.getElementById("split-summary").classList.add("hidden");
            }
            const methods = ['Tunai', 'QRIS', 'Debit', 'Kredit'];
            methods.forEach(m => {
                const el = document.getElementById('pay-' + m.toLowerCase());
                if (!el) return;
                if (m === method) {
                    el.className = "border-2 border-emerald-600 bg-emerald-50/20 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all";
                } else {
                    el.className = "border border-slate-200 bg-white hover:border-slate-300 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all";
                }
            });
        }

        async function processCheckout() {
            fitGlobalDiscount(); // K221: F9 membayar tanpa keluar dari kolom harga
            if (isEditingSale()) { saveEditedSale(); return; } // K92b: Mode Ubah Bon menyimpan lewat PUT, bukan bon baru
            if (isAppendActive()) { submitAppendItems(); return; } // Mode Tambah Bon Langganan lewat POST append, tanpa pembayaran
            if (cart.length === 0) {
                showToast("Keranjang belanja masih kosong!");
                return;
            }
            await ensurePkpFresh(); // K97c: PPN struk harus sudah memakai bagian PKP sebelum kasir menerima bayaran
            
            const plate = document.getElementById("pos-plate-number").value.trim();
            const motor = document.getElementById("pos-motor-type").value.trim();
            const customerName = document.getElementById("pos-customer-name").value.trim() || "Umum";
            const phone = document.getElementById("pos-phone").value.trim();
            const bonStatus = document.getElementById("pos-bon-status").value;
            const notes = document.getElementById("pos-notes").value.trim();
            
            // D15: D8 - Validate install mode fields
            if (posMode === 'install') {
                if (!selectedMechanic) {
                    showToast("Mode Pasang Sekalian wajib memilih mekanik.");
                    return;
                }
                if (!plate) {
                    showToast("Mode Pasang Sekalian wajib nomor plat.");
                    return;
                }
                if (!motor) {
                    showToast("Mode Pasang Sekalian wajib jenis motor.");
                    return;
                }
            }

            // P6: nomor invoice baru ada setelah disimpan server
            const invNumber = "Belum tersimpan";
            const now = new Date();
            const dateStr = fmtTanggalJam(now) + " WIB";

            document.getElementById("rec-invoice").innerText = invNumber;
            document.getElementById("rec-date").innerText = dateStr;
            document.getElementById("rec-cashier").innerText = CURRENT_USER_NAME || '-';
            updateReceiptCustomerDisplay();
            document.getElementById("rec-phone").innerText = phone || '-';
            document.getElementById("rec-plate").innerText = plate;
            document.getElementById("rec-motor").innerText = motor;
            document.getElementById("rec-mechanic").innerText = (selectedMechanic && selectedMechanic.name) ? selectedMechanic.name : "-";

            const itemsList = document.getElementById("rec-items-list");
            itemsList.innerHTML = "";

            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            document.getElementById("rec-items-screen").innerHTML = screenBonTable(cartBonRows());

            const seenBundles = new Set();
            cart.forEach(item => {
                if (item.bundle && !seenBundles.has(item.bundle.key)) { // K102b: kepala paket (struktur sama: top[name,total] + sub[qty])
                    seenBundles.add(item.bundle.key);
                    const hrow = document.createElement("div");
                    hrow.className = "space-y-0.5";
                    hrow.innerHTML = `<div class="flex justify-between font-bold text-slate-800"><span>PAKET: ${escHtml(item.bundle.name)}</span><span>${formatRp(bundleTotal(item.bundle.key))}</span></div>
                        <div class="flex justify-between text-[10px] text-slate-500"><span>${fmtQty(item.bundle.qty)} paket</span></div>`;
                    itemsList.appendChild(hrow);
                }
                const itemSub = (item.price * item.qty) - itemDiscountRp(item);

                const row = document.createElement("div");
                row.className = "space-y-0.5";
                row.innerHTML = `
                    <div class="flex justify-between font-bold text-slate-800">
                        <span>${item.bundle ? '&nbsp;&nbsp;- ' : ''}${item.customPrintName || item.product.name}</span>
                        <span>${formatRp(itemSub)}</span>
                    </div>
                    <div class="flex justify-between text-[10px] text-slate-500">
                        <span>${cartQtyLabel(item)} x ${formatRp(item.price)}</span>
                        ${itemDiscountRp(item) > 0 ? `<span>Disc: -${formatRp(itemDiscountRp(item))}</span>` : ''}
                    </div>
                `;
                itemsList.appendChild(row);
            });

            // Use the shared hitungTotal() to ensure identical calculations
            const { subtotal, discountAmt, taxAmt, grandTotal, recTotal, serviceTax, globalDiscountPct, discount_type } = hitungTotal();

            // D15: D8 - Validate minimum totals (100% discount case) — AFTER grandTotal is known
            if (grandTotal <= 0) {
                showToast("Total transaksi tidak valid (diskon tidak boleh > 100%)");
                return;
            }

            
            document.getElementById("rec-subtotal").innerText = formatRp(subtotal);
            document.getElementById("rec-discount-label").innerText = discount_type === 'percentage' ? `Diskon (${globalDiscountPct}%):` : `Diskon (Rp):`;
            document.getElementById("rec-discount").innerText = `-${formatRp(discountAmt)}`;
            const included = ppnIncludedCart(taxAmt + serviceTax); // K211
            document.getElementById("rec-tax-label").innerText = included ? 'Harga sudah termasuk PPN' : taxLabelText();
            document.getElementById("rec-tax").innerText = included ? '' : formatRp(taxAmt + serviceTax);
            document.getElementById("rec-tax-row").classList.toggle('hidden', !(included || taxAmt + serviceTax > 0)); // K92i D4: bon tanpa PPN tidak menampilkan baris Pajak
            if (window.posServiceFee && window.posServiceFee > 0) {
                document.getElementById("rec-service-row").classList.remove("hidden");
                document.getElementById("rec-service-label").innerText = "Biaya Jasa (" + (window.posServiceName || "") + "):";
                document.getElementById("rec-service").innerText = formatRp(parseFloat(window.posServiceFee));
            } else {
                document.getElementById("rec-service-row").classList.add("hidden");
            }
            document.getElementById("rec-total").innerText = formatRp(recTotal);
            
            // Split Pembayaran: tampilkan "Tunai + QRIS", bukan metode tunggal.
            document.getElementById("rec-payment-method").innerText = splitPaymentAmounts.length > 0
                ? splitPaymentAmounts.map(s => ({ cash: 'Tunai', qris: 'QRIS', debit: 'Debit', kredit: 'Kredit' })[s.method] || s.method).join(' + ')
                : paymentMethod;
            
            // Split payment summary
            const splitSummary = document.getElementById("rec-split-detail");
            if (splitPaymentAmounts.length > 0) {
                splitSummary.classList.remove("hidden");
                splitSummary.innerHTML = splitPaymentAmounts
                    .filter(s => parseInt(s.amount) > 0)
                    .map(s => `<div class="flex justify-between"><span>${({ cash: 'Tunai', qris: 'QRIS', debit: 'Debit', kredit: 'Kredit' })[s.method] || s.method}:</span><span>${formatRp(parseInt(s.amount))}</span></div>`)
                    .join('');
            } else {
                splitSummary.classList.add("hidden");
            }
            
            // Notes display
            const notesRow = document.getElementById("rec-notes-row");
            const notesEl = document.getElementById("rec-notes");
            if (notes) {
                notesRow.classList.remove("hidden");
                notesEl.innerText = notes;
            } else {
                notesRow.classList.add("hidden");
            }
            
            setReceiptBon('lunas'); // K56: modal selalu dibuka sebagai Lunas
            
            document.getElementById("receipt-modal").classList.remove("hidden");
        }

        function calculateReceiptChange() {
            const total = parseInt(document.getElementById("rec-total").innerText.replace(/[^0-9]/g, '')) || 0;
            const paid = parseInt(document.getElementById("receipt-cash-paid").value) || 0;
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            document.getElementById("receipt-change").innerText = paid >= total ? formatRp(paid - total) : "-";
            document.getElementById("rec-balance-due").innerText = formatRp(Math.max(0, total - paid)); // K56: kurang bayar (Pending)
        }

        function closeReceiptModal() {
            document.getElementById("receipt-modal").classList.add("hidden");
        }

        function submitReceiptCheckout() {
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            let paid = 0;
            const totalStr = document.getElementById("rec-total").innerText.replace(/[^0-9]/g, '');
            const grandTotal = parseInt(totalStr) || 0;

            const bonStatus = document.getElementById("pos-bon-status").value === 'pending' ? 'pending' : 'lunas';
            const isPending = bonStatus === 'pending';
            const notes = document.getElementById("pos-notes").value.trim();
            // K56: Lunas wajib >= total; Pending boleh kurang dari total (sisa jadi piutang).
            const required = isPending ? 0 : grandTotal;

            // Block checkout when total is zero or negative (can happen with 100% discount)
            if (grandTotal <= 0) {
                showToast("Total transaksi tidak valid (diskon tidak boleh > 100%)");
                return;
            }

            // For split payment, total from split entries
            let isSplit = splitPaymentAmounts.length > 0;
            if (isSplit) {
                paid = splitPaymentAmounts.reduce((sum, s) => sum + (parseInt(s.amount) || 0), 0);
                if (paid < required) {
                    showToast("Total pembayaran kurang!");
                    return;
                }
            } else if (paymentMethod === "Tunai" || isPending) {
                paid = parseInt(document.getElementById("receipt-cash-paid").value) || 0;
                if (paid < required) {
                    showToast("Uang yang dibayarkan kurang! Pilih Pending bila belum lunas.");
                    return;
                }
            } else {
                paid = grandTotal;
            }
            if (isPending && paid >= grandTotal) {
                showToast("Pembayaran sudah mencukupi, pilih Lunas.");
                return;
            }
            if (isPending && paymentMethod === "Kredit") {
                showToast("Bon Pending tidak bisa dibayar dengan Kredit.");
                return;
            }
            const downPayment = isPending ? paid : 0;

            const plate = document.getElementById("pos-plate-number").value.trim();
            const motor = document.getElementById("pos-motor-type").value.trim();
            const currentMode = posMode; // 'purchase' | 'install'
            const customerName = document.getElementById("pos-customer-name").value.trim() || "Umum";
            const phone = document.getElementById("pos-phone").value.trim();

            // E-04 / E2-02 / K56: Pending wajib pelanggan bernama
            if (isPending) {
                if (!selectedCustomer && (customerName === '' || customerName === 'Umum')) {
                    showToast('Bon Pending wajib memilih atau mengisi nama pelanggan.');
                    return;
                }
            }

            // Map payment method for API
            let apiPaymentMethod = paymentMethod.toLowerCase();
            if (apiPaymentMethod === 'qris') apiPaymentMethod = 'qris';
            else if (apiPaymentMethod === 'debit') apiPaymentMethod = 'debit';
            else if (apiPaymentMethod === 'kredit') apiPaymentMethod = 'kredit';
            else apiPaymentMethod = 'cash';

            // Build items with custom print names + prices
            const items = cart.map(item => ({
                product_id: item.product.id,
                quantity: item.qty,
                ...(cartFactor(item) > 1 ? { unit_id: item.unitId } : {}), // K96b: satuan jual (DUS/SET)
                price_tier_used: activeTier,
                discount_amount: item.discount,
                discount_type: item.discountType || 'fixed',
                custom_print_name: item.customPrintName || item.product.name,
                note: item.note || null,
                // K92a: kirim harga hanya bila kasir mengubahnya; selain itu server memakai harga tier
                ...(item.priceEdited ? { unit_price: item.price } : {}),
                ...bundlePayload(item),
            }));

            const dueDateEl = document.getElementById('rec-due-date');
            const payload = {
                mode: currentMode,
                // K100a: tanpa service_fee/service_name; jasa = item Jasa di keranjang. Saklar PPN jasa berlaku untuk item itu.
                service_taxable: window.posServiceTaxable !== false,
                customer_id: selectedCustomer ? selectedCustomer.id : null,
                customer_name: customerName,
                customer_phone: phone,
                plate_number: plate,
                motorcycle_type: motor,
                tax_mode: taxMode,
                items: items,
                payment_method: apiPaymentMethod,
                cash_received: paid,
                bon_status: bonStatus,
                down_payment: downPayment,
                // jatuh tempo bon langganan (diisi saat Pending dipilih)
                due_date: (bonStatus === 'pending' && dueDateEl && dueDateEl.value) ? dueDateEl.value : null,
                notes: notes,
                mechanic_id: selectedMechanic ? selectedMechanic.id : null,
                cashier_id: selectedCashierId ? Number(selectedCashierId) : null,
                order_label: ((typeof window.getActiveTabName === 'function' ? window.getActiveTabName() : '') || '').slice(0, 100) || null,
                split_payments: isSplit ? splitPaymentAmounts.filter(s => parseInt(s.amount) > 0).map(s => ({
                    method: s.method,
                    amount: parseInt(s.amount)
                })) : [],
            };

            // Add global discount if set
            const discVal = parseFloat(document.getElementById("cart-global-discount").value) || 0;
            const discType = document.getElementById("cart-global-discount-type").value || 'percentage';
            if (discVal > 0) {
                payload.discount_amount = discVal;
                payload.discount_type = discType;
            }
            // K97c: PPN yang tampil di struk; server menolak (409) bila stok bergeser dan PPN beda > Rp1.
            if (!pkpAll) {
                const t = hitungTotal();
                payload.expected_tax = t.taxAmt + t.serviceTax;
            }

            // Send to server
            fetch('/api/sales', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                body: JSON.stringify(payload),
            })
            .then(r => r.json().then(json => {
                if (!r.ok) throw { status: r.status, json };
                return json;
            }))
            .then(result => {
                // Bug 1 fix: update invoice number from server response
                const serverInvoice = (result.data && result.data.invoice_number) || result.invoice_number || "";
                if (serverInvoice) {
                    document.getElementById("rec-invoice").innerText = serverInvoice;
                }
                const savedSaleId = (result.data && result.data.id) || result.id || null;
                if (typeof window.saveTab === "function") window.saveTab();
                cart = [];
                splitPaymentAmounts = [];
                document.getElementById("split-summary").classList.add("hidden");
                renderCart();
                renderCatalog();
                closeReceiptModal();
                if (typeof window.resetActiveTab === "function") window.resetActiveTab(true); // tanpa toast
                resetHistoryFilter(); // E8-04: bon baru harus terlihat saat kembali ke riwayat
                loadPosData(true); // tanpa toast walau gagal muat


                // U4: Reset form fields after successful checkout
                document.getElementById("cart-global-discount").value = 0;
                document.getElementById("cart-global-discount-type").value = 'percentage';
                updateTotals();
                document.getElementById("pos-bon-status").value = 'lunas';
                document.getElementById("pos-down-payment").value = 0;
                resetServiceState();
                document.getElementById("pos-notes").value = '';
                document.getElementById("pos-customer-name").value = '';
                document.getElementById("pos-plate-number").value = '';
                document.getElementById("pos-motor-type").value = '';
                document.getElementById("pos-phone").value = '';
                selectedMechanic = null;
                renderMechanicSelect();
                selectedCashierId = CURRENT_USER_ID; renderCashierSelect();
                setMode('purchase'); // R5: UI mode ikut kembali ke Beli Langsung
                updateReceiptCustomerDisplay();
                // R4b: dialog dibuka PALING AKHIR, setelah semua reset selesai, supaya tidak ada
                // showToast/SwalToast lain yang menggantikannya. Tetap terbuka sampai kasir klik.
                showSavedSaleDialog(savedSaleId, serverInvoice);
            })
            .catch(err => {
                console.error('Checkout gagal:', err);
                const json = err?.json;
                if (err?.status === 409 && json?.error_code === 'ppn_changed') {
                    // K97c: hitung ulang pratinjau lalu buka struk lagi supaya kasir konfirmasi dengan PPN baru
                    pkpPrev.sig = '';
                    showToast(json.message);
                    closeReceiptModal();
                    ensurePkpFresh().then(() => processCheckout());
                    return;
                }
                const msg = json?.message || (json?.errors ? Object.values(json.errors)[0]?.[0] : '') || 'Gagal memproses transaksi!';
                showToast(msg);
                // D15: Keep receipt modal open for user to see/shown error
            });
        }

        function triggerVoid() {
            if (cart.length === 0) {
                showToast("Tidak ada transaksi berjalan untuk di-void!");
                return;
            }
            cart = [];
            setGlobalDiscount();
            renderCart();
            showToast("Transaksi dibatalkan.");
        }

        function closeVoidModal() {
            document.getElementById("void-modal").classList.add("hidden");
        }

        // R4b: silent=true dipakai alur pasca-checkout agar toast tidak menutup dialog "Transaksi tersimpan"
        // (SweetAlert hanya bisa menampilkan satu popup). Tombol "Bersihkan" memanggil tanpa argumen -> tetap toast.
        function clearCart(silent) {
            cart = [];
            setGlobalDiscount();
            renderCart();
            // E-27: also clear service fee/name + reset PPN-jasa checkbox
            resetServiceState();
            setMode('purchase');
            if (silent !== true) showToast("Keranjang dibersihkan.");
        }

        /* ===========================
           Multi-Tab Engine (#17)
           - max 10 tabs, sessionStorage
           - sync globals: window.posMode / posServiceFee / posServiceName
           - auto-close tab on submit (processCheckout)
        =========================== */
        (function () {
            const MAX_TABS = 10;
            const STORAGE_KEY = "pos_tabs_u" + (CURRENT_USER_ID || 0); // E8-03: per pengguna login
            const ACTIVE_KEY = "pos_active_tab";
            let tabs = [];
            let activeTabId = null;

            // P3: pelanggan + isian kartu "Informasi Pelanggan" disimpan per tab order
            const CUSTOMER_FIELDS = {
                customerName: "pos-customer-name",
                customerPhone: "pos-phone",
                plate: "pos-plate-number",
                motor: "pos-motor-type",
            };
            function _collectCustomer(t) {
                t.selectedCustomer = selectedCustomer || null;
                Object.keys(CUSTOMER_FIELDS).forEach(k => {
                    const el = document.getElementById(CUSTOMER_FIELDS[k]);
                    t[k] = el ? el.value : "";
                });
            }
            function _applyCustomer(t) {
                selectedCustomer = (t && t.selectedCustomer) || null;
                Object.keys(CUSTOMER_FIELDS).forEach(k => {
                    const el = document.getElementById(CUSTOMER_FIELDS[k]);
                    if (el) el.value = (t && t[k]) || "";
                });
                const search = document.getElementById("pos-customer-search");
                if (search) search.value = "";
                const dropdown = document.getElementById("customer-dropdown");
                if (dropdown) dropdown.classList.add("hidden");
                const clearBtn = document.getElementById("pos-customer-clear");
                if (clearBtn) clearBtn.classList.toggle("hidden", !selectedCustomer);
            }

            // R5: mode + saklar PPN jasa per tab (K100a: Biaya Jasa manual hanya dipulihkan bila tab itu bon lama yang sedang diubah).
            function _applyService(t) {
                resetServiceState();
                setMode((t && t.mode === "install") ? "install" : "purchase");
                const fee = parseFloat(t && t.serviceFee) || 0;
                const taxable = !t || t.serviceTaxable !== false;
                const taxCb = document.getElementById("pos-service-taxable");
                if (taxCb) taxCb.checked = taxable;
                window.posServiceFee = fee;
                window.posServiceName = fee > 0 ? ((t && t.serviceName) || "") : "";
                window.posServiceTaxable = taxable;
            }

            function _syncGlobals(t) {
                _applyService(t);
                window.activeTier = effTier(t.activeTier || TAB_TIER.umum);
                activeTier = window.activeTier;
                _applyCustomer(t);
                selectedMechanic = t.selectedMechanic || null;
                selectedCashierId = t.cashierId || CURRENT_USER_ID;
                renderMechanicSelect(); renderCashierSelect();
                if (selectedCustomer && TIER_LABEL[selectedCustomer.tier]) {
                    window.activeTier = selectedCustomer.tier;
                    activeTier = selectedCustomer.tier;
                }
                cart = t.cart ? t.cart.slice() : [];
                taxMode = normalizeTaxMode(t.taxMode || defaultTaxMode);
                const taxSel = document.getElementById('cart-tax-mode');
                if (taxSel) taxSel.value = taxMode;
                setGlobalDiscount(t.globalDiscount, t.globalDiscountType); // K219: sebelum renderCart
                window.POS = Object.assign(window.POS || {}, {
                    cart: cart, mode: t.mode, taxMode: taxMode,
                    serviceFee: t.serviceFee, serviceName: t.serviceName,
                    selectedMechanic: t.selectedMechanic, notes: t.notes,
                    activeTier: activeTier
                });
                if (typeof renderCart === "function") renderCart();
                updateTabVisuals();
                togglePlateRequired();
                updateReceiptCustomerDisplay();
            }
            function _collect() {
                const t = tabs.find(x => x.id === activeTabId);
                if (!t) return;
                t.cart = (typeof cart !== 'undefined' && Array.isArray(cart)) ? cart.slice() : [];
                t.mode = posMode || "purchase";
                t.activeTier = activeTier;
                // K203b: sinkron pertama setelah muat ulang halaman belum punya window.POS; pakai mode tab yang tersimpan, bukan bawaan "none"
                t.taxMode = (window.POS && window.POS.taxMode) || t.taxMode || defaultTaxMode;
                t.serviceFee = parseFloat(window.posServiceFee) || 0;
                t.serviceName = window.posServiceName || "";
                t.serviceTaxable = window.posServiceTaxable !== false;
                t.selectedMechanic = selectedMechanic || null;
                t.cashierId = selectedCashierId || null;
                t.notes = (window.POS && window.POS.notes) || "";
                t.globalDiscount = document.getElementById('cart-global-discount').value;
                t.globalDiscountType = document.getElementById('cart-global-discount-type').value;
                _collectCustomer(t);
            }
            function _persist() {
                const payload = { tabs: tabs, active: activeTabId };
                sessionStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
            }
            function _load() {
                const raw = sessionStorage.getItem(STORAGE_KEY);
                if (!raw) return;
                try { const d = JSON.parse(raw); tabs = d.tabs || []; activeTabId = d.active || null; } catch { }
            }
            function _resetGlobals() {
                resetServiceState(); // R5: kosongkan biaya jasa lama/saklar PPN jasa
                setMode("purchase");
                window.activeTier = TAB_TIER.umum; activeTier = TAB_TIER.umum;
                _applyCustomer(null);
                selectedMechanic = null; selectedCashierId = CURRENT_USER_ID;
                renderMechanicSelect(); renderCashierSelect();
                cart = [];
                taxMode = defaultTaxMode;
                const taxSel = document.getElementById('cart-tax-mode');
                if (taxSel) taxSel.value = defaultTaxMode;
                setGlobalDiscount();
                window.POS = { cart: [], mode: "purchase", taxMode: defaultTaxMode, serviceFee: 0, serviceName: "", selectedMechanic: null, notes: "", activeTier: TAB_TIER.umum };
                if (typeof renderCart === "function") renderCart();
            }
            // K221: nama bawaan "Order N" tidak boleh sama dengan tab yang masih terbuka
            function _counter() {
                const used = tabs.map(t => String(t.name).trim().toLowerCase());
                let n = tabs.length + 1;
                while (used.includes("order " + n)) n++;
                return n;
            }

            function openTab(label) {
                if (tabs.length >= MAX_TABS) {
                    showToast("Maksimal " + MAX_TABS + " tab order.", 'warning');
                    return null;
                }
                const id = "tab_" + Date.now() + "_" + Math.floor(Math.random() * 1000);
                const t = { id, name: label || ("Order " + _counter()), cart: [], mode: "purchase", taxMode: defaultTaxMode, taxModeTouched: false, serviceFee: 0, serviceName: "", serviceTaxable: true, selectedMechanic: null, notes: "", activeTier: TAB_TIER.umum, globalDiscount: 0, globalDiscountType: "percentage",
                    selectedCustomer: null, customerName: "", customerPhone: "", plate: "", motor: "" };
                tabs.push(t);
                switchTab(id);
                return id;
            }
            function switchTab(id) {
                const t = tabs.find(x => x.id === id);
                if (!t && tabs.length) return switchTab(tabs[0].id);
                if (!t) { activeTabId = null; _resetGlobals(); renderTabHeaders(); return; }
                _collect(); _persist();
                activeTabId = id;
                _syncGlobals(t);
                renderTabHeaders();
                recalculateCartPrices();
                if (typeof updateTotals === "function") updateTotals();
            }
            function closeTab(id) {
                const idx = tabs.findIndex(x => x.id === id);
                if (idx === -1) return;
                if (tabs.length === 1) {
                    resetActiveTab();
                    return;
                }
                tabs.splice(idx, 1);
                if (activeTabId === id) {
                    const nextId = tabs[idx > 0 ? idx - 1 : 0].id;
                    switchTab(nextId);
                } else {
                    _persist();
                    renderTabHeaders();
                }
            }
            function saveTab() { _collect(); _persist(); }
            function submitOrder() { if (activeTabId) { _collect(); _persist(); } }
            function closeActiveTab() { if (!activeTabId) return; if (tabs.length <= 1) { resetActiveTab(); return; } closeTab(activeTabId); }
            function resetActiveTab(silent) {
                const t = tabs.find(x => x.id === activeTabId);
                if (!t) return;
                t.cart = []; t.mode = "purchase"; t.taxMode = defaultTaxMode; t.taxModeTouched = false; t.serviceFee = 0; t.serviceName = ""; t.serviceTaxable = true; t.selectedMechanic = null; t.cashierId = null; t.notes = ""; t.activeTier = TAB_TIER.umum; t.globalDiscount = 0; t.globalDiscountType = "percentage";
                t.selectedCustomer = null; t.customerName = ""; t.customerPhone = ""; t.plate = ""; t.motor = "";
                _resetGlobals();
                renderTabHeaders();
                updateTabVisuals();
                togglePlateRequired();
                updateReceiptCustomerDisplay();
                if (typeof clearCart === "function") clearCart(silent === true);
                if (typeof updateTotals === "function") updateTotals();
            }
            // Ganti nama order (keputusan 3): nama per tab, ikut tersimpan di sessionStorage, dikirim sbg order_label
            let renamingId = null;
            function startRename(id) { renamingId = id; renderTabHeaders(); }
            function cancelRename() { renamingId = null; renderTabHeaders(); }
            function commitRename(id, value) {
                if (renamingId !== id) return; // sudah diproses (blur setelah Enter/Esc)
                renamingId = null;
                const t = tabs.find(x => x.id === id);
                const v = String(value || "").trim().slice(0, 100);
                if (t && v) { t.name = v; _persist(); }
                renderTabHeaders();
            }
            function renameActiveTab() { if (activeTabId) startRename(activeTabId); }
            function getActiveTabName() { const t = tabs.find(x => x.id === activeTabId); return t ? t.name : ""; }

            function renderTabHeaders() {
                const box = document.getElementById("tab-headers");
                if (!box) return;
                box.innerHTML = "";

                tabs.forEach(t => {
                    const isActive = (t.id === activeTabId);
                    const tabDiv = document.createElement("div");
                    tabDiv.className = isActive
                        ? "flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-bold bg-[#006341] text-white shadow-sm transition-all cursor-pointer shrink-0"
                        : "flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 transition-all cursor-pointer shrink-0";
                    tabDiv.onclick = () => { if (t.id !== activeTabId) switchTab(t.id); };
                    tabDiv.ondblclick = (e) => { e.stopPropagation(); startRename(t.id); };

                    if (renamingId === t.id) {
                        // Ganti nama inline: Enter/blur = simpan, Esc = batal
                        const input = document.createElement("input");
                        input.type = "text";
                        input.id = "tab-rename-input";
                        input.maxLength = 100;
                        input.value = t.name;
                        input.setAttribute("aria-label", "Nama order");
                        input.className = "w-24 bg-white text-slate-800 text-xs font-bold rounded-md px-1.5 py-0.5 border border-emerald-600 focus:outline-none";
                        input.onclick = (e) => e.stopPropagation();
                        input.ondblclick = (e) => e.stopPropagation();
                        // jangan biarkan penangkap barcode / pintasan global ikut memproses ketikan
                        input.onkeydown = (e) => {
                            e.stopPropagation();
                            if (e.key === "Enter") { e.preventDefault(); commitRename(t.id, input.value); }
                            else if (e.key === "Escape") { e.preventDefault(); cancelRename(); }
                        };
                        input.onblur = () => commitRename(t.id, input.value);
                        tabDiv.appendChild(input);
                        box.appendChild(tabDiv);
                        setTimeout(() => { input.focus(); input.select(); }, 0);
                        return;
                    }

                    const labelSpan = document.createElement("span");
                    labelSpan.textContent = t.name;
                    labelSpan.title = "Klik dua kali untuk mengganti nama";
                    tabDiv.appendChild(labelSpan);

                    const editBtn = document.createElement("button");
                    editBtn.type = "button";
                    editBtn.title = "Ganti nama order (F7)";
                    editBtn.setAttribute("aria-label", "Ganti nama order");
                    editBtn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3 h-3"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125" /></svg>`;
                    editBtn.className = isActive ? "text-white/80 hover:text-white cursor-pointer max-lg:min-h-8 max-lg:min-w-8 max-lg:flex max-lg:items-center max-lg:justify-center" : "text-slate-400 hover:text-slate-700 cursor-pointer max-lg:min-h-8 max-lg:min-w-8 max-lg:flex max-lg:items-center max-lg:justify-center";
                    editBtn.onclick = (e) => { e.stopPropagation(); if (t.id !== activeTabId) switchTab(t.id); startRename(t.id); };
                    tabDiv.appendChild(editBtn);

                    const closeBtn = document.createElement("button");
                    closeBtn.type = "button";
                    closeBtn.title = "Tutup order ini";
                    closeBtn.innerHTML = "&times;";
                    closeBtn.className = isActive
                        ? "w-5 h-5 max-lg:w-8 max-lg:h-8 rounded-full hover:bg-white/20 flex items-center justify-center text-sm font-bold text-white transition-colors cursor-pointer ml-1"
                        : "w-5 h-5 max-lg:w-8 max-lg:h-8 rounded-full hover:bg-slate-300 flex items-center justify-center text-sm font-bold text-slate-500 hover:text-slate-800 transition-colors cursor-pointer ml-1";
                    closeBtn.onclick = (e) => {
                        e.stopPropagation();
                        closeTab(t.id);
                    };
                    tabDiv.appendChild(closeBtn);

                    box.appendChild(tabDiv);
                });

                if (tabs.length < MAX_TABS) {
                    const addBtn = document.createElement("button");
                    addBtn.type = "button";
                    addBtn.className = "flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 transition-colors cursor-pointer shrink-0 max-lg:min-h-8";
                    addBtn.innerHTML = `
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        <span>Order Baru</span>
                    `;
                    addBtn.onclick = () => {
                        const newId = openTab();
                        if (newId) {
                            switchTab(newId);
                        }
                    };
                    box.appendChild(addBtn);
                }
                if (typeof refreshEditBanner === "function") refreshEditBanner(); // K92b
                if (typeof refreshAppendBanner === "function") refreshAppendBanner();
            }

            _load();
            if (!tabs.length) tabs.push({ id: "default", name: "Order 1", cart: [], mode: "purchase", taxMode: defaultTaxMode, taxModeTouched: false, serviceFee: 0, serviceName: "", selectedMechanic: null, notes: "", activeTier: TAB_TIER.umum, globalDiscount: 0, globalDiscountType: "percentage" });
            if (!activeTabId) activeTabId = tabs[0].id;
            switchTab(activeTabId);

            window.markActiveTabTaxTouched = function () {
                const t = tabs.find(x => x.id === activeTabId);
                if (t) { t.taxModeTouched = true; t.taxMode = taxMode; _persist(); }
            };
            window.applyDefaultTaxModeToFreshTabs = function (mode) {
                const nextMode = normalizeTaxMode(mode);
                let activeUpdated = false;
                tabs.forEach(t => {
                    const isFresh = t.taxModeTouched !== true && (!t.cart || t.cart.length === 0) && !t.editSale;
                    if (isFresh) {
                        t.taxMode = nextMode;
                        if (t.id === activeTabId) activeUpdated = true;
                    }
                });
                if (activeUpdated && (typeof editingSaleId === 'undefined' || !editingSaleId)) {
                    taxMode = nextMode;
                    if (window.POS) window.POS.taxMode = nextMode;
                    const sel = document.getElementById('cart-tax-mode');
                    if (sel) sel.value = nextMode;
                    if (typeof updateTotals === 'function') updateTotals();
                }
                _persist();
            };

            window.openTab = openTab;
            window.switchTab = switchTab;
            window.closeTab = closeTab;
            window.saveTab = saveTab;
            window.submitOrder = submitOrder;
            window.closeActiveTab = closeActiveTab;
            window.resetActiveTab = resetActiveTab;
            window.renderTabHeaders = renderTabHeaders;
            window.renameActiveTab = renameActiveTab;
            window.getActiveTabName = getActiveTabName;
            window.getActiveTabId = () => activeTabId; // K92b
        })();

        // ── Pintasan keyboard ──
        // Tombol F selalu aktif (kecuali ada modal terbuka); tombol polos (End) diabaikan saat fokus di input.
        // preventDefault hanya untuk tombol yang ditangani; F5 sengaja tidak dipakai (muat ulang browser).
        function closeOpenModal() {
            // K96f: Esc menutup HANYA satu modal teratas (paling atas lebih dulu: z-index tertinggi); dialog SweetAlert menangani Esc-nya sendiri.
            if (window.Swal && Swal.isVisible() && !Swal.getPopup().classList.contains('swal2-toast')) return false;
            // K129: modal terbuka dengan z-index tertinggi ditutup lebih dulu (seri sama = yang lebih akhir di DOM); tepat satu per Esc.
            const m = [['mf-modal', () => closeModalFaktur()], ['pos-product-modal', closePosProductModal], ['sale-preview-modal', closeSalePreview], ['split-modal', closeSplitPayment], ['receipt-modal', closeReceiptModal],
                ['pending-pay-modal', () => document.getElementById('pending-pay-modal').classList.add('hidden')], ['void-modal', closeVoidModal], ['return-modal', closeReturnModal]]
                .map(([id, fn]) => ({ el: document.getElementById(id), fn }))
                .filter(x => x.el && !x.el.classList.contains('hidden'));
            if (!m.length) return false;
            const z = x => parseInt(getComputedStyle(x.el).zIndex, 10) || 0;
            m.sort((a, b) => (z(b) - z(a)) || ((a.el.compareDocumentPosition(b.el) & Node.DOCUMENT_POSITION_FOLLOWING) ? 1 : -1));
            m[0].fn();
            return true;
        }
        // K129: jendela cetak/pratinjau struk (window.open) juga tertutup dengan Esc.
        function escClosesWindow(win) {
            try { win.document.addEventListener('keydown', e => { if (e.key === 'Escape') win.close(); }); } catch (e) { /* jendela sudah ditutup */ }
        }
        function focusField(id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.scrollIntoView({ block: 'nearest' });
            el.focus();
            if (el.select) el.select();
        }
        // K96g: Esc di fase capture pada window supaya tidak ada handler (tombol kartu, input, dll.) yang bisa menelannya.
        window.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && closeOpenModal()) e.preventDefault();
        }, true);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') return;
            if (currentView !== 'transaksi' || isModalOpen()) return;
            if (!document.getElementById('return-modal').classList.contains('hidden')) return;

            if (e.altKey && !e.ctrlKey && !e.metaKey && (e.key === 'h' || e.key === 'H')) {
                e.preventDefault(); showView('riwayat'); return;
            }
            if (e.ctrlKey || e.altKey || e.metaKey) return;

            switch (e.key) {
                case 'F2': e.preventDefault(); focusField('catalog-search'); break;
                case 'F3': e.preventDefault(); focusField('pos-customer-search'); break;
                case 'F4': e.preventDefault(); focusField('pos-mechanic-select'); break;
                case 'F6': e.preventDefault(); toggleCatalogView(); break;
                case 'F7': e.preventDefault(); if (typeof window.renameActiveTab === 'function') window.renameActiveTab(); break;
                case 'F8': e.preventDefault(); if (typeof window.openTab === 'function') window.openTab(); break;
                case 'F9': e.preventDefault(); processCheckout(); break;
                case 'End':
                    if (isProtectedInput(document.activeElement)) return;
                    e.preventDefault(); processCheckout(); break;
            }
        });

        // Landing = Riwayat; refresh di #transaksi tetap di tampilan transaksi
        loadPosContext();
        showView(location.hash === '#transaksi' ? 'transaksi' : 'riwayat');
        refreshEditBanner();
        refreshAppendBanner();

        // K92b: tautan dalam: ?view=history&sale={id} (buka detail bon) dan ?edit_sale={id} (mode ubah bon)
        (function () {
            const q = new URLSearchParams(location.search);
            const editId = parseInt(q.get('edit_sale')) || 0;
            const viewId = q.get('view') === 'history' ? (parseInt(q.get('sale')) || 0) : 0;
            // K94a: Cek Stok dari Beranda kasir = tampilan transaksi + kursor di kolom cari produk
            if (q.get('cek_stok') === '1' && !editId && !viewId) {
                try { history.replaceState(null, '', location.pathname + '#transaksi'); } catch (e) { /* abaikan */ }
                showView('transaksi');
                const cs = document.getElementById('catalog-search');
                if (cs) cs.focus();
                return;
            }
            if (!editId && !viewId) return;
            try { history.replaceState(null, '', location.pathname + location.hash); } catch (e) { /* abaikan */ }
            if (editId) startEditSale(editId);
            else { showView('riwayat'); previewSaleHistory(viewId); }
        })();
    </script>

    <!-- Retur Produk dari Konsumen (B2) -->
    <script>
        let returnTargetSale = null;
        let returnSelectedItems = []; // [{sale_item_id, quantity, product_name, unit_price, remain}]

        const formatRupiah = (val) => new Intl.NumberFormat('id-ID', {
            style: 'currency', currency: 'IDR', minimumFractionDigits: 0
        }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

        function openReturnModal() {
            returnTargetSale = null;
            returnSelectedItems = [];
            document.getElementById("return-invoice-search").value = "";
            document.getElementById("return-search-results").innerHTML = '<div class="text-[11px] text-slate-400">Masukkan nomor invoice untuk mencari transaksi.</div>';
            document.getElementById("return-items-section").classList.add("hidden");
            document.getElementById("return-reason-section").classList.add("hidden");
            document.getElementById("return-reason").value = "";
            document.getElementById("return-modal").classList.remove("hidden");
        }

        // ===== K162: Riwayat Retur dari Konsumen (daftar server-side + hapus bila berhak) =====
        const returnHistoryPager = ServerPager.mount(document.getElementById('rh-pager'), n => loadReturnHistory(n));
        let returnHistoryRows = {};
        function openReturnHistory() {
            const iso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            const from = new Date(); from.setDate(from.getDate() - 30);
            document.getElementById('rh-date-from').value = iso(from);
            document.getElementById('rh-date-to').value = localToday();
            document.getElementById('rh-q').value = '';
            document.getElementById('rh-cashier').value = IS_KASIR ? 'me' : 'all';
            document.getElementById('return-history-modal').classList.remove('hidden');
            loadReturnHistory(1);
        }
        function closeReturnHistory() {
            document.getElementById('return-history-modal').classList.add('hidden');
        }
        function loadReturnHistory(page) {
            page = (typeof page === 'number' && page > 0) ? page : 1;
            const params = new URLSearchParams({ per_page: 20, page: page, cashier_id: document.getElementById('rh-cashier').value });
            const from = document.getElementById('rh-date-from').value, to = document.getElementById('rh-date-to').value, q = document.getElementById('rh-q').value.trim();
            if (from) params.set('date_from', from);
            if (to) params.set('date_to', to);
            if (q) params.set('q', q);
            const tbody = document.getElementById('rh-body');
            tbody.innerHTML = '<tr data-tp-ignore><td colspan="9" class="text-center py-8 text-slate-400">Memuat...</td></tr>';
            let meta = null;
            fetch('/api/returns?' + params.toString(), { headers: { 'Accept': 'application/json' } })
                .then(r => {
                    if (!r.ok) throw new Error('http ' + r.status);
                    const total = parseInt(r.headers.get('X-Total') || '0', 10), last = parseInt(r.headers.get('X-Last-Page') || '1', 10);
                    meta = { current_page: page, last_page: last, from: total ? (page - 1) * 20 + 1 : 0, to: Math.min(page * 20, total), total: total };
                    return r.json();
                })
                .then(rows => {
                    returnHistoryPager.update(meta, 'retur');
                    if (!rows.length) { tbody.innerHTML = '<tr data-tp-ignore><td colspan="9" class="text-center py-8 text-slate-400">Belum ada retur pada periode ini</td></tr>'; return; }
                    returnHistoryRows = {}; rows.forEach(r => { returnHistoryRows[r.id] = r; });
                    const rp = v => 'Rp' + Math.round(v || 0).toLocaleString('id-ID');
                    const qty = v => String(parseFloat(v));
                    tbody.innerHTML = rows.map(r => `
                        <tr class="border-b border-slate-50 align-top">
                            <td class="py-3 pr-3 text-slate-600 whitespace-nowrap">${rcpEsc(fmtTanggalJam(r.refunded_at))}</td>
                            <td class="py-3 pr-3 font-bold text-slate-800">#${r.id}</td>
                            <td class="py-3 pr-3 font-bold text-slate-800">${rcpEsc(r.invoice_number || '-')}</td>
                            <td class="py-3 pr-3 text-slate-600">${rcpEsc(r.customer_name || 'Umum')}</td>
                            <td class="py-3 pr-3 text-slate-700">${(r.items || []).map(i => `<div>${qty(i.quantity)} × ${rcpEsc(i.name)}</div>`).join('')}</td>
                            <td class="py-3 pr-3 text-right font-bold text-slate-800 whitespace-nowrap">${rp(r.refund_value)}</td>
                            <td class="py-3 pr-3 text-slate-600" style="max-width:12rem;word-break:break-word">${rcpEsc(r.reason || '-')}</td>
                            <td class="py-3 pr-3 text-slate-600">${rcpEsc(r.cashier_name || '-')}</td>
                            <td class="py-3 text-right">${CAN_DELETE_RETUR ? `<button type="button" onclick="deleteReturnHistory(${r.id})" class="text-[10px] font-bold text-rose-500 hover:text-rose-700 cursor-pointer">Hapus</button>` : ''}</td>
                        </tr>`).join('');
                })
                .catch(() => { tbody.innerHTML = '<tr data-tp-ignore><td colspan="9" class="text-center py-8 text-rose-400">Gagal memuat riwayat retur</td></tr>'; });
        }
        async function deleteReturnHistory(id) {
            const invoice = (returnHistoryRows[id] || {}).invoice_number || '';
            if (!window.Swal) { showToast('Konfirmasi tidak tersedia.'); return; }
            const res = await Swal.fire({
                title: `Hapus retur #${id}?`,
                html: `Retur bon ${rcpEsc(invoice)} dibatalkan: stok yang kembali diambil lagi dan jurnalnya dibalik. Tidak bisa dilakukan bila stoknya sudah terjual/dipindah.`,
                input: 'text', inputPlaceholder: 'Alasan (boleh dikosongkan)', inputAttributes: { maxlength: 500 },
                showCancelButton: true, confirmButtonText: 'Hapus Retur', cancelButtonText: 'Batal', confirmButtonColor: '#e11d48'
            });
            if (!res.isConfirmed) return;
            fetch(`/api/returns/${id}`, {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                body: JSON.stringify({ reason: res.value || null })
            })
                .then(r => r.json().then(json => { if (!r.ok) throw json; return json; }))
                .then(json => { showToast(json.message || 'Retur dihapus.'); loadReturnHistory(); if (typeof loadTodaySales === 'function') loadTodaySales(); })
                .catch(err => showToast((err && err.message) || 'Retur gagal dihapus.'));
        }

        function closeReturnModal() {
            document.getElementById("return-modal").classList.add("hidden");
        }

        async function searchSaleForReturn() {
            const query = document.getElementById("return-invoice-search").value.trim();
            const results = document.getElementById("return-search-results");

            if (!query || query.length < 3) {
                results.innerHTML = '<div class="text-[11px] text-rose-500">Masukkan minimal 3 karakter.</div>';
                return;
            }

            results.innerHTML = '<div class="text-[11px] text-slate-400">Mencari...</div>';

            try {
                const res = await fetch(`/api/sales/return/search?invoice_number=${encodeURIComponent(query)}`);
                const sales = await res.json();

                if (!sales || sales.length === 0) {
                    results.innerHTML = '<div class="text-[11px] text-slate-500">Invoice tidak ditemukan.</div>';
                    return;
                }

                results.innerHTML = sales.map(s => `
                    <div class="border border-slate-200 rounded-xl p-3 cursor-pointer hover:bg-slate-50 transition-colors" onclick="selectReturnSale(${s.id})">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-xs font-bold text-slate-800">${s.invoice_number}</div>
                                <div class="text-[10px] text-slate-500">${s.customer_name || 'Umum'} • ${fmtTanggalJam(s.created_at) === '-' ? '' : fmtTanggalJam(s.created_at)}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-xs font-bold text-slate-800">${formatRupiah(s.grand_total)}</div>
                                <span class="text-[10px] text-emerald-600">${s.items ? s.items.length : 0} item</span>
                            </div>
                        </div>
                    </div>
                `).join('');
                returnTargetSale = null;
            } catch (e) {
                console.error('Gagal cari invoice:', e);
                results.innerHTML = '<div class="text-[11px] text-rose-500">Gagal mencari. Coba lagi.</div>';
            }
        }

        function selectReturnSale(saleId) {
            fetch(`/api/sales/${saleId}/return`)
                .then(r => r.json())
                .then(sale => {
                    returnTargetSale = sale;
                    document.getElementById("return-search-results").innerHTML = `
                        <div class="border border-amber-200 bg-amber-50 rounded-xl p-3">
                            <div class="flex justify-between items-center">
                                <div>
                                    <div class="text-xs font-bold text-amber-800">Terpilih: ${sale.invoice_number}</div>
                                    <div class="text-[10px] text-amber-700">${sale.customer_name || 'Umum'} • Total: ${formatRupiah(sale.grand_total || 0)}</div>
                                </div>
                                <button onclick="clearReturnSaleSelection()" class="text-[10px] text-rose-600 hover:text-rose-800">Ganti</button>
                            </div>
                        </div>`;
                    returnSelectedItems = [];
                    loadReturnItems(sale.id);
                })
                .catch(() => showToast("Gagal memuat detail invoice.", "error"));
        }

        function clearReturnSaleSelection() {
            returnTargetSale = null;
            returnSelectedItems = [];
            document.getElementById("return-search-results").innerHTML = '<div class="text-[11px] text-slate-400">Masukkan nomor invoice untuk mencari transaksi.</div>';
            document.getElementById("return-items-section").classList.add("hidden");
            document.getElementById("return-reason-section").classList.add("hidden");
        }

        async function loadReturnItems(saleId) {
            try {
                const res = await fetch(`/api/sales/${saleId}/return`);
                const sale = await res.json();

                returnTargetSale = sale;
                document.getElementById("return-sale-info").innerHTML = `
                    <span class="text-slate-400">Invoice:</span>
                    <span class="font-bold text-slate-800">${sale.invoice_number}</span>
                    <span class="text-slate-400"> | Total:</span>
                    <span class="font-bold text-emerald-700">${formatRupiah(sale.grand_total || 0)}</span>
                `;

                const items = sale.items || [];
                const container = document.getElementById("return-items-container");
                container.innerHTML = items.map(item => {
                    const maxQty = item.remain_returnable || 0;
                    return `
                        <div class="border border-slate-200 rounded-xl p-3 transition-all">
                            <div class="flex justify-between items-start mb-2">
                                <div class="flex-1">
                                    <div class="text-xs font-bold text-slate-800">${item.custom_print_name || item.product_name || 'Produk'}</div>
                                    <div class="text-[10px] text-slate-500">
                                        @ ${formatRupiah(item.unit_price)} • Terjual: ${item.quantity}${Number(item.unit_factor) > 1 ? ` (${fmtQty(item.display_quantity)} ${String(item.unit_name || '').toUpperCase()}; retur dihitung per satuan dasar)` : ''}
                                        • Sudah retur: ${item.already_returned}
                                        • Bisa retur: <span class="font-bold text-rose-600">${maxQty}</span>
                                    </div>
                                </div>
                                <input type="checkbox" data-item-id="${item.id}" data-max="${maxQty}" data-unit-price="${item.unit_price}" data-product="${(item.custom_print_name || item.product_name || 'Produk').replace(/"/g, '&quot;')}" onchange="toggleReturnItem(this.checked, ${item.id}, ${maxQty})" class="return-item-checkbox shrink-0 mt-0.5">
                            </div>
                            <div class="flex items-center gap-2 text-xs" id="return-qty-row-${item.id}">
                                <input type="number" min="0" max="${maxQty}" value="${maxQty}" data-item-id="${item.id}" data-max="${maxQty}" oninput="validateReturnQty(this, ${maxQty})" onchange="validateReturnQty(this, ${maxQty})" class="return-qty-input w-16 bg-white border border-slate-200 rounded-lg px-2 py-1 text-right font-bold text-xs focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600 disabled:opacity-40" disabled>
                                <span class="text-slate-400">dari maks ${maxQty}</span>
                            </div>
                        </div>
                    `;
                }).join('');

                document.getElementById("return-items-section").classList.remove("hidden");
                document.getElementById("return-reason-section").classList.remove("hidden");
            } catch (e) {
                console.error('Gagal load items:', e);
                document.getElementById("return-items-container").innerHTML = '<div class="text-[11px] text-rose-500">Gagal memuat item.</div>';
            }
        }

        function toggleReturnItem(checked, itemId, maxQty) {
            const qtyRow = document.getElementById("return-qty-row-" + itemId);
            if (qtyRow) qtyRow.querySelector('input[type="number"]').disabled = !checked;

            if (checked) {
                // Read the current live input value, not maxQty
                const qtyInput = qtyRow ? qtyRow.querySelector('input[type="number"]') : null;
                let val = maxQty;
                if (qtyInput && qtyInput.value) {
                    const parsed = parseInt(qtyInput.value) || 0;
                    val = Math.min(Math.max(0, parsed), maxQty);
                }
                returnSelectedItems.push({
                    sale_item_id: itemId,
                    quantity: val,
                    remain: maxQty
                });
            } else {
                returnSelectedItems = returnSelectedItems.filter(it => it.sale_item_id !== itemId);
            }
            updateReturnSelectedCount();
        }

        function validateReturnQty(input, maxQty) {
            let val = parseInt(input.value) || 0;
            if (val > maxQty) {
                showToast(`Jumlah retur melebihi sisa (maks ${maxQty})`, 'warning');
                val = maxQty;
            }
            if (val < 0) val = 0;
            input.value = val;

            // Update returnSelectedItems
            const itemId = parseInt(input.dataset.itemId);
            const existing = returnSelectedItems.find(it => it.sale_item_id === itemId);
            if (existing) {
                existing.quantity = val;
            } else {
                returnSelectedItems.push({ sale_item_id: itemId, quantity: val, remain: maxQty });
            }
            updateReturnSelectedCount();
        }

        function updateReturnSelectedCount() {
            returnSelectedItems = returnSelectedItems.filter(it => it.quantity > 0);
        }

        async function submitReturn() {
            if (!returnTargetSale) {
                showToast("Pilih invoice terlebih dahulu!", "error");
                return;
            }

            // Read live input values at submit time — never a cached value
            const selected = [];
            document.querySelectorAll('.return-item-checkbox:checked').forEach(cb => {
                const itemId = parseInt(cb.dataset.itemId);
                const maxQty = parseInt(cb.dataset.max) || 0;
                const qtyRow = document.getElementById("return-qty-row-" + itemId);
                let qty = 0;
                if (qtyRow) {
                    const input = qtyRow.querySelector('input[type="number"]');
                    if (input) {
                        qty = parseInt(input.value) || 0;
                    }
                }
                qty = Math.min(Math.max(0, qty), maxQty);
                if (qty > 0) {
                    selected.push({ sale_item_id: itemId, quantity: qty });
                }
            });

            if (selected.length === 0) {
                showToast("Pilih minimal satu item untuk diretur!", "error");
                return;
            }

            const reason = document.getElementById("return-reason").value.trim();
            const payload = {
                sale_id: returnTargetSale.id,
                returns: selected.map(it => ({
                    sale_item_id: it.sale_item_id,
                    quantity: it.quantity
                })),
                reason: reason || null
            };

            try {
                const res = await fetch('/api/returns', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify(payload)
                });

                const result = await res.json();

                if (!res.ok) {
                    const msg = result.message || result.details || 'Gagal memproses retur!';
                    showToast(msg, "error");
                    if (result.error_code === 'journal_failed') {
                        closeReturnModal();
                    }
                    return;
                }

                showToast(result.message || "Retur berhasil diproses!");
                closeReturnModal();
                loadTodaySales();
                // Refresh stok katalog agar kuantitas/harga tidak basi pasca-retur
                loadPosData();
                if (typeof renderCatalog === "function") renderCatalog();
            } catch (e) {
                console.error('Retur gagal:', e);
                showToast("Gagal memproses retur!", "error");
            }
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
