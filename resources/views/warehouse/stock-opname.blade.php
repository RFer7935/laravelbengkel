@include('partials.head', ['title' => 'Stock Opname - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'stock-opname'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Stock Opname'])

        <!-- Content Body -->
        <div class="p-4 sm:p-8 space-y-6 shrink-0">

            <!-- Products Table Card -->
            <div class="bg-white border border-slate-200 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6">
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 pb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.03 0 1.9.693 2.166 1.638m-7.377 12.408-.077.077c-.3.3-.777.285-1.07-.034l-2.25-2.25a.75.75 0 1 1 1.06-1.06l1.72 1.72 8.28-8.28a.75.75 0 1 1 1.06 1.06l-9.13 9.13Z" />
                    </svg>
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Perbandingan Stok Sistem vs Fisik</h2>
                    <div class="ml-auto flex flex-wrap items-center gap-3">
                        <span class="text-xs text-slate-400" id="products_count">Memuat...</span>
                        <button type="button" onclick="openImportModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 max-lg:min-h-8 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-xl text-xs font-bold transition-colors cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.5V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                            </svg>
                            Import Excel Opname
                        </button>
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('products_tbody').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-3 py-1.5 max-lg:min-h-8 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="text-xs font-bold text-slate-500 uppercase tracking-wider">Gudang</label>
                        <select id="opname-warehouse-id" data-searchable onchange="counted.clear(); opnamePage = 1; loadProducts()" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                            <option value="">Memuat...</option>
                        </select>
