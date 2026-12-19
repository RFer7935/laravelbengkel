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
                @if (auth()->user()?->isSuperAdmin()) {{-- K150: total nilai stok hanya untuk admin --}}
                <div class="bg-white border border-slate-100 rounded-2xl p-5">
                    <span class="text-[10px] font-bold text-slate-400 tracking-wide uppercase">Total Nilai Stok</span>
                    <span id="stat-total-value" class="text-2xl font-extrabold text-slate-800 mt-1 block">--</span>
                </div>
                @else {{-- K150: peran lain melihat Stok Kosong sebagai gantinya --}}
                <div class="bg-white border border-slate-100 rounded-2xl p-5">
                    <span class="text-[10px] font-bold text-slate-400 tracking-wide uppercase">Stok Kosong</span>
                    <div class="flex items-baseline gap-1 mt-1">
                        <span id="stat-stok-kosong" class="text-2xl font-extrabold text-slate-800">--</span>
                        <span class="text-[10px] font-semibold text-slate-400">item</span>
                    </div>
                </div>
                @endif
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
                            <input type="text" id="search-input" oninput="debouncedSearch()" placeholder="Cari nama item, kode, barcode, atau kata kunci..." class="w-full pl-11 pr-4 py-3 bg-slate-50 border-0 rounded-xl text-sm font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500" autocomplete="off">
                        </div>
                        <select id="wh-sort" data-searchable data-placeholder="Urut berdasar" onchange="setWhSort(this.value)" aria-label="Urut berdasar" class="w-40 px-3 py-3 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 cursor-pointer shrink-0 focus:outline-none">
                            <option value="sku">Urut: Kode Item</option>
                            <option value="name">Urut: Nama Item</option>
                            <option value="category">Urut: Jenis</option>
                            <option value="brand">Urut: Merek</option>
                            <option value="description">Urut: Keterangan</option>
                            <option value="supplier">Urut: Supplier</option>
                            <option value="het">Urut: Harga HET</option>
                        </select>
                        <button type="button" id="wh-dir" onclick="toggleWhDir()" aria-label="Arah urutan" class="px-3 py-3 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 cursor-pointer shrink-0 hover:bg-slate-100">Naik</button>
                        <div class="flex rounded-xl bg-slate-50 p-1 shrink-0" id="view-toggle">
                            <button type="button" id="view-grid-btn" onclick="setProductView('grid')" class="px-3 py-2 text-xs font-bold rounded-lg cursor-pointer">Grid</button>
                            <button type="button" id="view-list-btn" onclick="setProductView('list')" class="px-3 py-2 text-xs font-bold rounded-lg cursor-pointer">List</button>
                        </div>
                        <button onclick="clearSearch()" class="px-4 py-3 text-xs font-bold text-slate-500 hover:text-slate-700 bg-slate-50 rounded-xl hover:bg-slate-100 transition-all">Reset</button>
                    </div>
                    <!-- K149: filter Rak (gudang aktif) / Jenis / Merek, server-side -->
                    <div class="flex flex-wrap items-center gap-2 mt-3">
                        <select id="wh-f-rack" data-searchable data-placeholder="Semua Rak" onchange="setWhFilters()" aria-label="Filter Rak" class="w-full sm:w-44 px-3 py-2 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 focus:outline-none"><option value="">Semua Rak</option></select>
                        <select id="wh-f-category" data-searchable data-placeholder="Semua Jenis" onchange="setWhFilters()" aria-label="Filter Jenis" class="w-full sm:w-44 px-3 py-2 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 focus:outline-none"><option value="">Semua Jenis</option></select>
                        <select id="wh-f-brand" data-searchable data-placeholder="Semua Merek" onchange="setWhFilters()" aria-label="Filter Merek" class="w-full sm:w-44 px-3 py-2 bg-slate-50 rounded-xl text-xs font-bold text-slate-600 focus:outline-none"><option value="">Semua Merek</option></select>
                    </div>
                    <!-- K103c: jenis barang (jumlah mengikuti kata kunci) -->
                    <div id="wh-type-tabs" class="flex flex-wrap gap-1.5 mt-3">
                        <button type="button" data-ptype="product" onclick="setWhType('product')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Produk <span class="ptype-count font-semibold opacity-70"></span></button>
                        <button type="button" data-ptype="service" onclick="setWhType('service')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Jasa <span class="ptype-count font-semibold opacity-70"></span></button>
                        <button type="button" data-ptype="non_inventory" onclick="setWhType('non_inventory')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Non-Inventaris <span class="ptype-count font-semibold opacity-70"></span></button>
                        <button type="button" data-ptype="bundle" onclick="setWhType('bundle')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Bundling <span class="ptype-count font-semibold opacity-70"></span></button>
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
                    </div>

                    <!-- Form Fields -->
                    <div class="hidden grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4" id="mv-form-fields">
                        <!-- Product -->
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Produk</label>
                            <div id="mv-product-picker"></div>
                            <input type="hidden" id="mv-product" value="">
                        </div>
                        <!-- Quantity -->
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Jumlah</label>
                            <input type="number" id="mv-qty" value="1" min="0.0001" step="1" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
                        </div>
                        <!-- From Warehouse (hidden by default) -->
                        <div id="mv-from-entity-wrap" class="hidden">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Dari Gudang</label>
                            <select id="mv-from-warehouse" data-searchable class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        </div>
                        <!-- To Warehouse -->
                        <div id="mv-to-entity-wrap">
                            <label id="mv-to-warehouse-label" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Ke Gudang</label>
                            <select id="mv-to-warehouse" data-searchable class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        </div>
                        <!-- To Rack -->
                        <div id="mv-to-rack-wrap">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Ke Rak</label>
                            <select id="mv-to-rack" data-searchable class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        </div>
                        <!-- Price (for 'in') -->
                        <div id="mv-price-wrap" class="hidden">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Harga Beli</label>
                            <input type="text" inputmode="numeric" data-rupiah id="mv-price" value="0" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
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
                <!-- K103b: Item Masuk / Item Keluar / Pindah Gudang = dokumen berisi banyak barang (js/stock-document.js) -->
                <div id="sd-in"></div>
                <div id="sd-out" class="hidden"></div>
                <div id="sd-transfer" class="hidden"></div>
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
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">No. Bon</label>
                            <input type="text" id="tr-receipt" placeholder="Otomatis" class="w-full bg-slate-100 border-0 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-600 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Supplier</label>
                            <select id="tr-supplier" data-searchable class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold focus:outline-none focus:border-emerald-600"><option value="">-- Pilih --</option></select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Entitas Faktur <span class="text-red-500">*</span></label>
                            <select id="tr-entity" data-searchable class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold focus:outline-none focus:border-emerald-600"><option value="">-- Pilih --</option></select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Masuk ke Gudang</label>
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
                                    <td class="px-3 py-2"><input type="text" inputmode="numeric" data-rupiah class="tr-price w-24 bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[11px] font-bold text-right" value="0" oninput="calcTrRowTotal(this)"></td>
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
                    <div class="px-5 py-3 border-b border-slate-100 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2 items-end">
                        <div>
                            <label for="tr-hf-supplier" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Supplier</label>
                            <select id="tr-hf-supplier" data-searchable onchange="loadReceivingHistory()" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                                <option value="">Semua Supplier</option>
                            </select>
                        </div>
                        <div>
                            <label for="tr-hf-date-from" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Dari tanggal</label>
                            <input type="date" id="tr-hf-date-from" onchange="loadReceivingHistory()" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                        </div>
                        <div>
                            <label for="tr-hf-date-to" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Sampai tanggal</label>
                            <input type="date" id="tr-hf-date-to" onchange="loadReceivingHistory()" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                        </div>
                        <div>
                            <label for="tr-hf-warehouse" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Gudang</label>
                            <select id="tr-hf-warehouse" data-searchable onchange="loadReceivingHistory()" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                                <option value="">Semua Gudang</option>
                            </select>
                        </div>
                        <div>
                            <button type="button" onclick="resetTrHistoryFilters()" class="w-full px-2.5 py-1.5 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 bg-white hover:bg-slate-50 transition-all cursor-pointer">Reset</button>
                        </div>
                    </div>
                    <div class="overflow-x-auto max-h-64 overflow-y-auto">
                        <table class="w-full text-left text-[11px] text-slate-600" data-paginate data-page-size="10" data-readonly-table="Riwayat Penerimaan: header GoodsReceiving yang sudah tersimpan, tidak punya endpoint update -- sama alasan dengan warehouse/receiving.blade.php.">
                            <thead class="sticky top-0 bg-slate-50"><tr class="border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                                <th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">No. Bon</th><th class="px-4 py-3">Supplier</th><th class="px-4 py-3">Entitas Faktur</th><th class="px-4 py-3">Gudang</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Aksi</th>
                            </tr></thead>
                            <tbody id="tr-history-body" class="divide-y divide-slate-50"><tr data-tp-ignore><td colspan="7" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr></tbody>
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
        <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[calc(100dvh-2rem)] overflow-y-auto shadow-2xl relative animate-in fade-in zoom-in-95 duration-200" onclick="event.stopPropagation()">
            <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between gap-3 z-10">
                <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider min-w-0 break-words" id="detail-title">Detail Produk</h3>
                <div class="flex items-center gap-2 shrink-0">
                    <a id="detail-edit-link" href="#" target="_blank" rel="noopener noreferrer" class="hidden px-3 py-1.5 rounded-lg text-xs font-bold border border-emerald-200 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition-all cursor-pointer whitespace-nowrap">Ubah Item</a>
                    <button type="button" onclick="closeProductDetail()" aria-label="Tutup detail produk" class="p-1.5 hover:bg-slate-100 rounded-lg transition-all text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>
            </div>
            <div class="p-6 space-y-5" id="detail-content"></div>
        </div>
    </div>

    <!-- 2. Image Preview Modal (Popup Foto Rak / Gudang) -->
    <div id="image-preview-modal" class="fixed inset-0 z-[9999] hidden bg-slate-900/70 flex items-center justify-center p-4" style="-webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);" onclick="if(event.target===this)closeImagePreviewModal()">
        <div class="w-full max-w-lg max-h-[calc(100dvh-2rem)] overflow-y-auto bg-white rounded-3xl border border-slate-100 shadow-2xl p-6 relative animate-in fade-in zoom-in-95 duration-200" onclick="event.stopPropagation()">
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
        <div class="bg-white rounded-2xl max-w-xl w-full max-h-[calc(100dvh-2rem)] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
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
        <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[calc(100dvh-2rem)] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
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
        <div class="bg-white rounded-3xl max-w-md w-full max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 shadow-2xl space-y-4" onclick="event.stopPropagation()">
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
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Harga Modal (HPP)</label>
                    @php $canEditHpp = (bool) auth()->user()?->isSuperAdmin(); @endphp
                    <input type="number" data-rupiah id="quick-edit-prod-hpp" min="0" step="any" placeholder="Kosongkan bila tidak diubah" @disabled(!$canEditHpp) class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white disabled:bg-slate-100 disabled:text-slate-500 disabled:cursor-not-allowed">
                    @unless($canEditHpp)<p class="mt-1 text-[11px] text-slate-400">Hanya admin yang dapat mengubah harga modal</p>@endunless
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
        <div class="bg-white rounded-2xl max-w-4xl w-full max-h-[calc(100dvh-2rem)] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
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

    <script src="{{ asset('js/product-card.js') }}?v={{ filemtime(public_path('js/product-card.js')) }}"></script>
    <script src="{{ asset('js/product-picker.js') }}?v={{ filemtime(public_path('js/product-picker.js')) }}"></script>
    <script src="{{ asset('js/stock-document.js') }}?v={{ filemtime(public_path('js/stock-document.js')) }}"></script>
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
    const CAN_STOCK_CARD = @json(auth()->user()?->canViewStockCard() ?? false); // K100c: saklar Lihat Kartu Stok
    const CAN_EDIT_RECEIVING = @json(auth()->user()?->hasPermission('ubah_bon_masuk') ?? false); // K92i: PATCH receiving-item butuh ubah_bon_masuk
    const CAN_EDIT_PRODUCT = @json(auth()->user()?->hasPermission('module_master_data') ?? false);
    const MASTER_DATA_URL = @json(route('admin.master-data'));
    const escText = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    // ══════════════════════════════════════════════
    //  STATE
    // ══════════════════════════════════════════════
    let products = [], suppliers = [], warehouses = [], rackLocations = [], units = [];
    let searchTimer;

    function rackImgFallback(img) {
        const d = document.createElement('div');
        d.className = 'w-8 h-8 bg-slate-100 rounded-lg flex items-center justify-center text-slate-400';
        d.innerHTML = '<svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766l.825-.246a4.5 4.5 0 0 1 5.347 5.347l-.246.825c-.14.468-.382.891-.766 1.208l-3.03 2.496m-5.834-4.834a3.75 3.75 0 0 0-4.088-3.924M6.75 6.75 1.5 12l5.25 5.25m-1.5-5.25h13.5"/></svg>';
        img.replaceWith(d);
    }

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
    // ══════════════════════════════════════════════
    //  INIT
    // ══════════════════════════════════════════════
    document.addEventListener('DOMContentLoaded', async () => {
        try {
            const [suppRes, whRes, rackRes, unitRes, statRes] = await Promise.all([
                fetch('/api/warehouse/suppliers'),
                fetch('/api/warehouses?active=1'),
                fetch('/api/warehouse/rack-locations'),
                fetch('/api/units'),
                fetch('/api/warehouse/dashboard-stats'),
            ]);
            suppliers = await suppRes.json();
            warehouses = await whRes.json();
            rackLocations = await rackRes.json();
            units = await unitRes.json();
            const stats = await statRes.json();

            // ── Stats ──
            document.getElementById('stat-total-sparepart').innerText = new Intl.NumberFormat('id-ID').format(stats.total_products || 0);
            document.getElementById('stat-stok-rendah').innerText = stats.low_stock_count ?? 0;
            const emptyEl = document.getElementById('stat-stok-kosong');
            if (emptyEl) emptyEl.innerText = stats.empty_stock_count ?? 0;

            // K31b: metrik rak dihitung server (dashboard-stats), tanpa memuat katalog.
            const rackTotal = stats.rack_total ?? 0;
            const rackFilled = stats.rack_filled ?? 0;

            const rackEl = document.getElementById('stat-rack-filled');
            rackEl.innerText = rackFilled + '/' + rackTotal;
            const bar = document.getElementById('rack-bar');
            if (bar) bar.style.width = (rackTotal > 0 ? (rackFilled / rackTotal * 100) : 0) + '%';

            const valEl = document.getElementById('stat-total-value');
            if (valEl) valEl.innerText = stats.total_value != null ? 'Rp ' + new Intl.NumberFormat('id-ID', {maximumFractionDigits: 0}).format(stats.total_value) : '--';

            // ── Populate selects ──
            mvPicker = ProductPicker.mount(document.getElementById('mv-product-picker'), { onChange: p => { document.getElementById('mv-product').value = p ? p.id : ''; } });
            populateSelect('mv-from-warehouse', warehouses, 'Pilih Gudang', w => w.name + ' (' + w.code + ')');
            populateSelect('mv-to-warehouse', warehouses, 'Pilih Gudang', w => w.name + ' (' + w.code + ')');
            refreshToRackOptions();
            document.getElementById('mv-to-warehouse').addEventListener('change', refreshToRackOptions);

populateSelect('tr-supplier', suppliers, 'Pilih Supplier');
            populateSelect('tr-hf-supplier', suppliers, 'Semua Supplier');
            K95.entities().then(es => populateSelect('tr-entity', es.filter(e => e.kind === 'owner'), 'Pilih Entitas Faktur'));
            populateSelect('tr-hf-warehouse', warehouses, 'Semua Gudang', w => w.name + (w.code ? ' (' + w.code + ')' : ''));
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
            document.getElementById('tr-date').value = new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0];
            generateReceiptNumber();

            // ── Init first row ──
            addTrRow();

            // ── Load history & render initial products ──
            try { activeWarehouseId = (await (await fetch('/api/warehouse/active-entity')).json()).warehouse_id ?? null; } catch (e) {}
            const urlParams = new URLSearchParams(window.location.search);
            const urlTab = urlParams.get('tab');
            const urlSdType = urlParams.get('sd_type');
            const urlEditDoc = parseInt(urlParams.get('edit_doc') || '0', 10) || null;
            if (urlTab === 'pindah' || urlTab === 'movement') {
                switchWarehouseTab('pindah');
                selectMovement(['in', 'out', 'transfer', 'opname'].includes(urlSdType) ? urlSdType : 'in', urlEditDoc);
            } else {
                selectMovement('in'); // K103b: tab awal Item Masuk = dokumen (daftar barang), bukan formulir satu barang
            }
            loadReceivingHistory();
            paintWhTypeTabs();
            await loadWhFilterOptions();
            performSearch();
        } catch(e) { console.error('Init error:', e); }
    });

    // D1: "Ke Rak" hanya berisi rak milik gudang tujuan (rak tanpa gudang tetap tampil).
    function refreshToRackOptions() {
        const wh = document.getElementById('mv-to-warehouse')?.value;
        const list = wh ? rackLocations.filter(r => r.warehouse_id == null || String(r.warehouse_id) === String(wh)) : rackLocations;
        populateSelect('mv-to-rack', list, 'Pilih Rak', r => r.code + (r.description ? ' - '+r.description : ''));
    }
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

    // K140/K149: urutan hasil (server, whitelist) + arah + filter Rak/Jenis/Merek; diingat di localStorage. 'name' naik = urutan bawaan (relevansi lalu nama).
    const WH_SORTS = ['sku', 'name', 'category', 'brand', 'description', 'supplier', 'het'];
    let whSort = 'name', whDir = 'asc', whRack = '', whCategory = '', whBrand = '';
    try {
        const sv = localStorage.getItem('wh_catalog_sort'); if (WH_SORTS.includes(sv)) whSort = sv;
        if (localStorage.getItem('wh_catalog_dir') === 'desc') whDir = 'desc';
        whRack = localStorage.getItem('wh_catalog_rack') || '';
        whCategory = localStorage.getItem('wh_catalog_category') || '';
        whBrand = localStorage.getItem('wh_catalog_brand') || '';
    } catch (e) { /* abaikan */ }
    document.getElementById('wh-sort').value = whSort;
    const paintWhDir = () => { document.getElementById('wh-dir').textContent = whDir === 'desc' ? 'Turun' : 'Naik'; };
    paintWhDir();
    window.setWhSort = function(v) {
        whSort = WH_SORTS.includes(v) ? v : 'name';
        try { localStorage.setItem('wh_catalog_sort', whSort); } catch (e) { /* abaikan */ }
        performSearch();
    };
    window.toggleWhDir = function() {
        whDir = whDir === 'desc' ? 'asc' : 'desc';
        try { localStorage.setItem('wh_catalog_dir', whDir); } catch (e) { /* abaikan */ }
        paintWhDir();
        performSearch();
    };
    window.setWhFilters = function() {
        whRack = document.getElementById('wh-f-rack').value;
        whCategory = document.getElementById('wh-f-category').value;
        whBrand = document.getElementById('wh-f-brand').value;
        try {
            localStorage.setItem('wh_catalog_rack', whRack);
            localStorage.setItem('wh_catalog_category', whCategory);
            localStorage.setItem('wh_catalog_brand', whBrand);
        } catch (e) { /* abaikan */ }
        performSearch();
    };
    function fillWhFilter(id, rows, val, label) {
        const el = document.getElementById(id); if (!el) return '';
        el.innerHTML = '<option value="">' + label + '</option>' + rows.map(r => '<option value="' + r.id + '">' + String(r.t).replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</option>').join('');
        el.value = val;
        return el.value; // '' bila simpanan sudah tidak ada
    }
    // Rak = rak gudang aktif (header); dimuat ulang saat gudang diganti.
    window.loadWhFilterOptions = async function() {
        try {
            const r = await fetch('/api/products/filter-options', { headers: { 'Accept': 'application/json' } });
            if (!r.ok) return;
            const o = await r.json();
            whRack = fillWhFilter('wh-f-rack', o.racks.map(x => ({ id: x.id, t: x.code })), whRack, 'Semua Rak');
            whCategory = fillWhFilter('wh-f-category', [{ id: 'none', t: 'Tanpa Jenis / Kategori' }].concat(o.categories.map(x => ({ id: x.id, t: x.name }))), whCategory, 'Semua Jenis');
            whBrand = fillWhFilter('wh-f-brand', [{ id: 'none', t: 'Tanpa Merk' }].concat(o.brands.map(x => ({ id: x.id, t: x.name }))), whBrand, 'Semua Merek');
        } catch (e) { /* filter kosong; pencarian tetap jalan */ }
    };

    window.performSearch = async function() {
        const q = document.getElementById('search-input').value.trim();
        const container = document.getElementById('search-results');
        container.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400">Memuat produk...</div>';
        try {
            const res = await fetch('/api/warehouse/search-products?counts=1&product_type=' + whType + '&sort=' + whSort + '&dir=' + whDir
                + '&rack_id=' + encodeURIComponent(whRack) + '&category_id=' + encodeURIComponent(whCategory) + '&brand_id=' + encodeURIComponent(whBrand)
                + '&q=' + encodeURIComponent(q));
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const body = await res.json();
            const data = body.data || [];
            paintWhTypeTabs(body.type_counts);
            lastSearchData = data;
            if (!data.length) { container.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400">Tidak ada produk ditemukan</div>'; return; }
            lastSearchData = data;
            renderProductResults();
        } catch(e) { container.innerHTML = '<div class="col-span-full text-center py-12 text-rose-500">Gagal memuat: ' + e.message + '</div>'; }
    };

    // K103c: tab jenis barang; bawaan Produk.
    let whType = 'product';
    function paintWhTypeTabs(counts) {
        document.querySelectorAll('#wh-type-tabs [data-ptype]').forEach(b => {
            b.className = 'px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer ' + (b.dataset.ptype === whType
                ? 'bg-emerald-600 border-emerald-600 text-white'
                : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50');
            if (counts) b.querySelector('.ptype-count').textContent = '(' + (counts[b.dataset.ptype] ?? 0).toLocaleString('id-ID') + ')';
        });
    }
    window.setWhType = function(t) {
        if (t === whType) return;
        whType = t;
        paintWhTypeTabs();
        performSearch();
    };
    // Paket/jasa/non-inventaris tanpa stok sendiri: teks pengganti stok (null = barang biasa).
    function nonStockText(p) {
        if (p.is_bundle) return `Tersedia: ${p.bundle_available ?? 0} paket`;
        if (p.product_type === 'service' || p.product_type === 'non_inventory') return 'Tanpa stok';
        return null;
    }
    const isStocked = p => nonStockText(p) === null;

    // K38: tampilan Grid/List (pilihan diingat per perangkat).
    let lastSearchData = [];
    let productView = 'grid';
    try { if (localStorage.getItem('wh_product_view') === 'list') productView = 'list'; } catch (e) {}

    // K40: rak yang ditampilkan = rak di gudang aktif (header), dari stock_breakdown; '-' bila tak ada.
    let activeWarehouseId = null;
    function activeRack(p) {
        const b = (p.stock_breakdown || []).find(x => activeWarehouseId != null && String(x.warehouse_id) === String(activeWarehouseId));
        return { code: (b && b.rack_code) || '-', img: (b && b.image_url) || null }; // K81: foto rak gudang itu saja, jangan pakai foto produk
    }

    const fmtRp = v => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v || 0));

    // K46: chip semua gudang + rak dari stock_breakdown (gudang aktif disorot) lewat product-card.js.
    function stockChipsHtml(p) {
        return productChipsFromBreakdown(p.stock_breakdown, activeWarehouseId).map(c => {
            const rack = c.rack && c.rack !== '-' ? c.rack : '&ndash;';
            return `<span class="inline-flex items-center gap-1 whitespace-nowrap text-[10px] font-bold px-2 py-0.5 rounded ${c.active ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-slate-50 text-slate-600'}"><span class="text-emerald-700">${c.name}:</span> ${c.qty} <span class="font-mono text-slate-500">&middot; ${/^rak\b/i.test(c.rack) ? '' : 'Rak '}${rack}</span></span>`;
        }).join('');
    }

    // K81: foto rak per gudang (bukan foto produk); klik membuka pratinjau. Tanpa foto di gudang mana pun -> satu ikon kosong.
    function rackThumbsHtml(p) {
        const q = s => String(s ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
        const seen = new Set(); // K134: foto rak milik produk sama di tiap gudang -> satu miniatur saja
        const th = (p.stock_breakdown || []).filter(b => b.image_url && !seen.has(b.image_url) && seen.add(b.image_url)).map(b => {
            const act = activeWarehouseId != null && String(b.warehouse_id) === String(activeWarehouseId);
            return `<img src="${q(b.image_url)}" data-src="${q(b.image_url)}" data-t="${q('Foto Rak (' + b.entity_name + ' - ' + (b.rack_code || '-') + ')')}" class="w-8 h-8 shrink-0 object-cover rounded-lg border cursor-pointer hover:opacity-80 transition-opacity ${act ? 'ring-2 ring-emerald-500' : ''}" onerror="rackImgFallback(this)" onclick="event.stopPropagation();openImagePreviewModal(this.dataset.src, this.dataset.t, event)" title="${q(b.entity_name + ' - Rak ' + (b.rack_code || '-'))}">`;
        });
        return th.length ? `<span class="flex flex-wrap gap-1 min-w-0">${th.join('')}</span>` : null;
    }

    // K137: link produk (kolom products.link_url); hanya http(s), dibuka di tab baru, kosong = tak tampil.
    function productLinkHtml(p, cls) {
        const u = String((p && p.link_url) || '');
        if (!/^https?:\/\//i.test(u)) return '';
        return `<a href="${u.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;')}" target="_blank" rel="noopener noreferrer" onclick="event.stopPropagation()" class="${cls}">Link</a>`;
    }

    function renderProductListRows(data) {
        const rows = data.map(p => {
            const bc = (p.barcodes || [])[0] || '-';
            const spec = (p.specification || '').trim();
            const aliases = Array.isArray(p.aliases) ? p.aliases.filter(Boolean).join(', ') : '';
            return `<tr class="hover:bg-slate-50 cursor-pointer" data-product-id="${p.id}" onclick="if (!window.getSelection().toString()) showProductDetail(${p.id})">
                <td class="px-3 py-2" onclick="event.stopPropagation()"><input type="checkbox" class="wh-row-check cursor-pointer" aria-label="Pilih baris" onchange="updateWhCopyState()"></td>
                <td class="px-3 py-2 font-bold text-slate-800">${escText(p.name)}</td>
                <td class="px-3 py-2 whitespace-nowrap">${p.brand && p.brand !== '-' ? `<span class="inline-flex items-center gap-1.5 font-bold text-black">${p.brand_image ? `<img src="${escText(p.brand_image)}" alt="${escText(p.brand)}" width="18" height="18" class="w-4 h-4 object-contain rounded-sm shrink-0" onerror="this.remove()">` : ''}${escText(p.brand)}</span>` : '<span class="text-slate-400">-</span>'}</td>
                <td class="px-3 py-2 font-mono text-slate-600">${escText(p.sku || '-')}</td>
                <td class="px-3 py-2 font-mono barcode-text barcode-dense">${escText(bc)}</td>
                <td class="px-3 py-2 max-w-[180px] break-words ${spec ? 'text-slate-700' : 'text-slate-400'}">${escText(spec || '-')}</td>
                <td class="px-3 py-2 max-w-[180px] break-words ${aliases ? 'text-slate-700' : 'text-slate-400'}">${escText(aliases || '-')}</td>
                <td class="px-3 py-2 min-w-[240px]">${isStocked(p) ? `<div class="flex items-start gap-2"><div class="flex flex-col items-start gap-1">${stockChipsHtml(p)}</div>${rackThumbsHtml(p) || ''}</div>` : `<span class="font-bold text-slate-600">${nonStockText(p)}</span>`}</td>
                <td class="px-3 py-2 text-right whitespace-nowrap">${(window.HppAccess && window.HppAccess.isProtected()) ? window.HppAccess.renderCell(p.hpp, { locked: Boolean(p.hpp_locked) }) : (p.hpp != null ? fmtRp(p.hpp) : '-')}</td><!-- K74/K178: Harga Modal asli / masked eye-toggle -->
                <td class="px-3 py-2 text-right whitespace-nowrap">${fmtRp(p.het_price)}</td>
                <td class="px-3 py-2 text-right whitespace-nowrap font-bold text-emerald-700">${fmtRp(p.price)}</td>
                <td class="px-3 py-2 whitespace-nowrap space-x-2">${CAN_STOCK_CARD && isStocked(p) ? `<a href="{{ route('warehouse.stock-report') }}?tab=kartu&product_id=${p.id}" onclick="event.stopPropagation()" class="text-[10px] font-bold text-sky-700 hover:underline">Kartu Stok</a>` : ''}${productLinkHtml(p, 'text-[10px] font-bold text-amber-700 hover:underline')}${CAN_EDIT_PRODUCT ? `<a href="${MASTER_DATA_URL}?edit=${p.id}" target="_blank" rel="noopener noreferrer" onclick="event.stopPropagation()" class="text-[10px] font-bold text-emerald-700 hover:underline">Ubah</a>` : ''}</td>
            </tr>`;
        }).join('');
        return `<div class="flex flex-wrap items-center gap-2 mb-2">
                <button type="button" id="wh-copy-btn" onclick="copyWhSelectedRows()" disabled class="px-3 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed whitespace-nowrap transition-all">Salin Baris Terpilih</button>
                <span class="text-[10px] text-slate-400">Centang baris lalu salin (format TSV, siap tempel ke Excel/Sheets) &middot; teks di tabel bisa diblok dan disalin</span>
            </div>
            <div class="col-span-full bg-white border border-slate-100 rounded-2xl shadow-sm overflow-x-auto">
            <table class="w-full text-xs" data-readonly-table="Daftar hasil pencarian; baris membuka detail.">
                <thead><tr class="bg-slate-50 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-left">
                    <th class="px-3 py-2"><input type="checkbox" id="wh-check-all" class="cursor-pointer" aria-label="Pilih semua baris" onchange="toggleWhCheckAll(this)"></th><th class="px-3 py-2">Nama</th><th class="px-3 py-2">Merk</th><th class="px-3 py-2">SKU</th><th class="px-3 py-2">Barcode</th>
                    <th class="px-3 py-2">Spesifikasi</th><th class="px-3 py-2">Persamaan</th>
                    <th class="px-3 py-2">Stok per Gudang</th><th class="px-3 py-2 text-right">Harga Modal</th><th class="px-3 py-2 text-right">HET</th><th class="px-3 py-2 text-right">Harga Jual</th><th class="px-3 py-2"></th>
                </tr></thead>
                <tbody class="divide-y divide-slate-50">${rows}</tbody>
            </table></div>`;
    }

    // Extra K140: pilih baris + salin TSV (pola Data Master). Kolom = yang tampil; Harga Modal hanya bila tabel memang menampilkannya (p.hpp != null).
    window.toggleWhCheckAll = function(cb) {
        document.querySelectorAll('#search-results .wh-row-check').forEach(c => { c.checked = cb.checked; });
        updateWhCopyState();
    };
    window.updateWhCopyState = function() {
        const n = document.querySelectorAll('#search-results .wh-row-check:checked').length;
        const btn = document.getElementById('wh-copy-btn');
        if (!btn) return;
        btn.disabled = n === 0;
        btn.textContent = n ? `Salin ${n} Baris Terpilih` : 'Salin Baris Terpilih';
        btn.className = 'px-3 py-2 rounded-xl text-xs font-bold border whitespace-nowrap transition-all ' + (n ? 'border-emerald-300 text-emerald-700 hover:bg-emerald-50 cursor-pointer' : 'border-slate-200 text-slate-400 cursor-not-allowed');
    };
    window.copyWhSelectedRows = function() {
        const ids = Array.from(document.querySelectorAll('#search-results .wh-row-check:checked')).map(c => String(c.closest('tr').dataset.productId));
        const items = lastSearchData.filter(p => ids.includes(String(p.id)));
        if (!items.length) return;
        const n = v => (v == null || v === '') ? '' : Math.round(Number(v) || 0);
        const rows = items.map(p => [
            p.sku || '', (p.barcodes || []).join('; '), p.name || '', (p.brand && p.brand !== '-') ? p.brand : '',
            (p.specification || '').trim(), Array.isArray(p.aliases) ? p.aliases.filter(Boolean).join(', ') : '',
            isStocked(p) ? productChipsFromBreakdown(p.stock_breakdown, activeWarehouseId).map(c => `${c.name}: ${c.qty}${c.rack && c.rack !== '-' ? ' (' + c.rack + ')' : ''}`).join('; ') : nonStockText(p),
            n(p.hpp), n(p.het_price), n(p.price),
        ]);
        TableRowTools.copyRowsTSV(['SKU', 'Barcode', 'Nama', 'Merk', 'Spesifikasi', 'Persamaan', 'Stok per Gudang', 'Harga Modal', 'HET', 'Harga Jual'], rows)
            .then(() => showToast(`${rows.length} baris disalin (format TSV, siap tempel ke Excel/Sheets).`, 'success'));
    };

    function renderProductResults() {
        const container = document.getElementById('search-results');
        const list = productView === 'list';
        container.className = list ? 'block' : 'grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4';
        container.innerHTML = list ? renderProductListRows(lastSearchData) : lastSearchData.map(p => renderProductCard(p)).join('');
        const on = 'px-3 py-2 text-xs font-bold rounded-lg cursor-pointer bg-white text-slate-800 shadow-sm';
        const off = 'px-3 py-2 text-xs font-bold rounded-lg cursor-pointer text-slate-500';
        document.getElementById('view-grid-btn').className = list ? off : on;
        document.getElementById('view-list-btn').className = list ? on : off;
    }

    window.setProductView = function(v) {
        productView = v === 'list' ? 'list' : 'grid';
        try { localStorage.setItem('wh_product_view', productView); } catch (e) {}
        renderProductResults();
    };

    window.clearSearch = function() {
        document.getElementById('search-input').value = '';
        whRack = '';
        whCategory = '';
        whBrand = '';
        ['wh-f-rack', 'wh-f-category', 'wh-f-brand'].forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            el.value = '';
            if (typeof el.__searchableRefresh === 'function') el.__searchableRefresh();
        });
        try {
            localStorage.removeItem('wh_catalog_rack');
            localStorage.removeItem('wh_catalog_category');
            localStorage.removeItem('wh_catalog_brand');
        } catch (e) { /* abaikan */ }
        performSearch();
    };
    window.addEventListener('hpp:changed', () => performSearch());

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
        const rackImgHtml = rackThumbsHtml(p)
            || `<div class="w-8 h-8 bg-slate-100 rounded-lg flex items-center justify-center text-slate-400 shrink-0"><svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766l.825-.246a4.5 4.5 0 0 1 5.347 5.347l-.246.825c-.14.468-.382.891-.766 1.208l-3.03 2.496m-5.834-4.834a3.75 3.75 0 0 0-4.088-3.924M6.75 6.75 1.5 12l5.25 5.25m-1.5-5.25h13.5"/></svg></div>`;
        const barcodes = p.barcodes || [];
        const shown = shownStock(p);
        const stockLine = !isStocked(p)
            ? `<span class="font-bold text-slate-800">${nonStockText(p)}</span>`
            : (activeWarehouseId != null && !(shown > 0))
            ? `<span class="font-bold text-rose-600">Habis di lokasi ini</span>${rackImgHtml}`
            : `<span class="font-bold text-slate-800">Stok: ${shownStock(p)} ${p.base_unit}</span>${rackImgHtml}`;
        return `<div class="bg-white border border-slate-100 rounded-2xl p-4 shadow-sm hover:shadow-md transition-all cursor-pointer" onclick="showProductDetail(${p.id})">
            ${renderProductSummary({
                imgHtml, name: p.name, sku: p.sku, category: p.category, brand: p.brand, brandImage: p.brand_image,
                barcode: barcodes[0], barcodeExtra: barcodes.length - 1, het: p.het_price, modal: p.hpp != null ? Number(p.hpp) : null, modalLocked: Boolean(p.hpp_locked), price: p.price, stockLine,
                specification: p.specification, aliases: p.aliases, showSpecMeta: true,
                chips: productChipsFromBreakdown(p.stock_breakdown, activeWarehouseId),
            })}
            <div class="flex flex-wrap items-center gap-2 mt-3 pt-3 border-t border-slate-50">
                <button onclick="event.stopPropagation();showProductDetail(${p.id})" class="text-[10px] font-bold text-emerald-700 hover:bg-emerald-50 px-3 py-1.5 rounded-lg transition-all cursor-pointer">Detail</button>
                ${CAN_STOCK_CARD && isStocked(p) ? `<button onclick="event.stopPropagation();showProductLogWh(${p.id},'${p.name.replace(/'/g,"\\'")}')" class="text-[10px] font-bold text-violet-700 hover:bg-violet-50 px-3 py-1.5 rounded-lg transition-all cursor-pointer">Riwayat</button>` : ''}
                ${CAN_STOCK_CARD && isStocked(p) ? `<a href="{{ route('warehouse.stock-report') }}?tab=kartu&product_id=${p.id}" onclick="event.stopPropagation()" class="text-[10px] font-bold text-sky-700 hover:bg-sky-50 px-3 py-1.5 rounded-lg transition-all cursor-pointer">Kartu Stok</a>` : ''}
                ${productLinkHtml(p, 'text-[10px] font-bold text-amber-700 hover:bg-amber-50 px-3 py-1.5 rounded-lg transition-all cursor-pointer')}
                ${CAN_EDIT_PRODUCT ? `<a href="${MASTER_DATA_URL}?edit=${p.id}" target="_blank" rel="noopener noreferrer" onclick="event.stopPropagation()" class="ml-auto text-[10px] font-bold text-slate-700 hover:bg-slate-100 border border-slate-200 px-3 py-1.5 rounded-lg transition-all cursor-pointer">Ubah</a>` : ''}
            </div>
        </div>`;
    }

    // K155: Detail paket bundling = tampilan Detail Produk kasir (tersedia per gudang + tabel Komponen Penyusun); data dari bundle_detail/stock_by_warehouse.
    function bundleDetailHtml(p) {
        const e = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        const n = v => (v === null || v === undefined) ? '-' : e(Number(v).toLocaleString('id-ID', { maximumFractionDigits: 4 }));
        const rp = v => (v === null || v === undefined) ? '-' : fmtRp(v);
        const th = (t, r) => `<th class="px-2 py-1.5 ${r ? 'text-right' : 'text-left'}">${t}</th>`;
        const whRows = (p.stock_by_warehouse || []).map(w => `<div class="flex justify-between gap-3 py-1.5 border-b border-slate-100 text-xs"><span class="font-bold text-slate-700">${e(w.name)}</span><span class="text-slate-600"><b class="text-slate-800">${n(w.qty)}</b> paket</span></div>`).join('');
        const compRacksHtml = c => (Array.isArray(c.racks) && c.racks.length)
            ? `<div class="space-y-0.5 leading-tight text-[10px] whitespace-nowrap">${c.racks.map(r => `<div><span class="text-slate-400 font-medium">${e(r.warehouse_name)}:</span> <span class="font-mono font-semibold text-slate-700">${e(r.rack_code || '-')}</span></div>`).join('')}</div>`
            : e(c.rack || '-');
        const rows = p.bundle_detail || [];
        const comp = rows.length ? `<div class="overflow-x-auto"><table class="w-full text-[11px]" data-readonly-table="Daftar komponen paket: baris hanya baca.">
                <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-200"><tr>${th('Barcode')}${th('Nama')}${th('Merk')}${th('Rak')}${th('Stok', true)}${th('HET', true)}${th('Harga Jual', true)}${th('Qty/Paket', true)}</tr></thead>
                <tbody class="divide-y divide-slate-100">${rows.map(c => `<tr class="align-top">
                    <td class="px-2 py-1.5 font-mono barcode-text barcode-dense">${e(c.barcode || '-')}</td>
                    <td class="px-2 py-1.5 font-bold text-slate-800">${e(c.name || '-')}</td>
                    <td class="px-2 py-1.5">${e(c.brand || '-')}</td>
                    <td class="px-2 py-1.5">${compRacksHtml(c)}</td>
                    <td class="px-2 py-1.5 text-right">${n(c.stock)}</td>
                    <td class="px-2 py-1.5 text-right">${rp(c.het_price)}</td>
                    <td class="px-2 py-1.5 text-right">${rp(c.price)}</td>
                    <td class="px-2 py-1.5 text-right font-bold">${n(c.quantity)}</td></tr>`).join('')}</tbody>
            </table></div>` : '<div class="text-xs text-slate-400">Paket bundling belum punya komponen.</div>';
        return `<div class="bg-slate-50 p-4 rounded-2xl border border-slate-200/80">
                <div class="font-extrabold text-sm text-slate-800 pb-2 mb-1 border-b border-slate-200">TERSEDIA: ${n(p.bundle_available ?? 0)} paket</div>
                ${whRows || '<div class="text-xs text-slate-400 py-2">Belum ada stok di gudang.</div>'}
                <div class="text-slate-700 font-bold text-xs pt-2">STOK MINIMUM : ${p.min_stock_threshold || 10}</div>
            </div>
            <div><span class="text-slate-400 block text-[10px] font-bold uppercase mb-1">Komponen penyusun</span>${comp}</div>`;
    }

    // ── Product Detail Modal (Format Rincian Stok & Rak Gambar 1 & 2) ──
    window.showProductDetail = async function(productId) {
        const modal = document.getElementById('product-detail-modal');
        const editLink = document.getElementById('detail-edit-link');
        if (editLink) editLink.classList.add('hidden');
        document.getElementById('detail-title').textContent = 'Loading...';
        document.getElementById('detail-content').innerHTML = '<div class="text-center py-8 text-slate-400">Memuat...</div>';
        modal.classList.remove('hidden');
        document.body.classList.add('modal-open');
        try {
            const res = await fetch('/api/warehouse/search-products?ids[]=' + encodeURIComponent(productId));
            const data = await res.json();
            const p = data.find(d => d.id == productId) || products.find(d => d.id == productId);
            if (!p) throw new Error('Not found');
            if (editLink) {
                editLink.classList.toggle('hidden', !CAN_EDIT_PRODUCT);
                if (CAN_EDIT_PRODUCT) editLink.href = `${MASTER_DATA_URL}?edit=${p.id}`;
            }

            const breakdown = p.stock_breakdown || [];
            const firstSb   = breakdown.length > 0 ? breakdown[0] : {};
            const totalPcs  = p.total_stock || 0;
            const baseUnit  = firstSb.base_unit || p.base_unit_name || p.base_unit || 'Pcs';

            let breakdownHtml;
            if (p.is_bundle) {
                breakdownHtml = bundleDetailHtml(p);
            } else if (p.product_type === 'service' || p.product_type === 'non_inventory') {
                breakdownHtml = '<div class="bg-slate-50 p-4 rounded-2xl border border-slate-200/80 text-xs font-bold text-indigo-600">Tanpa stok</div>';
            } else {
            breakdownHtml = `<div class="bg-slate-50 p-4 rounded-2xl border border-slate-200/80 font-mono text-xs space-y-2">
                <div class="font-extrabold text-sm text-slate-800 border-b border-slate-200 pb-2">TOTAL : ${fmtStockWithConversions(totalPcs, baseUnit, firstSb.conversions || [])}</div>`;

            if (breakdown.length > 0) {
                breakdown.forEach(s => {
                    const entityName = s.entity_name || '-';
                    const rackLabel  = s.rack_code || '-';
                    const rackImgSrc = s.image_url; // K81: foto rak gudang itu saja; tanpa rak/foto -> "Tidak ada foto"
                    const imgLink = rackImgSrc
                        ? `<a href="javascript:void(0)" onclick="openImagePreviewModal('${rackImgSrc}', 'Foto Rak (${entityName} - ${rackLabel})', event)" class="text-emerald-600 hover:underline font-bold ml-1 cursor-pointer">(GAMBAR/LINK)</a>`
                        : `<span class="text-xs text-slate-400">Tidak ada foto</span>`;
                    breakdownHtml += `<div class="text-slate-700 font-bold"><span class="text-slate-900">${entityName.toUpperCase()}</span> : ${fmtStockWithConversions(s.base_qty || 0, baseUnit, s.conversions || [])} (${rackLabel}) ${imgLink}</div>`;
                });
            } else {
                const rackImgSrc = activeRack(p).img;
                const entityFromList = (p.stock_per_entity && p.stock_per_entity[0]) ? p.stock_per_entity[0].entity : '-';
                const imgLink = rackImgSrc
                    ? `<a href="javascript:void(0)" onclick="openImagePreviewModal('${rackImgSrc}', 'Foto Rak (${entityFromList} - ${activeRack(p).code})', event)" class="text-emerald-600 hover:underline font-bold ml-1 cursor-pointer">(GAMBAR/LINK)</a>`
                    : `<span class="text-xs text-slate-400">Tidak ada foto</span>`;
                breakdownHtml += `<div class="text-slate-700 font-bold"><span class="text-slate-900">${entityFromList.toUpperCase()}</span> : ${totalPcs} ${baseUnit} (${activeRack(p).code}) ${imgLink}</div>`;
            }

            breakdownHtml += `<div class="text-slate-700 font-bold pt-2 border-t border-slate-200">STOK MINIMUM : ${p.min_stock_threshold || 10}</div>`;
            breakdownHtml += `</div>`;
            }

            const imgHtml = p.image_url ? `<img src="${p.image_url}" class="w-32 h-32 object-cover rounded-xl border">` : '<div class="w-32 h-32 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-10 h-10"><path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" /></svg></div>';

            const specText = (p.specification || '').trim();
            const aliasText = Array.isArray(p.aliases) ? p.aliases.filter(Boolean).join(', ') : '';
            const keywordsText = (p.keywords || '').trim();

            document.getElementById('detail-title').textContent = p.name;
            document.getElementById('detail-content').innerHTML = `
                <div class="flex flex-col sm:flex-row gap-6 items-start">${imgHtml}
                    <div class="flex-1 w-full min-w-0 space-y-2">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div><span class="text-slate-400 block text-[10px] font-bold">KODE ITEM (SKU)</span><p class="font-bold text-slate-800 break-words">${escText(p.sku)}</p></div>
                            <div><span class="text-slate-400 block text-[10px] font-bold">BARCODE</span><p class="barcode-text break-all">${escText((p.barcodes || []).join(', ') || '-')}</p></div>
                            <div><span class="text-slate-400 block text-[10px] font-bold">MERK / BRAND</span><p class="font-bold text-black break-words inline-flex items-center gap-1.5">${p.brand_image ? `<img src="${escText(p.brand_image)}" alt="" width="20" height="20" class="w-5 h-5 object-contain rounded-sm shrink-0" onerror="this.remove()">` : ''}${escText(p.brand || '-')}</p></div>
                            <div><span class="text-slate-400 block text-[10px] font-bold">JENIS ITEM</span><p class="font-bold text-slate-950 break-words">${escText(p.category || '-')}</p></div>
                            <div><span class="text-slate-400 block text-[10px] font-bold">SPESIFIKASI</span><p class="${specText ? 'font-semibold text-slate-800' : 'text-slate-400'} whitespace-pre-line break-words">${escText(specText || '-')}</p></div>
                            <div><span class="text-slate-400 block text-[10px] font-bold">PERSAMAAN</span><p class="${aliasText ? 'font-semibold text-slate-800' : 'text-slate-400'} break-words">${escText(aliasText || '-')}</p></div>
                            <div class="sm:col-span-2"><span class="text-slate-400 block text-[10px] font-bold">KATA KUNCI</span><p class="${keywordsText ? 'font-semibold text-slate-800' : 'text-slate-400'} break-words">${escText(keywordsText || '-')}</p></div>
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

    // ══════════════════════════════════════════════
    //  TAB 2: PERPINDAHAN STOK
    // ══════════════════════════════════════════════
    let mvPicker = null;
    window.selectMovement = function(type, initialEditId = null) {
        ['in','out','transfer','opname'].forEach(t => {
            document.getElementById('mv-' + t).className = 'px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all border-slate-200 text-slate-500';
        });
        document.getElementById('mv-' + type).className = 'px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all border-emerald-600 bg-emerald-50 text-emerald-800';

        // Show/hide fields
        document.getElementById('mv-from-entity-wrap').classList.toggle('hidden', type !== 'transfer' && type !== 'out');
        if (type === 'out') { // K97b: gudang asal Item Keluar, bawaan = gudang aktif pengguna
            const fromSel = document.getElementById('mv-from-warehouse');
            if (fromSel && !fromSel.value) {
                const def = warehouses.find(w => String(w.id) === String(activeWarehouseId)) || warehouses[0];
                if (def) { fromSel.value = def.id; fromSel.dispatchEvent(new Event('change', { bubbles: true })); }
            }
        }
        document.getElementById('mv-to-entity-wrap').classList.toggle('hidden', type === 'out');
        document.getElementById('mv-to-warehouse-label').textContent = type === 'opname' ? 'Gudang Opname' : 'Ke Gudang';
        if (type === 'opname') { // K138: gudang opname bawaan = gudang akun pengguna, tetap bisa diganti
            const toSel = document.getElementById('mv-to-warehouse');
            const mine = {{ (int) (auth()->user()->warehouse_id ?? 0) }};
            if (toSel && !toSel.value && mine && warehouses.some(w => w.id == mine)) { toSel.value = mine; toSel.dispatchEvent(new Event('change', { bubbles: true })); }
        }
        document.getElementById('mv-price-wrap').classList.toggle('hidden', type !== 'in');
        document.getElementById('mv-to-rack-wrap').classList.toggle('hidden', type !== 'in');
        document.querySelector('#mv-form-fields .flex.items-end').dataset.mvType = type;
        // K103b: in/out/transfer = dokumen berisi banyak barang; formulir satu-barang lama hanya untuk Stock Opname.
        document.getElementById('mv-form-fields').classList.toggle('hidden', type !== 'opname');
        ['in', 'out', 'transfer'].forEach(t => {
            const box = document.getElementById('sd-' + t);
            box.classList.toggle('hidden', t !== type);
            if (t === type && !box.dataset.mounted) {
                box.dataset.mounted = '1';
                StockDocument.mount(box, { type: t, defaultWarehouseId: () => (t === 'transfer' ? null : activeWarehouseId), initialEditId: t === type ? initialEditId : null });
            }
        });
    };

    window.submitStockMove = async function() {
        const type = document.querySelector('#mv-form-fields .flex.items-end')?.dataset?.mvType || 'in';
        const payload = {
            type: type,
            product_id: document.getElementById('mv-product').value,
            quantity: document.getElementById('mv-qty').value,
            from_warehouse_id: document.getElementById('mv-from-warehouse')?.value || null,
            to_warehouse_id: document.getElementById('mv-to-warehouse')?.value || null,
            to_rack_id: document.getElementById('mv-to-rack')?.value || null,
            purchase_price: document.getElementById('mv-price')?.value || 0,
            notes: document.getElementById('mv-notes').value,
        };
        if (!payload.product_id) return showToast('Pilih produk dulu', 'warning');
        if (type === 'out' && !payload.from_warehouse_id) return showToast('Pilih gudang asal dulu', 'warning');
        if (type !== 'out' && type !== 'transfer') payload.from_warehouse_id = null; // field asal hanya dipakai Item Keluar / Pindah Gudang
        try {
            const res = await fetch('/api/warehouse/stock-move', {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (data.success) { document.getElementById('mv-notes').value = ''; mvPicker?.clear(); }
            showToast(data.message || (data.success ? 'Stok berhasil diperbarui' : 'Gagal memproses pergerakan stok'), data.success ? 'success' : 'error');
        } catch(e) { showToast('Error: ' + e.message, 'error'); }
    };

    // ══════════════════════════════════════════════
    //  TAB 3: PENERIMAAN BARANG (BATCH)
    // ══════════════════════════════════════════════
    let trRowCount = 0;

    // K31b: kotak cari untuk <select> produk. Katalog tidak dimuat: dari 2 huruf, hasil dicari ke server
    // (nama/alias/barcode/SKU, maks 50) lalu opsi dibangun ulang; produk terpilih tetap dipertahankan.
    // `products` hanya cache produk yang pernah muncul. Enter memilih hasil pertama.
    function attachSelectSearch(sel, boxClass, existingBox) {
        if (!sel || sel.dataset.searchAttached === '1') return null;
        sel.dataset.searchAttached = '1';
        let box = existingBox;
        if (!box) {
            box = document.createElement('input');
            box.type = 'search';
            box.autocomplete = 'off';
            box.placeholder = 'Ketik 2 huruf: nama / SKU / barcode...';
            box.setAttribute('aria-label', 'Cari produk');
            box.className = boxClass;
            sel.parentNode.insertBefore(box, sel);
        }
        let timer = null, seq = 0;
        const rebuild = (list) => {
            const keep = sel.value ? Array.from(sel.options).find(o => o.value === sel.value) : null;
            sel.innerHTML = '<option value="">--</option>';
            if (keep) sel.appendChild(keep);
            list.forEach(p => {
                if (String(p.id) === sel.value) return;
                const opt = document.createElement('option');
                opt.value = p.id; opt.textContent = p.name + (p.sku ? ' (' + p.sku + ')' : '');
                sel.appendChild(opt);
            });
        };
        box.addEventListener('input', () => {
            clearTimeout(timer);
            const q = box.value.trim();
            box.title = '';
            if (q.length < 2) return;
            const my = ++seq;
            timer = setTimeout(async () => {
                try {
                    const res = await fetch('/api/warehouse/products?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) return;
                    const list = await res.json();
                    if (my !== seq || box.value.trim() !== q) return;
                    list.forEach(p => { if (!products.some(x => x.id == p.id)) products.push(p); });
                    rebuild(list);
                    box.title = list.length + ' produk cocok';
                    box.classList.toggle('border-rose-300', list.length === 0);
                } catch (e) { /* tetap pada pilihan terakhir */ }
            }, 250);
        });
        box.addEventListener('keydown', e => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const first = Array.from(sel.options).find(o => o.value);
            if (first && sel.value !== first.value) {
                sel.value = first.value;
                sel.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
        return box;
    }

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
        attachSelectSearch(prodSel, 'block w-32 mb-1 bg-white border border-slate-200 rounded-lg px-2 py-1 text-[11px] placeholder-slate-400 focus:outline-none focus:border-emerald-600');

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
        // HPP is not part of /api/warehouse/products: start empty, only sent when typed.
        document.getElementById('quick-edit-prod-hpp').value = '';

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
        const hpp = document.getElementById('quick-edit-prod-hpp').value.trim();

        if (!name) { showToast('Nama produk tidak boleh kosong!', 'warning'); return; }

        try {
            const res = await fetch(`/api/products/${prodId}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                body: JSON.stringify(Object.assign(
                    { name: name },
                    sku ? { sku: sku } : {},
                    hpp !== '' && !document.getElementById('quick-edit-prod-hpp').disabled ? { hpp: parseFloat(hpp) } : {}
                ))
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

        const entityId = parseInt(document.getElementById('tr-entity').value);
        if (!entityId) return showToast('Pilih Entitas Faktur dulu', 'warning');
        const payload = {
            entity_id: entityId,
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

    function trHistoryQueryString() {
        const params = new URLSearchParams();
        const val = id => (document.getElementById(id)?.value || '').trim();
        const supplierId = val('tr-hf-supplier');
        let dateFrom = val('tr-hf-date-from');
        let dateTo = val('tr-hf-date-to');
        const warehouseId = val('tr-hf-warehouse');
        if (dateFrom && dateTo && dateFrom > dateTo) { const t = dateFrom; dateFrom = dateTo; dateTo = t; }
        if (supplierId) params.set('supplier_id', supplierId);
        if (dateFrom) params.set('date_from', dateFrom);
        if (dateTo) params.set('date_to', dateTo);
        if (warehouseId) params.set('warehouse_id', warehouseId);
        if (params.toString()) params.set('limit', '200');
        return params.toString();
    }

    window.resetTrHistoryFilters = function() {
        ['tr-hf-supplier', 'tr-hf-date-from', 'tr-hf-date-to', 'tr-hf-warehouse'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });
        loadReceivingHistory();
    };

    async function loadReceivingHistory() {
        try {
            const qs = trHistoryQueryString();
            const res = await fetch('/api/warehouse/receiving-history' + (qs ? '?' + qs : ''), { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            const tbody = document.getElementById('tr-history-body');
            if (!Array.isArray(data) || !data.length) { tbody.innerHTML = '<tr data-tp-ignore><td colspan="7" class="px-4 py-6 text-center text-slate-400">' + (qs ? 'Tidak ada penerimaan yang cocok dengan filter' : 'Belum ada penerimaan') + '</td></tr>'; return; }
            tbody.innerHTML = data.map(r => `<tr class="hover:bg-slate-50/40"><td class="px-4 py-2.5 text-slate-400">${fmtTanggal(r.received_date || r.created_at)}</td><td class="px-4 py-2.5 font-semibold text-slate-700">${r.receipt_number}</td><td class="px-4 py-2.5">${r.supplier}</td><td class="px-4 py-2.5">${r.entity}</td><td class="px-4 py-2.5">${r.warehouse || '-'}</td><td class="px-4 py-2.5"><span class="px-2 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-100 text-[10px] font-bold rounded-full">Selesai</span></td><td class="px-4 py-2.5">${CAN_EDIT_RECEIVING ? `<button onclick="openReceivingCorrectionModal(${r.id})" class="text-[10px] font-bold text-emerald-700 hover:underline cursor-pointer">Koreksi</button>` : '-'}</td></tr>`).join('');
        } catch(e) { document.getElementById('tr-history-body').innerHTML = '<tr data-tp-ignore><td colspan="7" class="px-4 py-6 text-center text-rose-500">Gagal memuat riwayat penerimaan</td></tr>'; }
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
            // K137: qty/sisa dihitung dari angka yang tampil + faktor (baris TOTAL memakai konversi gudang pertama = "0 DUS").
            const f = parseFloat(c.factor) || 0;
            const q = parseFloat(qty) || 0;
            const n = f > 0 ? (q >= f ? Math.floor(q / f) : 0) : c.qty;
            const rem = f > 0 ? Math.round((q % f) * 1e6) / 1e6 : c.remainder;
            let s = `${n} ${c.unit}`;
            if (rem > 0) s += ` + ${rem} ${unit}`;
            return s;
        }).filter(s => s).join(', ');
        return `${qty} ${unit}` + (parts ? ` (${parts})` : '');
    }

    // D3: stok yang ditampilkan = stok gudang aktif; agregat hanya bila tak ada gudang aktif.
    function activeBreakdown(p) {
        return (p.stock_breakdown || []).find(x => activeWarehouseId != null && String(x.warehouse_id) === String(activeWarehouseId)) || null;
    }
    function shownStock(p) {
        const b = activeBreakdown(p);
        return b ? (parseFloat(b.base_qty) || 0) : p.total_stock;
    }
    function formatConvertedStock(p) {
        const breakdown = (p && p.stock_breakdown) || [];
        const first = breakdown[0] || {};
        const qty = p ? (parseFloat(shownStock(p)) || 0) : 0;
        const baseUnit = first.base_unit || (p && p.base_unit_name) || (p && p.base_unit) || 'Pcs';
        // Dus+Pcs dihitung dari angka yang tampil (faktor dari aturan konversi), bukan dari gudang pertama.
        const conv = (first.conversions || []).map(c => ({
            ...c, qty: qty >= c.factor ? Math.floor(qty / c.factor) : 0, remainder: Math.round((qty % c.factor) * 1e6) / 1e6,
        }));
        return fmtStockWithConversions(qty, baseUnit, conv);
    }

    // ══════════════════════════════════════════════
    //  TAB 4: BUNDLING (Revisi #10)
    // ══════════════════════════════════════════════
    let bundlesData = [];

    // Single source of truth: loadBundlesWarehouse fills bundlesData, filterBundlings reads it.
    window.loadBundlesWarehouse = async function() {
        const grid = document.getElementById('bundling-grid');
        grid.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm">Memuat...</div>';

        try {
            const res = await fetch('/api/bundles', { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            bundlesData = Array.isArray(data) ? data : (data.data || []);
            window.filterBundlings();
        } catch(e) {
            console.error(e);
            grid.innerHTML = '<div class="col-span-full text-center py-12 text-rose-500 text-sm">Gagal memuat bundling</div>';
        }
    };

    window.filterBundlings = function() {
        const input = document.getElementById('bundling-search-input');
        const q = (input ? input.value : '').trim().toLowerCase();
        const has = v => String(v || '').toLowerCase().includes(q);
        const filtered = q ? bundlesData.filter(b =>
            has(b.name) || has(b.product?.name) || has(b.product?.sku) || has(b.product?.barcode) ||
            (b.components || []).some(c => has(c.component_product?.name) || has(c.component_product?.sku))
        ) : bundlesData;
        renderBundlingGrid(filtered);
    };

    function renderBundlingGrid(bundles) {
        const grid = document.getElementById('bundling-grid');
        const countEl = document.getElementById('bundling-count');
        if (countEl) countEl.textContent = bundles.length + (bundles.length === bundlesData.length ? '' : ' dari ' + bundlesData.length) + ' paket';
        if (!bundles.length) {
            grid.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm font-medium">Tidak ada paket bundling ditemukan</div>';
            return;
        }

        grid.innerHTML = bundles.map(b => {
            const compHtml = (b.components || []).map(c => {
                const name = c.component_product?.name || 'Produk #' + c.component_product_id;
                return `<div class="flex items-center justify-between py-1.5 text-xs"><span class="text-slate-700">${name}</span><span class="font-bold text-slate-500">${parseFloat(c.quantity)}&times;</span></div>`;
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

        // K31b: hanya komponen terpilih yang dimuat; produk lain dicari lewat kotak cari.
        const prodOptions = productId ? `<option value="${productId}" selected>${String(name || ('Produk #' + productId)).replace(/</g, '&lt;')}</option>` : '';
        const formattedQty = parseFloat(qty || 1);

        row.innerHTML = `
            <select class="be-comp-product flex-1 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold focus:outline-none focus:border-emerald-600">
                <option value="">-- Pilih Produk --</option>
                ${prodOptions}
            </select>
            <input type="number" class="be-comp-qty w-24 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-center focus:outline-none focus:border-emerald-600" value="${formattedQty}" min="0.01" step="any">
            <button onclick="this.parentElement.remove()" class="text-rose-500 hover:text-rose-700 text-lg font-bold px-2 cursor-pointer">&times;</button>`;
        container.appendChild(row);
        attachSelectSearch(row.querySelector('.be-comp-product'), 'flex-1 min-w-0 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs placeholder-slate-400 focus:outline-none focus:border-emerald-600');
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
            // E-10: use stock-card endpoint (gudang may call) instead of audit-logs (403)
            const res = await fetch('/api/warehouse/stock-card?product_id=' + productId, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();

            // E-10: render stock movements (date, type, qty in/out, balance, note)
            const ledger = data.data?.ledger || [];

            if (ledger.length === 0) {
                container.innerHTML = '<div class="text-center py-8"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-8 h-8 mx-auto text-slate-300 mb-2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg><p class="text-sm text-slate-400 font-medium">Belum ada riwayat mutasi stok</p></div>';
                return;
            }

            container.innerHTML = '<div class="relative pl-6 border-l-2 border-slate-200 space-y-3">' +
                ledger.map(row => {
                    return `
                        <div class="relative">
                            <div class="absolute -left-[25px] top-1 w-4 h-4 rounded-full bg-emerald-100 flex items-center justify-center text-[9px] font-bold border-2 border-white">↓</div>
                            <div class="pb-1">
                                <div class="flex items-center gap-2 flex-wrap text-xs font-semibold">
                                    <span class="text-slate-700">${fmtTanggal(row.date)}</span>
                                    <span class="text-slate-500">·</span>
                                    <span class="text-emerald-700">${row.type || 'Masuk'}</span>
                                    <span class="text-slate-500 ml-auto">${row.entity_name || '-'}</span>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-1">
                                    <span class="text-emerald-600 font-medium">Masuk: ${row.qty_in > 0 ? row.qty_in : '-'}</span>
                                    <span class="mx-2">|</span>
                                    <span class="text-rose-600 font-medium">Keluar: ${row.qty_out > 0 ? row.qty_out : '-'}</span>
                                    <span class="text-slate-400 mx-2">·</span>
                                    <span class="font-bold text-slate-800">Saldo: ${row.balance}</span>
                                    ${row.description ? `<span class="text-slate-400 ml-2">(${row.description})</span>` : ''}
                                </div>
                            </div>
                        </div>
                    `;
                }).join('') + '</div>';
        } catch(e) {
            container.innerHTML = '<div class="text-center text-sm text-rose-500 py-8">Gagal memuat riwayat stok</div>';
        }
    };

    window.closeWhLogModal = function() {
        document.getElementById('wh-product-log-modal').classList.add('hidden');
        document.body.classList.remove('modal-open');
    };

    window.showProductNotes = async function(productId) {
        showProductDetail(productId);
    };
    </script>
    @include('partials.k95-stock-owner')
    @include('partials.footer-scripts')
</body>
</html>
