@include('partials.head', ['title' => 'Pelaporan & Analitik - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'laporan'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Pelaporan & Analitik</h2>
                    <p class="text-slate-500 text-sm mt-1">Pantau kinerja finansial multi-entitas, kondisi stok (LIFO), komisi pegawai, dan transaksi dibatalkan.</p>
                </div>
            </div>

            <!-- Tab Buttons -->
            <div class="flex border-b border-slate-200 gap-6 text-sm font-bold text-slate-400 flex-wrap gap-y-1 whitespace-nowrap">
                <button onclick="switchTab('laba-rugi')" id="tab-btn-laba-rugi" class="pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none transition-all">1. Laba / Rugi (Konsolidasi)</button>
                <button onclick="switchTab('stok')" id="tab-btn-stok" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">2. Kondisi Stok Aktual</button>
                <button onclick="switchTab('pegawai')" id="tab-btn-pegawai" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">3. Performa & Komisi Pegawai</button>
                <button onclick="switchTab('void')" id="tab-btn-void" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">4. Transaksi Void</button>
                <button onclick="switchTab('akuntansi')" id="tab-btn-akuntansi" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">5. Akuntansi & SPT</button>
            </div>

            <!-- TAB 1: LABA RUGI KONSOLIDASI -->
            <div id="tab-content-laba-rugi" class="space-y-6">
                <!-- Date Filter -->
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl p-5 shadow-sm flex flex-col sm:flex-row gap-4 items-center justify-between">
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <span>Dari:</span>
                            <input type="date" id="lr-from" class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs focus:outline-none focus:border-emerald-600">
                        </label>
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <span>Sampai:</span>
                            <input type="date" id="lr-to" class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs focus:outline-none focus:border-emerald-600">
                        </label>
                        <button type="button" onclick="loadLabaRugi()" class="bg-emerald-600 text-white px-4 py-1.5 max-lg:min-h-8 rounded-xl text-xs font-bold hover:bg-emerald-700 transition-all">Terapkan</button>
                        <span id="lr-period-text" class="text-xs text-slate-400 font-medium"></span>
                    </div>
                </div>
                <!-- Consolidated Summary Card (SATU angka untuk seluruh badan usaha) -->
                <div class="shrink-0 bg-emerald-950 text-white rounded-3xl p-6 shadow-md flex flex-col justify-between">
                    <div>
                        <span class="text-xs font-bold text-emerald-300 block tracking-wide uppercase mb-1">Total Konsolidasi</span>
                        <span id="lr-net-total" class="text-2xl font-extrabold text-white">Rp 0</span>
                    </div>
                    <div class="border-t border-emerald-800/60 mt-4 pt-3 text-[10px] text-emerald-200/70 font-semibold space-y-1">
                        <div class="flex justify-between"><span>Total Omset:</span> <span id="lr-oms-total" class="text-white font-bold">Rp 0</span></div>
                        <div class="flex justify-between"><span>Total HPP:</span> <span id="lr-hpp-total" class="text-emerald-100/80">Rp 0</span></div>
                        <div class="flex justify-between"><span>Total OPEX:</span> <span id="lr-opex-total" class="text-rose-300">Rp 0</span></div>
                    </div>
                </div>

                <!-- Internal Breakdown per Gudang (analisis internal, bukan laporan keuangan) -->
                <div id="internal-breakdown-container" class="space-y-4">
                    <!-- Cards and detail table populated dynamically via renderLabaRugi() -->
                </div>

                <!-- Ledger Table Laba/Rugi -->
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Tabel Laba Rugi Konsolidasi</h3>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="text-xs text-slate-400 font-semibold">Dihitung otomatis berdasarkan Client-side LIFO</span>
                            <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('labarugi-table')).then(() => showToast('Tabel disalin (format TSV).'))"
                                class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                                Salin Tabel
                            </button>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table id="labarugi-table" class="w-full text-left text-sm text-slate-600"
                               data-readonly-table="Laba Rugi Konsolidasi: hasil kalkulasi akuntansi turunan dari transaksi, bukan baris tersimpan sendiri.">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Komponen Keuangan</th>
                                    <th class="px-6 py-4 text-right">Total Konsolidasi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-medium">
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Pendapatan Produk (Suku Cadang)</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-omsprod-total">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Pendapatan Jasa Servis</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-omsjasa-total">Rp 0</td>
                                </tr>
                                <tr class="bg-emerald-50/20">
                                    <td class="px-6 py-4 font-extrabold text-emerald-800">Total Omset Penjualan</td>
                                    <td class="px-6 py-4 text-right font-extrabold text-emerald-850" id="row-oms-total">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Harga Pokok Penjualan (HPP)</td>
                                    <td class="px-6 py-4 text-right font-bold text-slate-850" id="row-hpp-total">Rp 0</td>
                                </tr>
                                <tr class="bg-slate-50/50">
                                    <td class="px-6 py-4 font-extrabold text-slate-850">Laba Kotor (Gross Profit)</td>
                                    <td class="px-6 py-4 text-right font-extrabold text-slate-850" id="row-gross-total">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Pengeluaran Operasional (OPEX)</td>
                                    <td class="px-6 py-4 text-right font-bold text-rose-700" id="row-opex-total">Rp 0</td>
                                </tr>
                                <tr class="bg-emerald-50">
                                    <td class="px-6 py-4 font-black text-emerald-900">Laba Bersih (Net Profit)</td>
                                    <td class="px-6 py-4 text-right font-black text-emerald-950 text-base" id="row-net-total">Rp 0</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Sales Recap Card (M9-4) -->
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <div class="flex flex-wrap items-center gap-3">
                            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Rekap Penjualan</h3>
                            <select id="sales-recap-group" onchange="loadSalesRecap()" title="Kelompokkan per" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-600 focus:outline-none focus:border-emerald-600">
                                <option value="day">Per Tanggal</option>
                                <option value="week">Per Minggu</option>
                                <option value="month">Per Bulan</option>
                                <option value="year">Per Tahun</option>
                            </select>
                            <select id="sales-recap-cashier" onchange="loadSalesRecap()" title="Akun kasir" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-600 focus:outline-none focus:border-emerald-600">
                                <option value="">Semua Kasir</option>
                            </select>
                            <label class="flex items-center gap-1 text-xs font-semibold text-slate-600"><span>Dari:</span>
                                <input type="date" id="sales-recap-from" onchange="loadSalesRecap()" title="Kosong = ikut periode di atas" class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded-xl px-2 py-1 text-xs focus:outline-none focus:border-emerald-600"></label>
                            <label class="flex items-center gap-1 text-xs font-semibold text-slate-600"><span>Sampai:</span>
                                <input type="date" id="sales-recap-to" onchange="loadSalesRecap()" title="Kosong = ikut periode di atas" class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded-xl px-2 py-1 text-xs focus:outline-none focus:border-emerald-600"></label>
                        </div>
                        <button type="button" onclick="loadSalesRecap()"
                            class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Refresh
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table data-paginate id="sales-recap-table" class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Periode</th>
                                    <th class="px-6 py-4 text-right">Transaksi</th>
                                    <th class="px-6 py-4 text-right">Kotor (termasuk jasa)</th>
                                    <th class="px-6 py-4 text-right">Diskon</th>
                                    <th class="px-6 py-4 text-right">PPN</th>
                                    <th class="px-6 py-4 text-right">Retur</th>
                                    <th class="px-6 py-4 text-right font-bold text-emerald-800">Bersih (berbayar)</th>
                                </tr>
                            </thead>
                            <tbody id="sales-recap-body" class="divide-y divide-slate-100 font-medium">
                                <tr><td colspan="7" class="px-6 py-8 text-center text-slate-400">Memuat data...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Purchase Recap Card (M9-5) -- uses existing /api/warehouse/purchase-summary -->
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Rekap Pembelian per Supplier</h3>
                        <a href="{{ route('admin.purchase-report', ['tab' => 'supplier']) }}" class="ml-auto mr-3 text-[11px] font-bold text-emerald-700 hover:underline">Laporan lengkap</a>
                        <button type="button" onclick="loadPurchaseSummary()"
                            class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Refresh
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table data-paginate id="purchase-summary-table" class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Supplier</th>
                                    <th class="px-6 py-4 text-right">No. Nota</th>
                                    <th class="px-6 py-4 text-right">Item</th>
                                    <th class="px-6 py-4 text-right font-bold text-emerald-800">Total Nilai</th>
                                </tr>
                            </thead>
                            <tbody id="purchase-summary-body" class="divide-y divide-slate-100 font-medium">
                                <tr><td colspan="4" class="px-6 py-8 text-center text-slate-400">Memuat data...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: KONDISI STOK AKTUAL -->
            <div id="tab-content-stok" class="hidden space-y-6">
                <!-- Search & Filters -->
                <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm flex flex-col sm:flex-row gap-4 items-center justify-between">
                    <div class="relative w-full sm:max-w-xs">
                        <span class="absolute left-3.5 text-slate-400 top-1/2 -translate-y-1/2">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.602 10.602Z" />
                            </svg>
                        </span>
                        <input type="text" id="stok-search" oninput="renderStockTable()" placeholder="Cari nama produk / SKU..." 
                            class="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-1.5 cursor-pointer text-xs font-semibold text-slate-600">
                            <input type="checkbox" id="filter-low-stock" onchange="renderStockTable()" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4">
                            <span>Hanya Stok Kritis</span>
                        </label>
                    </div>
                </div>

                <!-- Stock List Table -->
                <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-4 flex justify-end">
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('stok-table-body').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600"
                               data-readonly-table="Breakdown stok per-gudang (kolom per gudang dibangun dari data, Total, Status) -- semuanya angka hasil hitung dari stock_batches, tidak ada kolom SKU/nama/kategori/brand/harga di tabel ini (beda dari warehouse/stock-report yang memang produk asli).">
                            <thead>
                                <tr id="stok-head-row" class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Nama Suku Cadang / SKU</th>
                                    <!-- kolom "Stok <nama gudang>" disisipkan JS dari daftar gudang di respons API -->
                                    <th class="px-6 py-4 text-center font-bold text-slate-800">Total Stok</th>
                                    <th class="px-6 py-4 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody id="stok-table-body" class="divide-y divide-slate-100 font-medium">
                                <!-- Loaded dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                    <div id="stok-pager" class="hidden flex flex-wrap items-center justify-between gap-2 px-6 py-4 text-xs text-slate-500 border-t border-slate-100"></div>
                </div>
            </div>

            <!-- TAB 3: PERFORMA & KOMISI PEGAWAI -->
            <div id="tab-content-pegawai" class="hidden space-y-6">
                <!-- Date Filter -->
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl p-5 shadow-sm flex flex-col sm:flex-row gap-4 items-center justify-between">
                    <div class="flex flex-wrap items-center gap-3">
                        <label for="pegawai-from" class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <span>Dari:</span>
                            <input type="date" id="pegawai-from" class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs focus:outline-none focus:border-emerald-600">
                        </label>
                        <label for="pegawai-to" class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <span>Sampai:</span>
                            <input type="date" id="pegawai-to" class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs focus:outline-none focus:border-emerald-600">
                        </label>
                        <button type="button" onclick="loadPegawaiTable()" class="bg-emerald-600 text-white px-4 py-1.5 max-lg:min-h-8 rounded-xl text-xs font-bold hover:bg-emerald-700 transition-all cursor-pointer">Terapkan</button>
                        <span id="pegawai-period-text" class="text-xs text-slate-400 font-medium"></span>
                    </div>
                </div>
                <!-- Leaderboard Table -->
                <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Tabel Performa Kerja & Komisi</h3>
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('pegawai-table-body').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table data-paginate class="w-full text-left text-sm text-slate-600"
                               data-readonly-table="Performa & Komisi Pegawai: angka agregat dihitung dari data servis, bukan field yang tersimpan langsung.">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Nama Pegawai</th>
                                    <th class="px-6 py-4 text-center">Kendaraan Ditangani</th>
                                    <th class="px-6 py-4 text-right">Pendapatan Jasa Servis</th>
                                    <th class="px-6 py-4 text-right text-emerald-800 font-bold">Komisi Pegawai</th>
                                    <th class="px-6 py-4 text-right text-slate-400 font-bold">%</th>
                                </tr>
                            </thead>
                            <tbody id="pegawai-table-body" class="divide-y divide-slate-100 font-medium">
                                <!-- Loaded dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 4: TRANSAKSI VOID & AUDIT TRAIL -->
            <div id="tab-content-void" class="hidden space-y-6">
                <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Log Transaksi Void (Dibatalkan)</h3>
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('void-table-body').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table data-paginate class="w-full text-left text-sm text-slate-600" data-editable data-resource="/api/sales">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4" data-readonly>Waktu</th>
                                    <th class="px-6 py-4" data-readonly>Invoice Void</th>
                                    <th class="px-6 py-4" data-readonly>Kasir</th>
                                    <th class="px-6 py-4" data-readonly>Items / Detail Keranjang</th>
                                    <th class="px-6 py-4 text-right" data-readonly>Nominal Void</th>
                                    <!-- Editable per the user's final "semua data harus bisa diedit"
                                    decision -- see the comment on SaleController::update() for the
                                    audit-trail tradeoff this makes. -->
                                    <th class="px-6 py-4" data-field="void_reason" data-type="text">Alasan Void</th>
                                </tr>
                            </thead>
                            <tbody id="void-table-body" class="divide-y divide-slate-100 font-medium">
                                <!-- Loaded dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ════════════════════════════════════════════════ -->
            <!-- TAB 5: AKUNTANSI & SPT                         -->
            <!-- ════════════════════════════════════════════════ -->
            <div id="tab-content-akuntansi" class="hidden space-y-6">

                <!-- Sub-tab navigation -->
                <div class="flex border-b border-slate-200 gap-4 text-xs font-bold text-slate-400 flex-wrap gap-y-1 whitespace-nowrap">
                    <button onclick="switchSubTab('buku-besar')" id="subtab-btn-buku-besar" class="pb-2 max-sm:pt-2 max-lg:min-h-8 max-lg:inline-flex max-lg:items-end border-b-2 border-emerald-600 text-emerald-800 focus:outline-none transition-all">Buku Besar</button>
                    <button onclick="switchSubTab('neraca-saldo')" id="subtab-btn-neraca-saldo" class="pb-2 max-sm:pt-2 max-lg:min-h-8 max-lg:inline-flex max-lg:items-end border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">Neraca Saldo</button>
                    <button onclick="switchSubTab('spt')" id="subtab-btn-spt" class="pb-2 max-sm:pt-2 max-lg:min-h-8 max-lg:inline-flex max-lg:items-end border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">Laporan SPT</button>
                    <button onclick="switchSubTab('saldo-awal')" id="subtab-btn-saldo-awal" class="pb-2 max-sm:pt-2 max-lg:min-h-8 max-lg:inline-flex max-lg:items-end border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">Saldo & Modal Awal</button>
                </div>

                <!-- Sub-tab: BUKU BESAR -->
                <div id="subtab-content-buku-besar" class="space-y-4">
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm flex flex-col sm:flex-row gap-4 items-center justify-between">
                        <div class="flex flex-wrap items-center gap-3">
                            <select id="akun-select" data-searchable class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 focus:outline-none focus:border-emerald-600">
                                <option value="">Pilih Akun</option>
                            </select>
                            <select id="bulan-buku-besar" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 focus:outline-none focus:border-emerald-600">
                                <option value="1">Januari</option>
                                <option value="2">Februari</option>
                                <option value="3">Maret</option>
                                <option value="4">April</option>
                                <option value="5">Mei</option>
                                <option value="6">Juni</option>
                                <option value="7">Juli</option>
                                <option value="8">Agustus</option>
                                <option value="9">September</option>
                                <option value="10">Oktober</option>
                                <option value="11">November</option>
                                <option value="12">Desember</option>
                            </select>
                            <button onclick="loadBukuBesar()" class="bg-emerald-600 text-white px-5 py-2 rounded-xl text-xs font-bold hover:bg-emerald-700 transition-all">Tampilkan</button>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="text-[10px] text-slate-400 font-semibold">Buku Besar per Akun</span>
                            <button type="button" onclick="copyContainerTables('buku-besar-container')"
                                class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                                Salin Tabel
                            </button>
                        </div>
                    </div>

                    <div id="buku-besar-container" class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                        <div class="p-10 text-center text-slate-400 text-sm">Pilih akun dan bulan, lalu klik Tampilkan.</div>
                    </div>
                </div>

                <!-- Sub-tab: NERACA SALDO -->
                <div id="subtab-content-neraca-saldo" class="hidden space-y-4">
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm flex flex-col sm:flex-row gap-4 items-center justify-between">
                        <div class="flex flex-wrap items-center gap-3">
                            <select id="entity-neraca" data-searchable class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 focus:outline-none focus:border-emerald-600">
                                <option value="">Semua Entitas</option>
                            </select>
                            <select id="periode-neraca" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 focus:outline-none focus:border-emerald-600">
                                <option value="monthly">Bulanan</option>
                                <option value="yearly">Tahunan</option>
                            </select>
                            <button onclick="loadNeracaSaldo()" class="bg-emerald-600 text-white px-5 py-2 rounded-xl text-xs font-bold hover:bg-emerald-700 transition-all">Tampilkan</button>
                        </div>
                        <button type="button" onclick="copyContainerTables('neraca-saldo-container')"
                            class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Semua Tabel
                        </button>
                    </div>
                    <div id="neraca-saldo-container">
                        <!-- Dynamic content -->
                    </div>
                </div>

                <!-- Sub-tab: LAPORAN SPT -->
                <div id="subtab-content-spt" class="hidden space-y-4">
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm flex flex-col sm:flex-row gap-4 items-center justify-between">
                        <div class="flex flex-wrap items-center gap-3">
                            <select id="entity-spt" data-searchable class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 focus:outline-none focus:border-emerald-600">
                                <option value="">Semua Entitas</option>
                            </select>
                            <button onclick="loadLaporanSPT()" class="bg-emerald-600 text-white px-5 py-2 rounded-xl text-xs font-bold hover:bg-emerald-700 transition-all">Tampilkan</button>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="text-[10px] text-slate-400 font-semibold">Data untuk SPT Tahunan PPh Final PP 55/2022</span>
                            <button type="button" onclick="copyContainerTables('spt-container')"
                                class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                                Salin Semua Tabel
                            </button>
                        </div>
                    </div>
                    <div id="spt-container">
                        <!-- Dynamic content -->
                    </div>
                </div>

                <!-- Sub-tab: SALDO & MODAL AWAL -->
                <div id="subtab-content-saldo-awal" class="hidden space-y-4">
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm flex flex-col sm:flex-row gap-4 items-center justify-between">
                        <div class="flex flex-wrap items-center gap-3">
                            <select id="entity-saldo" data-searchable class="max-w-full min-w-0 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 focus:outline-none focus:border-emerald-600">
                                <option value="">Semua Entitas</option>
                            </select>
                            <button onclick="loadSaldoAwal()" class="bg-emerald-600 text-white px-5 py-2 rounded-xl text-xs font-bold hover:bg-emerald-700 transition-all">Tampilkan</button>
                        </div>
                        <button type="button" onclick="copyContainerTables('saldo-awal-container')"
                            class="px-3 py-1.5 max-sm:py-2.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                    <div id="saldo-awal-container">
                        <!-- Dynamic content -->
                    </div>
                </div>

            </div>

        </div>
    </main>

    <!-- JS Report Engine: All 4 tabs load from real DB API -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script src="{{ asset('js/server-pager.js') }}?v={{ filemtime(public_path('js/server-pager.js')) }}"></script>
    <script>
        let currentTab = "laba-rugi";
        // K99b: stok aktual dimuat per halaman dari server; cari + stok kritis juga di server.
        let stokPage = 1, stokOffset = 0, stokTimer = null;
        const stokPager = ServerPager.mount(document.getElementById('stok-pager'), n => { stokPage = n; loadStokTable(); });
        let stockData = null; // cached stock data for search
        let stockEntities = []; // daftar gudang dari /api/reports/stock-actual (nama & jumlah ikut data)

        // Copy-only helper for containers that can hold one or more report tables
        // built via string-concat HTML (buku besar / neraca saldo / SPT / saldo awal).
        function copyContainerTables(containerId) {
            const container = document.getElementById(containerId);
            const tables = container ? container.querySelectorAll('table') : [];
            if (!tables.length) {
                showToast('Belum ada data untuk disalin. Klik Tampilkan dulu.');
                return;
            }
            const blocks = Array.from(tables).map(t => {
                const headers = Array.from(t.querySelectorAll('thead th')).map(th => th.textContent.trim());
                const rows = Array.from(t.querySelectorAll('tbody tr')).map(tr =>
                    Array.from(tr.querySelectorAll('td')).map(td => td.textContent.trim())
                );
                return [headers.join('\t')].concat(rows.map(r => r.join('\t'))).join('\n');
            });
            TableRowTools.copyText(blocks.join('\n\n')).then(() => {
                showToast(`${tables.length} tabel disalin (format TSV).`);
            });
        }

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        function switchTab(tabName) {
            currentTab = tabName;
            ['laba-rugi','stok','pegawai','void'].forEach(t => {
                document.getElementById(`tab-content-${t}`).classList.add('hidden');
                document.getElementById(`tab-btn-${t}`).className = 'pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all';
            });
            document.getElementById(`tab-content-${tabName}`).classList.remove('hidden');
            document.getElementById(`tab-btn-${tabName}`).className = 'pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none transition-all font-bold';

            // Load data when tab is first shown
            if (tabName === 'laba-rugi') loadLabaRugi();
            if (tabName === 'stok') loadStokTable();
            if (tabName === 'pegawai') loadPegawaiTable();
            if (tabName === 'void') loadVoidTable();
        }

        document.addEventListener('DOMContentLoaded', () => {
            const now = new Date();
            const dateEl = document.querySelector('.header-date-text');
            if (dateEl) dateEl.innerText = now.toLocaleDateString('id-ID', { weekday: 'long' }) + ', ' + fmtTanggal(now);

            const pad = n => String(n).padStart(2, '0');
            const ymd = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
            const pFromEl = document.getElementById('pegawai-from');
            const pToEl = document.getElementById('pegawai-to');
            if (pFromEl && !pFromEl.value) pFromEl.value = ymd(new Date(now.getFullYear(), now.getMonth(), 1));
            if (pToEl && !pToEl.value) pToEl.value = ymd(now);

            // Load default tab (laba-rugi) and pegawai
            loadLabaRugi();
            loadPegawaiTable();

            // Reload neraca saldo when entity dropdown changes
            document.getElementById('entity-neraca')?.addEventListener('change', () => {
                loadNeracaSaldo();
            });

            // Reload saldo awal when entity dropdown changes
            document.getElementById('entity-saldo')?.addEventListener('change', () => {
                loadSaldoAwal();
            });

            // NOTE: entity-spt auto-reload listener NOT added per pemilik's instruction
            // to keep pajak block untouched (original fikri code has no such listener)
        });

        // ══════════ TAB 1: LABA/RUGI ══════════
        async function loadLabaRugi() {
            try {
                const params = new URLSearchParams();
                const from = document.getElementById('lr-from')?.value;
                const to = document.getElementById('lr-to')?.value;
                if (from) params.append('from', from);
                if (to) params.append('to', to);
                const res = await fetch('/api/reports/profit-loss?' + params.toString());
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                renderLabaRugi(data);
                // Also load sales recap and purchase summary in the same tab
                loadSalesRecap();
                loadPurchaseSummary();
            } catch (e) {
                console.error('Load Laba/Rugi fail:', e);
            }
        }

        function renderLabaRugi(data) {
            const consolidated = data.consolidated || {};
            const internalBreakdown = data.internal_breakdown || [];
            const serviceRevenue = parseFloat(data.service_revenue) || 0;

            // Show period text
            const periodEl = document.getElementById('lr-period-text');
            if (periodEl) {
                const p = data.period || {};
                periodEl.innerText = p.from && p.to
                    ? `Periode: ${fmtTanggal(p.from)} — ${fmtTanggal(p.to)}`
                    : '';
            }

            // Helper to set element text
            const setId = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.innerText = formatRp(val || 0);
            };

            // Set consolidated totals (main headline numbers)
            setId('lr-net-total', consolidated.net_profit || 0);
            setId('lr-oms-total', consolidated.revenue || 0);
            setId('lr-hpp-total', consolidated.hpp || 0);
            setId('lr-opex-total', consolidated.opex || 0);

            // Set consolidated ledger rows
            // consolidated.revenue already includes service_revenue
            const totalRev = consolidated.revenue || 0;
            setId('row-omsprod-total', totalRev - serviceRevenue);
            setId('row-omsjasa-total', serviceRevenue);
            setId('row-oms-total', totalRev);
            setId('row-hpp-total', consolidated.hpp || 0);
            setId('row-gross-total', consolidated.gross_profit || 0);
            setId('row-opex-total', consolidated.opex || 0);
            setId('row-net-total', consolidated.net_profit || 0);

            // Build internal breakdown container (per-gudang cards + table)
            const container = document.getElementById('internal-breakdown-container');
            if (!container) return;

            if (internalBreakdown.length === 0) {
                container.innerHTML = '<div class="shrink-0 bg-white border border-slate-100 rounded-3xl p-5 shadow-sm text-center text-slate-400">Tidak ada data gudang.</div>';
                return;
            }

            // Colors for entity cards
            const entityColors = [
                'text-emerald-600', 'text-[#12A26A]', 'text-teal-600',
                'text-blue-600', 'text-violet-600', 'text-amber-600'
            ];

            let html = `
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-4">Analisis Internal per Gudang — bukan laporan keuangan</h3>
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            `;

            internalBreakdown.forEach((e, idx) => {
                const colorClass = entityColors[idx % entityColors.length];
                const netProfit = e.net_profit || 0;
                const revColor = netProfit >= 0 ? 'text-emerald-600' : 'text-rose-600';
                const cardId = `card-e${e.entity_id}`;

                html += `
                    <div id="${cardId}" class="bg-white border border-slate-100 rounded-2xl p-4 shadow-sm flex flex-col justify-between">
                        <div>
                            <span class="text-xs font-bold text-slate-400 block tracking-wide uppercase mb-1">${e.entity_name}</span>
                            <span class="text-xl font-extrabold ${colorClass}">${formatRp(netProfit)}</span>
                        </div>
                        <div class="border-t border-slate-50 mt-3 pt-2 text-[10px] text-slate-400 font-semibold space-y-1">
                            <div class="flex justify-between"><span>Omset:</span> <span class="text-slate-600">${formatRp(e.total_revenue || 0)}</span></div>
                            <div class="flex justify-between"><span>HPP:</span> <span class="text-slate-600">${formatRp(e.hpp || 0)}</span></div>
                            <div class="flex justify-between"><span>OPEX:</span> <span class="text-rose-500">${formatRp(e.opex || 0)}</span></div>
                        </div>
                    </div>
                `;
            });

            html += `
                    </div>
                </div>
            `;

            // Detail table per entity
            html += `
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Detail Laba Rugi per Gudang <span class="text-[10px] font-semibold text-slate-400 normal-case tracking-normal">— Analisis Internal, bukan laporan keuangan</span></h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-4 py-3">Komponen</th>
            `;
            internalBreakdown.forEach((e, idx) => {
                html += `<th class="px-4 py-3 text-right">${e.entity_name}</th>`;
            });
            html += `</tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-medium">
                                <tr>
                                    <td class="px-4 py-3 font-bold text-slate-800">Omset Produk</td>
            `;
            internalBreakdown.forEach(e => {
                html += `<td class="px-4 py-3 text-right">${formatRp((e.prod_revenue || 0) + (e.service_revenue || 0))}</td>`;
            });
            html += `</tr>
                                <tr>
                                    <td class="px-4 py-3 font-bold text-slate-800">Pendapatan Jasa</td>
            `;
            internalBreakdown.forEach(e => {
                html += `<td class="px-4 py-3 text-right">${formatRp(e.service_revenue || 0)}</td>`;
            });
            html += `</tr>
                                <tr class="bg-emerald-50/20 font-extrabold text-emerald-800">
                                    <td class="px-4 py-3">Total Omset</td>
            `;
            internalBreakdown.forEach(e => {
                html += `<td class="px-4 py-3 text-right font-bold text-emerald-700">${formatRp(e.total_revenue || 0)}</td>`;
            });
            html += `</tr>
                                <tr>
                                    <td class="px-4 py-3 font-bold text-slate-800">HPP</td>
            `;
            internalBreakdown.forEach(e => {
                html += `<td class="px-4 py-3 text-right">${formatRp(e.hpp || 0)}</td>`;
            });
            html += `</tr>
                                <tr class="bg-slate-50/50 font-extrabold text-slate-850">
                                    <td class="px-4 py-3">Laba Kotor</td>
            `;
            internalBreakdown.forEach(e => {
                html += `<td class="px-4 py-3 text-right font-bold">${formatRp(e.gross_profit || 0)}</td>`;
            });
            html += `</tr>
                                <tr>
                                    <td class="px-4 py-3 font-bold text-slate-800">OPEX</td>
            `;
            internalBreakdown.forEach(e => {
                html += `<td class="px-4 py-3 text-right text-rose-600">${formatRp(e.opex || 0)}</td>`;
            });
            html += `</tr>
                                <tr class="bg-emerald-50 font-black text-emerald-900">
                                    <td class="px-4 py-3">Laba Bersih</td>
            `;
            internalBreakdown.forEach(e => {
                const np = e.net_profit || 0;
                const cls = np >= 0 ? 'text-emerald-950' : 'text-rose-800';
                 html += `<td class="px-4 py-3 text-right font-bold ${cls}">${formatRp(np)}</td>`;
             });

             // Tidak teralokasi / selisih — reconciling row: A+B+C+D + this row = consolidated
             const sumProd = internalBreakdown.reduce((s, e) => s + (e.prod_revenue || 0), 0);
             const sumSvc = internalBreakdown.reduce((s, e) => s + (e.service_revenue || 0), 0);
             const sumRev = internalBreakdown.reduce((s, e) => s + (e.total_revenue || 0), 0);
             const sumHpp = internalBreakdown.reduce((s, e) => s + (e.hpp || 0), 0);
             const sumOpex = internalBreakdown.reduce((s, e) => s + (e.opex || 0), 0);

             const allocRev = (consolidated.revenue || 0) - sumRev;
             const allocSvc = (serviceRevenue || 0) - sumSvc;
             const allocHpp = (consolidated.hpp || 0) - sumHpp;
             const allocOpex = (consolidated.opex || 0) - sumOpex;

             html += `</tr>
                                 <tr class="bg-slate-100/50 font-semibold text-slate-500">
                                     <td colspan="${internalBreakdown.length + 1}" class="px-4 py-3 italic">
                                         Tidak teralokasi / selisih — jumlah per gudang ± selisih dibanding konsolidasi:
                                         Omzet ${formatRp(allocRev || 0)}, HPP ${formatRp(allocHpp || 0)}, Jasa ${formatRp(allocSvc || 0)}, OPEX ${formatRp(allocOpex || 0)}.
                                         A+B+C(+D) + selisih = kolom konsolidasi.
                                     </td>
                                 </tr>
                             </tbody>
                         </table>
                     </div>
                 </div>
             `;

            container.innerHTML = html;
        }

        // ══════════ TAB 2: STOK AKTUAL ══════════
        async function loadStokTable() {
            const tbody = document.getElementById('stok-table-body');
            if (!tbody) return;
            tbody.innerHTML = `<tr data-tp-ignore><td colspan="${stockColspan()}" class="px-6 py-10 text-center text-slate-400">Memuat data...</td></tr>`;

            try {
                const sp = new URLSearchParams({ page: stokPage, per_page: 50 });
                const sq = (document.getElementById('stok-search')?.value || '').trim();
                if (sq) sp.set('q', sq);
                if (document.getElementById('filter-low-stock')?.checked) sp.set('low', '1');
                const res = await fetch('/api/reports/stock-actual?' + sp);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                if (data.meta && data.meta.last_page && stokPage > data.meta.last_page) { stokPage = data.meta.last_page; return loadStokTable(); }
                stokOffset = data.meta ? (data.meta.from || 1) - 1 : 0;
                stokPager.update(data.meta, 'produk');
                stockData = data.products || [];
                stockEntities = Array.isArray(data.entities) && data.entities.length
                    ? data.entities
                    : ((stockData[0] && stockData[0].by_entity) || []).map(b => ({ id: b.entity_id, name: b.entity_name }));
                renderStockHeader();
                drawStockTable();
            } catch (e) {
                tbody.innerHTML = `<tr data-tp-ignore><td colspan="${stockColspan()}" class="px-6 py-10 text-center text-rose-500">Gagal memuat data stok</td></tr>`;
                console.error('Load stok fail:', e);
            }
        }

        function stockColspan() { return 3 + stockEntities.length; }

        function renderStockHeader() {
            const row = document.getElementById('stok-head-row');
            if (!row) return;
            row.querySelectorAll('th[data-entity-col]').forEach(th => th.remove());
            const totalTh = row.children[1];
            stockEntities.forEach(e => {
                const th = document.createElement('th');
                th.className = 'px-6 py-4 text-center';
                th.dataset.entityCol = String(e.id);
                th.textContent = 'Stok ' + (e.name || ('Gudang ' + e.id));
                row.insertBefore(th, totalTh);
            });
        }

        // Dipanggil pencarian/kotak "Hanya Stok Kritis": saring di server (tertunda 300 ms), kembali ke halaman 1.
        window.renderStockTable = function() {
            clearTimeout(stokTimer);
            stokTimer = setTimeout(() => { stokPage = 1; loadStokTable(); }, 300);
        };

        function drawStockTable() {
            const tbody = document.getElementById('stok-table-body');
            if (!tbody || !stockData) return;

            const filtered = stockData;

            if (filtered.length === 0) {
                tbody.innerHTML = `<tr data-tp-ignore><td colspan="${stockColspan()}" class="px-6 py-10 text-center text-slate-400">Tidak ada data stok ditemukan</td></tr>`;
                return;
            }

            tbody.innerHTML = '';
            filtered.forEach(p => {
                const byEntity = p.by_entity || [];
                const entityCells = stockEntities.map(e => {
                    const match = byEntity.find(b => String(b.entity_id) === String(e.id));
                    return `<td class="px-6 py-4 text-center font-bold text-slate-700">${formatFloat(match ? match.qty : 0)}</td>`;
                }).join('');

                let statusBadge = '<span class="text-xs font-bold text-emerald-600 bg-emerald-50 px-3 py-1 rounded-full">Aman</span>';
                if (p.is_critical) {
                    statusBadge = '<span class="text-xs font-bold text-rose-600 bg-rose-50 px-3 py-1 rounded-full">Kritis</span>';
                }

                const tr = document.createElement('tr');
                tr.className = 'hover:bg-slate-50/50 transition-colors';
                tr.innerHTML = `
                    <td class="px-6 py-4"><span class="font-bold text-slate-800">${p.name}</span><br><span class="text-[10px] text-slate-400 font-mono">${p.sku}</span></td>
                    ${entityCells}
                    <td class="px-6 py-4 text-center font-extrabold text-slate-850">${formatFloat(p.total_qty)}</td>
                    <td class="px-6 py-4 text-center">${statusBadge}</td>
                `;
                tbody.appendChild(tr);
            });
        };

        function formatFloat(val) {
            const n = parseFloat(val) || 0;
            return Number.isInteger(n) ? n.toString() : n.toFixed(2);
        }

        function escHtml(v) {
            return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }

        // ══════════ TAB 3: PERFORM PEGAWAI ══════════
        async function loadPegawaiTable() {
            const tbody = document.getElementById('pegawai-table-body');
            tbody.innerHTML = '<tr data-tp-ignore><td colspan="5" class="px-6 py-10 text-center text-slate-400">Memuat data performa pegawai...</td></tr>';

            try {
                const params = new URLSearchParams();
                const fromEl = document.getElementById('pegawai-from');
                const toEl = document.getElementById('pegawai-to');
                let from = fromEl?.value || '';
                let to = toEl?.value || '';
                if (from && to && from > to) {
                    [from, to] = [to, from];
                    if (fromEl) fromEl.value = from;
                    if (toEl) toEl.value = to;
                }
                if (from) params.append('from', from);
                if (to) params.append('to', to);
                const res = await fetch('/api/reports/mechanic-leaderboard?' + params.toString());
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                const periodEl = document.getElementById('pegawai-period-text');
                if (periodEl) {
                    const p = data.period || {};
                    periodEl.innerText = p.from && p.to ? `Periode: ${fmtTanggal(p.from)} s.d. ${fmtTanggal(p.to)}` : '';
                }
                const leaderboard = data.leaderboard || [];

                tbody.innerHTML = '';
                if (leaderboard.length === 0) {
                    tbody.innerHTML = '<tr data-tp-ignore><td colspan="5" class="px-6 py-10 text-center text-slate-400">Belum ada data performa pegawai pada periode ini. Ubah rentang tanggal untuk melihat periode lain.</td></tr>';
                    return;
                }

                leaderboard.forEach(p => {
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50/50 transition-colors';
                    tr.innerHTML = `
                        <td class="px-6 py-4 font-bold text-slate-800">${escHtml(p.name)}</td>
                        <td class="px-6 py-4 text-center font-bold text-slate-700">${p.vehicles} Kendaraan</td>
                        <td class="px-6 py-4 text-right text-slate-700">${formatRp(p.service_revenue)}</td>
                        <td class="px-6 py-4 text-right text-emerald-800 font-extrabold">${formatRp(p.commission_amount)}</td>
                        <td class="px-6 py-4 text-right text-slate-400 font-bold">${p.commission_percent}%</td>
                    `;
                    tbody.appendChild(tr);
                });
            } catch (e) {
                tbody.innerHTML = '<tr data-tp-ignore><td colspan="5" class="px-6 py-10 text-center text-rose-500">Gagal memuat data performa pegawai. Periksa koneksi lalu klik Terapkan untuk mencoba lagi.</td></tr>';
                console.error('Load pegawai fail:', e);
            }
        }

        // ══════════ Sales Recap (M9-4) ══════════
        // day: YYYY-MM-DD -> dd/mm/yyyy; month: YYYY-MM -> nama bulan; week ("Week 2026-49") apa adanya.
        function recapPeriodLabel(p, group) {
            if (group === 'day') return fmtTanggal(p);
            const m = group === 'month' && /^(\d{4})-(\d{2})$/.exec(String(p));
            return m ? new Date(+m[1], +m[2] - 1, 1).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }) : p;
        }

        async function loadSalesRecap() {
            const tbody = document.getElementById('sales-recap-body');
            if (!tbody) return;

            const params = new URLSearchParams();
            // K203c: rentang di kartu ini menang; kosong = ikut periode Laba/Rugi di atas.
            const from = document.getElementById('sales-recap-from')?.value || document.getElementById('lr-from')?.value;
            const to = document.getElementById('sales-recap-to')?.value || document.getElementById('lr-to')?.value;
            if (from) params.append('from', from);
            if (to) params.append('to', to);
            const group = document.getElementById('sales-recap-group')?.value || 'day';
            params.append('group', group);
            const cashierSel = document.getElementById('sales-recap-cashier');
            if (cashierSel && cashierSel.value) params.append('cashier_id', cashierSel.value);

            try {
                const res = await fetch('/api/reports/sales-recap?' + params.toString());
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                const rows = data.recap || [];
                if (cashierSel && cashierSel.options.length <= 1) { // daftar akun kasir dimuat sekali
                    (data.cashiers || []).forEach(c => cashierSel.add(new Option(c.name, c.id)));
                }

                tbody.innerHTML = '';
                if (rows.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" class="px-6 py-8 text-center text-slate-400">Tidak ada data penjualan.</td></tr>';
                    return;
                }
                rows.forEach(r => {
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50/50 transition-colors';
                    tr.innerHTML = `
                        <td class="px-6 py-3 font-mono text-xs text-slate-500">${recapPeriodLabel(r.period, group)}</td>
                        <td class="px-6 py-3 text-right">${r.transactions}</td>
                        <td class="px-6 py-3 text-right">${formatRp(r.gross)}</td>
                        <td class="px-6 py-3 text-right text-slate-600">-${formatRp(r.discount)}</td>
                        <td class="px-6 py-3 text-right text-slate-600">${formatRp(r.tax)}</td>
                        <td class="px-6 py-3 text-right text-rose-600">-${formatRp(r.returns || 0)}</td>
                        <td class="px-6 py-3 text-right font-bold text-emerald-800">${formatRp(r.net)}</td>
                    `;
                    tbody.appendChild(tr);
                });
            } catch (e) {
                tbody.innerHTML = '<tr><td colspan="7" class="px-6 py-8 text-center text-rose-500">Gagal memuat data.</td></tr>';
                console.error('Load sales recap fail:', e);
            }
        }

        // ══════════ Purchase Recap (M9-5) — uses existing /api/warehouse/purchase-summary ══════════
        async function loadPurchaseSummary() {
            const tbody = document.getElementById('purchase-summary-body');
            if (!tbody) return;

            const params = new URLSearchParams();
            const from = document.getElementById('lr-from')?.value;
            const to = document.getElementById('lr-to')?.value;
            if (from) params.append('date_from', from);
            if (to) params.append('date_to', to);

            try {
                const res = await fetch('/api/warehouse/purchase-summary?' + params.toString());
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();

                tbody.innerHTML = '';
                if (data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" class="px-6 py-8 text-center text-slate-400">Tidak ada data pembelian.</td></tr>';
                    return;
                }
                data.forEach(r => {
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50/50 transition-colors';
                    tr.innerHTML = `
                        <td class="px-6 py-3 font-bold text-slate-800">${r.name}</td>
                        <td class="px-6 py-3 text-right font-mono text-xs text-slate-500">${r.total_receipts}</td>
                        <td class="px-6 py-3 text-right">${formatFloat(r.total_items)}</td>
                        <td class="px-6 py-3 text-right font-bold text-emerald-800">${formatRp(r.total_value)}</td>
                    `;
                    tbody.appendChild(tr);
                });
            } catch (e) {
                tbody.innerHTML = '<tr><td colspan="4" class="px-6 py-8 text-center text-rose-500">Gagal memuat data.</td></tr>';
                console.error('Load purchase summary fail:', e);
            }
        }

        // ══════════ TAB 4: VOID TRANSACTIONS ══════════
        async function loadVoidTable() {
            const tbody = document.getElementById('void-table-body');
            if (!tbody) return;
            tbody.innerHTML = '<tr><td colspan="6" class="px-6 py-10 text-center text-slate-400">Memuat data...</td></tr>';

            try {
                const res = await fetch('/api/reports/void-transactions');
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                const voids = data.voids || [];

                tbody.innerHTML = '';
                if (voids.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="px-6 py-10 text-center text-slate-400">Belum ada transaksi void</td></tr>';
                    return;
                }

                voids.forEach(v => {
                    const itemsHtml = (v.items || []).map(item =>
                        `${item.product_name} x${formatFloat(item.quantity)} @ ${formatRp(item.unit_price)}`
                    ).join('<br>') || 'Tidak ada item';

                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50/50 transition-colors';
                    tr.dataset.id = v.id;
                    tr.innerHTML = `
                        <td class="px-6 py-4 text-xs text-slate-500 font-mono">${fmtTanggalJam(v.voided_at)}</td>
                        <td class="px-6 py-4 font-bold text-slate-800 font-mono text-xs">${v.invoice_number}</td>
                        <td class="px-6 py-4 text-slate-700">${v.cashier_name}</td>
                        <td class="px-6 py-4 text-xs text-slate-600 max-w-[200px]">${itemsHtml}</td>
                        <td class="px-6 py-4 text-right font-bold text-rose-600">${formatRp(v.grand_total)}</td>
                        <td class="px-6 py-4 text-xs text-slate-500 italic max-w-[150px]" data-field="void_reason" data-value="${(v.void_reason === 'Tidak ada alasan' ? '' : v.void_reason).replace(/"/g, '&quot;')}">${v.void_reason}</td>
                    `;
                    tbody.appendChild(tr);
                });
            } catch (e) {
                tbody.innerHTML = '<tr><td colspan="6" class="px-6 py-10 text-center text-rose-500">Gagal memuat data void</td></tr>';
                console.error('Load void fail:', e);
            }
        }

        (function () {
            const table = document.getElementById('void-table-body')?.closest('table');
            if (!table) return;
            table.addEventListener('trt:saved', (e) => {
                const { td, field, value } = e.detail;
                if (field !== 'void_reason') return;
                td.dataset.value = value || '';
                td.textContent = value || 'Tidak ada alasan';
            });
        })();

        // ════════════════════════════════════════════════
        // TAB 5: AKUNTANSI & SPT
        // ════════════════════════════════════════════════
        let currentSubTab = 'buku-besar';

        function switchSubTab(tab) {
            currentSubTab = tab;
            ['buku-besar','neraca-saldo','spt','saldo-awal'].forEach(t => {
                const content = document.getElementById(`subtab-content-${t}`);
                const btn = document.getElementById(`subtab-btn-${t}`);
                if (content) content.classList.add('hidden');
                if (btn) btn.className = 'pb-2 max-sm:pt-2 max-lg:min-h-8 max-lg:inline-flex max-lg:items-end border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all';
            });
            const showContent = document.getElementById(`subtab-content-${tab}`);
            const showBtn = document.getElementById(`subtab-btn-${tab}`);
            if (showContent) showContent.classList.remove('hidden');
            if (showBtn) showBtn.className = 'pb-2 max-sm:pt-2 max-lg:min-h-8 max-lg:inline-flex max-lg:items-end border-b-2 border-emerald-600 text-emerald-800 focus:outline-none transition-all font-bold';

            if (tab === 'buku-besar') loadAkunSelect();
            if (tab === 'neraca-saldo') loadNeracaSaldo();
            if (tab === 'spt') loadLaporanSPT();
            if (tab === 'saldo-awal') loadSaldoAwal();
        }

        // Load entity selects for neraca-saldo, spt, and saldo-awal
        // entity-spt uses original placeholder (pajak - untouched per owner's decision)
        async function loadEntitySelects() {
            try {
                const res = await fetch('/api/reports/profit-loss');
                const data = await res.json();
                const internalBreakdown = data.internal_breakdown || [];

                ['entity-neraca', 'entity-spt', 'entity-saldo'].forEach(id => {
                    const sel = document.getElementById(id);
                    if (!sel) return;
                    const currentVal = sel.value;

                    // entity-spt: pajak dokumen - pertahankan placeholder asli
                    // entity-neraca & entity-saldo: laporan keuangan - label baru
                    const isPajak = id === 'entity-spt';
                    const placeholder = isPajak
                        ? '<option value="">Semua Entitas</option>'
                        : '<option value="">Pilihan Gudang (Analisis Internal, Bukan Laporan Keuangan)</option>';

                    sel.innerHTML = placeholder;
                    internalBreakdown.forEach(e => {
                        // Skip inactive entities so they don't clutter the dropdown,
                        // but keep one if it is the currently selected value.
                        if (!e.is_active && String(e.entity_id) !== String(currentVal)) return;
                        const opt = document.createElement('option');
                        opt.value = e.entity_id;
                        opt.textContent = e.entity_name;
                        sel.appendChild(opt);
                    });
                    if (currentVal) sel.value = currentVal;
                });
            } catch (e) {
                console.error('Load entities fail:', e);
            }
        }

        // Load chart of accounts into select
        async function loadAkunSelect() {
            const sel = document.getElementById('akun-select');
            if (!sel || sel.options.length > 1) return;
            try {
                const res = await fetch('/api/accounting/chart-of-accounts');
                const data = await res.json();
                const accounts = data.accounts || [];
                sel.innerHTML = '<option value="">Pilih Akun</option>';
                accounts.forEach(a => {
                    const opt = document.createElement('option');
                    opt.value = a.id;
                    opt.textContent = `[${a.code}] ${a.name} (${a.type})`;
                    sel.appendChild(opt);
                });
            } catch (e) {
                console.error('Load akun fail:', e);
            }
        }

        // Load Buku Besar (General Ledger)
        async function loadBukuBesar() {
            const container = document.getElementById('buku-besar-container');
            if (!container) return;

            const accountId = document.getElementById('akun-select')?.value;
            if (!accountId) {
                container.innerHTML = '<div class="p-10 text-center text-slate-400 text-sm">Silakan pilih akun terlebih dahulu.</div>';
                return;
            }

            container.innerHTML = '<div class="p-10 text-center text-slate-400">Memuat...</div>';

            const month = document.getElementById('bulan-buku-besar')?.value || new Date().getMonth() + 1;
            const year = new Date().getFullYear();

            try {
                const res = await fetch(`/api/accounting/general-ledger?account_id=${accountId}&month=${month}&year=${year}`);
                const data = await res.json();
                const entries = data.entries || [];
                const account = data.account || {};

                let html = `
                    <div class="shrink-0 p-6 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Buku Besar: ${account.name}</h3>
                        <p class="text-xs text-slate-400 mt-1">Kode: ${account.code} | Tipe: ${account.type} | Saldo Normal: ${account.normal_balance}</p>
                    </div>
                    <div class="shrink-0 overflow-x-auto">
                        <table data-paginate class="w-full text-left text-sm text-slate-600" data-readonly-table="Buku Besar: entri jurnal turunan dari transaksi, ditampilkan per akun/bulan -- bukan baris tersimpan sendiri.">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-4 py-3">Tanggal</th>
                                    <th class="px-4 py-3">Referensi</th>
                                    <th class="px-4 py-3">Deskripsi</th>
                                    <th class="px-4 py-3 text-right">Debit</th>
                                    <th class="px-4 py-3 text-right">Kredit</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">`;

                if (entries.length === 0) {
                    html += '<tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Tidak ada entri untuk periode ini.</td></tr>';
                } else {
                    entries.forEach(e => {
                        html += `<tr class="hover:bg-slate-50/50">
                            <td class="px-4 py-3 text-xs text-slate-500">${fmtTanggal(e.date)}</td>
                            <td class="px-4 py-3 text-xs font-mono font-bold text-slate-700">${e.reference}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">${e.description}</td>
                            <td class="px-4 py-3 text-right text-xs font-bold ${e.debit > 0 ? 'text-rose-600' : 'text-slate-400'}">${e.debit > 0 ? formatRp(e.debit) : '-'}</td>
                            <td class="px-4 py-3 text-right text-xs font-bold ${e.credit > 0 ? 'text-emerald-600' : 'text-slate-400'}">${e.credit > 0 ? formatRp(e.credit) : '-'}</td>
                        </tr>`;
                    });
                }

                html += `</tbody>
                            <tfoot class="bg-slate-50 border-t-2 border-slate-200">
                                <tr class="font-bold text-slate-800">
                                    <td colspan="3" class="px-4 py-3 text-xs uppercase">Total</td>
                                    <td class="px-4 py-3 text-right text-xs text-rose-700">${formatRp(data.total_debit)}</td>
                                    <td class="px-4 py-3 text-right text-xs text-emerald-700">${formatRp(data.total_credit)}</td>
                                </tr>
                                <tr class="text-xs text-slate-500">
                                    <td colspan="5" class="px-4 py-2">Saldo Akhir: <span class="font-bold text-slate-800">${formatRp(data.balance)}</span></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>`;

                // Show disclaimer if present (internal scope)
                if (data.disclaimer) {
                    html += `<div class="shrink-0 p-4 bg-slate-50 border-t border-slate-100">
                        <p class="text-[10px] text-slate-500 italic">${data.disclaimer}</p>
                    </div>`;
                }

                container.innerHTML = html;
            } catch (e) {
                container.innerHTML = '<div class="p-10 text-center text-rose-500">Gagal memuat Buku Besar.</div>';
                console.error('Load buku besar fail:', e);
            }
        }

