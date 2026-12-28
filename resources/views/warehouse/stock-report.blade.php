@php $seesCost = \App\Models\Product::hppVisibleTo(auth()->user()); @endphp {{-- K214: saklar Lihat Harga Modal --}}
@include('partials.head', ['title' => 'Laporan Stok - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'stock-report'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Laporan Stok'])

        <!-- Content Body -->
        <div class="p-4 sm:p-8 space-y-6 shrink-0">

            <!-- Summary Cards -->
            @php $isAdmin = auth()->user()?->isSuperAdmin(); @endphp {{-- K150: total nilai stok hanya untuk admin --}}
            <div class="grid grid-cols-2 {{ $isAdmin ? 'xl:grid-cols-[1fr_1fr_1.4fr_1.4fr_1fr]' : 'xl:grid-cols-3' }} gap-3 sm:gap-4">
                <div class="bg-white border border-slate-100 rounded-2xl p-3 sm:p-5 shadow-[0_4px_20px_rgba(15,23,42,0.02)] min-w-0">
                    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                        <div class="hidden 2xl:flex w-10 h-10 rounded-xl bg-emerald-50 items-center justify-center text-emerald-600 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0l-3-3m3 3l3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Total Produk</span>
                            <p class="text-base xl:text-lg 2xl:text-2xl font-extrabold text-slate-800 -mt-0.5 whitespace-nowrap" id="sum-total-products">—</p>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-slate-100 rounded-2xl p-3 sm:p-5 shadow-[0_4px_20px_rgba(15,23,42,0.02)] min-w-0">
                    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                        <div class="hidden 2xl:flex w-10 h-10 rounded-xl bg-blue-50 items-center justify-center text-blue-600 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5m.75-9l3-3 2.148 2.148A12.061 12.061 0 0116.5 7.605" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Total Stok</span>
                            <p class="text-base xl:text-lg 2xl:text-2xl font-extrabold text-slate-800 -mt-0.5 whitespace-nowrap" id="sum-total-stock">—</p>
                        </div>
                    </div>
                </div>

                @if ($isAdmin)
                <div class="bg-white border border-slate-100 col-span-2 xl:col-span-1 rounded-2xl p-3 sm:p-5 shadow-[0_4px_20px_rgba(15,23,42,0.02)] min-w-0">
                    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                        <div class="hidden 2xl:flex w-10 h-10 rounded-xl bg-purple-50 items-center justify-center text-purple-600 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Nilai Stok (HPP)</span>
                            <p class="text-base xl:text-lg 2xl:text-xl font-extrabold text-slate-800 -mt-0.5 whitespace-nowrap" id="sum-total-value-cost">—</p>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-slate-100 col-span-2 xl:col-span-1 rounded-2xl p-3 sm:p-5 shadow-[0_4px_20px_rgba(15,23,42,0.02)] min-w-0">
                    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                        <div class="hidden 2xl:flex w-10 h-10 rounded-xl bg-amber-50 items-center justify-center text-amber-600 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Nilai Stok (Jual)</span>
                            <p class="text-base xl:text-lg 2xl:text-xl font-extrabold text-slate-800 -mt-0.5 whitespace-nowrap" id="sum-total-value-sell">—</p>
                        </div>
                    </div>
                </div>

                @endif

                <div class="bg-white border border-slate-100 rounded-2xl p-3 sm:p-5 shadow-[0_4px_20px_rgba(15,23,42,0.02)] min-w-0">
                    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                        <div class="hidden 2xl:flex w-10 h-10 rounded-xl bg-rose-50 items-center justify-center text-rose-600 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Stok Menipis</span>
                            <p class="text-base xl:text-lg 2xl:text-2xl font-extrabold text-slate-800 -mt-0.5 whitespace-nowrap" id="sum-low-stock">—</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter & Table Card -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden">
                <!-- Header -->
                <div class="p-6 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex flex-wrap items-center gap-2 sm:gap-4 min-w-0">
                        <div class="flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6h16.5M3.75 12h16.5m-16.5 6h16.5" />
                            </svg>
                            <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Daftar Suku Cadang</h3>
                            <span class="text-xs text-slate-400 font-semibold ml-2" id="filter-count"></span>
                        </div>
                        <!-- View Toggle: Daftar Stok vs Kartu Stok -->
                        <div class="flex bg-slate-100 p-1 rounded-xl gap-1">
                            <button type="button" onclick="switchView('list')" id="tab_btn_list" class="px-3 py-1 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center text-xs font-bold rounded-lg bg-white shadow-xs text-slate-800 transition-all">Daftar Stok</button>
                            @if(auth()->user()?->canViewStockCard())
                            <button type="button" onclick="switchView('card')" id="tab_btn_card" class="px-3 py-1 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center text-xs font-bold rounded-lg text-slate-500 hover:text-slate-800 transition-all">Kartu Stok (iPOS)</button>
                            @endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 min-w-0 max-w-full">
                        <!-- Search -->
                        <div class="relative max-w-full">
                            <input type="text" id="search-input" placeholder="Cari produk atau SKU..." oninput="onReportSearch()"
                                class="w-56 max-w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-2 text-xs font-semibold text-slate-700 placeholder:text-slate-400 focus:outline-none focus:border-emerald-500 focus:bg-white transition-all">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                            </svg>
                        </div>
                        <!-- Filter: Low stock only -->
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-500 cursor-pointer select-none">
                            <input type="checkbox" id="low-stock-filter" onchange="filterTable()"
                                class="w-4 h-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-500 cursor-pointer">
                            Stok Menipis
                        </label>
                        <!-- Export Excel -->
                        <button onclick="exportExcel()"
                            class="flex items-center gap-1.5 px-3 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-xl text-xs font-bold transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                            </svg>
                            Export Excel
                        </button>
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('report-tbody').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-3 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                </div>
                <!-- K157: filter Rak/Jenis/Merek + urutan (server-side, sama dengan Gudang) -->
                <div id="section_stock_filters" class="px-6 py-3 border-b border-slate-100 flex flex-wrap items-center gap-2">
                    <select id="sr-f-rack" data-searchable data-placeholder="Semua Rak" onchange="filterTable()" aria-label="Filter Rak" class="w-full sm:w-44 px-3 py-2 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 focus:outline-none"><option value="">Semua Rak</option></select>
                    <select id="sr-f-category" data-searchable data-placeholder="Semua Jenis" onchange="filterTable()" aria-label="Filter Jenis" class="w-full sm:w-44 px-3 py-2 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 focus:outline-none"><option value="">Semua Jenis</option></select>
                    <select id="sr-f-brand" data-searchable data-placeholder="Semua Merek" onchange="filterTable()" aria-label="Filter Merek" class="w-full sm:w-44 px-3 py-2 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 focus:outline-none"><option value="">Semua Merek</option></select>
                    <select id="sr-sort" data-searchable data-placeholder="Urut berdasar" onchange="filterTable()" aria-label="Urut berdasar" class="w-full sm:w-40 px-3 py-2 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 focus:outline-none">
                        <option value="name">Urut: Nama Item</option>
                        <option value="sku">Urut: Kode Item</option>
                        <option value="category">Urut: Jenis</option>
                        <option value="brand">Urut: Merek</option>
                        <option value="description">Urut: Keterangan</option>
                        <option value="supplier">Urut: Supplier</option>
                        <option value="het">Urut: Harga HET</option>
                    </select>
                    <button type="button" id="sr-dir" onclick="toggleReportDir()" aria-label="Arah urutan" class="px-3 py-2 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 cursor-pointer shrink-0 hover:bg-slate-100">Naik</button>
                </div>

