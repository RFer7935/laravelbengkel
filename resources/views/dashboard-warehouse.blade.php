@include('partials.head', ['title' => 'Dasbor Gudang - Bengkel Pro'])
<style>
    body.modal-open aside,
    body.modal-open main {
        filter: blur(8px) brightness(0.85) !important;
        transition: filter 0.2s ease;
        pointer-events: none;
        user-select: none;
    }
</style>
<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-universal', ['active' => 'dasbor'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-warehouse')
        @include('partials.announcement-banner')

        <div class="p-6 space-y-6">
            <!-- ═══ STATS ROW ═══ -->
            <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white border border-slate-100 rounded-2xl p-5">
                    <span class="text-[10px] font-bold text-slate-400 tracking-wide uppercase">Total Suku Cadang</span>
                    <div class="flex items-baseline gap-1 mt-1">
                        <span id="stat-total-sparepart" class="text-2xl font-extrabold text-slate-800">--</span>
                        <span class="text-[10px] font-semibold text-slate-400">item</span>
                    </div>
                </div>
                <div class="bg-white border border-slate-100 rounded-2xl p-5">
                    <span class="text-[10px] font-bold text-slate-400 tracking-wide uppercase">Stok Rendah</span>
                    <div class="flex items-baseline gap-1 mt-1">
                        <span id="stat-stok-rendah" class="text-2xl font-extrabold text-slate-800">--</span>
                        <span class="text-[10px] font-semibold text-slate-400">item</span>
                    </div>
                </div>
                <div class="bg-white border border-slate-100 rounded-2xl p-5">
                    <span class="text-[10px] font-bold text-slate-400 tracking-wide uppercase">Lokasi Rak Terisi</span>
                    <span id="stat-rack-filled" class="text-2xl font-extrabold text-slate-800 mt-1 block">--/--</span>
                    <div class="w-full bg-slate-100 rounded-full h-1.5 mt-2 overflow-hidden">
                        <div id="rack-bar" class="bg-emerald-600 h-1.5 rounded-full" style="width:0%"></div>
                    </div>
                </div>
                <div class="bg-white border border-slate-100 rounded-2xl p-5">
                    <span class="text-[10px] font-bold text-slate-400 tracking-wide uppercase">Total Nilai Stok</span>
                    <span id="stat-total-value" class="text-2xl font-extrabold text-slate-800 mt-1 block">--</span>
                </div>
            </section>

            <!-- ═══ 4-IN-1 TAB SYSTEM ═══ -->
            <div class="flex gap-1 bg-slate-100 rounded-xl p-1 w-fit flex-wrap">
                <button onclick="switchWarehouseTab('cari')" id="wh-tab-cari" class="flex items-center gap-2 px-4 py-2.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-800 shadow-sm cursor-pointer">
                    <svg class="w-4 h-4 text-emerald-700" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
                    <span>Cari Barang</span>
                </button>
                <button onclick="switchWarehouseTab('pindah')" id="wh-tab-pindah" class="flex items-center gap-2 px-4 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-700 cursor-pointer">
                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 7.5h-.75A2.25 2.25 0 0 0 4.5 9.75v7.5a2.25 2.25 0 0 0 2.25 2.25h7.5a2.25 2.25 0 0 0 2.25-2.25v-.75M9 15l3-3m0 0l3 3m-3-3v8.25m-3-12.75h7.5a2.25 2.25 0 0 1 2.25 2.25v7.5a2.25 2.25 0 0 1-2.25 2.25H15"/></svg>
                    <span>Perpindahan Stok</span>
                </button>
                <button onclick="switchWarehouseTab('terima')" id="wh-tab-terima" class="flex items-center gap-2 px-4 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-700 cursor-pointer">
                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 3.75H6.912a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H15M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859M12 3v8.25m0 0-3-3m3 3 3-3"/></svg>
                    <span>Penerimaan Barang</span>
                </button>
                <button onclick="switchWarehouseTab('bundling')" id="wh-tab-bundling" class="flex items-center gap-2 px-4 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-700 cursor-pointer">
                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.25v8.25a1.5 1.5 0 0 1-1.5 1.5H4.5a1.5 1.5 0 0 1-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 1 0 9.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1 1 14.625 7.5H12m0 0v11.25"/></svg>
                    <span>Paket Bundling</span>
                </button>
            </div>

            <!-- ═══════════════════════════════════════ -->
            <!-- TAB 1: CARI BARANG (SEARCH)            -->
            <!-- ═══════════════════════════════════════ -->
            <div id="wh-panel-cari" class="space-y-4">
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                    <div class="flex items-center gap-3">
                        <div class="relative flex-1">
                            <svg class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
                            <input type="text" id="search-input" oninput="debouncedSearch();debouncedAutocomplete()" onkeydown="handleAutocompleteKey(event)" onfocus="showAutocompleteDropdown()" placeholder="Cari nama item, kode, barcode, atau kata kunci..." class="w-full pl-11 pr-4 py-3 bg-slate-50 border-0 rounded-xl text-sm font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500" autocomplete="off">
                            <!-- Autocomplete Dropdown (Revisi #12) -->
                            <div id="autocomplete-dropdown" class="hidden absolute left-0 right-0 top-full mt-1 bg-white border border-slate-200 rounded-xl shadow-xl z-50 max-h-80 overflow-y-auto">
                            </div>
                        </div>
                        <button onclick="clearSearch()" class="px-4 py-3 text-xs font-bold text-slate-500 hover:text-slate-700 bg-slate-50 rounded-xl hover:bg-slate-100 transition-all">Reset</button>
                    </div>
                </div>

                <!-- Results Grid -->
                <div id="search-results" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div class="col-span-full text-center py-12 text-slate-400 text-sm font-medium">Hasil pencarian akan tampil di sini</div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════ -->
            <!-- TAB 2: PERPINDAHAN STOK (UNIFIED)      -->
            <!-- ═══════════════════════════════════════ -->
            <div id="wh-panel-pindah" class="hidden space-y-4">
                <!-- Movement Type Selector -->
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                    <div class="flex flex-wrap gap-2 mb-4">
                        <button onclick="selectMovement('in')" id="mv-in" class="px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all border-emerald-600 bg-emerald-50 text-emerald-800">Item Masuk</button>
                        <button onclick="selectMovement('out')" id="mv-out" class="px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all border-slate-200 text-slate-500 hover:border-slate-300">Item Keluar</button>
                        <button onclick="selectMovement('transfer')" id="mv-transfer" class="px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all border-slate-200 text-slate-500 hover:border-slate-300">Pindah Gudang</button>
                        <button onclick="selectMovement('opname')" id="mv-opname" class="px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all border-slate-200 text-slate-500 hover:border-slate-300">Stock Opname</button>
                        <button onclick="selectMovement('move_rack')" id="mv-move_rack" class="px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all border-slate-200 text-slate-500 hover:border-slate-300">Pindah Rak</button>
                    </div>

                    <!-- Form Fields -->
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4" id="mv-form-fields">
                        <!-- Product -->
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Produk</label>
                            <select id="mv-product" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                                <option value="">-- Pilih --</option>
                            </select>
                        </div>
                        <!-- Quantity -->
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Jumlah</label>
                            <input type="number" id="mv-qty" value="1" min="0.0001" step="1" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
                        </div>
                        <!-- From Warehouse (hidden by default) -->
                        <div id="mv-from-entity-wrap" class="hidden">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Dari Gudang</label>
                            <select id="mv-from-warehouse" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        </div>
                        <!-- To Warehouse -->
                        <div id="mv-to-entity-wrap">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Ke Gudang</label>
                            <select id="mv-to-warehouse" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        </div>
                        <!-- From Rack -->
                        <div id="mv-from-rack-wrap" class="hidden">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Dari Rak</label>
                            <select id="mv-from-rack" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        </div>
                        <!-- To Rack -->
                        <div id="mv-to-rack-wrap">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Ke Rak</label>
                            <select id="mv-to-rack" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        </div>
                        <!-- Price (for 'in') -->
                        <div id="mv-price-wrap" class="hidden">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Harga Beli</label>
                            <input type="number" id="mv-price" value="0" min="0" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
                        </div>
                        <!-- Notes -->
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Catatan</label>
                            <input type="text" id="mv-notes" placeholder="Opsional" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-medium text-slate-700 placeholder-slate-400 focus:outline-none focus:border-emerald-600">
                        </div>
                        <!-- Submit -->
                        <div class="flex items-end">
                            <button onclick="submitStockMove()" class="w-full bg-emerald-700 hover:bg-emerald-800 text-white font-bold py-2.5 px-4 rounded-xl text-xs transition-all">Proses</button>
                        </div>
                    </div>
                </div>

                <!-- Movement History Table -->
                <div class="bg-white border border-slate-100 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 flex justify-between items-center">
                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Riwayat Perpindahan</h3>
                        <div class="flex items-center gap-3">
                            <span class="text-[10px] text-slate-400 font-semibold" id="mv-count">0</span>
                            <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('mv-history-body').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                                class="px-2.5 py-1 rounded-lg text-[10px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                                Salin Tabel
                            </button>
                        </div>
                    </div>
                    <div class="overflow-x-auto max-h-64 overflow-y-auto">
                        <table class="w-full text-left text-[11px] text-slate-600" data-readonly-table="Riwayat Perpindahan Rak diambil dari AuditLog (log), sama seperti warehouse/rack.blade.php -- mengedit histori mengalahkan tujuannya sebagai jejak audit.">
                            <thead class="sticky top-0 bg-slate-50"><tr class="border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                                <th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Aksi</th><th class="px-4 py-3">Produk</th><th class="px-4 py-3">Aktor</th>
                            </tr></thead>
                            <tbody id="mv-history-body" class="divide-y divide-slate-50">
                                <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════ -->
            <!-- TAB 3: PENERIMAAN BARANG (BATCH)       -->
            <!-- ═══════════════════════════════════════ -->
            <div id="wh-panel-terima" class="hidden space-y-4">
                <!-- Header Info -->
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm space-y-4">
                    <div class="flex items-center gap-2 border-b border-slate-100 pb-3">
                        <svg class="w-5 h-5 text-emerald-700" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                        <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Input Bon Penerimaan</h2>
                    </div>

                    <!-- Bon Info Row -->
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">No. Bon</label>
                            <input type="text" id="tr-receipt" placeholder="Otomatis" class="w-full bg-slate-100 border-0 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-600 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Supplier</label>
                            <select id="tr-supplier" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold focus:outline-none focus:border-emerald-600"><option value="">-- Pilih --</option></select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Gudang</label>
                            <div class="flex gap-1 flex-wrap" id="tr-warehouses"></div>
                            <input type="hidden" id="tr-warehouse-id" value="">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Tanggal</label>
                            <input type="date" id="tr-date" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold focus:outline-none focus:border-emerald-600">
                        </div>
                    </div>

                    <!-- Photo Upload -->
                    <div class="flex items-center gap-4">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider">Foto Bon Fisik</label>
                        <label class="cursor-pointer inline-flex items-center gap-1.5 px-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition-all">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-slate-500"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0c-.693.047-1.33.435-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0ZM18.75 10.5h.008v.008h-.008V10.5Z" /></svg>
                            <span>Pilih Foto</span>
                            <input type="file" id="tr-photo" accept="image/*" class="hidden" onchange="previewReceiptPhoto(event)">
                        </label>
                        <span id="tr-photo-name" class="text-[11px] text-slate-400"></span>
                        <img id="tr-photo-preview" class="hidden w-16 h-16 object-cover rounded-lg border">
                    </div>

                    <!-- Excel Import -->
                    <div class="flex items-center gap-4 pt-2 border-t border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Import Excel</span>
                        <label class="cursor-pointer inline-flex items-center gap-1.5 px-4 py-2 bg-blue-50 border border-blue-200 rounded-xl text-xs font-bold text-blue-700 hover:bg-blue-100 transition-all">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-blue-600"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m6.75 12-3-3m0 0-3 3m3-3v6m-1.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /></svg>
                            <span>Pilih File Excel</span>
                            <input type="file" id="tr-excel" accept=".xlsx,.xls,.csv" class="hidden" onchange="importExcel(event)">
                        </label>
                        <span id="tr-excel-name" class="text-[11px] text-slate-400"></span>
                        <a href="#" onclick="downloadTemplate()" class="text-[11px] font-bold text-emerald-700 hover:underline">Download Template</a>
                    </div>
                </div>

                <!-- Batch Items Table -->
                <div class="bg-white border border-slate-100 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 flex justify-between items-center">
                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Daftar Item</h3>
                        <span class="text-[10px] text-slate-400 font-semibold" id="tr-item-count">0 item</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-[11px] text-slate-600" data-readonly-table="Form input baris item penerimaan yang sedang dibuat (belum submit), bukan tabel data -- lihat warehouse/receiving.blade.php untuk alasan lengkap kenapa item yang sudah tersimpan tidak diedit di sini.">
                            <thead class="bg-slate-50"><tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                                <th class="px-3 py-3 w-8">No</th>
                                <th class="px-3 py-3">Kode Item</th>
                                <th class="px-3 py-3">Keterangan</th>
                                <th class="px-3 py-3">Jenis</th>
                                <th class="px-3 py-3 text-right">Pesanan</th>
                                <th class="px-3 py-3 text-right">Jumlah</th>
                                <th class="px-3 py-3">Satuan</th>
                                <th class="px-3 py-3 text-right">Harga</th>
                                <th class="px-3 py-3 text-right">Pot (%)</th>
                                <th class="px-3 py-3 text-right">Total</th>
                                <th class="px-3 py-3 w-8"></th>
                            </tr></thead>
                            <tbody id="tr-items-tbody" class="divide-y divide-slate-50">
                                <tr id="tr-row-prototype" class="hidden">
                                    <td class="px-3 py-2 text-slate-400 tr-no"></td>
                                    <td class="px-3 py-2"><select class="tr-prod w-32 bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[11px] font-semibold" onchange="updateTrRow(this)"></select></td>
                                    <td class="px-3 py-2"><input type="text" class="tr-desc w-32 bg-slate-50 border-0 rounded-lg px-2 py-1.5 text-[11px]" placeholder="Opsional"></td>
                                    <td class="px-3 py-2"><select class="tr-type w-20 bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[11px]"><option value="produk">Produk</option><option value="jasa">Jasa</option></select></td>
                                    <td class="px-3 py-2"><input type="number" class="tr-order w-20 bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[11px] font-bold text-right" value="0" min="0"></td>
                                    <td class="px-3 py-2"><input type="number" class="tr-qty w-20 bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[11px] font-bold text-right" value="1" min="0.0001" step="1" oninput="calcTrRowTotal(this)"></td>
                                    <td class="px-3 py-2"><select class="tr-unit w-20 bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[11px]"></select></td>
                                    <td class="px-3 py-2"><input type="number" class="tr-price w-24 bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[11px] font-bold text-right" value="0" min="0" oninput="calcTrRowTotal(this)"></td>
                                    <td class="px-3 py-2"><input type="number" class="tr-disc w-16 bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[11px] font-bold text-right" value="0" min="0" max="100" oninput="calcTrRowTotal(this)"></td>
                                    <td class="px-3 py-2 text-right"><span class="tr-total text-[11px] font-bold text-slate-800">Rp 0</span></td>
                                    <td class="px-3 py-2 text-right">
                                        <div class="flex items-center gap-1 justify-end">
                                            <button type="button" title="Pindah Atas" onclick="moveTrRowUp(this)" class="p-1 text-slate-400 hover:text-slate-800 transition-colors text-[10px]">▲</button>
                                            <button type="button" title="Pindah Bawah" onclick="moveTrRowDown(this)" class="p-1 text-slate-400 hover:text-slate-800 transition-colors text-[10px]">▼</button>
                                            <button type="button" title="Quick Edit Master Data" onclick="quickEditTrProduct(this)" class="p-1 text-slate-400 hover:text-emerald-700 transition-colors">
                                                 <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" /></svg>
                                             </button>
                                            <button type="button" title="Hapus Baris" onclick="removeTrRow(this)" class="p-1 text-slate-400 hover:text-rose-600 transition-colors text-sm">&times;</button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-5 py-3 border-t border-slate-100 flex items-center justify-between">
                        <button onclick="addTrRow()" class="px-4 py-2 text-xs font-bold text-emerald-700 hover:bg-emerald-50 rounded-xl transition-all">+ Tambah Baris</button>
                        <div class="text-xs font-bold text-slate-700">Grand Total: <span id="tr-grand-total">Rp 0</span></div>
                    </div>
                </div>

                <!-- Submit -->
                <div class="flex justify-end gap-3">
                    <button onclick="cancelReceiving()" class="px-6 py-3 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition-all">Batal</button>
                    <button onclick="submitReceiving()" class="px-8 py-3 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-xl text-xs shadow-md transition-all">Simpan Penerimaan</button>
                </div>

                <!-- Recent Receivings -->
                <div class="bg-white border border-slate-100 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 flex justify-between items-center">
                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Riwayat Penerimaan</h3>
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('tr-history-body').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-2.5 py-1 rounded-lg text-[10px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                    <div class="overflow-x-auto max-h-64 overflow-y-auto">
                        <table class="w-full text-left text-[11px] text-slate-600" data-readonly-table="Riwayat Penerimaan: header GoodsReceiving yang sudah tersimpan, tidak punya endpoint update -- sama alasan dengan warehouse/receiving.blade.php.">
                            <thead class="sticky top-0 bg-slate-50"><tr class="border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                                <th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">No. Bon</th><th class="px-4 py-3">Supplier</th><th class="px-4 py-3">Item</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Aksi</th>
                            </tr></thead>
                            <tbody id="tr-history-body" class="divide-y divide-slate-50"><tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════ -->
            <!-- TAB 4: PAKET BUNDLING (Revisi #10)     -->
            <!-- ═══════════════════════════════════════ -->
            <div id="wh-panel-bundling" class="hidden space-y-4">
                <!-- Search Bundling -->
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                    <div class="flex items-center gap-3">
                        <div class="relative flex-1">
                            <svg class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
                            <input type="text" id="bundling-search-input" oninput="filterBundlings()" placeholder="Cari paket bundling..." class="w-full pl-11 pr-4 py-3 bg-slate-50 border-0 rounded-xl text-sm font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        </div>
                        <span id="bundling-count" class="text-xs font-bold text-slate-400">0 paket</span>
                    </div>
                </div>

                <!-- Bundling Grid -->
                <div id="bundling-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div class="col-span-full text-center py-12 text-slate-400 text-sm font-medium">Memuat paket bundling...</div>
                </div>
            </div>

            </div>
        </div>
    </main>

    <!-- ══════════════════════════════════════════════ -->
    <!--  GLOBAL MODALS (Placed outside <main> for 100% full screen blur including sidebar) -->
    <!-- ══════════════════════════════════════════════ -->

    <!-- 1. Product Detail Modal -->
    <div id="product-detail-modal" class="fixed inset-0 z-[9990] hidden bg-slate-900/70 flex items-center justify-center p-4" style="-webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);" onclick="if(event.target===this)closeProductDetail()">
        <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[90vh] overflow-y-auto shadow-2xl relative animate-in fade-in zoom-in-95 duration-200" onclick="event.stopPropagation()">
            <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between z-10">
                <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider" id="detail-title">Detail Produk</h3>
                <button onclick="closeProductDetail()" class="p-1.5 hover:bg-slate-100 rounded-lg transition-all text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
            </div>
            <div class="p-6 space-y-5" id="detail-content"></div>
        </div>
    </div>

    <!-- 2. Image Preview Modal (Popup Foto Rak / Gudang) -->
    <div id="image-preview-modal" class="fixed inset-0 z-[9999] hidden bg-slate-900/70 flex items-center justify-center p-4" style="-webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);" onclick="if(event.target===this)closeImagePreviewModal()">
        <div class="w-full max-w-lg bg-white rounded-3xl border border-slate-100 shadow-2xl p-6 relative animate-in fade-in zoom-in-95 duration-200" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3 mb-4">
                <h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-wide" id="image-preview-title">Gambar Rak / Gudang</h4>
                <button onclick="closeImagePreviewModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
            </div>
            <div class="flex justify-center items-center bg-slate-50 rounded-2xl p-2 border border-slate-200/80 min-h-[250px]">
                <img id="image-preview-img" src="" class="max-h-[65vh] w-auto object-contain rounded-xl shadow-sm">
            </div>
            <div class="mt-4 flex justify-end">
                <button onclick="closeImagePreviewModal()" class="px-5 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-xl transition-all cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

    <!-- 3. Bundling Edit Modal -->
    <div id="bundling-edit-modal" class="fixed inset-0 z-[9990] hidden bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4" onclick="if(event.target===this)closeBundlingEditModal()">
        <div class="bg-white rounded-2xl max-w-xl w-full max-h-[85vh] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
            <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between z-10">
                <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Edit Paket Bundling</h3>
                <button onclick="closeBundlingEditModal()" class="p-1.5 hover:bg-slate-100 rounded-lg transition-all text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <div class="p-6 space-y-5">
                <input type="hidden" id="be-bundle-id">
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Nama Paket</label>
                    <input type="text" id="be-name" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Komponen</label>
                    <div id="be-components" class="space-y-2"></div>
                    <button onclick="addBundleComponentRow()" class="mt-2 text-xs font-bold text-emerald-700 hover:bg-emerald-50 px-3 py-1.5 rounded-lg transition-all">+ Tambah Komponen</button>
                </div>
                <div class="flex justify-end gap-3 pt-3 border-t border-slate-100">
                    <button onclick="closeBundlingEditModal()" class="px-5 py-2.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button onclick="saveBundleEdit()" class="px-6 py-2.5 bg-[#006341] hover:bg-[#005034] text-white font-bold rounded-xl text-xs shadow-md transition-all cursor-pointer">Simpan Perubahan</button>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Product Log Modal for Warehouse (Revisi #18) -->
    <div id="wh-product-log-modal" class="fixed inset-0 z-[9990] hidden bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4" onclick="if(event.target===this)closeWhLogModal()">
        <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[85vh] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
            <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between z-10">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Riwayat Aktivitas Produk</h3>
                    <p class="text-xs text-slate-500 font-medium mt-0.5" id="wh-log-subtitle">Produk</p>
                </div>
                <button onclick="closeWhLogModal()" class="p-1.5 hover:bg-slate-100 rounded-lg transition-all text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <div id="wh-log-list" class="px-6 py-4 space-y-0">
                <div class="text-center text-sm text-slate-400 py-8">Memuat riwayat...</div>
            </div>
        </div>
    </div>

    <!-- 5. Quick Edit Product Master Modal (Revisi #24) -->
    <div id="quick-edit-product-modal" class="fixed inset-0 z-[9990] hidden bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4" onclick="if(event.target===this)closeQuickEditProductModal()">
        <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-wide">Edit Master Data dari Pesanan</h4>
                <button onclick="closeQuickEditProductModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer text-xl font-bold">&times;</button>
            </div>
            <form onsubmit="saveQuickEditProduct(event)" class="space-y-4">
                <input type="hidden" id="quick-edit-prod-id" value="">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Produk</label>
                    <input type="text" id="quick-edit-prod-name" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Kode Barcode / SKU</label>
                    <input type="text" id="quick-edit-prod-sku" placeholder="Misal: BRG-001" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Supplier Produk</label>
                    <select id="quick-edit-prod-supplier" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:bg-white">
                        <option value="">-- Tanpa Supplier --</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Harga Modal (HPP)</label>
                    <input type="number" id="quick-edit-prod-hpp" min="0" step="1" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeQuickEditProductModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Simpan Master Data</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 6. Koreksi Penerimaan Barang Modal -->
    <div id="receiving-correction-modal" class="fixed inset-0 z-[9990] hidden bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4" onclick="if(event.target===this)closeReceivingCorrectionModal()">
        <div class="bg-white rounded-2xl max-w-4xl w-full max-h-[85vh] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
            <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between z-10">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Koreksi Penerimaan Barang</h3>
                    <p class="text-xs text-slate-500 font-medium mt-0.5">No. Bon: <span id="rc-receipt-number">-</span></p>
                </div>
                <button onclick="closeReceivingCorrectionModal()" class="p-1.5 hover:bg-slate-100 rounded-lg transition-all text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <div class="px-6 py-3 text-[11px] text-slate-500 bg-amber-50 border-b border-amber-100">
                Perubahan Qty bersifat <b>delta</b> (tambah/kurang dari nilai saat ini), bukan menimpa. Untuk pindah rak, gunakan menu Pindah Rak.
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[11px] text-slate-600"
                       data-readonly-table="Setiap baris sudah punya jalur koreksi sendiri yang benar: input delta/harga/diskon/batch + tombol Simpan (saveReceivingItemCorrection) mengirim PATCH /api/warehouse/receiving-item/{id} sebagai satu payload gabungan berbasis DELTA (qty ditambah/dikurangi dari nilai saat ini, bukan ditimpa). Mekanisme click-to-edit generik mengirim {field: value} PUT per-kolom ke /resource/{id} dan mengasumsikan nilai final, bukan delta -- memakainya di sini akan menabrak semantik delta yang sudah benar.">
                    <thead class="bg-slate-50"><tr class="border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                        <th class="px-3 py-3">Produk</th>
                        <th class="px-3 py-3 text-center">Qty (Delta)</th>
                        <th class="px-3 py-3 text-center">Harga Beli</th>
                        <th class="px-3 py-3 text-center">Disc 1 (%)</th>
                        <th class="px-3 py-3 text-center">Disc 2 (%)</th>
                        <th class="px-3 py-3 text-center">Kode Batch</th>
                        <th class="px-3 py-3 text-center">Aksi</th>
                    </tr></thead>
                    <tbody id="rc-items-body"><tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
    // ══════════════════════════════════════════════
    //  STATE
    // ══════════════════════════════════════════════
    let products = [], suppliers = [], warehouses = [], rackLocations = [], units = [];
    let searchTimer;

    window.switchWarehouseTab = function(tab) {
        ['cari','pindah','terima','bundling'].forEach(t => {
            const panel = document.getElementById('wh-panel-' + t);
            const tabBtn = document.getElementById('wh-tab-' + t);
            if (panel) panel.classList.add('hidden');
            if (tabBtn) {
                tabBtn.className = 'flex items-center gap-2 px-4 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-700 cursor-pointer';
                const svg = tabBtn.querySelector('svg');
                if (svg) svg.className = 'w-4 h-4 text-slate-400';
            }
        });
        const activePanel = document.getElementById('wh-panel-' + tab);
        const activeBtn = document.getElementById('wh-tab-' + tab);
        if (activePanel) activePanel.classList.remove('hidden');
        if (activeBtn) {
            activeBtn.className = 'flex items-center gap-2 px-4 py-2.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-800 shadow-sm cursor-pointer';
            const svg = activeBtn.querySelector('svg');
            if (svg) svg.className = 'w-4 h-4 text-emerald-700';
        }
        if (tab === 'bundling') loadBundlesWarehouse();
    };
    window.warehouseBundlings = [];
    window.loadBundlesWarehouse = async function() {
        const grid = document.getElementById('bundling-grid');
        grid.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm font-medium">Memuat paket bundling...</div>';

        try {
            const res = await fetch('/api/bundles');
            window.warehouseBundlings = await res.json();
            renderBundlesWarehouse(window.warehouseBundlings);
        } catch (e) {
            console.error(e);
            grid.innerHTML = '<div class="col-span-full text-center py-12 text-red-500 text-sm font-medium">Gagal memuat paket bundling.</div>';
        }
    };

    window.filterBundlings = function() {
        const q = document.getElementById('bundling-search-input').value.toLowerCase().trim();
        if (!window.warehouseBundlings) return;

        const filtered = window.warehouseBundlings.filter(b =>
            (b.name && b.name.toLowerCase().includes(q)) ||
            (b.product && b.product.sku && b.product.sku.toLowerCase().includes(q)) ||
            (b.components && b.components.some(c => c.component_product && c.component_product.name.toLowerCase().includes(q)))
        );
        renderBundlesWarehouse(filtered);
    };

    window.renderBundlesWarehouse = function(list) {
        const grid = document.getElementById('bundling-grid');
        document.getElementById('bundling-count').textContent = list.length + ' paket';

        if (!list || list.length === 0) {
            grid.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm font-medium">Tidak ada paket bundling ditemukan.</div>';
            return;
        }

        grid.innerHTML = list.map(b => {
            const componentsHtml = (b.components || []).map(c => `
                <div class="flex justify-between items-center text-xs py-1 border-b border-slate-50 text-slate-600">
                    <span>${c.component_product?.name || 'Komponen'}</span>
                    <span class="font-bold text-slate-800">${c.quantity} ${c.component_product?.base_unit?.abbreviation || 'pcs'}</span>
                </div>
            `).join('');

            return `
                <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs flex flex-col justify-between space-y-4">
                    <div>
                        <div class="flex justify-between items-start mb-2">
                            <div>
                                <h4 class="font-bold text-slate-800 text-sm">${b.name}</h4>
                                <span class="text-[10px] font-mono text-slate-400">SKU Virtual: ${b.product?.sku || '-'}</span>
                            </div>
                            <button type="button" onclick="editBundleModalWarehouse(${b.id})" class="px-2.5 py-1 bg-sky-50 hover:bg-sky-100 text-sky-700 rounded-lg text-xs font-bold transition-all cursor-pointer">
                                Edit Paket
                            </button>
                        </div>
                        <div class="mt-3 bg-slate-50 p-3 rounded-xl space-y-1">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-1">Daftar Komponen:</span>
                            ${componentsHtml || '<span class="text-xs text-slate-400">Tidak ada komponen</span>'}
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    };

    window.editBundleModalWarehouse = async function(bundleId) {
        const b = window.warehouseBundlings?.find(item => item.id === bundleId);
        if (!b) return;

        const componentsText = (b.components || []).map(c => `${c.component_product_id}:${c.quantity}`).join(',');

        const { value: formValues } = await Swal.fire({
            title: `Edit Bundling: ${b.name}`,
            html:
                `<div class="space-y-3 text-left">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Nama Paket</label>
                        <input id="swal-bundle-name" class="swal2-input !m-0 !w-full" value="${b.name}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Format Komponen (ID_PRODUK:QTY, ID_PRODUK:QTY)</label>
                        <input id="swal-bundle-comp" class="swal2-input !m-0 !w-full" value="${componentsText}" placeholder="Contoh: 1:2,4:1">
                        <span class="text-[10px] text-slate-400">Masukkan ID produk dan jumlah komponen dipisah koma</span>
                    </div>
                </div>`,
            focusConfirm: false,
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#10b981',
            preConfirm: () => {
                const name = document.getElementById('swal-bundle-name').value;
                const compStr = document.getElementById('swal-bundle-comp').value;
                if (!name) {
                    Swal.showValidationMessage('Nama paket wajib diisi!');
                    return false;
                }
                const compArray = compStr.split(',').filter(Boolean).map(str => {
                    const [cId, q] = str.split(':');
                    return { component_product_id: parseInt(cId), quantity: parseFloat(q) || 1 };
                });
                return { name, components: compArray };
            }
        });

        if (formValues) {
            try {
                const res = await fetch(`/api/bundles/${bundleId}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                    },
                    body: JSON.stringify(formValues)
                });

                if (res.ok) {
                    Swal.fire({ icon: 'success', title: 'Berhasil', text: 'Paket bundling berhasil diperbarui!', timer: 1500, showConfirmButton: false });
                    loadBundlesWarehouse();
                } else {
                    Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal memperbarui paket bundling.' });
                }
            } catch (e) {
                Swal.fire({ icon: 'error', title: 'Error', text: e.message });
            }
        }
    };

    // ══════════════════════════════════════════════
    //  INIT
    // ══════════════════════════════════════════════
    document.addEventListener('DOMContentLoaded', async () => {
        try {
            const [prodRes, suppRes, whRes, rackRes, unitRes, statRes] = await Promise.all([
                fetch('/api/warehouse/products'),
                fetch('/api/warehouse/suppliers'),
                fetch('/api/warehouses'),
                fetch('/api/warehouse/rack-locations'),
                fetch('/api/units'),
                fetch('/api/warehouse/dashboard-stats'),
            ]);
            products = await prodRes.json();
            suppliers = await suppRes.json();
            warehouses = await whRes.json();
            rackLocations = await rackRes.json();
            units = await unitRes.json();
            const stats = await statRes.json();

            // ── Stats ──
            document.getElementById('stat-total-sparepart').innerText = new Intl.NumberFormat('id-ID').format(stats.total_products || 0);
            document.getElementById('stat-stok-rendah').innerText = stats.low_stock_count ?? 0;
            const rackEl = document.getElementById('stat-rack-filled');
            rackEl.innerText = (stats.rack_filled || 0) + '/' + (stats.rack_total || 0);
            const bar = document.getElementById('rack-bar');
            if (bar) bar.style.width = (stats.rack_total > 0 ? (stats.rack_filled / stats.rack_total * 100) : 0) + '%';

            const valEl = document.getElementById('stat-total-value');
            if (valEl) valEl.innerText = stats.total_value != null ? 'Rp ' + new Intl.NumberFormat('id-ID').format(stats.total_value) : '--';

            // ── Populate selects ──
            populateSelect('mv-product', products, 'Pilih Produk', p => p.name + (p.sku ? ' ('+p.sku+')' : ''));
            populateSelect('mv-from-warehouse', warehouses, 'Pilih Gudang', w => w.name + ' (' + w.code + ')');
            populateSelect('mv-to-warehouse', warehouses, 'Pilih Gudang', w => w.name + ' (' + w.code + ')');
            populateSelect('mv-from-rack', rackLocations, 'Pilih Rak', r => r.code + (r.description ? ' - '+r.description : ''));
            populateSelect('mv-to-rack', rackLocations, 'Pilih Rak', r => r.code + (r.description ? ' - '+r.description : ''));

populateSelect('tr-supplier', suppliers, 'Pilih Supplier');
            // Warehouse buttons
            const whDiv = document.getElementById('tr-warehouses');
            warehouses.forEach((w, i) => {
                const btn = document.createElement('button');
                btn.type = 'button'; btn.id = 'tr-wh-' + w.id;
                btn.textContent = w.name + ' (' + w.code + ')';
                btn.className = i === 0 ? 'py-2 px-3 text-[11px] font-bold rounded-xl border-2 border-emerald-600 bg-emerald-50 text-emerald-800' : 'py-2 px-3 text-[11px] font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-300';
                btn.onclick = () => { document.querySelectorAll('#tr-warehouses button').forEach(b => b.className = 'py-2 px-3 text-[11px] font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-300'); btn.className = 'py-2 px-3 text-[11px] font-bold rounded-xl border-2 border-emerald-600 bg-emerald-50 text-emerald-800'; document.getElementById('tr-warehouse-id').value = w.id; };
                whDiv.appendChild(btn);
            });
            if (warehouses.length > 0) document.getElementById('tr-warehouse-id').value = warehouses[0].id;

            // Date
            document.getElementById('tr-date').value = new Date().toISOString().split('T')[0];
            generateReceiptNumber();

            // ── Init first row ──
            addTrRow();

            // ── Load history & render initial products ──
            loadMovementHistory();
            loadReceivingHistory();
            performSearch();

            // ── Close autocomplete when clicking outside ──
            document.addEventListener('click', (e) => {
                const dropdown = document.getElementById('autocomplete-dropdown');
                const input = document.getElementById('search-input');
                if (dropdown && !dropdown.contains(e.target) && e.target !== input) {
                    dropdown.classList.add('hidden');
                }
            });
        } catch(e) { console.error('Init error:', e); }
    });

    function populateSelect(id, data, placeholder, labelFn) {
        const sel = document.getElementById(id); if (!sel) return;
        sel.innerHTML = '<option value="">-- ' + placeholder + ' --</option>';
        data.forEach(item => {
            const opt = document.createElement('option');
            opt.value = item.id;
            opt.textContent = labelFn ? labelFn(item) : (item.name || item.code || item);
            sel.appendChild(opt);
        });
    }

    function generateReceiptNumber() {
        const now = new Date();
        const dd = String(now.getDate()).padStart(2,'0');
        const mm = String(now.getMonth()+1).padStart(2,'0');
        const yy = String(now.getFullYear()).slice(2);
        const ts = String(now.getTime()).slice(-4);
        document.getElementById('tr-receipt').value = 'BON-' + yy + mm + dd + '-' + ts;
    }

    // ══════════════════════════════════════════════
    //  TAB 1: SEARCH BARANG
    // ══════════════════════════════════════════════
    window.debouncedSearch = function() {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(performSearch, 350);
    };

    function renderCardThumb(p) {
        if (!p.image_url) {
            return `<div class="w-16 h-16 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 shrink-0"><svg class="w-7 h-7 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766l.825-.246a4.5 4.5 0 0 1 5.347 5.347l-.246.825c-.14.468-.382.891-.766 1.208l-3.03 2.496m-5.834-4.834a3.75 3.75 0 0 0-4.088-3.924M6.75 6.75 1.5 12l5.25 5.25m-1.5-5.25h13.5"/></svg></div>`;
        }
        return `<div class="relative w-16 h-16 shrink-0">
            <img src="${p.image_url}" onerror="this.style.display='none';this.nextElementSibling.classList.remove('hidden');" class="w-16 h-16 object-cover rounded-xl border border-slate-100">
            <div class="hidden w-16 h-16 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400">
                <svg class="w-7 h-7 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766l.825-.246a4.5 4.5 0 0 1 5.347 5.347l-.246.825c-.14.468-.382.891-.766 1.208l-3.03 2.496m-5.834-4.834a3.75 3.75 0 0 0-4.088-3.924M6.75 6.75 1.5 12l5.25 5.25m-1.5-5.25h13.5"/></svg>
            </div>
        </div>`;
    }

    function renderAutocompleteThumb(p) {
        if (!p.image_url) {
            return `<div class="w-10 h-10 bg-slate-100 rounded-lg flex items-center justify-center text-slate-400 shrink-0"><svg class="w-5 h-5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766l.825-.246a4.5 4.5 0 0 1 5.347 5.347l-.246.825c-.14.468-.382.891-.766 1.208l-3.03 2.496m-5.834-4.834a3.75 3.75 0 0 0-4.088-3.924M6.75 6.75 1.5 12l5.25 5.25m-1.5-5.25h13.5"/></svg></div>`;
        }
        return `<div class="relative w-10 h-10 shrink-0">
            <img src="${p.image_url}" onerror="this.style.display='none';this.nextElementSibling.classList.remove('hidden');" class="w-10 h-10 object-cover rounded-lg border border-slate-100">
            <div class="hidden w-10 h-10 bg-slate-100 rounded-lg flex items-center justify-center text-slate-400">
                <svg class="w-5 h-5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766l.825-.246a4.5 4.5 0 0 1 5.347 5.347l-.246.825c-.14.468-.382.891-.766 1.208l-3.03 2.496m-5.834-4.834a3.75 3.75 0 0 0-4.088-3.924M6.75 6.75 1.5 12l5.25 5.25m-1.5-5.25h13.5"/></svg>
            </div>
        </div>`;
    }

    window.performSearch = async function() {
        const q = document.getElementById('search-input').value.trim();
        const container = document.getElementById('search-results');
        container.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400">Memuat produk...</div>';
        try {
            const res = await fetch('/api/warehouse/search-products?q=' + encodeURIComponent(q));
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (!data.length) { container.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400">Tidak ada produk ditemukan</div>'; return; }
            container.innerHTML = data.map(p => renderProductCard(p)).join('');
        } catch(e) { container.innerHTML = '<div class="col-span-full text-center py-12 text-rose-500">Gagal memuat: ' + e.message + '</div>'; }
    };

    window.clearSearch = function() {
        document.getElementById('search-input').value = '';
        performSearch();
    };

    let detailModalWasOpen = false;

    window.openImagePreviewModal = function(src, title, ev) {
        if (ev) {
            ev.stopPropagation();
        }
        const detailModal = document.getElementById('product-detail-modal');
        if (detailModal && !detailModal.classList.contains('hidden')) {
            detailModalWasOpen = true;
            detailModal.classList.add('hidden');
        } else {
            detailModalWasOpen = false;
        }

        const modal = document.getElementById('image-preview-modal');
        if (!modal) return;
        document.getElementById('image-preview-title').textContent = title || 'Gambar Rak / Gudang';
        document.getElementById('image-preview-img').src = src;
        modal.classList.remove('hidden');
        document.body.classList.add('modal-open');
    };

    window.closeImagePreviewModal = function() {
        const modal = document.getElementById('image-preview-modal');
        if (modal) modal.classList.add('hidden');

        if (detailModalWasOpen) {
            const detailModal = document.getElementById('product-detail-modal');
            if (detailModal) detailModal.classList.remove('hidden');
            detailModalWasOpen = false;
        } else {
            document.body.classList.remove('modal-open');
        }
    };

    window.showRackImage = function(src) {
        window.openImagePreviewModal(src, 'Foto Rak Physical');
    };

    function renderProductCard(p) {
        const imgHtml = renderCardThumb(p);
        const rackImgSrc = p.rack_image || p.image_url || '/storage/racks/rack_a1.jpg';
        const rackImgHtml = `<img src="${rackImgSrc}" class="w-8 h-8 object-cover rounded-lg border cursor-pointer hover:opacity-80 transition-opacity" onclick="event.stopPropagation();openImagePreviewModal('${rackImgSrc}', 'Foto Rak (${p.rack_code || 'RAK A1'})', event)" title="Lihat gambar rak">`;
        const stockList = p.stock_per_entity || [];
        const stockHtml = stockList.map(s => {
            const entName = s.entity_name || s.entity || 'Gudang';
            const stPcs = s.pcs != null ? s.pcs : (s.stock || 0);
            return `<span class="inline-flex items-center gap-1 text-[10px] font-bold text-slate-600 bg-slate-50 px-2 py-0.5 rounded"><span class="text-emerald-700">${entName}:</span> ${stPcs}</span>`;
        }).join('');
        return `<div class="bg-white border border-slate-100 rounded-2xl p-4 shadow-sm hover:shadow-md transition-all cursor-pointer" onclick="showProductDetail(${p.id})">
            <div class="flex gap-3">
                ${imgHtml}
                <div class="flex-1 min-w-0">
                    <h4 class="text-sm font-bold text-slate-800 truncate">${p.name}</h4>
                    <div class="flex flex-wrap gap-1 mt-1 text-[10px] text-slate-500">
                        <span class="font-mono font-bold text-slate-700">${p.sku}</span>
                        <span class="px-1.5 py-0.5 bg-slate-100 rounded">${p.category}</span>
                        <span class="px-1.5 py-0.5 bg-slate-100 rounded">${p.brand}</span>
                    </div>
                    <div class="flex items-center gap-2 mt-2 text-[11px]">
                        <span class="font-bold text-slate-800">Stok: ${p.total_stock} ${p.base_unit}</span>
                        <span class="text-slate-300">|</span>
                        <span class="text-slate-500">Rak: <strong>${p.rack_code}</strong></span>
                        ${rackImgHtml}
                    </div>
                    <div class="flex flex-wrap gap-1 mt-1.5">${stockHtml}</div>
                </div>
            </div>
            <div class="flex gap-2 mt-3 pt-3 border-t border-slate-50">
                <button onclick="event.stopPropagation();showProductDetail(${p.id})" class="text-[10px] font-bold text-emerald-700 hover:bg-emerald-50 px-3 py-1.5 rounded-lg transition-all cursor-pointer">Detail</button>
                <button onclick="event.stopPropagation();showProductLogWh(${p.id},'${p.name.replace(/'/g,"\\'")}')" class="text-[10px] font-bold text-violet-700 hover:bg-violet-50 px-3 py-1.5 rounded-lg transition-all cursor-pointer">Riwayat</button>
            </div>
        </div>`;
    }

    // ── Product Detail Modal (Format Rincian Stok & Rak Gambar 1 & 2) ──
    window.showProductDetail = async function(productId) {
        const modal = document.getElementById('product-detail-modal');
        document.getElementById('detail-title').textContent = 'Loading...';
        document.getElementById('detail-content').innerHTML = '<div class="text-center py-8 text-slate-400">Memuat...</div>';
        modal.classList.remove('hidden');
        document.body.classList.add('modal-open');
        try {
            const res = await fetch('/api/warehouse/search-products?q=' + encodeURIComponent(products.find(p => p.id == productId)?.name || ''));
            const data = await res.json();
            const p = data.find(d => d.id == productId) || products.find(d => d.id == productId);
            if (!p) throw new Error('Not found');

            const breakdown = p.stock_breakdown || [];
            const firstSb   = breakdown.length > 0 ? breakdown[0] : {};
            const totalPcs  = p.total_stock || 0;
            const baseUnit  = firstSb.base_unit || p.base_unit_name || p.base_unit || 'Pcs';

            let breakdownHtml = `<div class="bg-slate-50 p-4 rounded-2xl border border-slate-200/80 font-mono text-xs space-y-2">
                <div class="font-extrabold text-sm text-slate-800 border-b border-slate-200 pb-2">TOTAL : ${fmtStockWithConversions(totalPcs, baseUnit, firstSb.conversions || [])}</div>`;

            if (breakdown.length > 0) {
                breakdown.forEach(s => {
                    const entityName = s.entity_name || 'GUDANG';
                    const rackLabel  = s.rack_code || p.rack_code || 'RAK A1';
                    const rackImgSrc = s.image_url || p.rack_image || p.image_url || '/storage/racks/rack_a1.jpg';
                    const imgLink = `<a href="javascript:void(0)" onclick="openImagePreviewModal('${rackImgSrc}', 'Foto Rak (${entityName} - ${rackLabel})', event)" class="text-emerald-600 hover:underline font-bold ml-1 cursor-pointer">(GAMBAR/LINK)</a>`;
                    breakdownHtml += `<div class="text-slate-700 font-bold"><span class="text-slate-900">${entityName.toUpperCase()}</span> : ${fmtStockWithConversions(s.base_qty || 0, baseUnit, s.conversions || [])} (${rackLabel}) ${imgLink}</div>`;
                });
            } else {
                const rackImgSrc = p.rack_image || p.image_url || '/storage/racks/rack_a1.jpg';
                const imgLink = `<a href="javascript:void(0)" onclick="openImagePreviewModal('${rackImgSrc}', 'Foto Rak (Gudang A - ${p.rack_code || 'RAK A1'})', event)" class="text-emerald-600 hover:underline font-bold ml-1 cursor-pointer">(GAMBAR/LINK)</a>`;
                breakdownHtml += `<div class="text-slate-700 font-bold"><span class="text-slate-900">GUDANG A</span> : ${totalPcs} ${baseUnit} (${p.rack_code || 'RAK A1'}) ${imgLink}</div>`;
            }

            breakdownHtml += `<div class="text-slate-700 font-bold pt-2 border-t border-slate-200">STOK MINIMUM : ${p.min_stock_threshold || 10}</div>`;
            breakdownHtml += `</div>`;

            const imgHtml = p.image_url ? `<img src="${p.image_url}" class="w-32 h-32 object-cover rounded-xl border">` : '<div class="w-32 h-32 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-10 h-10"><path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" /></svg></div>';

            document.getElementById('detail-title').textContent = p.name;
            document.getElementById('detail-content').innerHTML = `
                <div class="flex gap-6 items-start">${imgHtml}
                    <div class="flex-1 space-y-2">
                        <div class="grid grid-cols-2 gap-3 text-xs">
                            <div><span class="text-slate-400 block text-[10px] font-bold">KODE ITEM (SKU)</span><p class="font-bold text-slate-800">${p.sku}</p></div>
                            <div><span class="text-slate-400 block text-[10px] font-bold">BARCODE</span><p class="font-bold text-slate-800">${p.barcode || '-'}</p></div>
                            <div><span class="text-slate-400 block text-[10px] font-bold">MERK / BRAND</span><p class="font-bold text-slate-800">${p.brand || '-'}</p></div>
                            <div><span class="text-slate-400 block text-[10px] font-bold">JENIS ITEM</span><p class="font-bold text-slate-800">${p.category || '-'}</p></div>
                        </div>
                    </div>
                </div>
                ${breakdownHtml}
                <div class="border-t border-slate-100 pt-4">
                    <h4 class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">CATATAN / KOMENTAR PRODUK</h4>
                    <div id="product-notes-list" class="text-xs text-slate-500">Memuat...</div>
                    <div class="flex gap-2 mt-3">
                        <input type="text" id="product-note-input" placeholder="Tambah catatan/komentar..." class="flex-1 bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2 text-xs focus:outline-none focus:border-emerald-600">
                        <button onclick="addProductNote(${productId})" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs shadow-sm cursor-pointer">Kirim</button>
                    </div>
                </div>`;
            loadProductNotes(productId);
        } catch(e) { document.getElementById('detail-content').innerHTML = '<div class="text-center py-8 text-rose-500">Gagal: ' + e.message + '</div>'; }
    };

    window.closeProductDetail = function() {
        document.getElementById('product-detail-modal').classList.add('hidden');
        document.body.classList.remove('modal-open');
    };

    // ── Product Notes ──
    async function loadProductNotes(productId) {
        const el = document.getElementById('product-notes-list');
        if (!el) return;
        try {
            const res = await fetch('/api/warehouse/product-notes?product_id=' + productId);
            const data = await res.json();
            if (!data.length) { el.innerHTML = '<div class="text-slate-400 italic">Belum ada catatan</div>'; return; }
            el.innerHTML = data.map(n => `<div class="flex items-start gap-2 py-1.5 border-b border-slate-50"><span class="text-[10px] font-bold text-slate-400 min-w-[60px]">${n.role}</span><span class="flex-1">${n.note}</span><span class="text-[10px] text-slate-400 min-w-[80px] text-right">${n.user_name}</span></div>`).join('');
        } catch(e) { if (el) el.innerHTML = '<div class="text-rose-500">Gagal</div>'; }
    }

    window.addProductNote = async function(productId) {
        const input = document.getElementById('product-note-input');
        const note = input.value.trim();
        if (!note) return;
        try {
            await fetch('/api/warehouse/product-notes', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, body: JSON.stringify({ product_id: productId, note: note }) });
            input.value = '';
            loadProductNotes(productId);
        } catch(e) { showToast('Gagal: ' + e.message, 'error'); }
    };

    window.showRackImage = function(url) {
        const w = window.open('', '_blank', 'width=600,height=500');
        w.document.write('<img src="' + url + '" style="max-width:100%;height:auto">');
    };

    // ══════════════════════════════════════════════
    //  TAB 2: PERPINDAHAN STOK
    // ══════════════════════════════════════════════
    window.selectMovement = function(type) {
        ['in','out','transfer','opname','move_rack'].forEach(t => {
            document.getElementById('mv-' + t).className = 'px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all border-slate-200 text-slate-500';
        });
        document.getElementById('mv-' + type).className = 'px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all border-emerald-600 bg-emerald-50 text-emerald-800';

        // Show/hide fields
        document.getElementById('mv-from-entity-wrap').classList.toggle('hidden', type !== 'transfer');
        document.getElementById('mv-from-rack-wrap').classList.toggle('hidden', type !== 'move_rack');
        document.getElementById('mv-price-wrap').classList.toggle('hidden', type !== 'in');
        document.getElementById('mv-to-entity-wrap').classList.toggle('hidden', type === 'move_rack');
        document.getElementById('mv-to-rack-wrap').classList.toggle('hidden', type !== 'move_rack' && type !== 'in');
        document.querySelector('#mv-form-fields .flex.items-end').dataset.mvType = type;
    };

    window.submitStockMove = async function() {
        const type = document.querySelector('#mv-form-fields .flex.items-end')?.dataset?.mvType || 'in';
        const payload = {
            type: type,
            product_id: document.getElementById('mv-product').value,
            quantity: document.getElementById('mv-qty').value,
            from_warehouse_id: document.getElementById('mv-from-warehouse')?.value || null,
            to_warehouse_id: document.getElementById('mv-to-warehouse')?.value || null,
            from_rack_id: document.getElementById('mv-from-rack')?.value || null,
            to_rack_id: document.getElementById('mv-to-rack')?.value || null,
            purchase_price: document.getElementById('mv-price')?.value || 0,
            notes: document.getElementById('mv-notes').value,
        };
        if (!payload.product_id) return showToast('Pilih produk dulu', 'warning');
        try {
            const res = await fetch('/api/warehouse/stock-move', {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (data.success) { loadMovementHistory(); document.getElementById('mv-notes').value = ''; }
            showToast(data.message || (data.success ? 'Stok berhasil diperbarui' : 'Gagal memproses pergerakan stok'), data.success ? 'success' : 'error');
        } catch(e) { showToast('Error: ' + e.message, 'error'); }
    };

    async function loadMovementHistory() {
        try {
            const res = await fetch('/api/warehouse/rack-history');
            const data = await res.json();
            const tbody = document.getElementById('mv-history-body');
            document.getElementById('mv-count').textContent = data.length;
            if (!data.length) { tbody.innerHTML = '<tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada perpindahan</td></tr>'; return; }
            tbody.innerHTML = data.slice(0, 20).map(r => `<tr class="hover:bg-slate-50/40"><td class="px-4 py-2.5 text-slate-400">${r.created_at}</td><td class="px-4 py-2.5 font-semibold text-slate-700">${r.old_rack} → ${r.new_rack}</td><td class="px-4 py-2.5">${r.product_name}</td><td class="px-4 py-2.5 text-slate-500">${r.actor}</td></tr>`).join('');
        } catch(e) { document.getElementById('mv-history-body').innerHTML = '<tr><td colspan="4" class="px-4 py-6 text-center text-rose-500">Gagal</td></tr>'; }
    }

    // ══════════════════════════════════════════════
    //  TAB 3: PENERIMAAN BARANG (BATCH)
    // ══════════════════════════════════════════════
    let trRowCount = 0;

    function addTrRow() {
        const tbody = document.getElementById('tr-items-tbody');
        const proto = document.getElementById('tr-row-prototype');
        const clone = proto.cloneNode(true);
        clone.id = 'tr-row-' + (++trRowCount);
        clone.classList.remove('hidden');

        // Number
        clone.querySelector('.tr-no').textContent = trRowCount;

        // Product select
        const prodSel = clone.querySelector('.tr-prod');
        prodSel.innerHTML = '<option value="">--</option>';
        products.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.id; opt.textContent = p.name + (p.sku ? ' (' + p.sku + ')' : '');
            prodSel.appendChild(opt);
        });

        // Unit select
        const unitSel = clone.querySelector('.tr-unit');
        unitSel.innerHTML = '';
        units.forEach(u => {
            const opt = document.createElement('option');
            opt.value = u.id; opt.textContent = u.abbreviation || u.name;
            unitSel.appendChild(opt);
        });

        tbody.appendChild(clone);
        updateTrItemCount();
    }

    window.updateTrRow = function(sel) {
        const row = sel.closest('tr');
        const prodId = sel.value;
        const product = products.find(p => p.id == prodId);
        if (product) {
            const qtyInput = row.querySelector('.tr-qty');
            if (qtyInput && qtyInput.value == '1' || !qtyInput.value) qtyInput.value = 1;
            calcTrRowTotal(row.querySelector('.tr-qty'));
        }
    };

    window.calcTrRowTotal = function(el) {
        const row = el.closest('tr');
        const qty = parseFloat(row.querySelector('.tr-qty').value) || 0;
        const price = parseFloat(row.querySelector('.tr-price').value) || 0;
        const disc = parseFloat(row.querySelector('.tr-disc').value) || 0;
        const total = qty * price * (1 - disc / 100);
        row.querySelector('.tr-total').textContent = 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(total));
        updateTrGrandTotal();
    };

    function updateTrGrandTotal() {
        let grand = 0;
        document.querySelectorAll('#tr-items-tbody tr:not(.hidden) .tr-total').forEach(el => {
            grand += parseInt(el.textContent.replace(/[^0-9]/g, '')) || 0;
        });
        document.getElementById('tr-grand-total').textContent = 'Rp ' + new Intl.NumberFormat('id-ID').format(grand);
    }

    window.removeTrRow = function(btn) {
        const row = btn.closest('tr');
        if (document.querySelectorAll('#tr-items-tbody tr:not(.hidden)').length <= 1) return showToast('Minimal 1 baris item', 'warning');
        row.remove();
        updateTrItemCount();
        updateTrGrandTotal();
    };

    // Revisi #28: Reorder rows
    window.moveTrRowUp = function(btn) {
        const row = btn.closest('tr');
        const prev = row.previousElementSibling;
        if (prev && prev.id !== 'tr-row-prototype') row.parentNode.insertBefore(row, prev);
    };
    window.moveTrRowDown = function(btn) {
        const row = btn.closest('tr');
        const next = row.nextElementSibling;
        if (next) row.parentNode.insertBefore(next, row);
    };

    // Revisi #24: Quick edit product master from receiving row
    window.quickEditTrProduct = function(btn) {
        const row = btn.closest('tr');
        const prodId = row.querySelector('.tr-prod')?.value;
        if (!prodId) { showToast('Pilih produk terlebih dahulu!', 'warning'); return; }
        const p = products.find(x => x.id == prodId);
        if (!p) { showToast('Produk tidak ditemukan!', 'warning'); return; }

        document.getElementById('quick-edit-prod-id').value = p.id;
        document.getElementById('quick-edit-prod-name').value = p.name || '';
        document.getElementById('quick-edit-prod-sku').value = p.sku || '';
        document.getElementById('quick-edit-prod-hpp').value = p.hpp || 0;

        const supplierSelect = document.getElementById('quick-edit-prod-supplier');
        supplierSelect.innerHTML = '<option value="">-- Tanpa Supplier --</option>' +
            suppliers.map(s => `<option value="${s.id}">${s.name}</option>`).join('');
        supplierSelect.value = p.supplier_id || '';

        document.getElementById('quick-edit-product-modal').classList.remove('hidden');
    };

    window.closeQuickEditProductModal = function() {
        document.getElementById('quick-edit-product-modal').classList.add('hidden');
    };

    window.saveQuickEditProduct = async function(e) {
        e.preventDefault();
        const prodId = document.getElementById('quick-edit-prod-id').value;
        const name = document.getElementById('quick-edit-prod-name').value.trim();
        const sku = document.getElementById('quick-edit-prod-sku').value.trim();
        const supplierId = document.getElementById('quick-edit-prod-supplier').value;
        const hpp = document.getElementById('quick-edit-prod-hpp').value;

        if (!name) { showToast('Nama produk tidak boleh kosong!', 'warning'); return; }

        try {
            const res = await fetch(`/api/products/${prodId}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    name: name,
                    sku: sku,
                    supplier_id: supplierId ? supplierId : null,
                    hpp: hpp
                })
            });

            if (res.ok) {
                closeQuickEditProductModal();
                showToast('Master data produk berhasil diperbarui!', 'success');
                await loadMasterData();
                performSearch();
            } else {
                const err = await res.json();
                showToast(err.message || 'Gagal memperbarui master data.', 'error');
            }
        } catch(ex) {
            showToast('Error: ' + ex.message, 'error');
        }
    };

    function updateTrItemCount() {
        const count = document.querySelectorAll('#tr-items-tbody tr:not(.hidden)').length;
        document.getElementById('tr-item-count').textContent = count + ' item';
    }

    // ── Photo upload ──
    window.previewReceiptPhoto = function(ev) {
        const file = ev.target.files[0];
        if (!file) return;
        document.getElementById('tr-photo-name').textContent = file.name;
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById('tr-photo-preview');
            img.src = e.target.result; img.classList.remove('hidden');
        };
        reader.readAsDataURL(file);
    };

    // ── Excel import ──
    window.importExcel = function(ev) {
        const file = ev.target.files[0];
        if (!file) return;
        document.getElementById('tr-excel-name').textContent = file.name;
        const reader = new FileReader();
        reader.onload = function(e) {
            try {
                const data = new Uint8Array(e.target.result);
                const workbook = XLSX.read(data, { type: 'array' });
                const sheet = workbook.Sheets[workbook.SheetNames[0]];
                const rows = XLSX.utils.sheet_to_json(sheet);
                if (!rows.length) return showToast('File kosong atau format tidak dikenali', 'error');

                // Remove existing rows but keep first
                const tbody = document.getElementById('tr-items-tbody');
                const existing = tbody.querySelectorAll('tr:not(.hidden)');
                for (let i = 1; i < existing.length; i++) existing[i].remove();

                rows.forEach((row, idx) => {
                    if (idx === 0) {
                        // Update first row
                        const firstRow = tbody.querySelector('tr:not(.hidden)');
                        if (firstRow) fillTrRow(firstRow, row);
                        return;
                    }
                    addTrRow();
                    const allRows = tbody.querySelectorAll('tr:not(.hidden)');
                    fillTrRow(allRows[allRows.length - 1], row);
                });
                updateTrGrandTotal();
                showToast('Import berhasil: ' + rows.length + ' baris', 'success');
            } catch(ex) { showToast('Gagal import Excel: ' + ex.message, 'error'); }
        };
        reader.readAsArrayBuffer(file);
    };

    function fillTrRow(row, data) {
        const kode = String(data['Kode Item'] || data['Kode'] || data['SKU'] || data['sku'] || '').trim();
        if (kode) {
            const prod = products.find(p => p.sku === kode || p.name.toLowerCase().includes(kode.toLowerCase()));
            if (prod) row.querySelector('.tr-prod').value = prod.id;
        }
        if (data['Keterangan']) row.querySelector('.tr-desc').value = String(data['Keterangan'] || '');
        if (data['Jumlah'] || data['Qty'] || data['quantity']) row.querySelector('.tr-qty').value = Number(data['Jumlah'] || data['Qty'] || data['quantity']);
        if (data['Harga'] || data['Price'] || data['price']) row.querySelector('.tr-price').value = Number(data['Harga'] || data['Price'] || data['price']);
        if (data['Pot (%)'] || data['Disc'] || data['discount']) row.querySelector('.tr-disc').value = Number(data['Pot (%)'] || data['Disc'] || data['discount']);
        if (data['Satuan'] || data['Unit'] || data['unit']) {
            const u = units.find(u => (u.abbreviation || u.name).toLowerCase() === String(data['Satuan'] || data['Unit']).toLowerCase());
            if (u) row.querySelector('.tr-unit').value = u.id;
        }
        if (data['Pesanan'] || data['Order']) row.querySelector('.tr-order').value = Number(data['Pesanan'] || data['Order']);
        calcTrRowTotal(row.querySelector('.tr-qty'));
    }

    window.downloadTemplate = function() {
        const wb = XLSX.utils.book_new();
        const ws = XLSX.utils.json_to_sheet([
            { 'Kode Item': '', 'Keterangan': '', 'Jenis': 'produk', 'Pesanan': 0, 'Jumlah': 1, 'Satuan': '', 'Harga': 0, 'Pot (%)': 0 }
        ]);
        XLSX.utils.book_append_sheet(wb, ws, 'Template');
        XLSX.writeFile(wb, 'template_penerimaan.xlsx');
    };

    // ── Submit receiving ──
    window.submitReceiving = async function() {
        const rows = document.querySelectorAll('#tr-items-tbody tr:not(.hidden)');
        const items = [];
        let hasError = false;
        rows.forEach(row => {
            const prodId = row.querySelector('.tr-prod').value;
            if (!prodId) { hasError = true; return; }
            items.push({
                product_id: parseInt(prodId),
                description: row.querySelector('.tr-desc').value,
                type: row.querySelector('.tr-type').value,
                order_qty: parseFloat(row.querySelector('.tr-order').value) || 0,
                quantity: parseFloat(row.querySelector('.tr-qty').value) || 0,
                unit_id: parseInt(row.querySelector('.tr-unit').value) || 1,
                purchase_price: parseFloat(row.querySelector('.tr-price').value) || 0,
                discount_percent: parseFloat(row.querySelector('.tr-disc').value) || 0,
            });
        });
        if (hasError) return showToast('Ada baris yang belum memilih produk', 'warning');
        if (!items.length) return showToast('Tidak ada item', 'warning');

        const payload = {
            receipt_number: document.getElementById('tr-receipt').value || 'BON-' + Date.now(),
            supplier_id: parseInt(document.getElementById('tr-supplier').value),
            warehouse_id: parseInt(document.getElementById('tr-warehouse-id').value),
            received_date: document.getElementById('tr-date').value,
            items: items,
        };

        try {
            const res = await fetch('/api/warehouse/receiving-batch', {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (data.success) {
                showToast(data.message || 'Penerimaan barang berhasil disimpan!', 'success');
                // Reset form
                document.querySelectorAll('#tr-items-tbody tr:not(.hidden)').forEach((r, i) => { if (i > 0) r.remove(); });
                document.querySelector('#tr-items-tbody tr:not(.hidden)').querySelectorAll('input').forEach(i => i.value = '');
                document.querySelector('#tr-items-tbody tr:not(.hidden)').querySelector('.tr-prod').value = '';
                generateReceiptNumber();
                updateTrGrandTotal();
                loadReceivingHistory();
            } else {
                showToast('Gagal: ' + (data.message || 'Unknown'), 'error');
            }
        } catch(e) { showToast('Error: ' + e.message, 'error'); }
    };

    window.cancelReceiving = async function() {
        const confirmed = await SwalConfirm('Reset Formulir?', 'Semua isi input penerimaan akan direset.', 'question', 'Reset', true);
        if (!confirmed) return;
        document.querySelectorAll('#tr-items-tbody tr:not(.hidden)').forEach((r, i) => { if (i > 0) r.remove(); });
        const first = document.querySelector('#tr-items-tbody tr:not(.hidden)');
        if (first) { first.querySelectorAll('input').forEach(i => i.value = ''); first.querySelector('.tr-prod').value = ''; }
        generateReceiptNumber();
        updateTrGrandTotal();
    };

    async function loadReceivingHistory() {
        try {
            const res = await fetch('/api/warehouse/receiving-history');
            const data = await res.json();
            const tbody = document.getElementById('tr-history-body');
            if (!data.length) { tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Belum ada penerimaan</td></tr>'; return; }
            tbody.innerHTML = data.slice(0, 20).map(r => `<tr class="hover:bg-slate-50/40"><td class="px-4 py-2.5 text-slate-400">${r.received_date || r.created_at}</td><td class="px-4 py-2.5 font-semibold text-slate-700">${r.receipt_number}</td><td class="px-4 py-2.5">${r.supplier}</td><td class="px-4 py-2.5">${r.entity}</td><td class="px-4 py-2.5"><span class="px-2 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-100 text-[10px] font-bold rounded-full">Selesai</span></td><td class="px-4 py-2.5"><button onclick="openReceivingCorrectionModal(${r.id})" class="text-[10px] font-bold text-emerald-700 hover:underline cursor-pointer">Koreksi</button></td></tr>`).join('');
        } catch(e) { document.getElementById('tr-history-body').innerHTML = '<tr><td colspan="6" class="px-4 py-6 text-center text-rose-500">Gagal</td></tr>'; }
    }

    // ══════════════════════════════════════════════
    //  KOREKSI PENERIMAAN BARANG (delta-based)
    // ══════════════════════════════════════════════
    window.openReceivingCorrectionModal = async function(receivingId) {
        const modal = document.getElementById('receiving-correction-modal');
        const body = document.getElementById('rc-items-body');
        document.getElementById('rc-receipt-number').textContent = 'Memuat...';
        body.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr>';
        modal.dataset.currentReceivingId = receivingId;
        modal.classList.remove('hidden');
        document.body.classList.add('modal-open');

        try {
            const res = await fetch('/api/warehouse/receiving-detail/' + receivingId);
            const data = await res.json();
            document.getElementById('rc-receipt-number').textContent = data.receiving.receipt_number;

            if (!data.items.length) {
                body.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Tidak ada item</td></tr>';
                return;
            }

            body.innerHTML = data.items.map(it => `
                <tr class="border-b border-slate-50" data-item-id="${it.id}">
                    <td class="px-3 py-2.5">
                        <div class="font-bold text-slate-800">${it.product_name}</div>
                        <div class="text-slate-400">${it.sku} · ${it.unit}</div>
                    </td>
                    <td class="px-3 py-2.5 text-center">
                        <div class="text-slate-500">Diterima: <b>${it.quantity_received}</b></div>
                        <div class="text-slate-500">Sisa: <b>${it.quantity_remaining}</b></div>
                        <input type="number" step="0.0001" placeholder="+/- delta" class="rc-delta w-24 mt-1 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs text-center focus:outline-none focus:ring-2 focus:ring-emerald-500" value="0">
                    </td>
                    <td class="px-3 py-2.5 text-center">
                        <input type="number" step="0.01" class="rc-price w-24 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs text-center focus:outline-none focus:ring-2 focus:ring-emerald-500" value="${it.purchase_price}">
                    </td>
                    <td class="px-3 py-2.5 text-center">
                        <input type="number" step="0.01" min="0" max="100" class="rc-disc1 w-16 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs text-center focus:outline-none focus:ring-2 focus:ring-emerald-500" value="${it.discount_percent}">
                    </td>
                    <td class="px-3 py-2.5 text-center">
                        <input type="number" step="0.01" min="0" max="100" class="rc-disc2 w-16 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs text-center focus:outline-none focus:ring-2 focus:ring-emerald-500" value="${it.second_discount_percent}">
                    </td>
                    <td class="px-3 py-2.5 text-center">
                        <input type="text" class="rc-batch w-24 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs text-center focus:outline-none focus:ring-2 focus:ring-emerald-500" value="${it.batch_code || ''}" placeholder="Kode batch">
                    </td>
                    <td class="px-3 py-2.5 text-center">
                        <button onclick="saveReceivingItemCorrection(${it.id}, this)" class="px-3 py-1.5 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-lg text-[10px] cursor-pointer">Simpan</button>
                    </td>
                </tr>
            `).join('');
        } catch (e) {
            body.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-rose-500">Gagal memuat: ' + e.message + '</td></tr>';
        }
    };

    window.closeReceivingCorrectionModal = function() {
        document.getElementById('receiving-correction-modal').classList.add('hidden');
        document.body.classList.remove('modal-open');
    };

    window.saveReceivingItemCorrection = async function(itemId, btn) {
        const row = btn.closest('tr');
        const payload = {
            delta_quantity: parseFloat(row.querySelector('.rc-delta').value) || 0,
            purchase_price: parseFloat(row.querySelector('.rc-price').value) || 0,
            discount_percent: parseFloat(row.querySelector('.rc-disc1').value) || 0,
            second_discount_percent: parseFloat(row.querySelector('.rc-disc2').value) || 0,
            batch_code: row.querySelector('.rc-batch').value || null,
        };

        btn.disabled = true;
        const originalText = btn.textContent;
        btn.textContent = 'Menyimpan...';

        try {
            const res = await fetch('/api/warehouse/receiving-item/' + itemId, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (data.success) {
                showToast(data.message || 'Koreksi tersimpan', 'success');
                // Reload the modal's items to reflect the new baseline
                const modal = document.getElementById('receiving-correction-modal');
                if (modal && !modal.classList.contains('hidden') && modal.dataset.currentReceivingId) {
                    openReceivingCorrectionModal(modal.dataset.currentReceivingId);
                }
            } else {
                showToast('Gagal: ' + (data.message || 'Unknown'), 'error');
            }
        } catch (e) {
            showToast('Error: ' + e.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = originalText;
        }
    };

    // Format base qty with any applicable container-unit conversions.
    // Uses the conversion rules resolved by Product::stock_breakdown accessor
    // (no hardcoded "Dus" or ÷5/÷12).
    function fmtStockWithConversions(qty, baseUnit, conversions) {
        const unit = baseUnit || 'Pcs';
        if (!conversions || conversions.length === 0) {
            return `${qty} ${unit}`;
        }
        const parts = conversions.map(c => {
            let s = `${c.qty} ${c.unit}`;
            if (c.remainder > 0) s += ` + ${c.remainder} ${unit}`;
            return s;
        }).filter(s => s).join(', ');
        return `${qty} ${unit}` + (parts ? ` (${parts})` : '');
    }

    function formatConvertedStock(p) {
        const breakdown = (p && p.stock_breakdown) || [];
        const first = breakdown[0] || {};
        const qty = (p && typeof p.total_stock !== 'undefined') ? parseFloat(p.total_stock) || 0 : 0;
        const baseUnit = first.base_unit || (p && p.base_unit_name) || (p && p.base_unit) || 'Pcs';
        return fmtStockWithConversions(qty, baseUnit, first.conversions || []);
    }

    // ══════════════════════════════════════════════
    //  AUTOCOMPLETE SEARCH (Revisi #12)
    // ══════════════════════════════════════════════
    let autocompleteTimer, autocompleteData = [], autocompleteIndex = -1;

    window.debouncedAutocomplete = function() {
        clearTimeout(autocompleteTimer);
        autocompleteTimer = setTimeout(performAutocomplete, 200);
    };

    async function performAutocomplete() {
        const q = document.getElementById('search-input').value.trim();
        const dropdown = document.getElementById('autocomplete-dropdown');
        if (q.length < 2) { dropdown.classList.add('hidden'); return; }

        try {
            const res = await fetch('/api/warehouse/search-products?q=' + encodeURIComponent(q));
            autocompleteData = await res.json();
            autocompleteIndex = -1;

            if (!autocompleteData || !autocompleteData.length) {
                dropdown.innerHTML = '<div class="px-4 py-3 text-xs text-slate-400">Tidak ditemukan</div>';
                dropdown.classList.remove('hidden');
                return;
            }

            const headerHtml = `
                <div class="px-4 py-2 border-b border-slate-100 flex items-center justify-between bg-slate-50/90 rounded-t-xl sticky top-0 backdrop-blur-sm z-10">
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Pilihan Cepat (${autocompleteData.length})</span>
                    <button onclick="document.getElementById('autocomplete-dropdown').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 text-xs font-bold px-1 cursor-pointer">&times;</button>
                </div>`;

            dropdown.innerHTML = headerHtml + autocompleteData.slice(0, 6).map((p, i) => {
                const imgHtml = renderAutocompleteThumb(p);
                const stockClass = p.total_stock > 0 ? 'text-emerald-600 bg-emerald-50' : 'text-rose-600 bg-rose-50';
                return `<div class="ac-item flex items-center gap-3 px-4 py-2.5 hover:bg-slate-50 cursor-pointer transition-colors ${i === autocompleteData.slice(0,6).length-1 ? 'rounded-b-xl' : ''}" data-index="${i}" onclick="selectAutocompleteItem(${i})">
                    ${imgHtml}
                    <div class="flex-1 min-w-0">
                        <div class="text-xs font-bold text-slate-800 truncate">${p.name}</div>
                        <div class="flex items-center gap-2 text-[10px] text-slate-500">
                            <span class="font-mono font-semibold">${p.sku}</span>
                            <span>${p.category}</span>
                            <span>Rak: ${p.rack_code}</span>
                        </div>
                    </div>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded ${stockClass}">${formatConvertedStock(p)}</span>
                </div>`;
            }).join('');
            dropdown.classList.remove('hidden');
        } catch(e) { dropdown.classList.add('hidden'); }
    }

    window.selectAutocompleteItem = function(index) {
        const p = autocompleteData[index];
        if (p) {
            document.getElementById('autocomplete-dropdown').classList.add('hidden');
            showProductDetail(p.id);
        }
    };

    window.showAutocompleteDropdown = function() {
        const q = document.getElementById('search-input').value.trim();
        if (q.length >= 2 && autocompleteData.length) {
            document.getElementById('autocomplete-dropdown').classList.remove('hidden');
        }
    };

    window.handleAutocompleteKey = function(e) {
        const dropdown = document.getElementById('autocomplete-dropdown');
        if (dropdown.classList.contains('hidden')) return;
        const items = dropdown.querySelectorAll('.ac-item');
        if (!items.length) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            autocompleteIndex = Math.min(autocompleteIndex + 1, items.length - 1);
            items.forEach((el, i) => el.classList.toggle('bg-emerald-50', i === autocompleteIndex));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            autocompleteIndex = Math.max(autocompleteIndex - 1, 0);
            items.forEach((el, i) => el.classList.toggle('bg-emerald-50', i === autocompleteIndex));
        } else if (e.key === 'Enter' && autocompleteIndex >= 0) {
            e.preventDefault();
            selectAutocompleteItem(autocompleteIndex);
        } else if (e.key === 'Escape') {
            dropdown.classList.add('hidden');
        }
    };

    // ══════════════════════════════════════════════
    //  TAB 4: BUNDLING (Revisi #10)
    // ══════════════════════════════════════════════
    let bundlesData = [];

    async function loadBundlesWarehouse() {
        const grid = document.getElementById('bundling-grid');
        grid.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm">Memuat...</div>';

        try {
            const res = await fetch('/api/bundles');
            bundlesData = await res.json();
            document.getElementById('bundling-count').textContent = bundlesData.length + ' paket';
            renderBundlingGrid(bundlesData);
        } catch(e) {
            grid.innerHTML = '<div class="col-span-full text-center py-12 text-rose-500 text-sm">Gagal memuat bundling</div>';
        }
    }

    window.filterBundlings = function() {
        const q = document.getElementById('bundling-search-input').value.trim().toLowerCase();
        const filtered = q ? bundlesData.filter(b => (b.name || b.product?.name || '').toLowerCase().includes(q) || (b.components || []).some(c => (c.component_product?.name || '').toLowerCase().includes(q))) : bundlesData;
        renderBundlingGrid(filtered);
    };

    function renderBundlingGrid(bundles) {
        const grid = document.getElementById('bundling-grid');
        if (!bundles.length) {
            grid.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm font-medium">Tidak ada paket bundling ditemukan</div>';
            return;
        }

        grid.innerHTML = bundles.map(b => {
            const compHtml = (b.components || []).map(c => {
                const name = c.component_product?.name || 'Produk #' + c.component_product_id;
                return `<div class="flex items-center justify-between py-1.5 text-xs"><span class="text-slate-700">${name}</span><span class="font-bold text-slate-500">${c.quantity}x</span></div>`;
            }).join('');

            const totalPrice = b.product?.price_tier_1 || 0;
            const compCount = (b.components || []).length;

            return `<div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm hover:shadow-md transition-all">
                <div class="flex items-start justify-between mb-3">
                    <div>
                        <h4 class="text-sm font-bold text-slate-800">${b.name || b.product?.name || '-'}</h4>
                        <span class="text-[10px] text-slate-400 font-bold">${compCount} komponen</span>
                    </div>
                    <span class="text-sm font-extrabold text-emerald-700">Rp ${new Intl.NumberFormat('id-ID').format(totalPrice)}</span>
                </div>
                <div class="divide-y divide-slate-50 border-t border-b border-slate-100 py-1 mb-3">${compHtml || '<div class="py-2 text-xs text-slate-400 italic">Tanpa komponen</div>'}</div>
                <div class="flex gap-2">
                    <button onclick="openBundlingEdit(${b.id})" class="text-[10px] font-bold text-emerald-700 hover:bg-emerald-50 px-3 py-1.5 rounded-lg transition-all">Edit Komponen</button>
                </div>
            </div>`;
        }).join('');
    }

    window.openBundlingEdit = function(bundleId) {
        const bundle = bundlesData.find(b => b.id === bundleId);
        if (!bundle) return;

        document.getElementById('be-bundle-id').value = bundleId;
        document.getElementById('be-name').value = bundle.name || bundle.product?.name || '';

        const container = document.getElementById('be-components');
        container.innerHTML = '';
        (bundle.components || []).forEach(c => {
            addBundleComponentRow(c.component_product_id, c.quantity, c.component_product?.name);
        });

        document.getElementById('bundling-edit-modal').classList.remove('hidden');
        document.body.classList.add('modal-open');
    };

    window.closeBundlingEditModal = function() {
        document.getElementById('bundling-edit-modal').classList.add('hidden');
        document.body.classList.remove('modal-open');
    };

    window.addBundleComponentRow = function(productId, qty, name) {
        const container = document.getElementById('be-components');
        const row = document.createElement('div');
        row.className = 'flex items-center gap-2';

        const prodOptions = products.map(p => `<option value="${p.id}" ${p.id == productId ? 'selected' : ''}>${p.name}${p.sku ? ' ('+p.sku+')' : ''}</option>`).join('');
        const formattedQty = parseFloat(qty || 1);

        row.innerHTML = `
            <select class="be-comp-product flex-1 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold focus:outline-none focus:border-emerald-600">
                <option value="">-- Pilih Produk --</option>
                ${prodOptions}
            </select>
            <input type="number" class="be-comp-qty w-24 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-center focus:outline-none focus:border-emerald-600" value="${formattedQty}" min="0.01" step="1">
            <button onclick="this.parentElement.remove()" class="text-rose-500 hover:text-rose-700 text-lg font-bold px-2 cursor-pointer">&times;</button>`;
        container.appendChild(row);
    };

    window.saveBundleEdit = async function() {
        const bundleId = document.getElementById('be-bundle-id').value;
        const name = document.getElementById('be-name').value.trim();
        const rows = document.querySelectorAll('#be-components > div');
        const components = [];

        rows.forEach(row => {
            const productId = row.querySelector('.be-comp-product').value;
            const qty = parseFloat(row.querySelector('.be-comp-qty').value);
            if (productId && qty > 0) {
                components.push({ product_id: parseInt(productId), quantity: qty });
            }
        });

        if (!name || !components.length) {
            showToast('Nama dan minimal 1 komponen wajib diisi.', 'warning');
            return;
        }

        try {
            const res = await fetch('/api/bundles/' + bundleId, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content, 'Accept': 'application/json' },
                body: JSON.stringify({ name, components }),
            });

            if (res.ok) {
                closeBundlingEditModal();
                loadBundlesWarehouse();
                showToast('Paket bundling berhasil diperbarui', 'success');
            } else {
                const err = await res.json();
                showToast('Gagal: ' + (err.message || 'Error'), 'error');
            }
        } catch(e) {
            showToast('Gagal: ' + e.message, 'error');
        }
    };

    // ══════════════════════════════════════════════
    //  PRODUCT LOG — WAREHOUSE (Revisi #18)
    // ══════════════════════════════════════════════
    window.showProductLogWh = async function(productId, productName) {
        document.getElementById('wh-log-subtitle').textContent = productName || 'Produk #' + productId;
        document.getElementById('wh-product-log-modal').classList.remove('hidden');
        document.body.classList.add('modal-open');
        const container = document.getElementById('wh-log-list');
        container.innerHTML = '<div class="text-center text-sm text-slate-400 py-8">Memuat riwayat...</div>';

        try {
            const res = await fetch('/audit-logs?subject_type=App\\Models\\Product&subject_id=' + productId + '&per_page=50', {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();
            const logs = data.data || [];

            if (!logs.length) {
                container.innerHTML = '<div class="text-center py-8"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-8 h-8 mx-auto text-slate-300 mb-2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg><p class="text-sm text-slate-400 font-medium">Belum ada riwayat aktivitas</p></div>';
                return;
            }

            const actionConfig = {
                'create': { icon: '+', color: 'bg-emerald-100 text-emerald-700', label: 'Dibuat' },
                'update': { icon: '✎', color: 'bg-sky-100 text-sky-700', label: 'Diubah' },
                'delete': { icon: '✕', color: 'bg-rose-100 text-rose-700', label: 'Dihapus' },
                'Item Masuk': { icon: '↓', color: 'bg-emerald-100 text-emerald-700', label: 'Item Masuk' },
                'Item Keluar': { icon: '↑', color: 'bg-amber-100 text-amber-700', label: 'Item Keluar' },
                'Perpindahan Rak': { icon: '↔', color: 'bg-violet-100 text-violet-700', label: 'Pindah Rak' },
                'Pindah Gudang': { icon: '⇄', color: 'bg-indigo-100 text-indigo-700', label: 'Pindah Gudang' },
                'Stock Opname': { icon: '☑', color: 'bg-orange-100 text-orange-700', label: 'Stock Opname' },
            };

            container.innerHTML = '<div class="relative pl-6 border-l-2 border-slate-200 space-y-4">' +
                logs.map(log => {
                    const cfg = actionConfig[log.action] || { icon: '•', color: 'bg-slate-100 text-slate-600', label: log.action };
                    const actor = log.user?.name || log.user?.username || 'System';
                    const timestamp = log.formatted_timestamp || '';

                    let detailHtml = '';
                    if (log.action === 'update' && log.old_values && log.new_values) {
                        const changes = Object.keys(log.new_values).filter(k => k !== 'updated_at' && k !== 'search_text');
                        if (changes.length) {
                            detailHtml = '<div class="mt-1.5 space-y-0.5">' + changes.map(k => {
                                const oldVal = log.old_values[k] ?? '-';
                                const newVal = log.new_values[k] ?? '-';
                                return `<div class="text-[11px] text-slate-500"><span class="font-semibold text-slate-600">${k}</span>: <span class="line-through text-rose-400">${oldVal}</span> → <span class="text-emerald-600 font-medium">${newVal}</span></div>`;
                            }).join('') + '</div>';
                        }
                    } else if (log.new_values) {
                        const vals = typeof log.new_values === 'string' ? JSON.parse(log.new_values) : log.new_values;
                        const keys = Object.keys(vals).filter(k => k !== 'updated_at' && k !== 'search_text');
                        if (keys.length && keys.length <= 5) {
                            detailHtml = '<div class="mt-1.5 space-y-0.5">' + keys.map(k =>
                                `<div class="text-[11px] text-slate-500"><span class="font-semibold text-slate-600">${k}</span>: ${vals[k]}</div>`
                            ).join('') + '</div>';
                        }
                    }

                    return `<div class="relative">
                        <div class="absolute -left-[25px] top-1 w-4 h-4 rounded-full ${cfg.color} flex items-center justify-center text-[9px] font-bold border-2 border-white">${cfg.icon}</div>
                        <div class="pb-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="text-xs font-bold text-slate-700">${cfg.label}</span>
                                <span class="text-[10px] text-slate-400">oleh ${actor}</span>
                                <span class="text-[10px] text-slate-400 ml-auto">${timestamp}</span>
                            </div>
                            ${detailHtml}
                        </div>
                    </div>`;
                }).join('') + '</div>';
        } catch(e) {
            container.innerHTML = '<div class="text-center text-sm text-rose-500 py-8">Gagal memuat riwayat</div>';
        }
    };

    window.closeWhLogModal = function() {
        document.getElementById('wh-product-log-modal').classList.add('hidden');
        document.body.classList.remove('modal-open');
    };

    window.showProductNotes = async function(productId) {
        showProductDetail(productId);
    };

    // ══════════════════════════════════════════════
    //  LOAD XLSX LIBRARY
    // ══════════════════════════════════════════════
    (function loadXlsx() {
        if (typeof XLSX !== 'undefined') return;
        const s = document.createElement('script');
        s.src = 'https://cdn.sheetjs.com/xlsx-0.20.2/package/dist/xlsx.full.min.js';
        s.onload = () => console.log('XLSX loaded');
        document.head.appendChild(s);
    })();
    </script>
    @include('partials.footer-scripts')
</body>
</html>