</div>
                    </div>
                <div class="px-6 py-3 flex flex-wrap items-center gap-3 border-b border-slate-100">
                    <input type="search" id="opname-search" autocomplete="off" placeholder="Cari nama / SKU / barcode..." oninput="onOpnameSearch()" class="w-72 max-w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    <select id="opname-category" data-searchable onchange="opnamePage = 1; loadProducts()" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"><option value="">Semua Jenis</option></select>
                    <select id="opname-brand" data-searchable onchange="opnamePage = 1; loadProducts()" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"><option value="">Semua Merk</option></select>
                    <button type="button" onclick="resetOpnameFilters()" class="px-3 py-2 rounded-xl text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer">Reset</button>
                    <span class="text-[11px] text-slate-400" id="opname-counted-info"></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600"
                        data-readonly-table="Tabel input sesi opname aktif: sel Stok Fisik sudah berisi input jenis number yang memicu onchange calcRow, dan sel Catatan sudah berisi input teks -- keduanya membentuk jalur edit yang tepat untuk opname, bukan wiring click-to-edit generik. Kolom Selisih dan Status dihitung klien-side oleh calcRow(), bukan field API. Seluruh baris disubmit sekali oleh submitStockOpname() via POST /api/warehouse/stock-opname dengan array adjustments (product_id, actual_stock, notes) -- flow delta/surplus khusus opname, bukan PUT langsung ke field produk. Stok Fisik adalah physical count yang direkam, bukan field produk yang bisa di-PUT; memasang mekanisme click-to-edit generik akan menimpa semantik ini dan bentrok dengan input yang sudah ada.">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-4 cursor-pointer" onclick="setOpnameSort('')">No <span data-sort=""></span></th>
                                <th class="px-6 py-4 min-w-[200px] break-keep cursor-pointer" onclick="setOpnameSort('name')">Produk <span data-sort="name"></span> / <span onclick="event.stopPropagation(); setOpnameSort('sku')">SKU <span data-sort="sku"></span></span></th>
                                <th class="px-6 py-4 cursor-pointer" onclick="setOpnameSort('brand')">Merk <span data-sort="brand"></span></th>
                                <th class="px-6 py-4 cursor-pointer" onclick="setOpnameSort('stock')">Stok Sistem <span data-sort="stock"></span></th>
                                <th class="px-6 py-4 cursor-pointer" onclick="setOpnameSort('fisik')">Stok Fisik <span class="text-red-500">*</span> <span data-sort="fisik"></span></th>
                                <th class="px-6 py-4 cursor-pointer" onclick="setOpnameSort('diff')">Selisih <span data-sort="diff"></span></th>
                                <th class="px-6 py-4 cursor-pointer" onclick="setOpnameSort('status')">Status <span data-sort="status"></span></th>
                                <th class="px-6 py-4 cursor-pointer" onclick="setOpnameSort('note')">Catatan <span data-sort="note"></span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="products_tbody">
                            <tr data-tp-ignore><td colspan="8" class="px-6 py-8 text-center text-slate-400">Memuat data produk...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="px-6 py-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 text-xs text-slate-500">
                    <span id="opname-page-info"></span>
                    <div class="flex gap-2">
                        <button type="button" id="opname-prev" onclick="goOpnamePage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold hover:bg-slate-50 disabled:opacity-40 cursor-pointer max-lg:min-h-8">Sebelumnya</button>
                        <button type="button" id="opname-next" onclick="goOpnamePage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold hover:bg-slate-50 disabled:opacity-40 cursor-pointer max-lg:min-h-8">Berikutnya</button>
                    </div>
                </div>
            </div>

            <!-- Submit Panel -->
            <div class="flex flex-wrap justify-end gap-3">
                <a href="{{ route('dashboard.warehouse') }}" class="px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all">
                    Batal
                </a>
                <button type="button" onclick="submitStockOpname()" id="btn_submit" class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3 px-8 rounded-xl text-xs shadow-md shadow-emerald-950/10 hover:shadow-lg transition-colors cursor-pointer">
                    Proses Penyesuaian
                </button>
            </div>

            <!-- Riwayat Stock Opname -->
            <div class="bg-white border border-slate-200 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-4">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Riwayat Stock Opname</h2>
                    <span class="ml-auto text-xs text-slate-400" id="opname_history_count"></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600" data-paginate
                           data-readonly-table="Ringkasan satu baris per sesi opname (tanggal/gudang/petugas/jumlah item), bukan data item individual -- tidak ada field di sini yang punya makna untuk diedit langsung. Koreksi yang sebenarnya (per item, delta-based) ada di modal yang dibuka lewat tombol Lihat/Koreksi, lihat tabel od-items-body di file yang sama.">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Gudang</th>
                                <th class="px-4 py-3">Petugas</th>
                                <th class="px-4 py-3">Jumlah Item</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="opname_history_tbody">
                            <tr data-tp-ignore><td colspan="6" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <style>
        /* HP: baris detail opname jadi kartu bertumpuk agar Catatan, Stok baru, dan Simpan terjangkau */
        @media (max-width: 640px) {
            .od-table thead { display: none; }
            .od-table tr[data-item-id] { display: block; padding: .5rem .75rem; }
            .od-table tr[data-item-id] > td { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .25rem 0; text-align: right; }
            .od-table tr[data-item-id] > td::before { content: attr(data-label); font-size: 10px; font-weight: 700; text-transform: uppercase; color: #94a3b8; flex-shrink: 0; }
            .od-table tr[data-item-id] > td:first-child { display: block; text-align: left; }
            .od-table tr[data-item-id] > td:first-child::before { content: none; }
            .od-table tr[data-item-id] > td:last-child { justify-content: flex-end; }
            .od-table tr[data-item-id] > td:last-child::before { content: none; }
            .od-table .od-note { min-width: 0; flex: 1; }
        }
    </style>

    <!-- Opname Detail / Koreksi Modal -->
    <div id="opname-detail-modal" class="fixed inset-0 z-[9990] hidden bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4" onclick="if(event.target===this)closeOpnameDetailModal()">
        <div class="bg-white rounded-2xl max-w-3xl w-full max-h-[calc(100dvh-2rem)] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
            <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between z-10">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Detail Stock Opname</h3>
                    <p class="text-xs text-slate-500 font-medium mt-0.5" id="od-subtitle">-</p>
                </div>
                <button onclick="closeOpnameDetailModal()" class="p-1.5 max-lg:min-h-8 max-lg:min-w-8 hover:bg-slate-100 rounded-lg transition-all text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <div class="px-6 py-3 text-[11px] text-slate-500 bg-amber-50 border-b border-amber-100">
                Baris riwayat bersifat permanen. Mengubah Stok Fisik tidak menimpa data lama — sistem membuat penyesuaian susulan baru berdasarkan selisih dari stok saat ini.
            </div>
            <div class="overflow-x-auto">
                <table class="od-table w-full text-left text-[11px] text-slate-600"
                       data-readonly-table="Baris riwayat bersifat immutable dengan sengaja (lihat banner peringatan di atas tabel ini): setiap baris sudah punya jalur koreksi sendiri yang benar via input Catatan/Koreksi Fisik + tombol Simpan (saveOpnameItemCorrection), yang mengirim PATCH /api/warehouse/stock-opname-item/{id} dan membuat baris koreksi susulan baru (parent_item_id), BUKAN menimpa physical_stock lama. Memakai mekanisme click-to-edit generik di sini (PUT langsung ke field) akan menimpa nilai historis dan menabrak desain immutability ini secara langsung.">
                    <thead class="bg-slate-50"><tr class="border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                        <th class="px-3 py-3">Produk</th>
                        <th class="px-3 py-3 text-center">Stok Sistem</th>
                        <th class="px-3 py-3 text-center">Stok Fisik</th>
                        <th class="px-3 py-3 text-center">Selisih</th>
                        <th class="px-3 py-3">Catatan</th>
                        @if(auth()->user()?->hasPermission('batal_opname'))
                        <th class="px-3 py-3 text-center">Koreksi Fisik</th>
                        <th class="px-3 py-3 text-center">Aksi</th>
                        @endif
                    </tr></thead>
                    <tbody id="od-items-body"><tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Import Excel Opname (Revisi #37) -->
    <div id="modal_import_opname" class="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm hidden items-center justify-center p-4">
        <div class="bg-white rounded-3xl max-w-3xl w-full border border-slate-200 shadow-2xl p-4 sm:p-6 space-y-5 flex flex-col max-h-[calc(100dvh-2rem)] overflow-y-auto">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div class="flex items-center gap-2">
                    <div class="p-2 bg-emerald-50 rounded-xl text-emerald-700">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m6.75 12-3-3m0 0-3 3m3-3v6m-1.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-800">Import Data Stock Opname (Excel/CSV)</h3>
                        <p class="text-xs text-slate-400">Unggah file spreadsheet hasil perhitungan fisik stok</p>
                    </div>
                </div>
                <button type="button" onclick="closeImportModal()" class="text-slate-400 hover:text-slate-600 text-lg p-1 max-lg:p-2.5 max-lg:-m-2.5 font-bold">&times;</button>
            </div>

            <!-- Upload Area -->
            <div class="space-y-3">
                <label class="block text-xs font-semibold text-slate-700">Pilih File Spreadsheet (.xlsx, .xls, .csv)</label>
                <div class="flex flex-wrap items-center gap-3">
                    <input type="file" id="import_file_input" accept=".xlsx,.xls,.csv" class="block w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer border border-slate-200 rounded-xl">
                    <button type="button" onclick="previewImportExcel()" id="btn_preview_import" class="px-4 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-xl text-xs font-bold whitespace-nowrap transition-colors">
                        Pratinjau File
                    </button>
                </div>
                <p class="text-[11px] text-slate-400">Format Kolom minimal: <code class="bg-slate-100 px-1 py-0.5 rounded text-slate-700">SKU / Barcode</code> | <code class="bg-slate-100 px-1 py-0.5 rounded text-slate-700">Stok Fisik</code> | <code class="bg-slate-100 px-1 py-0.5 rounded text-slate-700">Catatan (opsional)</code>
                    &middot; <a href="{{ route('warehouse.opname-import-template') }}" class="font-bold text-emerald-700 hover:underline max-lg:inline-flex max-lg:items-center max-lg:min-h-8">Download Template</a></p>
            </div>

            <!-- Pratinjau Table Result -->
            <div class="flex-1 overflow-auto border border-slate-100 rounded-2xl min-h-[160px] p-2 bg-slate-50/50">
                <div id="import_preview_placeholder" class="h-full flex flex-col items-center justify-center text-slate-400 text-xs py-8">
                    <span>Pilih file lalu klik "Pratinjau File" untuk melihat hasil pembacaan.</span>
                </div>
                <table id="import_preview_table" class="w-full text-left text-xs divide-y divide-slate-100 hidden"
                       data-readonly-table="Pratinjau hasil parse file impor SEBELUM commit, bukan data database. Baris tbody diisi oleh renderImportPreview dari hasil parsing file (importedItemsCache), bukan dari record database yang sudah persisten, sehingga tidak ada endpoint PUT/PATCH untuk diarahkan. Nilai yang ditampilkan (SKU, Nama, Sistem, Fisik, Selisih, Status) hanya konfirmasi apa yang akan diterapkan. Tombol aksi Terapkan Ke Tabel (applyImportedOpname) tidak mengubah tabel ini -- ia menulis nilai ke input fisik dan note pada tabel opname (baris 42). Jadi tabel pratinjau sengaja read-only; data tidak boleh di-PUT ke sini.">
                    <thead>
                        <tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider bg-white">
                            <th class="p-2">SKU / Barcode</th>
                            <th class="p-2">Nama Produk</th>
                            <th class="p-2 text-center">Sistem</th>
                            <th class="p-2 text-center">Fisik</th>
                            <th class="p-2 text-center">Selisih</th>
                            <th class="p-2">Status</th>
                        </tr>
                    </thead>
                    <tbody id="import_preview_tbody" class="divide-y divide-slate-100 bg-white font-medium"></tbody>
                </table>
            </div>

            <!-- Modal Footer -->
            <div class="flex justify-end gap-3 border-t border-slate-100 pt-3">
                <button type="button" onclick="closeImportModal()" class="px-5 py-2.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50">Batal</button>
                <button type="button" onclick="applyImportedOpname()" id="btn_apply_import" disabled class="px-6 py-2.5 bg-emerald-700 hover:bg-emerald-800 disabled:opacity-50 text-white rounded-xl text-xs font-bold shadow-md transition-colors">Terapkan Ke Tabel</button>
            </div>
        </div>
    </div>
<script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
<script>
// ── Global state ──
let products = [];

// ── Load warehouses for the header select ──
async function loadWarehouses() {
    try {
        const res = await fetch('/api/warehouses?active=1');
        const warehouses = await res.json();
        const select = document.getElementById('opname-warehouse-id');
        select.innerHTML = warehouses.map(w => `<option value="${w.id}">${w.name} (${w.code})</option>`).join('');
    } catch (e) {
        console.error('loadWarehouses:', e);
    }
}

// ── Load products from API (K31b: per halaman, katalog tidak dimuat penuh) ──
// `counted`: product_id -> {actual, sys, note}; hanya baris yang fisiknya beda dari sistem (atau bercatatan),
// dipertahankan lintas halaman dan dikirim semua saat submit.
const counted = new Map();
const OPNAME_PER_PAGE = 50;
let opnamePage = 1, opnameLastPage = 1, opnameTimer = null, opnameSeq = 0;

// K58: urutan server (name/sku/rack/stock) atau urutan dalam halaman (fisik/diff/status/note; hasil hitung belum tersimpan).
let opnameSort = '', opnameDir = 'asc';
const SERVER_SORT = ['name', 'sku', 'brand', 'stock'];
function setOpnameSort(key) {
    if (!key) { opnameSort = ''; opnameDir = 'asc'; }
    else if (opnameSort === key) opnameDir = opnameDir === 'asc' ? 'desc' : 'asc';
    else { opnameSort = key; opnameDir = 'asc'; }
    opnamePage = 1;
    document.querySelectorAll('[data-sort]').forEach(el => { el.textContent = el.dataset.sort && el.dataset.sort === opnameSort ? (opnameDir === 'asc' ? '▲' : '▼') : ''; });
    if (SERVER_SORT.includes(opnameSort) || !opnameSort) loadProducts(); else renderTable();
}
function rowSortValue(p, key) {
    const c = counted.get(p.id), fisik = c ? c.actual : (p.stock || 0), diff = fisik - (p.stock || 0);
    return { fisik, diff, status: Math.sign(diff), note: (c?.note || '').toLowerCase() }[key];
}
async function loadOpnameFilters() {
    try {
        const d = await (await fetch('/api/warehouse/product-filters', { headers: { 'Accept': 'application/json' } })).json();
        const fill = (id, rows) => rows.forEach(r => document.getElementById(id).add(new Option(r.name, r.id)));
        fill('opname-category', d.categories || []); fill('opname-brand', d.brands || []);
    } catch (e) { console.error('loadOpnameFilters:', e); }
}
function resetOpnameFilters() {
    document.getElementById('opname-category').value = '';
    document.getElementById('opname-brand').value = '';
    document.getElementById('opname-search').value = '';
    opnamePage = 1; loadProducts();
}

function onOpnameSearch() {
    clearTimeout(opnameTimer);
    opnameTimer = setTimeout(() => { opnamePage = 1; loadProducts(); }, 300);
}

function goOpnamePage(d) {
    const n = opnamePage + d;
    if (n < 1 || n > opnameLastPage) return;
    opnamePage = n;
    loadProducts();
}

async function loadProducts() {
    const my = ++opnameSeq;
    try {
        const warehouseId = document.getElementById('opname-warehouse-id').value;
        const q = document.getElementById('opname-search').value.trim();
        const params = new URLSearchParams({ page: opnamePage, per_page: OPNAME_PER_PAGE });
        if (warehouseId) params.set('warehouse_id', warehouseId);
        if (q) params.set('q', q);
        const cat = document.getElementById('opname-category').value, brand = document.getElementById('opname-brand').value;
        if (cat) params.set('category_id', cat);
        if (brand) params.set('brand_id', brand);
        if (SERVER_SORT.includes(opnameSort)) { params.set('sort', opnameSort); params.set('dir', opnameDir); }
        const res = await fetch('/api/warehouse/products?' + params, { headers: { 'Accept': 'application/json' } });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const rows = await res.json();
        if (my !== opnameSeq) return;
        products = rows;
        const total = parseInt(res.headers.get('X-Total') || '0');
        opnameLastPage = parseInt(res.headers.get('X-Last-Page') || '1');
        document.getElementById('products_count').textContent = total + ' produk';
        document.getElementById('opname-page-info').textContent = 'Halaman ' + opnamePage + ' dari ' + opnameLastPage;
        document.getElementById('opname-prev').disabled = opnamePage <= 1;
        document.getElementById('opname-next').disabled = opnamePage >= opnameLastPage;
        renderTable();
    } catch (e) {
        console.error('loadProducts:', e);
        document.getElementById('products_tbody').innerHTML = '<tr><td colspan="8" class="px-6 py-8 text-center text-red-500">Gagal memuat data: ' + e.message + '</td></tr>';
    }
}

function updateCountedInfo() {
    document.getElementById('opname-counted-info').textContent = counted.size ? counted.size + ' produk sudah dihitung berbeda (tersimpan lintas halaman)' : '';
}

// ── Render table ──
function renderTable() {
    const tbody = document.getElementById('products_tbody');
    tbody.innerHTML = '';

    if (products.length === 0) {
        tbody.innerHTML = '<tr data-tp-ignore><td colspan="8" class="px-6 py-8 text-center text-slate-400">Tidak ada produk</td></tr>';
        return;
    }

    const offset = (opnamePage - 1) * OPNAME_PER_PAGE;
    if (['fisik', 'diff', 'status', 'note'].includes(opnameSort)) {
        const k = opnameSort, m = opnameDir === 'asc' ? 1 : -1;
        products.sort((a, b) => { const x = rowSortValue(a, k), y = rowSortValue(b, k); return (x < y ? -1 : x > y ? 1 : 0) * m; });
    }
    products.forEach((p, i) => {
        const sysStock = p.stock || 0;
        const unit = p.base_unit || 'Pcs';
        const rowId = 'row_' + p.id;
        const c = counted.get(p.id);
        const fisik = c ? c.actual : sysStock;

        const tr = document.createElement('tr');
        tr.className = 'hover:bg-slate-50 transition-colors';
        tr.id = rowId;
        tr.innerHTML =
            '<td class="px-6 py-3 text-slate-400">' + (offset + i + 1) + '</td>' +
            '<td class="px-6 py-3 min-w-[200px] break-keep"><div class="font-medium text-slate-800 break-keep">' + (p.name || '-') + '</div><div class="text-xs text-slate-400 break-keep">' + (p.sku || '') + (p.rack_location && p.rack_location !== '-' ? ' &middot; ' + (/^rak\b/i.test(p.rack_location) ? '' : 'Rak ') + p.rack_location : '') + '</div></td>' +
            '<td class="px-6 py-3 text-slate-500">' + (p.brand || '-') + '</td>' +
            '<td class="px-6 py-3 font-semibold text-slate-800" id="sys_' + p.id + '">' + sysStock + ' ' + unit + '</td>' +
            '<td class="px-6 py-3"><input type="text" id="fisik_' + p.id + '" value="' + fisik + '" inputmode="decimal" class="w-20 bg-white border border-slate-300 rounded-lg px-2 py-1 text-sm text-center focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500" onchange="calcRow(' + p.id + ')">' +
                (p.needs_cost ? '<div id="costbox_' + p.id + '" class="hidden mt-1"><input type="text" inputmode="numeric" data-rupiah id="cost_' + p.id + '" placeholder="HPP satuan" title="Produk belum punya HPP. Wajib diisi untuk stok lebih." oninput="costRow(' + p.id + ')" class="w-24 bg-white border border-amber-300 rounded-lg px-2 py-1 text-xs text-center focus:outline-none focus:ring-2 focus:ring-amber-500"></div>' : '') +
                '<div id="ownerbox_' + p.id + '" class="hidden mt-1"><select id="owner_' + p.id + '" title="Pemilik stok lebih. Otomatis = Saldo Awal bila barang masih punya, jika tidak pemilik batch terakhir." onchange="ownerRow(' + p.id + ')" class="w-28 bg-white border border-blue-300 rounded-lg px-1 py-1 text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"><option value="">Otomatis</option></select></div>' +
                '<div id="err_' + p.id + '" class="hidden mt-1 text-[10px] font-semibold text-red-600 max-w-[220px] whitespace-normal"></div></td>' +
            '<td class="px-6 py-3 text-center font-semibold" id="diff_' + p.id + '">0</td>' +
            '<td class="px-6 py-3 text-center" id="status_' + p.id + '"><span class="inline-flex px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-semibold">Cocok</span></td>' +
            '<td class="px-6 py-3"><input type="text" id="note_' + p.id + '" placeholder="Catatan..." oninput="noteRow(' + p.id + ')" class="w-full bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500"></td>';

        tbody.appendChild(tr);
        if (c) {
            document.getElementById('note_' + p.id).value = c.note || '';
            const ci = document.getElementById('cost_' + p.id); if (ci && c.cost) ci.value = c.cost;
            c.owner = c.owner || ''; // dipulihkan setelah opsi terisi di calcRow
            calcRow(p.id);
        }
    });
    updateCountedInfo();
}

function costRow(productId) {
    const c = counted.get(productId);
    if (c) c.cost = parseFloat(document.getElementById('cost_' + productId).value) || null;
}

function showRowError(productId, msg) {
    const el = document.getElementById('err_' + productId);
    if (!el) return;
    el.textContent = msg; el.classList.remove('hidden');
    document.getElementById('costbox_' + productId)?.classList.remove('hidden');
}

// K97b: pemilik stok lebih dipilih per baris. Opsi diisi sekali dari K95.entities().
async function fillOwnerSelect(productId) {
    const sel = document.getElementById('owner_' + productId);
    if (!sel || sel.options.length > 1) return;
    const list = await K95.entities();
    const opts = list.filter(e => e.kind === 'owner').concat(list.filter(e => e.kind === 'opening'));
    opts.forEach(e => sel.add(new Option(e.name, e.id)));
    sel.value = counted.get(productId)?.owner || '';
}

function ownerRow(productId) {
    const c = counted.get(productId);
    if (c) c.owner = document.getElementById('owner_' + productId).value;
}

function noteRow(productId) {
    const c = counted.get(productId);
    if (c) c.note = document.getElementById('note_' + productId).value;
}

// ── Calculate row diff on input change ──
function calcRow(productId) {
    const fisikInput = document.getElementById('fisik_' + productId);
    const fisikVal = Math.max(0, Math.round(parseFloat(String(fisikInput.value).replace(',', '.')) || 0)); // K65: bilangan bulat
    if (fisikInput.value !== '' && String(fisikVal) !== fisikInput.value) fisikInput.value = fisikVal;
    const sysVal = products.find(p => p.id == productId)?.stock || 0;
    const diff = fisikVal - sysVal;

    if (Math.abs(diff) < 0.001) counted.delete(productId);
    else counted.set(productId, { actual: fisikVal, sys: sysVal, note: document.getElementById('note_' + productId)?.value || '', cost: counted.get(productId)?.cost || null, owner: counted.get(productId)?.owner || '', needsCost: !!products.find(p => p.id == productId)?.needs_cost });
    updateCountedInfo();
    // HPP satuan hanya muncul untuk stok lebih pada produk tanpa biaya
    document.getElementById('costbox_' + productId)?.classList.toggle('hidden', !(diff > 0.001));
    document.getElementById('ownerbox_' + productId)?.classList.toggle('hidden', !(diff > 0.001));
    if (diff > 0.001) fillOwnerSelect(productId);
    // K102c: HPP satuan terisi harga HET dulu (bisa diubah); tanpa HET tetap kosong seperti sebelumnya.
    const het = parseFloat(products.find(p => p.id == productId)?.het_price) || 0, ci = document.getElementById('cost_' + productId), cc = counted.get(productId);
    if (diff > 0.001 && ci && cc && !(cc.cost > 0) && het > 0) { cc.cost = het; ci.value = het; }

    const diffCell = document.getElementById('diff_' + productId);
    const statusCell = document.getElementById('status_' + productId);

    diffCell.textContent = diff > 0 ? '+' + diff : diff;

    if (Math.abs(diff) < 0.001) {
        diffCell.className = 'px-6 py-3 text-center font-semibold text-slate-800';
        statusCell.innerHTML = '<span class="inline-flex px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-semibold">Cocok</span>';
    } else if (diff < 0) {
        diffCell.className = 'px-6 py-3 text-center font-semibold text-red-600';
        statusCell.innerHTML = '<span class="inline-flex px-2 py-1 rounded-full bg-red-50 text-red-700 border border-red-100 text-xs font-semibold">Kurang</span>';
    } else {
        diffCell.className = 'px-6 py-3 text-center font-semibold text-blue-600';
        statusCell.innerHTML = '<span class="inline-flex px-2 py-1 rounded-full bg-blue-50 text-blue-700 border border-blue-100 text-xs font-semibold">Lebih</span>';
    }
}

// ── Submit stock opname ──
async function submitStockOpname() {
    const adjustments = [], missingCost = [];
    document.querySelectorAll('[id^="err_"]').forEach(el => el.classList.add('hidden'));

    // Semua produk yang sudah dihitung berbeda, dari halaman mana pun.
    for (const [id, c] of counted) {
        const needs = c.actual > c.sys && c.needsCost;
        if (needs && !(c.cost > 0)) { missingCost.push(id); }
        adjustments.push({ product_id: id, actual_stock: c.actual, notes: c.note || null, unit_cost: c.cost || null });
    }
    if (missingCost.length) {
        missingCost.forEach(id => showRowError(id, 'Isi HPP satuan untuk stok lebih ini.'));
        Swal.fire({ icon: 'warning', title: 'HPP satuan belum diisi', text: missingCost.length + ' produk stok lebih belum punya HPP. Isi kolom HPP satuan pada baris yang ditandai (perlu pindah halaman bila baris tidak terlihat).', confirmButtonColor: '#13B077' });
        return;
    }

    if (adjustments.length === 0) {
        Swal.fire({ icon: 'info', title: 'Info', text: 'Tidak ada perubahan stok yang perlu disesuaikan.', confirmButtonColor: '#13B077' });
        return;
    }

    const confirmed = await SwalConfirm('Sesuaikan Stok?', `Akan menyesuaikan ${adjustments.length} produk. Lanjutkan?`, 'question', 'Sesuaikan');
    if (!confirmed) return;

    // K95e: stok lebih -> pilih pemilik; stok kurang pada barang yang masih punya Saldo Awal -> pilih cara potong.
    let openingMode = null;
    const shortIds = adjustments.filter(a => a.actual_stock < counted.get(a.product_id).sys).map(a => a.product_id);
    const surplus = adjustments.filter(a => a.actual_stock > counted.get(a.product_id).sys);
    const withOpening = await K95.openingProducts([...shortIds, ...surplus.map(a => a.product_id)]);
    if (shortIds.some(id => withOpening.has(Number(id)))) {
        openingMode = await K95.askOpeningMode('Ada barang dengan stok kurang yang masih punya Saldo Awal (<2027). Selisih kurang dipotong dari mana?');
        if (!openingMode) return;
    }
    // K97b: pemilik per baris. Kosong = Saldo Awal bila barang masih punya, selain itu server memakai pemilik batch terakhir.
    if (surplus.length) {
        const opening = (await K95.entities()).find(e => e.kind === 'opening');
        surplus.forEach(a => {
            const chosen = counted.get(a.product_id).owner;
            if (chosen) a.entity_id = parseInt(chosen);
            else if (opening && withOpening.has(Number(a.product_id))) a.entity_id = opening.id;
        });
    }

    const btn = document.getElementById('btn_submit');
    btn.disabled = true;
    btn.textContent = 'Memproses...';

    try {
        const warehouseId = document.getElementById('opname-warehouse-id').value;
        const res = await fetch('/api/warehouse/stock-opname', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            },
            body: JSON.stringify({ warehouse_id: warehouseId || null, adjustments, ...(openingMode ? { opening_mode: openingMode } : {}) })
        });

        const data = await res.json();
        if (data.success) {
            SwalSuccess('Berhasil', data.message);
            counted.clear();
            loadProducts(); // reload fresh data
            loadOpnameHistory();
        } else {
            if (data.product_id) showRowError(data.product_id, data.message);
            SwalError('Gagal', data.message || 'Kesalahan tidak diketahui');
        }
    } catch (e) {
        console.error('submitStockOpname:', e);
        SwalError('Kesalahan', e.message);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Proses Penyesuaian';
    }
}

