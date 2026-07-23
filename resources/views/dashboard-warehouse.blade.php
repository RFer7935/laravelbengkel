@include('partials.head', ['title' => 'Dasbor Gudang - Bengkel Pro', 'allowedRoles' => ['admin', 'gudang']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-warehouse', ['active' => 'dasbor'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-warehouse')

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

            <!-- ═══ 3-IN-1 TAB SYSTEM ═══ -->
            <div class="flex gap-1 bg-slate-100 rounded-xl p-1 w-fit">
                <button onclick="switchWarehouseTab('cari')" id="wh-tab-cari" class="px-5 py-2.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-800 shadow-sm">🔍 Cari Barang</button>
                <button onclick="switchWarehouseTab('pindah')" id="wh-tab-pindah" class="px-5 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-700">📦 Perpindahan Stok</button>
                <button onclick="switchWarehouseTab('terima')" id="wh-tab-terima" class="px-5 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-700">📥 Penerimaan Barang</button>
            </div>

            <!-- ═══════════════════════════════════════ -->
            <!-- TAB 1: CARI BARANG (SEARCH)            -->
            <!-- ═══════════════════════════════════════ -->
            <div id="wh-panel-cari" class="space-y-4">
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                    <div class="flex items-center gap-3">
                        <div class="relative flex-1">
                            <svg class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
                            <input type="text" id="search-input" oninput="debouncedSearch()" placeholder="Cari nama item, kode, barcode, atau kata kunci..." class="w-full pl-11 pr-4 py-3 bg-slate-50 border-0 rounded-xl text-sm font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        </div>
                        <button onclick="clearSearch()" class="px-4 py-3 text-xs font-bold text-slate-500 hover:text-slate-700 bg-slate-50 rounded-xl hover:bg-slate-100 transition-all">Reset</button>
                    </div>
                </div>

                <!-- Results Grid -->
                <div id="search-results" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div class="col-span-full text-center py-12 text-slate-400 text-sm font-medium">Hasil pencarian akan tampil di sini</div>
                </div>

                <!-- Detail Modal -->
                <div id="product-detail-modal" class="fixed inset-0 z-50 hidden bg-black/40 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeProductDetail()">
                    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
                        <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between z-10">
                            <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider" id="detail-title">Detail Produk</h3>
                            <button onclick="closeProductDetail()" class="p-1.5 hover:bg-slate-100 rounded-lg transition-all text-slate-400 hover:text-slate-600">&times;</button>
                        </div>
                        <div class="p-6 space-y-5" id="detail-content"></div>
                    </div>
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
                        <!-- From Entity (hidden by default) -->
                        <div id="mv-from-entity-wrap" class="hidden">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Dari Gudang</label>
                            <select id="mv-from-entity" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        </div>
                        <!-- To Entity -->
                        <div id="mv-to-entity-wrap">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Ke Gudang</label>
                            <select id="mv-to-entity" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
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
                        <span class="text-[10px] text-slate-400 font-semibold" id="mv-count">0</span>
                    </div>
                    <div class="overflow-x-auto max-h-64 overflow-y-auto">
                        <table class="w-full text-left text-[11px] text-slate-600">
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
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Entitas</label>
                            <div class="flex gap-1 flex-wrap" id="tr-entities"></div>
                            <input type="hidden" id="tr-entity-id" value="">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Tanggal</label>
                            <input type="date" id="tr-date" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold focus:outline-none focus:border-emerald-600">
                        </div>
                    </div>

                    <!-- Photo Upload -->
                    <div class="flex items-center gap-4">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider">Foto Bon Fisik</label>
                        <label class="cursor-pointer px-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition-all">
                            📷 Pilih Foto
                            <input type="file" id="tr-photo" accept="image/*" class="hidden" onchange="previewReceiptPhoto(event)">
                        </label>
                        <span id="tr-photo-name" class="text-[11px] text-slate-400"></span>
                        <img id="tr-photo-preview" class="hidden w-16 h-16 object-cover rounded-lg border">
                    </div>

                    <!-- Excel Import -->
                    <div class="flex items-center gap-4 pt-2 border-t border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Import Excel</span>
                        <label class="cursor-pointer px-4 py-2 bg-blue-50 border border-blue-200 rounded-xl text-xs font-bold text-blue-700 hover:bg-blue-100 transition-all">
                            📄 Pilih File Excel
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
                        <table class="w-full text-left text-[11px] text-slate-600">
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
                                    <td class="px-3 py-2"><button onclick="removeTrRow(this)" class="p-1 text-slate-300 hover:text-rose-500 transition-all">&times;</button></td>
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
                    <div class="px-5 py-4 border-b border-slate-100">
                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Riwayat Penerimaan</h3>
                    </div>
                    <div class="overflow-x-auto max-h-64 overflow-y-auto">
                        <table class="w-full text-left text-[11px] text-slate-600">
                            <thead class="sticky top-0 bg-slate-50"><tr class="border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                                <th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">No. Bon</th><th class="px-4 py-3">Supplier</th><th class="px-4 py-3">Item</th><th class="px-4 py-3">Status</th>
                            </tr></thead>
                            <tbody id="tr-history-body" class="divide-y divide-slate-50"><tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    // ══════════════════════════════════════════════
    //  STATE
    // ══════════════════════════════════════════════
    let products = [], suppliers = [], entities = [], rackLocations = [], units = [];
    let searchTimer;

    // ══════════════════════════════════════════════
    //  TAB SWITCHING
    // ══════════════════════════════════════════════
    window.switchWarehouseTab = function(tab) {
        ['cari','pindah','terima'].forEach(t => {
            document.getElementById('wh-panel-' + t).classList.add('hidden');
            document.getElementById('wh-tab-' + t).className = 'px-5 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500';
        });
        document.getElementById('wh-panel-' + tab).classList.remove('hidden');
        document.getElementById('wh-tab-' + tab).className = 'px-5 py-2.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-800 shadow-sm';
    };

    // ══════════════════════════════════════════════
    //  INIT
    // ══════════════════════════════════════════════
    document.addEventListener('DOMContentLoaded', async () => {
        try {
            const [prodRes, suppRes, entRes, rackRes, unitRes, statRes] = await Promise.all([
                fetch('/api/warehouse/products'),
                fetch('/api/warehouse/suppliers'),
                fetch('/api/warehouse/entities'),
                fetch('/api/warehouse/rack-locations'),
                fetch('/api/units'),
                fetch('/api/warehouse/dashboard-stats'),
            ]);
            products = await prodRes.json();
            suppliers = await suppRes.json();
            entities = await entRes.json();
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
            populateSelect('mv-from-entity', entities, 'Pilih Gudang');
            populateSelect('mv-to-entity', entities, 'Pilih Gudang');
            populateSelect('mv-from-rack', rackLocations, 'Pilih Rak', r => r.code + (r.description ? ' - '+r.description : ''));
            populateSelect('mv-to-rack', rackLocations, 'Pilih Rak', r => r.code + (r.description ? ' - '+r.description : ''));

            populateSelect('tr-supplier', suppliers, 'Pilih Supplier');
            // Entity buttons
            const entDiv = document.getElementById('tr-entities');
            entities.forEach((e, i) => {
                const btn = document.createElement('button');
                btn.type = 'button'; btn.id = 'tr-ent-' + e.id;
                btn.textContent = e.name;
                btn.className = i === 0 ? 'py-2 px-3 text-[11px] font-bold rounded-xl border-2 border-emerald-600 bg-emerald-50 text-emerald-800' : 'py-2 px-3 text-[11px] font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-300';
                btn.onclick = () => { document.querySelectorAll('#tr-entities button').forEach(b => b.className = 'py-2 px-3 text-[11px] font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-300'); btn.className = 'py-2 px-3 text-[11px] font-bold rounded-xl border-2 border-emerald-600 bg-emerald-50 text-emerald-800'; document.getElementById('tr-entity-id').value = e.id; };
                entDiv.appendChild(btn);
            });
            if (entities.length > 0) document.getElementById('tr-entity-id').value = entities[0].id;

            // Date
            document.getElementById('tr-date').value = new Date().toISOString().split('T')[0];
            generateReceiptNumber();

            // ── Init first row ──
            addTrRow();

            // ── Load history ──
            loadMovementHistory();
            loadReceivingHistory();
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

    async function performSearch() {
        const q = document.getElementById('search-input').value.trim();
        const container = document.getElementById('search-results');
        if (!q) { container.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm font-medium">Hasil pencarian akan tampil di sini</div>'; return; }
        container.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400">Mencari...</div>';
        try {
            const res = await fetch('/api/warehouse/search-products?q=' + encodeURIComponent(q));
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (!data.length) { container.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400">Tidak ditemukan</div>'; return; }
            container.innerHTML = data.map(p => renderProductCard(p)).join('');
        } catch(e) { container.innerHTML = '<div class="col-span-full text-center py-12 text-rose-500">Gagal memuat: ' + e.message + '</div>'; }
    }

    window.clearSearch = function() {
        document.getElementById('search-input').value = '';
        document.getElementById('search-results').innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm font-medium">Hasil pencarian akan tampil di sini</div>';
    };

    function renderProductCard(p) {
        const imgHtml = p.image_url ? `<img src="${p.image_url}" class="w-16 h-16 object-cover rounded-xl border border-slate-100">` : `<div class="w-16 h-16 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 text-[20px]">🔧</div>`;
        const rackImgHtml = p.rack_image ? `<img src="${p.rack_image}" class="w-8 h-8 object-cover rounded-lg border cursor-pointer" onclick="showRackImage('${p.rack_image}')" title="Lihat gambar rak">` : '';
        const stockHtml = p.stock_per_entity.map(s => `<span class="inline-flex items-center gap-1 text-[10px] font-bold text-slate-600 bg-slate-50 px-2 py-0.5 rounded"><span class="text-emerald-700">${s.entity}:</span> ${s.stock}</span>`).join('');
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
                <button onclick="event.stopPropagation();showProductDetail(${p.id})" class="text-[10px] font-bold text-emerald-700 hover:bg-emerald-50 px-3 py-1.5 rounded-lg transition-all">Detail</button>
                <button onclick="event.stopPropagation();switchWarehouseTab('pindah');document.getElementById('mv-product').value=${p.id}" class="text-[10px] font-bold text-blue-700 hover:bg-blue-50 px-3 py-1.5 rounded-lg transition-all">Pindahkan</button>
                <button onclick="event.stopPropagation();showProductNotes(${p.id})" class="text-[10px] font-bold text-amber-700 hover:bg-amber-50 px-3 py-1.5 rounded-lg transition-all">Catatan</button>
            </div>
        </div>`;
    }

    // ── Product Detail Modal ──
    window.showProductDetail = async function(productId) {
        const modal = document.getElementById('product-detail-modal');
        document.getElementById('detail-title').textContent = 'Loading...';
        document.getElementById('detail-content').innerHTML = '<div class="text-center py-8 text-slate-400">Memuat...</div>';
        modal.classList.remove('hidden');
        try {
            const res = await fetch('/api/warehouse/search-products?q=' + products.find(p => p.id == productId)?.name || '');
            const data = await res.json();
            const p = data.find(d => d.id == productId);
            if (!p) throw new Error('Not found');
            const stockRows = p.stock_per_entity.map(s => `<tr><td class="px-4 py-2 text-xs font-bold">${s.entity}</td><td class="px-4 py-2 text-xs text-right font-bold">${s.stock}</td></tr>`).join('');
            const imgHtml = p.image_url ? `<img src="${p.image_url}" class="w-32 h-32 object-cover rounded-xl border">` : '<div class="w-32 h-32 bg-slate-100 rounded-xl flex items-center justify-center text-4xl text-slate-400">🔧</div>';
            const rackImgHtml = p.rack_image ? `<div><span class="text-[10px] font-bold text-slate-400 block mb-1">Foto Rak</span><img src="${p.rack_image}" class="w-24 h-24 object-cover rounded-lg border"></div>` : '';
            document.getElementById('detail-title').textContent = p.name;
            document.getElementById('detail-content').innerHTML = `
                <div class="flex gap-6">${imgHtml}<div class="flex-1 space-y-2"><div class="grid grid-cols-2 gap-3 text-xs"><div><span class="text-slate-400">SKU</span><p class="font-bold">${p.sku}</p></div><div><span class="text-slate-400">Kategori</span><p class="font-bold">${p.category}</p></div><div><span class="text-slate-400">Brand</span><p class="font-bold">${p.brand}</p></div><div><span class="text-slate-400">Satuan</span><p class="font-bold">${p.base_unit}</p></div></div></div>${rackImgHtml}</div>
                <div class="border-t border-slate-100 pt-4"><h4 class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Stok per Gudang</h4><table class="w-full text-xs"><thead><tr class="border-b text-[10px] text-slate-400"><th class="px-4 py-2 text-left">Gudang</th><th class="px-4 py-2 text-right">Stok</th></tr></thead><tbody>${stockRows}</tbody></table></div>
                <div class="border-t border-slate-100 pt-4"><h4 class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Catatan Produk</h4><div id="product-notes-list" class="text-xs text-slate-500">Memuat...</div><div class="flex gap-2 mt-2"><input type="text" id="product-note-input" placeholder="Tambah catatan..." class="flex-1 bg-slate-50 border-0 rounded-lg px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500"><button onclick="addProductNote(${productId})" class="px-3 py-2 bg-emerald-700 text-white font-bold rounded-lg text-xs">Kirim</button></div></div>`;
            loadProductNotes(productId);
        } catch(e) { document.getElementById('detail-content').innerHTML = '<div class="text-center py-8 text-rose-500">Gagal: ' + e.message + '</div>'; }
    };

    window.closeProductDetail = function() {
        document.getElementById('product-detail-modal').classList.add('hidden');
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
        } catch(e) { alert('Gagal: ' + e.message); }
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
            from_entity_id: document.getElementById('mv-from-entity')?.value || null,
            to_entity_id: document.getElementById('mv-to-entity')?.value || null,
            from_rack_id: document.getElementById('mv-from-rack')?.value || null,
            to_rack_id: document.getElementById('mv-to-rack')?.value || null,
            purchase_price: document.getElementById('mv-price')?.value || 0,
            notes: document.getElementById('mv-notes').value,
        };
        if (!payload.product_id) return alert('Pilih produk');
        try {
            const res = await fetch('/api/warehouse/stock-move', {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (data.success) { loadMovementHistory(); document.getElementById('mv-notes').value = ''; }
            alert(data.message || (data.success ? 'Berhasil' : 'Gagal'));
        } catch(e) { alert('Error: ' + e.message); }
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
        if (document.querySelectorAll('#tr-items-tbody tr:not(.hidden)').length <= 1) return alert('Minimal 1 baris');
        row.remove();
        updateTrItemCount();
        updateTrGrandTotal();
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
                if (!rows.length) return alert('File kosong atau format tidak dikenali');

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
                alert('Import berhasil: ' + rows.length + ' baris');
            } catch(ex) { alert('Gagal import Excel: ' + ex.message); }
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
        if (hasError) return alert('Ada baris yang belum memilih produk');
        if (!items.length) return alert('Tidak ada item');

        const payload = {
            receipt_number: document.getElementById('tr-receipt').value || 'BON-' + Date.now(),
            supplier_id: parseInt(document.getElementById('tr-supplier').value),
            entity_id: parseInt(document.getElementById('tr-entity-id').value),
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
                alert(data.message);
                // Reset form
                document.querySelectorAll('#tr-items-tbody tr:not(.hidden)').forEach((r, i) => { if (i > 0) r.remove(); });
                document.querySelector('#tr-items-tbody tr:not(.hidden)').querySelectorAll('input').forEach(i => i.value = '');
                document.querySelector('#tr-items-tbody tr:not(.hidden)').querySelector('.tr-prod').value = '';
                generateReceiptNumber();
                updateTrGrandTotal();
                loadReceivingHistory();
            } else {
                alert('Gagal: ' + (data.message || 'Unknown'));
            }
        } catch(e) { alert('Error: ' + e.message); }
    };

    window.cancelReceiving = function() {
        if (!confirm('Reset formulir?')) return;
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
            if (!data.length) { tbody.innerHTML = '<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada penerimaan</td></tr>'; return; }
            tbody.innerHTML = data.slice(0, 20).map(r => `<tr class="hover:bg-slate-50/40"><td class="px-4 py-2.5 text-slate-400">${r.received_date || r.created_at}</td><td class="px-4 py-2.5 font-semibold text-slate-700">${r.receipt_number}</td><td class="px-4 py-2.5">${r.supplier}</td><td class="px-4 py-2.5">${r.entity}</td><td class="px-4 py-2.5"><span class="px-2 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-100 text-[10px] font-bold rounded-full">Selesai</span></td></tr>`).join('');
        } catch(e) { document.getElementById('tr-history-body').innerHTML = '<tr><td colspan="5" class="px-4 py-6 text-center text-rose-500">Gagal</td></tr>'; }
    }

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