// Load Neraca Saldo (Trial Balance)
        async function loadNeracaSaldo() {
            const container = document.getElementById('neraca-saldo-container');
            if (!container) return;

            container.innerHTML = '<div class="p-6 text-center text-slate-400">Memuat...</div>';

            const entityId = document.getElementById('entity-neraca')?.value || '';
            const period = document.getElementById('periode-neraca')?.value || 'monthly';
            const month = new Date().getMonth() + 1;
            const year = new Date().getFullYear();

            try {
                const res = await fetch(`/api/accounting/trial-balance?entity_id=${entityId}&period=${period}&month=${month}&year=${year}`);
                const data = await res.json();

                // New API: consolidated + internal_breakdown
                const consolidated = data.consolidated || {};
                const internalBreakdown = data.internal_breakdown || [];

                let html = '';

                // Consolidated block - main report
                html += `
                    <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden mb-6">
                        <div class="shrink-0 p-4 border-b border-slate-100 bg-slate-50/50">
                            <h3 class="text-sm font-bold text-slate-800">Neraca Saldo Konsolidasi</h3>
                            <span class="text-[10px] text-slate-400">${period === 'yearly' ? 'Tahunan' : 'Bulanan'} ${period === 'monthly' ? month : year}</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-slate-600" data-readonly-table="Neraca Saldo konsolidasi: saldo turunan dari buku besar, dihitung ulang setiap kali, bukan baris tersimpan sendiri.">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                        <th class="px-4 py-3">Kode</th>
                                        <th class="px-4 py-3">Nama Akun</th>
                                        <th class="px-4 py-3">Tipe</th>
                                        <th class="px-4 py-3 text-right">Debit</th>
                                        <th class="px-4 py-3 text-right">Kredit</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">`;

                const accounts = consolidated.accounts || [];
                if (accounts.length === 0) {
                    html += '<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Tidak ada data.</td></tr>';
                } else {
                    accounts.forEach(a => {
                        const debitVal = a.debit_total || 0;
                        const creditVal = a.credit_total || 0;
                        html += `<tr class="hover:bg-slate-50/50">
                            <td class="px-4 py-2.5 text-xs font-mono font-bold text-slate-500">${a.code}</td>
                            <td class="px-4 py-2.5 text-xs font-bold text-slate-700">${a.name}</td>
                            <td class="px-4 py-2.5 text-xs text-slate-500">${a.type}</td>
                            <td class="px-4 py-2.5 text-right text-xs ${debitVal > 0 ? 'font-bold text-rose-600' : 'text-slate-400'}">${formatRp(debitVal)}</td>
                            <td class="px-4 py-2.5 text-right text-xs ${creditVal > 0 ? 'font-bold text-emerald-600' : 'text-slate-400'}">${formatRp(creditVal)}</td>
                        </tr>`;
                    });
                }

                html += `</tbody>
                                <tfoot class="bg-slate-50 border-t-2 border-slate-200 font-bold">
                                    <tr class="text-xs text-slate-800">
                                        <td colspan="3" class="px-4 py-3 uppercase">Total</td>
                                        <td class="px-4 py-3 text-right text-rose-700">${formatRp(consolidated.total_debit || 0)}</td>
                                        <td class="px-4 py-3 text-right text-emerald-700">${formatRp(consolidated.total_credit || 0)}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                `;

                // Internal breakdown blocks - per entity (secondary analysis)
                // Filter: if entityId selected, show only that entity's breakdown
                const breakdownToShow = entityId 
                    ? internalBreakdown.filter(e => String(e.entity_id) === String(entityId))
                    : internalBreakdown;

                if (breakdownToShow.length > 0) {
                    breakdownToShow.forEach(entity => {
                        const accounts = entity.accounts || [];
                        html += `
                            <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden mb-6">
                                <div class="shrink-0 p-4 border-b border-slate-100 bg-slate-50/50">
                                    <h3 class="text-sm font-bold text-slate-800">${entity.entity_name} <span class="text-[10px] text-slate-400">— Analisis Internal</span></h3>
                                    <span class="text-[10px] text-slate-400">${entity.disclaimer}</span>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-sm text-slate-600" data-readonly-table="Neraca Saldo per entitas: saldo turunan dari buku besar, dihitung ulang setiap kali.">
                                        <thead>
                                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                                <th class="px-4 py-3">Kode</th>
                                                <th class="px-4 py-3">Nama Akun</th>
                                                <th class="px-4 py-3">Tipe</th>
                                                <th class="px-4 py-3 text-right">Debit</th>
                                                <th class="px-4 py-3 text-right">Kredit</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">`;

                        if (accounts.length === 0) {
                            html += '<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Tidak ada data.</td></tr>';
                        } else {
                            accounts.forEach(a => {
                                const isDebit = a.normal_balance === 'debit';
                                html += `<tr class="hover:bg-slate-50/50">
                                    <td class="px-4 py-2.5 text-xs font-mono font-bold text-slate-500">${a.code}</td>
                                    <td class="px-4 py-2.5 text-xs font-bold text-slate-700">${a.name}</td>
                                    <td class="px-4 py-2.5 text-xs text-slate-500">${a.type}</td>
                                    <td class="px-4 py-2.5 text-right text-xs ${isDebit ? 'font-bold text-rose-600' : 'text-slate-400'}">${isDebit ? formatRp(a.balance) : '-'}</td>
                                    <td class="px-4 py-2.5 text-right text-xs ${!isDebit ? 'font-bold text-emerald-600' : 'text-slate-400'}">${!isDebit ? formatRp(a.balance) : '-'}</td>
                                </tr>`;
                            });
                        }

                        html += `</tbody>
                                            <tfoot class="bg-slate-50 border-t border-slate-200">
                                                <tr class="text-xs text-slate-500 italic">
                                                    <td colspan="5" class="px-4 py-3">Analisis internal per gudang — kolom tidak dimaksudkan seimbang. Angka resmi: tabel konsolidasi di atas.</td>
                                                </tr>
                                            </tfoot>
                                    </table>
                                </div>
                            </div>`;
                    });
                }

                container.innerHTML = html || '<div class="p-6 text-center text-slate-400">Tidak ada data entitas.</div>';
            } catch (e) {
                container.innerHTML = '<div class="p-6 text-center text-rose-500">Gagal memuat Neraca Saldo.</div>';
                console.error('Load neraca saldo fail:', e);
            }
        }

        // Load Laporan SPT
        async function loadLaporanSPT() {
            const container = document.getElementById('spt-container');
            if (!container) return;

            container.innerHTML = '<div class="p-6 text-center text-slate-400">Memuat...</div>';

            const entityId = document.getElementById('entity-spt')?.value || '';
            const year = new Date().getFullYear();

            try {
                const res = await fetch(`/api/accounting/tax-report?entity_id=${entityId}&year=${year}`);
                const data = await res.json();
                const entities = data.entities || [];

                let html = '';

                // Summary Cards — VAT is company-level, use top-level fields (not summed per entity)
                let allOmzet = 0, allPembelian = 0;
                entities.forEach(e => {
                    allOmzet += e.year_total_omzet;
                    allPembelian += e.year_total_pembelian;
                });
                let allPpnTerutang = data.ppn_terutang || 0;
                let allPpnMasukan = data.ppn_masukan || 0;

                html += `
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                        <div class="bg-white border border-slate-100 rounded-2xl p-4 shadow-sm">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">Total Omset ${year}</span>
                            <div class="text-lg font-extrabold text-emerald-600 mt-1">${formatRp(allOmzet)}</div>
                        </div>
                        <div class="bg-white border border-slate-100 rounded-2xl p-4 shadow-sm">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">Total Pembelian ${year}</span>
                            <div class="text-lg font-extrabold text-slate-800 mt-1">${formatRp(allPembelian)}</div>
                        </div>
                        <div class="bg-white border border-slate-100 rounded-2xl p-4 shadow-sm">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">PPN Terutang (11%)</span>
                            <div class="text-lg font-extrabold text-rose-600 mt-1">${formatRp(allPpnTerutang)}</div>
                        </div>
                        <div class="bg-white border border-slate-100 rounded-2xl p-4 shadow-sm">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">PPN Masukan (11%)</span>
                            <div class="text-lg font-extrabold text-emerald-600 mt-1">${formatRp(allPpnMasukan)}</div>
                        </div>
                    </div>`;

                entities.forEach(entity => {
                    const monthly = entity.monthly || [];
                    // Note: VAT (PPN) is company-level, shown in summary cards above.
                    // Per-warehouse PPN columns are intentionally "—" to avoid
                    // repeating the same company number on every warehouse row.
                    html += `
                        <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                            <div class="p-4 border-b border-slate-100 bg-slate-50/50">
                                <h3 class="text-sm font-bold text-slate-800">${entity.entity_name} - Tahun ${entity.year}</h3>
                                <span class="text-[10px] text-slate-400">PPN dilaporkan perusahaan (lihat kartu ringkasan di atas)</span>
                                <span class="ml-2 text-[10px] font-bold ${entity.is_pkp === false ? 'text-amber-600' : 'text-emerald-700'}">${entity.is_pkp === false ? 'Non-PKP: tidak memungut PPN' : 'PKP: PPN keluaran entitas ' + formatRp(entity.ppn_keluaran_entitas || 0)}</span>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-sm text-slate-600" data-readonly-table="Laporan SPT per entitas: omset/Pembelian turunan transaksi per gudang, PPN perusahaan.">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                            <th class="px-4 py-3">Bulan</th>
                                            <th class="px-4 py-3 text-right">Omset</th>
                                            <th class="px-4 py-3 text-right">Pembelian</th>
                                            <th class="px-4 py-3 text-right">PPN Omset</th>
                                            <th class="px-4 py-3 text-right">PPN Pembelian</th>
                                            <th class="px-4 py-3 text-right">Selisih PPN</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">`;

                    monthly.forEach(m => {
                        html += `<tr class="hover:bg-slate-50/50">
                            <td class="px-4 py-2.5 text-xs font-bold text-slate-700">${m.month_name}</td>
                            <td class="px-4 py-2.5 text-right text-xs text-slate-700">${formatRp(m.omzet)}</td>
                            <td class="px-4 py-2.5 text-right text-xs text-slate-700">${formatRp(m.pembelian)}</td>
                            <td class="px-4 py-2.5 text-right text-xs text-slate-400">—</td>
                            <td class="px-4 py-2.5 text-right text-xs text-slate-400">—</td>
                            <td class="px-4 py-2.5 text-right text-xs text-slate-400">—</td>
                        </tr>`;
                    });

                    html += `</tbody>
                                    <tfoot class="bg-slate-50 border-t-2 border-slate-200 font-bold text-xs">
                                        <tr class="text-slate-800">
                                            <td class="px-4 py-3 uppercase">Total</td>
                                            <td class="px-4 py-3 text-right">${formatRp(entity.year_total_omzet)}</td>
                                            <td class="px-4 py-3 text-right">${formatRp(entity.year_total_pembelian)}</td>
                                            <td class="px-4 py-3 text-right text-slate-400">—</td>
                                            <td class="px-4 py-3 text-right text-slate-400">—</td>
                                            <td class="px-4 py-3 text-right text-slate-400">—</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>`;
                });

                container.innerHTML = html || '<div class="p-6 text-center text-slate-400">Tidak ada data.</div>';
            } catch (e) {
                container.innerHTML = '<div class="p-6 text-center text-rose-500">Gagal memuat data SPT.</div>';
                console.error('Load SPT fail:', e);
            }
        }

        // Load Saldo Awal & Modal
        async function loadSaldoAwal() {
            const container = document.getElementById('saldo-awal-container');
            if (!container) return;

            container.innerHTML = '<div class="p-6 text-center text-slate-400">Memuat...</div>';

            const entityId = document.getElementById('entity-saldo')?.value || '';

            try {
                const res = await fetch(`/api/accounting/initial-balance?entity_id=${entityId}`);
                const data = await res.json();

                let html = '';

                if (entityId) {
                    // Internal scope — single entity
                    html += buildSaldoAwalBlock(data, true);
                } else {
                    // Consolidated scope — konsolidasi dulu, lalu rincian per gudang
                    html += `
                        <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden mb-6">
                            <div class="shrink-0 p-4 border-b border-slate-100 bg-slate-50/50">
                                <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Saldo Awal Konsolidasi</h3>
                            </div>
                            <div class="p-6">
                    `;

                    // Konsolidasi cards
                    html += buildSaldoAwalCards(data, false);

                    // Equity accounts (consolidated)
                    html += buildEquityAccounts(data.equity_accounts || []);

                    html += `</div></div>`;

                    // Internal breakdown per entity (secondary analysis)
                    const internalBreakdown = data.internal_breakdown || [];
                    internalBreakdown.forEach(entity => {
                        html += `
                            <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden mb-6">
                                <div class="shrink-0 p-4 border-b border-slate-100 bg-slate-50/50">
                                    <h3 class="text-sm font-bold text-slate-800">${entity.entity_name} <span class="text-[10px] text-slate-400">— Analisis Internal</span></h3>
                                    <span class="text-[10px] text-slate-400">${entity.disclaimer}</span>
                                </div>
                                <div class="p-6">
                        `;

                        html += buildSaldoAwalCards(entity, false);
                        html += buildEquityAccounts(entity.equity_accounts || []);

                        html += `</div></div>`;
                    });
                }

                container.innerHTML = html || '<div class="p-6 text-center text-slate-400">Tidak ada data.</div>';
            } catch (e) {
                container.innerHTML = '<div class="p-6 text-center text-rose-500">Gagal memuat data saldo awal.</div>';
                console.error('Load saldo awal fail:', e);
            }
        }

        function buildSaldoAwalCards(data, isInternal) {
            let html = '<div class="grid grid-cols-1 md:grid-cols-3 gap-6">';
            html += `
                <div class="bg-gradient-to-br from-emerald-50 to-emerald-100/50 rounded-2xl p-5 border border-emerald-200/50">
                    <span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wide">Nilai Persediaan</span>
                    <div class="text-xl font-extrabold text-emerald-800 mt-2 break-words">${formatRp(data.inventory_value || 0)}</div>
                    <p class="text-[10px] text-emerald-500 mt-1">Total stok aktif</p>
                </div>
                <div class="bg-gradient-to-br from-blue-50 to-blue-100/50 rounded-2xl p-5 border border-blue-200/50">
                    <span class="text-[10px] font-bold text-blue-600 uppercase tracking-wide">Estimasi Kas</span>
                    <div class="text-xl font-extrabold text-blue-800 mt-2 break-words">${formatRp(data.cash_bank_balance || 0)}</div>
                    <p class="text-[10px] text-blue-500 mt-1">Saldo kas & bank (buku besar)</p>
                </div>
                <div class="bg-gradient-to-br from-indigo-50 to-indigo-100/50 rounded-2xl p-5 border border-indigo-200/50">
                    <span class="text-[10px] font-bold text-indigo-600 uppercase tracking-wide">Estimasi Modal</span>
                    <div class="text-xl font-extrabold text-indigo-800 mt-2 break-words">${formatRp(data.estimated_net_worth || 0)}</div>
                    <p class="text-[10px] text-indigo-500 mt-1">Aset dikurangi kewajiban</p>
                </div>
            `;
            html += '</div>';
            return html;
        }

        function buildEquityAccounts(accounts) {
            if (!accounts || accounts.length === 0) {
                return '<div class="text-[10px] text-slate-400">Tidak ada akun ekuitas.</div>';
            }
            let html = '<div class="border-t border-slate-100 p-4"><h4 class="text-xs font-bold text-slate-600 uppercase tracking-wide mb-3">Akun Modal / Ekuitas</h4><div class="grid grid-cols-1 gap-2">';
            accounts.forEach(a => {
                html += `<div class="flex justify-between items-center gap-3 px-4 py-2 bg-slate-50 rounded-xl">
                    <span class="min-w-0 break-words text-xs font-semibold text-slate-700">[${a.code}] ${a.name}</span>
                    <span class="shrink-0 text-xs font-bold text-indigo-600">${a.normal_balance === 'credit' ? 'Kredit' : 'Debit'}</span>
                </div>`;
            });
            html += '</div></div>';
            return html;
        }

        function buildSaldoAwalBlock(data, isInternal) {
            let html = '<div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">';
            html += `<div class="shrink-0 p-4 border-b border-slate-100 bg-slate-50/50">
                <h3 class="text-sm font-bold text-slate-800">${data.entity_name || 'Entitas'}</h3>
            </div>`;
            html += `<div class="p-6">`;
            html += buildSaldoAwalCards(data, isInternal);
            html += buildEquityAccounts(data.equity_accounts || []);
            html += `</div></div>`;
            return html;
        }

        // Load entity selects when accounting tab is shown
        const origSwitchTab = window.switchTab;
        window.switchTab = function(tabName) {
            origSwitchTab(tabName);
            if (tabName === 'akuntansi') {
                loadEntitySelects();
                switchSubTab('buku-besar');
            }
        };
    </script>
    @include('partials.footer-scripts')
</body>
</html>