// ══════════════════════════════════════════════
//  RIWAYAT STOCK OPNAME
// ══════════════════════════════════════════════
async function loadOpnameHistory() {
    const tbody = document.getElementById('opname_history_tbody');
    try {
        const res = await fetch('/api/warehouse/stock-opname-history');
        const data = await res.json();
        document.getElementById('opname_history_count').textContent = data.length + ' opname';

        if (!data.length) {
            tbody.innerHTML = '<tr data-tp-ignore><td colspan="6" class="px-4 py-6 text-center text-slate-400">Belum ada riwayat opname</td></tr>';
            return;
        }

        tbody.innerHTML = data.map(o => `
            <tr class="hover:bg-slate-50 transition-colors">
                <td class="px-4 py-3">${fmtTanggal(o.opname_date)}</td>
                <td class="px-4 py-3">${o.entity}</td>
                <td class="px-4 py-3">${o.petugas}</td>
                <td class="px-4 py-3">${o.items_count}</td>
                <td class="px-4 py-3"><span class="inline-flex px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-[10px] font-bold uppercase">${o.status}</span></td>
                <td class="px-4 py-3"><button onclick="openOpnameDetailModal(${o.id})" class="text-[10px] font-bold text-emerald-700 hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Lihat / Koreksi</button></td>
            </tr>
        `).join('');
    } catch (e) {
        console.error('loadOpnameHistory:', e);
        tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-6 text-center text-red-500">Gagal memuat riwayat</td></tr>';
    }
}