<!-- Table -->
                <div class="overflow-x-auto" id="section_stock_list">
                    <table class="w-full border-collapse text-left text-xs text-slate-600"
                           data-editable data-resource="/api/products">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-5 py-4 w-10" data-readonly>No</th>
                                <th class="px-5 py-4" data-field="sku" data-type="text">SKU</th>
                                <th class="px-5 py-4" data-readonly>Barcode</th>
                                <th class="px-5 py-4" data-field="name" data-type="text">Nama Produk</th>
                                <th class="px-5 py-4" data-field="category_id" data-type="select" data-options="srCategoryOptions">Kategori</th>
                                <th class="px-5 py-4" data-field="brand_id" data-type="select" data-options="srBrandOptions">Merek</th>
                                <th class="px-5 py-4 text-right" data-readonly>Stok</th>
                                <th class="px-5 py-4 text-right" data-field="min_stock_threshold" data-type="number">Min. Stok</th>
                                <!-- K74: Harga Modal, HET, Harga Jual berdampingan. Modal asli untuk super_admin/kasir/gudang, lainnya "-" -->
                                @if($seesCost)<th class="px-5 py-4 text-right" data-readonly>Harga Modal</th>@endif
                                <th class="px-5 py-4 text-right" data-readonly>HET</th>
                                <th class="px-5 py-4 text-right" data-field="price_tier_1" data-type="number" data-money>Harga Jual</th>
                                @if($seesCost)<th class="px-5 py-4 text-right" data-readonly>Nilai Stok (HPP)</th>@endif
                                <th class="px-5 py-4" data-field="active_rack_location_id" data-type="select" data-options="srRackOptions">Lokasi Rak</th>
                                <th class="px-5 py-3 text-center" data-readonly>Status</th>
                                <th class="px-5 py-4 text-center" data-readonly>Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="report-tbody">
                            <tr><td colspan="15" class="px-5 py-10 text-center text-slate-400">Memuat data...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div id="report-pager" class="hidden flex flex-wrap items-center justify-between gap-2 px-6 py-4 text-xs text-slate-500 border-t border-slate-100"></div>

                <!-- Kartu Stok View (Revisi #36, #41) -->
                <div id="section_stock_card" class="p-6 space-y-6 hidden border-t border-slate-100 bg-slate-50/30">
                    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Pilih Produk</label>
                                <!-- K99b: pilih produk lewat pencarian server (bukan 15 rb opsi dropdown) -->
                                <div id="card_product_picker"></div>
                                <input type="hidden" id="card_product_id" value="">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Gudang</label>
                                <select id="card_warehouse_id" data-searchable onchange="loadStockCard()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold focus:outline-none focus:border-emerald-500">
                                    <option value="">Semua Gudang (Agregat)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Dari Tanggal</label>
                                <input type="date" id="card_date_from" onchange="loadStockCard()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Sampai Tanggal</label>
                                <input type="date" id="card_date_to" onchange="loadStockCard()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold">
                            </div>
                        </div>
                    </div>

                    <!-- Ringkasan Mutasi Kartu Stok -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-center">
                        <div class="bg-white p-4 rounded-2xl border border-slate-200">
                            <span class="text-[10px] font-bold text-slate-400 uppercase">Saldo Awal</span>
                            <p class="text-lg font-black text-slate-700" id="card_sum_beg">0</p>
                        </div>
                        <div class="bg-white p-4 rounded-2xl border border-slate-200">
                            <span class="text-[10px] font-bold text-emerald-600 uppercase">Total Masuk (+)</span>
                            <p class="text-lg font-black text-emerald-600" id="card_sum_in">0</p>
                        </div>
                        <div class="bg-white p-4 rounded-2xl border border-slate-200">
                            <span class="text-[10px] font-bold text-rose-600 uppercase">Total Keluar (-)</span>
                            <p class="text-lg font-black text-rose-600" id="card_sum_out">0</p>
                        </div>
                        <div class="bg-white p-4 rounded-2xl border border-slate-200">
                            <span class="text-[10px] font-bold text-indigo-600 uppercase">Saldo Akhir</span>
                            <p class="text-lg font-black text-indigo-600" id="card_sum_end">0</p>
                        </div>
                    </div>

                    <!-- Pernyataan Rekonsiliasi Kartu Stok -->
                    <div id="card_recon_alert" class="hidden mt-2">
                        <div id="card_recon_inner" class="p-3 rounded-3xl border border-slate-100 flex items-center gap-2">
                            <span id="card_recon_icon" class="text-base"></span>
                            <span id="card_recon_text"></span>
                        </div>
                    </div>

                    <!-- Tabel Ledger Mutasi -->
                    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-xs">
                        <table class="w-full text-left text-xs border-collapse" data-paginate
                               data-readonly-table="Ledger Mutasi Kartu Stok adalah turunan read-only dari pergerakan stok (query /api/warehouse/stock-card). Kolom Saldo adalah jumlah berjalan yang dihitung ulang dari akumulasi Masuk dan Keluar, bukan nilai yang dapat di-PUT per baris. Baris hanya hasil query dan ditampilkan untuk audit trail; tidak ada endpoint persist per ledger row. Meng-edit satu baris tidak masuk akal karena Saldo akan selalu dihitung ulang dari mutasi, bukan dari nilai sel yang diedit.">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                                    <th class="p-3">Tanggal / Waktu</th>
                                    <th class="p-3">No. Dokumen / Bon</th>
                                    <th class="p-3">Tipe Mutasi</th>
                                    <th class="p-3">Gudang</th>
                                    <th class="p-3">Pengguna</th>
                                    <th class="p-3 text-right">Masuk (+)</th>
                                    <th class="p-3 text-right">Keluar (-)</th>
                                    <th class="p-3 text-right">Saldo</th>
                                    <th class="p-3">Keterangan</th>
                                    <th class="p-3 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="card_ledger_tbody" class="divide-y divide-slate-100 font-medium text-slate-700">
                                <tr><td colspan="10" class="p-6 text-center text-slate-400">Silakan pilih produk untuk melihat Kartu Stok.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </main>

    @include('partials.footer-scripts')

    <!-- K92i: pratinjau bon penjualan read-only (gudang tidak punya akses POS) -->
    <div id="sale-preview-modal" class="fixed inset-0 z-[9990] hidden bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4" onclick="if(event.target===this)closeSalePreview()">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between px-5 py-3 border-b border-slate-100">
                <h3 id="sale-preview-title" class="text-sm font-extrabold text-slate-800">Bon Penjualan</h3>
                <button type="button" onclick="closeSalePreview()" class="px-3 py-1.5 rounded-lg text-xs font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer">Tutup</button>
            </div>
            <div id="sale-preview-body" class="p-5 overflow-y-auto text-xs text-slate-700"></div>
        </div>
    </div>
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script src="{{ asset('js/product-picker.js') }}?v={{ filemtime(public_path('js/product-picker.js')) }}"></script>
    <script src="{{ asset('js/server-pager.js') }}?v={{ filemtime(public_path('js/server-pager.js')) }}"></script>
    <script>
        let reportData = [];
        // K99b: daftar stok dimuat per halaman dari server; cari/stok menipis juga di server.
        let reportPage = 1, reportOffset = 0, reportTimer = null, reportSeq = 0, reportFirstLoad = true;
        const REPORT_PER_PAGE = 50;
        const reportPager = ServerPager.mount(document.getElementById('report-pager'), n => { reportPage = n; loadReport(); });
        let srCategories = [];
        let srBrands = [];
        let srRacks = [];
        // Hak ubah dokumen sumber (K92e membuat izinnya; tombol Ubah disembunyikan bila tidak punya)
        const CAN_EDIT_SALE = @json(auth()->user()?->hasPermission('ubah_bon_penjualan') ?? false);
        const CAN_EDIT_RECEIVING = @json(auth()->user()?->hasPermission('ubah_bon_masuk') ?? false);
        const SEES_COST = @json($seesCost);
        const CAN_STOCK_CARD = @json(auth()->user()?->canViewStockCard() ?? false); // K100c: saklar Lihat Kartu Stok
        const CAN_POS = @json(auth()->user()?->hasPermission('module_pos') ?? false); // Ubah bon penjualan = deep link ke POS, perlu akses POS
        const CAN_GUDANG = @json(auth()->user()?->hasPermission('module_gudang') ?? false);
        const CAN_ITEM_MASUK = @json(auth()->user()?->hasPermission('item_masuk') ?? false);
        const CAN_ITEM_KELUAR = @json(auth()->user()?->hasPermission('item_keluar') ?? false);
        const CAN_EDIT_ITEM_KELUAR = @json(auth()->user()?->hasPermission('ubah_item_keluar') ?? false);
        const CAN_TRANSFER = @json(auth()->user()?->hasPermission('transfer_stok') ?? false);
        let srActiveWarehouseId = null; // currently switched-in gudang (null = "Semua Gudang")
        let cardLedgerRows = [];
        let cardUnitLabel = 'pcs';

        function canEditStockDoc(docType) {
            if (CAN_GUDANG) return true;
            if (docType === 'in') return CAN_ITEM_MASUK;
            if (docType === 'out') return CAN_ITEM_KELUAR && CAN_EDIT_ITEM_KELUAR;
            if (docType === 'transfer') return CAN_TRANSFER;
            return false;
        }

        function stockDocEditUrl(id, docType) {
            const t = docType || 'out';
            if (CAN_GUDANG) return `/dashboard-warehouse?tab=pindah&sd_type=${encodeURIComponent(t)}&edit_doc=${id}`;
            if (t === 'transfer') return `/warehouse/transfer?edit_doc=${id}`;
            return `/item-stok?tab=${encodeURIComponent(t)}&edit_doc=${id}`;
        }

        // Tombol Detail / Ubah / Hapus per baris kartu stok.
        function cardDocButtons(row, idx) {
            const id = parseInt(row.source_id, 10);
            const btn = 'inline-block px-2 py-1 rounded-lg border text-[10px] font-bold whitespace-nowrap cursor-pointer';
            const delBtn = 'border-rose-200 text-rose-600 hover:bg-rose-50';
            const editBtn = 'border-emerald-200 text-emerald-700 hover:bg-emerald-50';
            const detailBtn = 'border-slate-200 text-slate-600 hover:bg-slate-100';

            if (row.source_type === 'sale' && id) {
                const activeSale = row.doc_status !== 'voided';
                const parts = [`<button type="button" onclick="openSalePreview(${id})" class="${btn} ${detailBtn}">Detail</button>`];
                if (activeSale && CAN_EDIT_SALE && CAN_POS) {
                    parts.push(`<a href="/pos-transaction?edit_sale=${id}" target="_blank" rel="noopener" class="${btn} ${editBtn}">Ubah</a>`);
                }
                if (activeSale && CAN_POS) {
                    parts.push(`<button type="button" data-doc="${escHtml(row.document_no || '')}" onclick="deleteCardSale(${id}, this.dataset.doc)" class="${btn} ${delBtn}">Hapus</button>`);
                }
                return `<div class="inline-flex items-center gap-1">${parts.join('')}</div>`;
            }
            if (row.source_type === 'receiving' && id) {
                const parts = [`<a href="/warehouse/receiving?detail=${id}" target="_blank" rel="noopener" class="${btn} ${detailBtn}">Detail</a>`];
                if (CAN_EDIT_RECEIVING) {
                    parts.push(`<a href="/warehouse/receiving/create?edit=${id}" target="_blank" rel="noopener" class="${btn} ${editBtn}">Ubah</a>`);
                    parts.push(`<button type="button" data-doc="${escHtml(row.document_no || '')}" onclick="deleteCardReceiving(${id}, this.dataset.doc)" class="${btn} ${delBtn}">Hapus</button>`);
                }
                return `<div class="inline-flex items-center gap-1">${parts.join('')}</div>`;
            }
            if (row.source_type === 'stock_document' && id) {
                const activeDoc = row.doc_status !== 'cancelled';
                const parts = [`<button type="button" onclick="openStockDocDetail(${id})" class="${btn} ${detailBtn}">Detail</button>`];
                if (activeDoc && canEditStockDoc(row.doc_type)) {
                    parts.push(`<a href="${stockDocEditUrl(id, row.doc_type)}" target="_blank" rel="noopener" class="${btn} ${editBtn}">Ubah</a>`);
                    parts.push(`<button type="button" data-doc="${escHtml(row.document_no || '')}" onclick="deleteCardStockDoc(${id}, this.dataset.doc)" class="${btn} ${delBtn}">Hapus</button>`);
                }
                return `<div class="inline-flex items-center gap-1">${parts.join('')}</div>`;
            }
            return `<div class="inline-flex items-center gap-1"><button type="button" onclick="openLedgerRowDetail(${idx})" class="${btn} ${detailBtn}">Detail</button></div>`;
        }

        function openLedgerRowDetail(idx) {
            const row = cardLedgerRows[idx];
            if (!row) return;
            const inTxt = row.is_info ? `(${row.info_qty} ${cardUnitLabel})` : (row.qty_in > 0 ? `+${row.qty_in} ${cardUnitLabel}` : '-');
            const outTxt = row.qty_out > 0 ? `-${row.qty_out} ${cardUnitLabel}` : '-';
            Swal.fire({
                title: 'Detail Mutasi Stok',
                width: '34rem',
                showCloseButton: true,
                confirmButtonText: 'Tutup',
                confirmButtonColor: '#059669',
                html: `<div class="grid grid-cols-2 gap-3 text-left text-xs">
                    <div><span class="text-slate-400 block text-[10px] font-bold uppercase">Tanggal / Waktu</span><div class="font-bold text-slate-800">${escHtml(fmtTanggalJam(row.date))}</div></div>
                    <div><span class="text-slate-400 block text-[10px] font-bold uppercase">No. Dokumen / Bon</span><div class="font-mono font-bold text-slate-800">${escHtml(row.document_no || '-')}</div></div>
                    <div><span class="text-slate-400 block text-[10px] font-bold uppercase">Tipe Mutasi</span><div class="font-bold text-slate-800">${escHtml(row.type || '-')}</div></div>
                    <div><span class="text-slate-400 block text-[10px] font-bold uppercase">Gudang</span><div class="font-bold text-slate-800">${escHtml(row.entity_name || '-')}</div></div>
                    <div><span class="text-slate-400 block text-[10px] font-bold uppercase">Akun Pengguna</span><div class="font-bold text-slate-800">${escHtml(row.user_name || '-')}</div></div>
                    <div><span class="text-slate-400 block text-[10px] font-bold uppercase">Saldo Akhir</span><div class="font-black text-slate-900">${escHtml(String(row.balance))} ${escHtml(cardUnitLabel)}</div></div>
                    <div><span class="text-slate-400 block text-[10px] font-bold uppercase">Masuk (+)</span><div class="font-bold text-emerald-700">${escHtml(inTxt)}</div></div>
                    <div><span class="text-slate-400 block text-[10px] font-bold uppercase">Keluar (-)</span><div class="font-bold text-rose-600">${escHtml(outTxt)}</div></div>
                    <div class="col-span-2"><span class="text-slate-400 block text-[10px] font-bold uppercase">Keterangan</span><div class="text-slate-700 break-words">${escHtml(row.description || '-')}</div></div>
                </div>`,
            });
        }

        async function openStockDocDetail(id) {
            try {
                const res = await fetch(`/api/warehouse/stock-documents/${id}`, { headers: { 'Accept': 'application/json' } });
                const d = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(d.message || 'HTTP ' + res.status);
                const rp = v => 'Rp ' + Math.round(Number(v) || 0).toLocaleString('id-ID');
                const fmt = n => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(Number(n) || 0);
                const head = `<div class="grid grid-cols-2 gap-x-6 gap-y-1 text-left text-xs mb-3">
                    <div><b>Nomor:</b> ${escHtml(d.number || '-')}${d.status === 'cancelled' ? ' (BATAL)' : ''}</div>
                    <div><b>Tanggal:</b> ${escHtml(fmtTanggal(d.doc_date))}</div>
                    <div><b>Gudang:</b> ${escHtml(d.warehouse || '-')}${d.to_warehouse ? ' &rarr; ' + escHtml(d.to_warehouse) : ''}</div>
                    <div><b>Catatan:</b> ${escHtml(d.note || '-')}</div>
                    <div><b>Dibuat oleh:</b> ${escHtml(d.created_by || '-')} (${escHtml(fmtTanggalJam(d.created_at))})</div>
                    <div><b>Diubah oleh:</b> ${escHtml(d.updated_by || '-')} (${escHtml(fmtTanggalJam(d.updated_at))})</div>
                </div>${d.blocked_reason ? `<div class="mb-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold px-3 py-2 text-left">${escHtml(d.blocked_reason)}</div>` : ''}`;
                const items = `<div class="text-left text-[10px] font-bold uppercase text-slate-400 mb-1">Barang (${(d.items || []).length})</div>
                    <div class="max-h-56 overflow-auto border border-slate-100 rounded-lg mb-3"><table class="w-full text-left text-xs"><thead class="bg-slate-50 sticky top-0"><tr>
                    <th class="px-2 py-1.5">No</th><th class="px-2 py-1.5">Barang</th><th class="px-2 py-1.5">Barcode</th><th class="px-2 py-1.5 text-right">Jumlah</th>${d.type === 'in' ? '<th class="px-2 py-1.5 text-right">Harga Beli</th>' : ''}</tr></thead><tbody>
                    ${(d.items || []).map((i, n) => `<tr class="border-t border-slate-50"><td class="px-2 py-1">${n + 1}</td><td class="px-2 py-1">${escHtml(i.name)} <span class="text-slate-400 font-mono">${escHtml(i.sku)}</span></td>
                    <td class="px-2 py-1 font-mono barcode-text barcode-dense">${escHtml(i.barcode || '-')}</td><td class="px-2 py-1 text-right">${fmt(i.qty)} ${escHtml(i.unit || '')}</td>${d.type === 'in' ? `<td class="px-2 py-1 text-right">${i.unit_price == null ? 'otomatis' : rp(i.unit_price)}</td>` : ''}</tr>`).join('')}</tbody></table></div>`;
                Swal.fire({ title: d.type_label || 'Dokumen Stok', html: head + items, width: '52rem', showCloseButton: true, confirmButtonText: 'Tutup', confirmButtonColor: '#059669' });
            } catch (e) {
                Swal.fire({ icon: 'error', title: 'Gagal', text: e.message || 'Dokumen tidak bisa dimuat.' });
            }
        }

        async function deleteCardReceiving(id, docNo) {
            const ok = await Swal.fire({
                title: `Hapus Bon Masuk ${escHtml(docNo)}?`,
                text: 'Stok batch dan jurnal penerimaan ini akan dihapus/dibalik. Hanya bisa dilakukan jika stok belum keluar dan belum ada pembayaran/retur.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#e11d48',
            });
            if (!ok.isConfirmed) return;
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const res = await fetch(`/api/warehouse/receiving/${id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                });
                const d = await res.json().catch(() => ({}));
                if (!res.ok || !d.success) throw new Error(d.message || 'Gagal menghapus bon masuk.');
                showToast(d.message || 'Bon masuk berhasil dihapus.', 'success');
                loadStockCard();
            } catch (e) {
                Swal.fire({ icon: 'error', title: 'Gagal menghapus', text: e.message || 'Terjadi kesalahan.' });
            }
        }

        async function deleteCardStockDoc(id, docNo) {
            const ok = await Swal.fire({
                title: `Hapus / Batalkan Dokumen ${escHtml(docNo)}?`,
                text: 'Stok, batch, dan jurnal dokumen ini akan dibalik.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Batalkan',
                cancelButtonText: 'Kembali',
                confirmButtonColor: '#e11d48',
            });
            if (!ok.isConfirmed) return;
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const res = await fetch(`/api/warehouse/stock-documents/${id}/cancel`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                });
                const d = await res.json().catch(() => ({}));
                if (!res.ok || !d.success) throw new Error(d.message || 'Gagal membatalkan dokumen.');
                showToast(d.message || 'Dokumen stok dibatalkan.', 'success');
                loadStockCard();
            } catch (e) {
                Swal.fire({ icon: 'error', title: 'Gagal membatalkan', text: e.message || 'Terjadi kesalahan.' });
            }
        }

        async function deleteCardSale(id, docNo) {
            const res = await Swal.fire({
                title: `Hapus / Void Bon ${escHtml(docNo)}?`,
                html: `<div class="text-left space-y-3 text-xs">
                    <p class="text-slate-600">Stok bon akan dikembalikan dan transaksi ditandai batal (void). Diperlukan PIN otorisasi Super Admin.</p>
                    <div><label for="sc-void-reason" class="block font-bold text-slate-700 mb-1">Alasan Pembatalan</label>
                    <input id="sc-void-reason" type="text" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs" placeholder="Misal: Salah input item / batal beli"></div>
                    <div><label for="sc-void-pin" class="block font-bold text-slate-700 mb-1">PIN Super Admin (4-8 digit)</label>
                    <input id="sc-void-pin" type="password" inputmode="numeric" maxlength="8" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs" placeholder="Masukkan PIN otorisasi"></div>
                </div>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Void Bon',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#e11d48',
                preConfirm: () => {
                    const reason = document.getElementById('sc-void-reason').value.trim();
                    const pin = document.getElementById('sc-void-pin').value.trim();
                    if (!reason) { Swal.showValidationMessage('Alasan pembatalan wajib diisi.'); return false; }
                    if (!/^\d{4,8}$/.test(pin)) { Swal.showValidationMessage('PIN otorisasi harus 4-8 digit angka.'); return false; }
                    return { reason, pin };
                },
            });
            if (!res.isConfirmed || !res.value) return;
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const r = await fetch(`/api/sales/${id}/void`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify(res.value),
                });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.message || 'Gagal membatalkan bon.');
                showToast(d.message || 'Bon penjualan berhasil dibatalkan.', 'success');
                loadStockCard();
            } catch (e) {
                Swal.fire({ icon: 'error', title: 'Gagal membatalkan bon', text: e.message || 'Terjadi kesalahan.' });
            }
        }

        // K92i: pratinjau bon penjualan (7 kolom; di HP Gambar/Barcode disembunyikan, barcode jadi teks kecil di bawah nama)
        async function openSalePreview(id) {
            const rp = v => 'Rp' + Math.round(Number(v) || 0).toLocaleString('id-ID');
            const th = (t, cls = '') => `<th class="px-2 py-1.5 text-left font-bold border-b border-slate-200 whitespace-nowrap ${cls}">${t}</th>`;
            try {
                const res = await fetch(`/api/sales/${id}/preview`, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const s = await res.json();
                const ph = "{{ asset('images/placeholder-item.svg') }}";
                const rows = s.items.map((it, i) => `<tr class="border-b border-dashed border-slate-100 align-middle">
                    <td class="px-2 py-1.5 hidden sm:table-cell"><img src="${escHtml(it.image_url || ph)}" alt="" onerror="this.onerror=null;this.src='${ph}'" class="w-9 h-9 object-contain border border-slate-200 rounded-md bg-slate-50"></td>
                    <td class="px-2 py-1.5">${i + 1}</td>
                    <td class="px-2 py-1.5 hidden sm:table-cell font-mono barcode-text barcode-dense break-all">${escHtml(it.barcode || '-')}</td>
                    <td class="px-2 py-1.5"><span class="font-bold break-words">${escHtml(it.product_name)}</span>${it.barcode ? `<span class="sm:hidden block font-mono barcode-text barcode-dense break-all">${escHtml(it.barcode)}</span>` : ''}</td>
                    <td class="px-2 py-1.5 text-right">${Number(it.quantity).toLocaleString('id-ID', { maximumFractionDigits: 4 })}</td>
                    <td class="px-2 py-1.5 text-right">${rp(it.unit_price)}</td>
                    <td class="px-2 py-1.5 text-right"><b>${rp(it.subtotal)}</b>${it.discount_amount > 0 ? `<div class="text-[10px] text-rose-600">Disc: -${rp(it.discount_amount)}</div>` : ''}</td>
                </tr>`).join('');
                const statusLabel = s.status === 'voided' ? 'Batal' : ({ lunas: 'Lunas', dp: 'DP / Kurang Bayar', hutang: 'Hutang', pending: 'Pending' }[s.bon_status] || s.bon_status || s.status || '-');
                document.getElementById('sale-preview-title').textContent = 'Bon Penjualan - ' + (s.invoice_number || s.id);
                document.getElementById('sale-preview-body').innerHTML = `
                    <div class="grid grid-cols-2 gap-x-4 gap-y-1 mb-3">
                        <div><span class="text-slate-400">No Bon</span><div class="font-bold">${escHtml(s.invoice_number || String(s.id))}</div></div>
                        <div><span class="text-slate-400">Tanggal</span><div class="font-bold">${escHtml(fmtTanggalJam(s.created_at))}</div></div>
                        <div><span class="text-slate-400">Pelanggan</span><div class="font-bold">${escHtml(s.customer_name || 'Umum')}</div></div>
                        <div><span class="text-slate-400">Status</span><div class="font-bold">${escHtml(statusLabel)}</div></div>
                    </div>
                    <div class="overflow-x-auto"><table class="w-full text-[11px]" data-readonly-table="Pratinjau bon read-only; tidak ada aksi per baris.">
                        <thead><tr>${th('Gambar', 'hidden sm:table-cell')}${th('No')}${th('Barcode', 'hidden sm:table-cell')}${th('Nama barang')}${th('QTY', 'text-right')}${th('Harga Satuan', 'text-right')}${th('Total', 'text-right')}</tr></thead>
                        <tbody>${rows}</tbody></table></div>
                    <div class="mt-3 ml-auto max-w-xs space-y-1">
                        <div class="flex justify-between"><span>Subtotal</span><span>${rp(s.subtotal)}</span></div>
                        ${s.discount_amount > 0 ? `<div class="flex justify-between text-rose-600"><span>Diskon</span><span>-${rp(s.discount_amount)}</span></div>` : ''}
                        ${s.tax_amount > 0 ? `<div class="flex justify-between"><span>Pajak (${Number(s.tax_rate) || 11}%)</span><span>${rp(s.tax_amount)}</span></div>` : ''}
                        ${s.ppn_included ? '<div>Harga sudah termasuk PPN</div>' : ''}
                        <div class="flex justify-between font-extrabold text-sm pt-1 border-t border-slate-200"><span>TOTAL</span><span>${rp(s.grand_total)}</span></div>
                    </div>
                    ${(s.return_notes || []).length ? `<div class="mt-3 pt-2 border-t border-amber-200/70 space-y-1">${s.return_notes.map(n => `<div class="text-[11px] font-semibold text-amber-700 break-words">${escHtml(n.text)}</div>`).join('')}</div>` : ''}`;
                document.getElementById('sale-preview-modal').classList.remove('hidden');
            } catch (e) {
                console.error('openSalePreview:', e);
                if (typeof Swal !== 'undefined') Swal.fire({ icon: 'error', title: 'Gagal', text: 'Bon tidak bisa dimuat.' });
            }
        }
        function closeSalePreview() { document.getElementById('sale-preview-modal').classList.add('hidden'); }

        // K157: parameter filter/urutan yang sama untuk daftar dan Export Excel.
        let reportDir = 'asc';
        function reportParams() {
            const params = new URLSearchParams();
            const qv = document.getElementById('search-input').value.trim();
            if (qv) params.set('q', qv);
            if (document.getElementById('low-stock-filter').checked) params.set('low', '1');
            [['rack_id', 'sr-f-rack'], ['category_id', 'sr-f-category'], ['brand_id', 'sr-f-brand'], ['sort', 'sr-sort']].forEach(([k, id]) => {
                const v = document.getElementById(id).value;
                if (v) params.set(k, v);
            });
            params.set('dir', reportDir);
            return params;
        }
        function toggleReportDir() {
            reportDir = reportDir === 'desc' ? 'asc' : 'desc';
            document.getElementById('sr-dir').textContent = reportDir === 'desc' ? 'Turun' : 'Naik';
            filterTable();
        }
        function fillReportFilter(id, rows, label) {
            document.getElementById(id).innerHTML = '<option value="">' + label + '</option>'
                + rows.map(r => '<option value="' + r.id + '">' + String(r.t).replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</option>').join('');
        }

        // ── Load data ──
        async function loadReport() {
            const my = ++reportSeq;
            try {
                const params = reportParams();
                params.set('page', reportPage);
                params.set('per_page', REPORT_PER_PAGE);
                // Daftar pilihan (jenis/merek/rak/gudang aktif) cukup dimuat sekali.
                const [res, catRes, brandRes, rackRes, whRes] = await Promise.all([
                    fetch('/api/warehouse/stock-report?' + params),
                    reportFirstLoad ? fetch('/api/categories') : null,
                    reportFirstLoad ? fetch('/api/brands') : null,
                    reportFirstLoad ? fetch('/api/warehouse/rack-locations') : null,
                    reportFirstLoad ? fetch('/api/warehouse/active-entity') : null,
                ]);
                const json = await res.json();
                if (my !== reportSeq) return;
                if (reportFirstLoad) {
                    srCategories = await catRes.json();
                    srBrands = await brandRes.json();
                    srRacks = await rackRes.json();
                    srActiveWarehouseId = (await whRes.json()).warehouse_id ?? null;
                    registerStockReportOptions();
                }
                const meta = json.meta;
                if (meta.last_page && reportPage > meta.last_page) { reportPage = meta.last_page; return loadReport(); }
                reportData = json.products;
                reportOffset = (meta.from || 1) - 1;

                // Summary cards
                document.getElementById('sum-total-products').textContent = json.summary.total_products;
                document.getElementById('sum-total-stock').textContent = json.summary.total_stock.toLocaleString('id-ID');
                // K150: kartu nilai stok hanya ada untuk admin (server tidak mengirim angkanya ke peran lain).
                const sumCost = document.getElementById('sum-total-value-cost'), sumSell = document.getElementById('sum-total-value-sell');
                if (sumCost && json.summary.total_value_cost != null) sumCost.textContent = 'Rp ' + Math.round(json.summary.total_value_cost).toLocaleString('id-ID');
                if (sumSell && json.summary.total_value_sell != null) sumSell.textContent = 'Rp ' + Math.round(json.summary.total_value_sell).toLocaleString('id-ID');
                document.getElementById('sum-low-stock').textContent = json.summary.low_stock;

                renderTable(reportData);
                reportPager.update(meta, 'produk');
                document.getElementById('filter-count').textContent = meta.total ? meta.total + ' produk' : '';

                if (reportFirstLoad) {
                    reportFirstLoad = false;
                    // K96a: tautan dari dashboard gudang: ?tab=kartu&product_id=ID membuka Kartu Stok produk itu.
                    const qs = new URLSearchParams(location.search);
                    if (CAN_STOCK_CARD && qs.get('tab') === 'kartu') {
                        switchView('card');
                        const pid = qs.get('product_id');
                        if (pid) {
                            const r = await fetch('/api/warehouse/products?ids[]=' + encodeURIComponent(pid), { headers: { 'Accept': 'application/json' } });
                            const found = r.ok ? ((await r.json())[0] || null) : null;
                            if (found) ensureCardPicker().set(found); // memuat kartu stok produk itu
                        }
                    }
                }
            } catch (e) {
                document.getElementById('report-tbody').innerHTML =
                    '<tr data-tp-ignore><td colspan="14" class="px-5 py-10 text-center text-red-400 font-semibold">Gagal memuat data</td></tr>';
            }
        }

        // ── Render table ──
        function renderTable(data) {
            const tbody = document.getElementById('report-tbody');
            if (!data.length) {
                tbody.innerHTML = '<tr data-tp-ignore><td colspan="14" class="px-5 py-10 text-center text-slate-400">Tidak ada data</td></tr>';
                document.getElementById('filter-count').textContent = '';
                return;
            }

            tbody.innerHTML = data.map((p, i) => {
                const stok = p.stock ?? 0;
                const minStok = p.min_stock ?? 0;
                const nilai = p.cost_value ?? 0;
                const isLow = minStok > 0 && stok <= minStok;

                const rowClass = isLow ? 'bg-amber-50/30' : '';

                return `<tr class="${rowClass} hover:bg-slate-50/50 transition-colors" data-product-id="${p.id}" data-id="${p.id}">
                    <td class="px-5 py-3 text-slate-400">${reportOffset + i + 1}</td>
                    <td class="px-5 py-3 font-mono text-[11px] text-slate-500" data-field="sku" data-value="${p.sku || ''}">${p.sku || '-'}</td>
                    <td class="px-5 py-3 font-mono barcode-text barcode-dense" data-readonly>${escHtml(p.barcode || '-')}</td>
                    <td class="px-5 py-3 font-semibold text-slate-700" data-field="name" data-value="${escHtml(p.name)}">${escHtml(p.name)}</td>
                    <td class="px-5 py-3 text-slate-500" data-field="category_id" data-value="${p.category_id ?? ''}">${escHtml(p.category)}</td>
                    <td class="px-5 py-3 text-slate-500" data-field="brand_id" data-value="${p.brand_id ?? ''}">${escHtml(p.brand)}</td>
                    <td class="px-5 py-3 text-right font-extrabold ${stok === 0 ? 'text-red-600' : 'text-slate-800'}" data-manual-field="stock">${Math.round(stok)}</td>
                    <td class="px-5 py-3 text-right text-slate-500" data-field="min_stock_threshold" data-value="${minStok}">${minStok}</td>
                    ${SEES_COST ? `<td class="px-5 py-3 text-right text-slate-600" data-readonly>${(window.HppAccess && window.HppAccess.isProtected()) ? window.HppAccess.renderCell(p.hpp, { locked: Boolean(p.hpp_locked) }) : (p.hpp != null ? fmtRp(p.hpp) : '-')}</td>` : ''}
                    <td class="px-5 py-3 text-right text-slate-600" data-readonly>${p.het_price != null ? fmtRp(p.het_price) : '-'}</td>
                    <td class="px-5 py-3 text-right text-slate-600" data-field="price_tier_1" data-value="${p.price}">${fmtRp(p.price)}</td>
                    ${SEES_COST ? `<td class="px-5 py-3 text-right font-semibold text-slate-700" data-nilai-stok>${fmtRp(nilai)}</td>` : ''}
                    <td class="px-5 py-3 text-slate-500" ${srActiveWarehouseId ? `data-field="active_rack_location_id" data-value="${p.rack_location_id ?? ''}"` : 'data-readonly'}>${escHtml(p.rack)}</td>
                    <td class="px-5 py-3 text-center" data-status-badge>${statusBadge(stok, minStok)}</td>
                    <td class="px-5 py-3 text-center">
                        ${CAN_STOCK_CARD ? `<button type="button" onclick="viewProductStockCard(${p.id})" class="px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-lg text-[11px] font-bold transition-all cursor-pointer">
                            Kartu Stok
                        </button>` : ''}
                    </td>
                </tr>`;
            }).join('');

            const byId = new Map(data.map(x => [x.id, x]));
            tbody.querySelectorAll('tr[data-product-id]').forEach(tr => {
                const p = byId.get(Number(tr.dataset.productId));
                if (p) wireStockReportStockEditor(tr, p);
            });
        }

        // ===== Click-to-edit: SKU/Nama/Kategori/Merek/Min. Stok/Lokasi Rak/Harga are
        // real Product fields with an existing update endpoint (PUT /api/products/{id},
        // same one master-data/catalog use), wired via the global data-editable
        // mechanism. Harga here is always price_tier_1 (this page has no tier selector,
        // unlike admin/catalog), so there is no ambiguity about which column a save
        // targets. data-field values are the real API field names (category_id/brand_id/
        // rack_location_id/min_stock_threshold/price_tier_1), not the display column
        // names, since the mechanism sends whatever data-field says as the PUT body key.
        //
        // Stok is the one exception, wired manually via data-manual-field so the table's
        // delegated click handler ignores it. It is NOT a raw column -- it's
        // SUM(stock_batches.quantity_remaining) -- so it is never PUT directly. Editing
        // it posts to POST /api/warehouse/stock-adjust, which turns the edit into a
        // stock-opname adjustment (surplus -> new StockBatch, shortage -> LIFO deduction
        // across existing batches), the same mechanism WarehouseController::
        // storeStockOpname/executeStockOpnameSingle already use, and logs an AuditLog
        // entry server-side. When a gudang is switched in via the header switcher,
        // srActiveWarehouseId is sent along so the edit is scoped to that warehouse
        // (matching the scoped figure shown here) instead of the product's total stock.
        // Nilai Stok (HPP) is a pure derivation of Σ(qty_remaining × unit_cost) from
        // stock_batches, recomputed client-side after a successful save instead of being
        // separately editable. =====

        function statusBadge(stok, minStok) {
            const isLow = minStok > 0 && stok <= minStok;
            if (stok === 0) {
                return '<span class="inline-block px-2 py-0.5 rounded-full text-[9px] font-bold bg-red-50 text-red-600 border border-red-200">Kosong</span>';
            }
            if (isLow) {
                return '<span class="inline-block px-2 py-0.5 rounded-full text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Menipis</span>';
            }
            return '<span class="inline-block px-2 py-0.5 rounded-full text-[9px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Tersedia</span>';
        }

        function registerStockReportOptions() {
            TableRowTools.setOptions('srCategoryOptions', srCategories.map(c => ({ value: c.id, label: c.name })));
            TableRowTools.setOptions('srBrandOptions', srBrands.map(b => ({ value: b.id, label: b.name })));
            fillReportFilter('sr-f-rack', srRacks.filter(r => !srActiveWarehouseId || String(r.warehouse_id) === String(srActiveWarehouseId)).map(r => ({ id: r.id, t: r.code })), 'Semua Rak');
            fillReportFilter('sr-f-category', srCategories.map(c => ({ id: c.id, t: c.name })), 'Semua Jenis');
            fillReportFilter('sr-f-brand', srBrands.map(b => ({ id: b.id, t: b.name })), 'Semua Merek');
            TableRowTools.setOptions('srRackOptions', [{ value: '', label: '(Tanpa Rak)' }].concat(srRacks.filter(r => String(r.warehouse_id) === String(srActiveWarehouseId)).map(r => ({ value: r.id, label: r.code }))));
        }

        document.getElementById('report-tbody').closest('table').addEventListener('trt:saved', (e) => {
            const { td, tr, field, value, recordId } = e.detail;
            const p = reportData.find(x => x.id === Number(recordId));
            if (!p) return;

            if (field === 'sku') {
                p.sku = value;
            } else if (field === 'name') {
                p.name = value;
            } else if (field === 'category_id') {
                p.category_id = Number(value);
                p.category = (srCategories.find(c => String(c.id) === String(value)) || {}).name || '-';
            } else if (field === 'brand_id') {
                p.brand_id = Number(value);
                p.brand = (srBrands.find(b => String(b.id) === String(value)) || {}).name || '-';
            } else if (field === 'active_rack_location_id') {
                p.rack_location_id = value ? Number(value) : null;
                p.rack = value ? ((srRacks.find(r => String(r.id) === String(value)) || {}).code || '-') : '-';
            } else if (field === 'min_stock_threshold') {
                p.min_stock = Number(value);
                refreshDerivedStockCells(tr, p);
            } else if (field === 'price_tier_1') {
                p.price = Number(value);
                td.dataset.value = String(p.price);
                td.textContent = fmtRp(p.price);
                // "Nilai Stok" is stok * price -- keep it in sync without a full reload.
                const valueTd = tr.querySelector('[data-nilai-stok]');
                if (valueTd) valueTd.textContent = fmtRp((p.stock ?? 0) * p.price);
            }
        });

        async function saveStockAdjustment(p, newStock) {
            const res = await fetch('/api/warehouse/stock-adjust', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    product_id: p.id,
                    stock: newStock,
                    warehouse_id: srActiveWarehouseId,
                }),
            });
            const body = await res.json();
            if (!res.ok || !body.success) {
                throw { message: body.message || 'Gagal menyesuaikan stok.' };
            }
            return body;
        }

        function wireStockReportStockEditor(tr, p) {
            TableRowTools.makeCellEditable(tr.querySelector('[data-manual-field="stock"]'), {
                type: 'number',
                step: '0.0001',
                getValue: () => p.stock,
                onSave: (value) => saveStockAdjustment(p, Number(value)),
                onSaved: (value) => {
                    p.stock = Number(value);
                    refreshDerivedStockCells(tr, p);
                },
                formatDisplay: (value) => Math.round(Number(value)),
            });
        }

        // Recompute the cells that derive from Stok x Harga after either one changes,
        // without a full table reload.
        function refreshDerivedStockCells(tr, p) {
            const stok = p.stock ?? 0;
            const minStok = p.min_stock ?? 0;

            const stockTd = tr.querySelector('[data-manual-field="stock"]');
            if (stockTd) stockTd.classList.toggle('text-red-600', stok === 0);
            if (stockTd) stockTd.classList.toggle('text-slate-800', stok !== 0);

            const valueTd = tr.querySelector('[data-nilai-stok]');
            if (valueTd) valueTd.textContent = fmtRp(stok * p.price);

            const statusTd = tr.querySelector('[data-status-badge]');
            if (statusTd) statusTd.innerHTML = statusBadge(stok, minStok);

            tr.classList.toggle('bg-amber-50/30', minStok > 0 && stok <= minStok);
        }

        // ── Filter (server) ──
        function onReportSearch() {
            clearTimeout(reportTimer);
            reportTimer = setTimeout(filterTable, 300);
        }
        function filterTable() {
            reportPage = 1;
            loadReport();
        }
        window.addEventListener('hpp:changed', () => loadReport());

        // ── Export Excel (.xlsx, stream dari server, semua produk sesuai filter) ──
        window.exportExcel = function() {
            window.location.href = '/api/warehouse/stock-report-xlsx?' + reportParams();
        };

        // ── Helpers ──
        function escHtml(t) { return String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
        function fmtRp(v) {
            const n = Math.round(v ?? 0);
            return n ? n.toLocaleString('id-ID') : '0';
        }

        // ── Kartu Stok Logic (Revisi #36, #41) ──
        function switchView(view) {
            const listSec = document.getElementById('section_stock_list');
            const cardSec = document.getElementById('section_stock_card');
            const btnList = document.getElementById('tab_btn_list');
            const btnCard = document.getElementById('tab_btn_card');
            if (!CAN_STOCK_CARD) view = 'list'; // K100c: tanpa izin, tab Kartu Stok tidak ada

            document.getElementById('report-pager').style.display = view === 'card' ? 'none' : '';
            document.getElementById('section_stock_filters').classList.toggle('hidden', view === 'card');
            if (view === 'card') {
                listSec.classList.add('hidden');
                cardSec.classList.remove('hidden');
                btnCard.className = 'px-3 py-1 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center text-xs font-bold rounded-lg bg-white shadow-xs text-slate-800 transition-all';
                btnList.className = 'px-3 py-1 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center text-xs font-bold rounded-lg text-slate-500 hover:text-slate-800 transition-all';
                ensureCardPicker();
                populateWarehouseSelect();
            } else {
                cardSec.classList.add('hidden');
                listSec.classList.remove('hidden');
                btnList.className = 'px-3 py-1 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center text-xs font-bold rounded-lg bg-white shadow-xs text-slate-800 transition-all';
                if (btnCard) btnCard.className = 'px-3 py-1 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center text-xs font-bold rounded-lg text-slate-500 hover:text-slate-800 transition-all';
            }
        }

        // K99b: pemilih produk Kartu Stok = pencarian server (ProductPicker), bukan dropdown 15 rb produk.
        let cardPicker = null;
        function ensureCardPicker() {
            if (!cardPicker) {
                cardPicker = ProductPicker.mount(document.getElementById('card_product_picker'), {
                    onChange: p => { document.getElementById('card_product_id').value = p ? p.id : ''; loadStockCard(); },
                });
            }
            return cardPicker;
        }

        async function populateWarehouseSelect() {
            const select = document.getElementById('card_warehouse_id');
            if (select.options.length > 1) return;

            try {
                const res = await fetch('/api/warehouses');
                const warehouses = await res.json();
                warehouses.forEach(w => {
                    const opt = document.createElement('option');
                    opt.value = w.id;
                    opt.textContent = w.name + ' (' + w.code + ')';
                    select.appendChild(opt);
                });
            } catch (err) {
                console.error(err);
                showToast('Gagal memuat daftar gudang: ' + (err.message || 'Network error'), 'error');
            }
        }

        function viewProductStockCard(productId) {
            switchView('card');
            const row = reportData.find(x => x.id === Number(productId));
            ensureCardPicker().set({ id: Number(productId), name: row ? row.name : 'Produk #' + productId, sku: row ? row.sku : '' });
        }

        async function loadStockCard() {
            const productId = document.getElementById('card_product_id').value;
            const warehouseId = document.getElementById('card_warehouse_id').value;
            const dateFrom  = document.getElementById('card_date_from').value;
            const dateTo    = document.getElementById('card_date_to').value;

            const tbody = document.getElementById('card_ledger_tbody');
            if (!productId) {
                cardLedgerRows = [];
                tbody.innerHTML = '<tr data-tp-ignore><td colspan="10" class="p-6 text-center text-slate-400">Silakan pilih produk untuk melihat Kartu Stok.</td></tr>';
                return;
            }

            tbody.innerHTML = '<tr data-tp-ignore><td colspan="10" class="p-6 text-center text-slate-400">Memuat Kartu Stok...</td></tr>';

            try {
                let url = `/api/warehouse/stock-card?product_id=${productId}`;
                if (warehouseId) url += `&warehouse_id=${warehouseId}`;
                if (dateFrom) url += `&date_from=${dateFrom}`;
                if (dateTo)   url += `&date_to=${dateTo}`;

                const res = await fetch(url);

                if (!res.ok) {
                    let errMsg = 'Gagal memuat kartu stok (HTTP ' + res.status + ')';
                    try {
                        const errJson = await res.json();
                        errMsg = errJson.message || errJson.error || errMsg;
                    } catch (e) { /* response is not JSON */ }
                    throw new Error(errMsg);
                }

                const result = await res.json();

                if (!result.success) throw new Error(result.message || 'Gagal memuat');

                const data = result.data;
                document.getElementById('card_sum_beg').textContent = data.beginning_stock + ' ' + data.product.unit;
                document.getElementById('card_sum_in').textContent  = '+' + data.total_in + ' ' + data.product.unit;
                document.getElementById('card_sum_out').textContent = '-' + data.total_out + ' ' + data.product.unit;
                document.getElementById('card_sum_end').textContent = data.ending_stock + ' ' + data.product.unit;

                // --- Reconciliation marker ---
                const reconAlert = document.getElementById('card_recon_alert');
                const reconInner = document.getElementById('card_recon_inner');
                const reconIcon  = document.getElementById('card_recon_icon');
                const reconText  = document.getElementById('card_recon_text');

                reconAlert.classList.add('hidden');
                reconIcon.textContent = '';
                reconText.textContent = '';

                if (data.reconcilable !== false) {
                    const variance = data.variance ?? 0;
                    const isCloseEnough = Math.abs(variance) < 0.0001;

                    if (isCloseEnough) {
                        reconIcon.textContent = '✓';
                        reconIcon.className = 'text-emerald-600 font-bold text-lg';
                        reconText.textContent = `Kartu stok selaras dengan stok fisik (kartu ${data.ending_stock} = fisik ${data.actual_stock})`;
                        reconText.className = 'text-xs text-emerald-700 font-medium';
                        reconInner.className = 'p-3 rounded-3xl border border-emerald-200 bg-emerald-50/50 flex items-center gap-2';
                    } else {
                        const direction = variance > 0 ? 'lebih besar' : 'lebih kecil';
                        reconIcon.textContent = '⚠';
                        reconIcon.className = 'text-rose-600 font-bold text-lg';
                        reconText.innerHTML = `Selisih <b>${Math.abs(variance).toFixed(2)} ${data.product.unit}</b>: kartu <b>${direction} dari</b> stok fisik.<br class="my-1">Kartu: <b>${data.ending_stock}</b> | Fisik: <b>${data.actual_stock}</b>`;
                        reconText.className = 'text-xs text-rose-700 font-medium';
                        reconInner.className = 'p-3 rounded-3xl border border-rose-300 bg-rose-50/50 flex items-center gap-2';
                    }

                    reconAlert.classList.remove('hidden');
                }

                if (!data.ledger || data.ledger.length === 0) {
                    cardLedgerRows = [];
                    tbody.innerHTML = '<tr data-tp-ignore><td colspan="10" class="p-6 text-center text-slate-400">Tidak ada riwayat mutasi untuk filter ini.</td></tr>';
                    return;
                }

                cardLedgerRows = data.ledger;
                cardUnitLabel = data.product?.unit || 'pcs';

                tbody.innerHTML = data.ledger.map((row, idx) => {
                    // K120: baris info (bon CBD belum datang) tidak mengubah saldo; jumlahnya tampil abu-abu dalam kurung.
                    const inStr  = row.is_info ? `<span class="text-amber-600 italic" title="Belum masuk stok">(${row.info_qty})</span>` : (row.qty_in > 0 ? `<span class="text-emerald-600 font-bold">+${row.qty_in}</span>` : '-');
                    const outStr = row.qty_out > 0 ? `<span class="text-rose-600 font-bold">-${row.qty_out}</span>` : '-';
                    return `
                        <tr class="${row.is_info ? 'bg-amber-50/60 ' : ''}hover:bg-slate-50 transition-colors"${row.is_pending ? ' style="background:#fef9c3" title="Bon belum selesai: stok sudah terpotong"' : ''}>
                            <td class="p-3 whitespace-nowrap text-slate-500">${fmtTanggalJam(row.date)}</td>
                            <td class="p-3 font-mono font-bold text-slate-700 whitespace-nowrap">${row.document_no || '-'}</td>
                            <td class="p-3 font-semibold text-slate-800">${row.type}</td>
                            <td class="p-3 text-slate-500">${row.entity_name}</td>
                            <td class="p-3 text-slate-700 font-semibold whitespace-nowrap">${escHtml(row.user_name || '-')}</td>
                            <td class="p-3 text-right">${inStr}</td>
                            <td class="p-3 text-right">${outStr}</td>
                            <td class="p-3 text-right font-black text-slate-800">${row.balance}</td>
                            <td class="p-3 text-slate-500 text-xs">${escHtml(row.description)}</td>
                            <td class="p-3 whitespace-nowrap text-center">${cardDocButtons(row, idx)}</td>
                        </tr>
                    `;
                }).join('');
            } catch (err) {
                console.error(err);
                showToast('Gagal memuat kartu stok: ' + (err.message || 'Unknown error'), 'error');
                tbody.innerHTML = `<tr data-tp-ignore><td colspan="10" class="p-6 text-center text-red-500 font-bold">Gagal memuat kartu stok: ${err.message}</td></tr>`;
            }
        }

        document.addEventListener('DOMContentLoaded', loadReport);
        // D7: pencarian/filter dikerjakan server pada filterTable(); ketikan yang sudah ada tidak ditimpa.
    </script>

</body>
</html>