// K92e: koreksi/catatan opname hanya untuk yang diberi hak batal_opname.
const CAN_BATAL_OPNAME = @json(auth()->user()?->hasPermission('batal_opname') ?? false);

function renderOpnameItemRow(item, isCorrection = false) {
    const rowClass = isCorrection ? 'bg-slate-50/70 border-b border-slate-50' : 'border-b border-slate-50';
    const indent = isCorrection ? '↳ ' : '';
    const diffClass = item.difference > 0 ? 'text-blue-600' : (item.difference < 0 ? 'text-red-600' : 'text-slate-500');

    let html = `
        <tr class="${rowClass}" data-item-id="${item.id}" data-product-id="${item.product_id}" data-physical="${item.physical_stock}">
            <td class="px-3 py-2.5">
                <div class="font-bold text-slate-800">${indent}${item.product_name}</div>
                <div class="text-slate-400">${item.sku}</div>
            </td>
            <td data-label="Stok Sistem" class="px-3 py-2.5 text-center font-semibold text-slate-700">${item.system_stock}</td>
            <td data-label="Stok Fisik" class="px-3 py-2.5 text-center font-semibold text-slate-700">${item.physical_stock}</td>
            <td data-label="Selisih" class="px-3 py-2.5 text-center font-semibold ${diffClass}">${item.difference > 0 ? '+' : ''}${item.difference}</td>
            ${CAN_BATAL_OPNAME ? `<td data-label="Catatan" class="px-3 py-2.5">
                <input type="text" class="od-note w-full max-lg:min-h-8 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500" value="${item.notes ? item.notes.replace(/"/g, '&quot;') : ''}" placeholder="Catatan...">
            </td>
            <td data-label="Koreksi Fisik" class="px-3 py-2.5 text-center">
                <input type="text" inputmode="decimal" class="od-physical w-24 max-lg:min-h-8 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs text-center focus:outline-none focus:ring-2 focus:ring-emerald-500" placeholder="Stok baru">
            </td>
            <td class="px-3 py-2.5 text-center">
                <button onclick="saveOpnameItemCorrection(${item.id}, this)" class="px-3 py-1.5 max-lg:min-h-8 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-lg text-[10px] cursor-pointer">Simpan</button>
            </td>` : `<td data-label="Catatan" class="px-3 py-2.5 text-slate-600">${String(item.notes || '').replace(/&/g, '&amp;').replace(/</g, '&lt;')}</td>`}
        </tr>
    `;

    if (item.corrections && item.corrections.length) {
        item.corrections.forEach(c => { html += renderOpnameItemRow(c, true); });
    }

    return html;
}

window.openOpnameDetailModal = async function(opnameId) {
    const modal = document.getElementById('opname-detail-modal');
    const body = document.getElementById('od-items-body');
    document.getElementById('od-subtitle').textContent = 'Memuat...';
    body.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr>';
    modal.dataset.currentOpnameId = opnameId;
    modal.classList.remove('hidden');
    document.body.classList.add('modal-open');

    try {
        const res = await fetch('/api/warehouse/stock-opname-history/' + opnameId);
        const data = await res.json();
        document.getElementById('od-subtitle').textContent = `${fmtTanggal(data.opname.opname_date)} · ${data.opname.entity} · ${data.opname.petugas}`;

        if (!data.items.length) {
            body.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Tidak ada item</td></tr>';
            return;
        }

        body.innerHTML = data.items.map(it => renderOpnameItemRow(it)).join('');
    } catch (e) {
        body.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-red-500">Gagal memuat: ' + e.message + '</td></tr>';
    }
};

window.closeOpnameDetailModal = function() {
    document.getElementById('opname-detail-modal').classList.add('hidden');
    document.body.classList.remove('modal-open');
    // Refresh the history list count in case a correction changed item counts
    loadOpnameHistory();
};

window.saveOpnameItemCorrection = async function(itemId, btn) {
    const row = btn.closest('tr');
    const notes = row.querySelector('.od-note').value;
    const physicalRaw = row.querySelector('.od-physical').value;

    const payload = {};
    if (notes) payload.notes = notes;
    if (physicalRaw !== '') payload.physical_stock = Math.round(parseFloat(String(physicalRaw).replace(',', '.')));

    // K95e: koreksi yang menurunkan stok fisik pada barang yang masih punya Saldo Awal -> tanya cara potong.
    if (payload.physical_stock !== undefined && payload.physical_stock < Number(row.dataset.physical)) {
        if ((await K95.openingProducts([row.dataset.productId])).has(Number(row.dataset.productId))) {
            const mode = await K95.askOpeningMode('Koreksi ini mengurangi stok barang yang masih punya Saldo Awal (<2027). Dipotong dari mana?');
            if (!mode) return;
            payload.opening_mode = mode;
        }
    }

    if (Object.keys(payload).length === 0) {
        Swal.fire({ icon: 'info', title: 'Info', text: 'Tidak ada perubahan untuk disimpan', confirmButtonColor: '#13B077' });
        return;
    }

    btn.disabled = true;
    const originalText = btn.textContent;
    btn.textContent = 'Menyimpan...';

    try {
        const res = await fetch('/api/warehouse/stock-opname-item/' + itemId, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            },
            body: JSON.stringify(payload),
        });
        const data = await res.json();

        if (data.success) {
            SwalSuccess('Berhasil', data.message);
            const modal = document.getElementById('opname-detail-modal');
            if (modal.dataset.currentOpnameId) openOpnameDetailModal(modal.dataset.currentOpnameId);
            loadProducts();
        } else {
            SwalError('Gagal', data.message || 'Kesalahan tidak diketahui');
        }
    } catch (e) {
        SwalError('Kesalahan', e.message);
    } finally {
        btn.disabled = false;
        btn.textContent = originalText;
    }
};

// ── Modal Import Functions (Revisi #37) ──
let importedItemsCache = [];

function openImportModal() {
    document.getElementById('modal_import_opname').classList.remove('hidden');
    document.getElementById('modal_import_opname').classList.add('flex');
}

function closeImportModal() {
    document.getElementById('modal_import_opname').classList.add('hidden');
    document.getElementById('modal_import_opname').classList.remove('flex');
}

async function previewImportExcel() {
    const fileInput = document.getElementById('import_file_input');
    if (!fileInput.files || fileInput.files.length === 0) {
        SwalError('Peringatan', 'Silakan pilih file spreadsheet terlebih dahulu.');
        return;
    }

    const btn = document.getElementById('btn_preview_import');
    btn.disabled = true;
    btn.textContent = 'Membaca...';

    const formData = new FormData();
    formData.append('file', fileInput.files[0]);

    try {
        const res = await fetch('/api/warehouse/stock-opname/import-preview', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'Accept': 'application/json'
            },
            body: formData
        });

        const data = await res.json();
        if (data.success) {
            importedItemsCache = data.items;
            renderImportPreview(data.items);
            document.getElementById('btn_apply_import').disabled = data.valid_rows === 0;
        } else {
            SwalError('Gagal', data.message || 'Gagal membaca file');
        }
    } catch (e) {
        console.error(e);
        SwalError('Error', e.message);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Pratinjau File';
    }
}

function renderImportPreview(items) {
    const placeholder = document.getElementById('import_preview_placeholder');
    const table = document.getElementById('import_preview_table');
    const tbody = document.getElementById('import_preview_tbody');

    placeholder.classList.add('hidden');
    table.classList.remove('hidden');
    tbody.innerHTML = '';

    items.forEach(it => {
        const tr = document.createElement('tr');
        const diffClass = it.difference < 0 ? 'text-red-600 font-bold' : (it.difference > 0 ? 'text-blue-600 font-bold' : 'text-slate-500');
        const statusBadge = it.valid
            ? '<span class="inline-flex px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold">Valid</span>'
            : '<span class="inline-flex px-2 py-0.5 rounded bg-red-50 text-red-700 text-[10px] font-bold">' + (it.notes || 'Tidak valid') + '</span>';

        tr.innerHTML = `
            <td class="p-2 font-mono text-slate-600">${it.sku}</td>
            <td class="p-2 font-medium text-slate-800">${it.name}</td>
            <td class="p-2 text-center text-slate-600">${it.system_stock}</td>
            <td class="p-2 text-center font-bold text-slate-900">${it.actual_stock}</td>
            <td class="p-2 text-center ${diffClass}">${it.difference > 0 ? '+' + it.difference : it.difference}</td>
            <td class="p-2">${statusBadge}</td>
        `;
        tbody.appendChild(tr);
    });
}

function applyImportedOpname() {
    let appliedCount = 0;

    importedItemsCache.forEach(it => {
        if (!it.valid || !it.product_id) return;

        // K31b: tabel hanya memuat satu halaman, jadi hasil impor masuk ke `counted` (semua halaman).
        const sys = parseFloat(it.system_stock) || 0, actual = Math.round(parseFloat(String(it.actual_stock).replace(',', '.')) || 0);
        if (Math.abs(actual - sys) < 0.001) counted.delete(it.product_id);
        else counted.set(it.product_id, { actual, sys, note: it.notes || '' });
        appliedCount++;
    });
    renderTable();

    closeImportModal();
    SwalSuccess('Berhasil Diterapkan', `${appliedCount} data fisik dari Excel diterapkan ke tabel.`);
}

// ── Init ──
document.addEventListener('DOMContentLoaded', async function() {
    await loadWarehouses();
    loadOpnameFilters();
    loadProducts();
    loadOpnameHistory();
});
</script>
@include('partials.k95-stock-owner')
@include('partials.footer-scripts')
</body>
</html>